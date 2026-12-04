<?php
if (!defined('ABSPATH')) exit;

final class PLA_Memory_Store {
    private const BATCH = 40;

    static function register(): void {
        PLA_Core::route('/memory-segments/(?P<id>\d+)', 'GET,POST', [self::class, 'endpoint']);
    }

    static function endpoint($request) {
        $conversation = (int)$request['id'];
        if (!PLA_Core::chain($conversation)) return PLA_Core::err('Hội thoại không khả dụng.', 404);
        if ($request->get_method() === 'GET') {
            return array_values(array_filter(PLA_Core::rows('memory_segment', $conversation, 50), fn($node) => $node['state'] === 'active'));
        }
        $segment = PLA_Core::get((int)($request->get_json_params()['segment'] ?? 0));
        if (!$segment || $segment['kind'] !== 'memory_segment' || $segment['parent'] !== $conversation || $segment['state'] !== 'active') {
            return PLA_Core::err('Đoạn bộ nhớ đã kiểm chứng không thuộc hội thoại.', 404);
        }
        return self::restore($conversation, $segment);
    }

    // Scan bounded pages in ascending ID order, persisting the cursor even after a remote failure.
    // This prevents a permanently failing upload or 30 newer conversations from starving older work.
    static function next_pending(): int {
        global $wpdb;
        $table = PLA_Core::table();
        $cursor = max(0,(int)get_option('pla_memory_scan_cursor',0));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id,payload FROM $table WHERE kind='conversation' AND state='active' AND id>%d ORDER BY id ASC LIMIT 50",
            $cursor
        ), ARRAY_A);
        if ($wpdb->last_error || !is_array($rows)) return 0;
        if (!$rows) {
            update_option('pla_memory_scan_cursor',0,false);
            return 0;
        }
        foreach ($rows as $row) {
            $cursor=(int)$row['id'];
            $data=json_decode($row['payload'],true);
            if (is_array($data) && !empty($data['sync_pending']) && PLA_Core::chain($cursor)) {
                update_option('pla_memory_scan_cursor',$cursor,false);
                return $cursor;
            }
        }
        update_option('pla_memory_scan_cursor',count($rows)<50?0:$cursor,false);
        return 0;
    }

    static function sync(int $conversation) {
        return PLA_Workspace::locked('sync:' . $conversation, function () use ($conversation) {
            global $wpdb;
            $chain = PLA_Core::chain($conversation);
            if (!$chain) return PLA_Core::err('Hội thoại không khả dụng.', 404);
            [$node, $project, $enterprise] = $chain;
            $cursor = (int)($node['data']['drive_cursor'] ?? 0);
            $table = PLA_Core::messages();
            $messages = $wpdb->get_results($wpdb->prepare(
                "SELECT id,role,content,model,created FROM $table WHERE conversation=%d AND id>%d ORDER BY id LIMIT %d",
                $conversation, $cursor, self::BATCH
            ), ARRAY_A);
            if ($wpdb->last_error || !is_array($messages)) return PLA_Core::err('Không đọc được hội thoại để đồng bộ.',503);
            if (!$messages) return PLA_Workspace::transaction(fn() => self::mark($conversation, $cursor));
            $last = (int)end($messages)['id'];
            $payload = wp_json_encode([
                'format'=>'projifylab.conversation.v1',
                'conversation'=>$conversation, 'project'=>$project['id'], 'enterprise'=>$enterprise['id'],
                'previous'=>$cursor, 'last'=>$last, 'messages'=>$messages,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($payload) || strlen($payload) > 8 * 1024 * 1024) return PLA_Core::err('Đoạn hội thoại vượt giới hạn 8 MB.', 413);
            $digest = hash('sha256', $payload);
            $segment = self::segment($conversation, $cursor);
            if ($segment && !hash_equals($segment['data']['sha256'], $digest)) {
                // A retry must reuse the original upper bound even if additional messages have arrived.
                $last = (int)$segment['data']['last'];
                $decoded = json_decode($payload, true);
                $decoded['last'] = $last;
                $decoded['messages'] = array_values(array_filter($decoded['messages'], fn($message)=> (int)$message['id'] <= $last));
                $payload = wp_json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $digest = hash('sha256', $payload);
                if (!hash_equals($segment['data']['sha256'], $digest)) return PLA_Core::err('Nội dung cục bộ đã thay đổi kể từ lần đồng bộ.', 409);
            }
            $token = PLA_Core::google_token();
            if (is_wp_error($token)) return $token;
            if (!$segment) {
                $folder = PLA_Core::drive_folder($token, $enterprise, $project);
                if (is_wp_error($folder)) return $folder;
                $response = PLA_Core::drive($token, 'drive/v3/files/generateIds?count=1&space=drive');
                if (is_wp_error($response)) return $response;
                $file = $response['ids'][0] ?? '';
                if (!is_string($file) || $file === '') return PLA_Core::err('Drive chưa cấp ID tệp.', 502);
                $id = PLA_Core::create('memory_segment', $conversation, 'CON-' . $conversation . '-' . $last, [
                    'previous'=>$cursor,'last'=>$last,'drive_id'=>$file,'folder'=>$folder,'sha256'=>$digest,
                ], 'pending');
                if (!$id) return PLA_Workspace::write_error();
                $segment = PLA_Core::get($id);
            }
            $metadata = $segment['data'];
            $remote = self::read($token, $metadata['drive_id']);
            if (is_wp_error($remote) && ($remote->get_error_data()['remote_status'] ?? null) === 404) {
                $created = PLA_Core::drive_file($token, $segment['title'] . '.json', 'application/json', $payload, $metadata['folder'], '', $metadata['drive_id']);
                // The upload may reach Drive even when the HTTP request times out.
                if (is_wp_error($created) && empty($created->get_error_data()['uncertain']) && ($created->get_error_data()['remote_status'] ?? null) !== 409) return $created;
                $remote = self::read($token, $metadata['drive_id']);
            }
            if (is_wp_error($remote)) return $remote;
            if (!hash_equals($digest, hash('sha256', $remote))) return PLA_Core::err('Đoạn Drive không khớp checksum.', 502);
            return PLA_Workspace::transaction(function () use ($segment, $metadata, $conversation, $last) {
                $metadata['verified_at'] = gmdate('c');
                if (!PLA_Core::update($segment['id'], $metadata, 'active')) return PLA_Workspace::write_error();
                return self::mark($conversation, $last);
            });
        });
    }

    private static function restore(int $conversation, array $segment) {
        $token = PLA_Core::google_token();
        if (is_wp_error($token)) return $token;
        $remote = self::read($token, $segment['data']['drive_id']);
        if (is_wp_error($remote)) return $remote;
        if (!hash_equals($segment['data']['sha256'], hash('sha256', $remote))) return PLA_Core::err('Đoạn Drive không khớp checksum.', 422);
        $archive = json_decode($remote, true);
        $chain = PLA_Core::chain($conversation);
        if (!$chain || ($archive['format'] ?? '') !== 'projifylab.conversation.v1' || ($archive['conversation'] ?? null) !== $conversation ||
            ($archive['project'] ?? null) !== $chain[1]['id'] || ($archive['enterprise'] ?? null) !== $chain[2]['id'] ||
            ($archive['previous'] ?? null) !== $segment['data']['previous'] || ($archive['last'] ?? null) !== $segment['data']['last'] ||
            !is_array($archive['messages'] ?? null) || !$archive['messages'] || count($archive['messages']) > self::BATCH) {
            return PLA_Core::err('Đoạn Drive không đúng phạm vi hoặc định dạng.', 422);
        }
        $last=(int)$archive['previous'];
        foreach ($archive['messages'] as $message) {
            if (!is_array($message) || !isset($message['id'],$message['role'],$message['content'],$message['model'],$message['created']) ||
                !ctype_digit((string)$message['id']) || (int)$message['id']<=$last ||
                !in_array($message['role'],['user','assistant','system'],true) || !is_string($message['content']) ||
                !is_string($message['model']) || !is_string($message['created']) ||
                !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$message['created'])) return PLA_Core::err('Bản ghi Drive không hợp lệ.',422);
            $last=(int)$message['id'];
        }
        if ($last!==(int)$archive['last']) return PLA_Core::err('Checkpoint Drive không khớp.',422);
        return PLA_Workspace::locked('conversation:' . $conversation, fn() => PLA_Workspace::transaction(function () use ($conversation, $archive, $segment) {
            global $wpdb;
            $chain=PLA_Core::chain($conversation);
            if (!$chain || $chain[1]['id']!==$archive['project'] || $chain[2]['id']!==$archive['enterprise']) return PLA_Core::err('Phạm vi hội thoại đã thay đổi.', 404);
            $table = PLA_Core::messages();
            $restored = 0;
            foreach ($archive['messages'] as $message) {
                $id = (int)$message['id'];
                $stored = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d FOR UPDATE", $id), ARRAY_A);
                if ($stored) {
                    if ((int)$stored['conversation'] !== $conversation || $stored['content'] !== $message['content'] ||
                        $stored['role'] !== $message['role'] || $stored['model'] !== $message['model'] ||
                        $stored['created'] !== $message['created']) return PLA_Core::err('Bản ghi hiện có khác dữ liệu Drive. Khôi phục đã dừng.', 409);
                    continue;
                }
                $inserted = $wpdb->insert($table, [
                    'id'=>$id,'conversation'=>$conversation,'role'=>$message['role'],'content'=>$message['content'],
                    'model'=>$message['model'],'created'=>$message['created'],
                ]);
                if (!$inserted) return PLA_Workspace::write_error();
                $restored++;
            }
            if (!PLA_Workspace::audit('memory.restored', $conversation, ['segment'=>$segment['id'],'messages'=>$restored])) return PLA_Workspace::write_error();
            return ['restored'=>$restored,'segment'=>$segment['id']];
        }));
    }

    private static function segment(int $conversation, int $cursor): ?array {
        $latest = PLA_Core::rows('memory_segment', $conversation, 1)[0] ?? null;
        return $latest && (int)$latest['data']['previous'] === $cursor ? $latest : null;
    }

    private static function read(string $token, string $file) {
        return PLA_Core::request('https://www.googleapis.com/drive/v3/files/' . rawurlencode($file) . '?alt=media', 'GET',
            ['Authorization'=>'Bearer ' . $token], null, 20, false);
    }

    private static function mark(int $id, int $last) {
        global $wpdb;
        $node = PLA_Core::get_for_update($id);
        if (!$node) return PLA_Core::err('Không tìm thấy hội thoại.', 404);
        $messages = PLA_Core::messages();
        $pending = (bool)$wpdb->get_var($wpdb->prepare("SELECT 1 FROM $messages WHERE conversation=%d AND id>%d LIMIT 1", $id, $last));
        if ($wpdb->last_error) return PLA_Core::err('Không xác định được trạng thái đồng bộ.',503);
        $data = $node['data'];
        $data['drive_cursor'] = $last;
        $data['sync_pending'] = $pending;
        $data['synced_at'] = gmdate('c');
        if (!PLA_Core::update($id, $data)) return PLA_Workspace::write_error();
        return ['synced'=>!$pending,'checkpoint'=>$last,'pending'=>$pending];
    }
}
add_action('rest_api_init', [PLA_Memory_Store::class, 'register']);
