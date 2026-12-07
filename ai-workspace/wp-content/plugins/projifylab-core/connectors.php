<?php
if (!defined('ABSPATH')) exit;

final class PLA_Connectors {
    static function register(): void {
        register_rest_route('pla/v1', '/webhook/github', [
            'methods' => 'POST',
            'permission_callback' => [self::class, 'github_signature'],
            'callback' => [self::class, 'github_event'],
        ]);
    }

    static function github_signature($request) {
        $secret = PLA_Core::secret('github_webhook_secret');
        $body = $request->get_body();
        if (strlen($body) > 1024 * 1024) return PLA_Core::err('Webhook quá lớn.', 413);
        $signature = $request->get_header('X-Hub-Signature-256');
        if (!$secret || !is_string($signature) || !hash_equals('sha256=' . hash_hmac('sha256', $body, $secret), $signature)) {
            return PLA_Core::err('Chữ ký webhook không hợp lệ.', 403);
        }
        return true;
    }

    static function github_event($request) {
        $event = $request->get_header('X-GitHub-Event');
        if ($event !== 'workflow_run') return new WP_REST_Response(null, 204);
        $delivery = (string)$request->get_header('X-GitHub-Delivery');
        $body = $request->get_json_params();
        $run = $body['workflow_run'] ?? null;
        $repo = $body['repository']['full_name'] ?? '';
        if (!wp_is_uuid($delivery) || !is_array($run) || empty($run['id']) || !is_string($repo)) {
            return PLA_Core::err('Webhook GitHub thiếu mã lần chạy hoặc mã giao nhận.');
        }
        foreach (PLA_Core::rows('task', 0, 100) as $task) {
            $data = $task['data'];
            if (($data['type'] ?? '') !== 'workflow' || (int)($data['run_id'] ?? 0) !== (int)$run['id'] ||
                strcasecmp($data['repo'] ?? '', $repo) !== 0) continue;
            return self::update_run($task['id'], $run, $delivery);
        }
        return new WP_REST_Response(null, 204);
    }

    static function update_run(int $id, array $run, string $delivery = '') {
        return PLA_Workspace::locked('task:' . $id, fn() => PLA_Workspace::transaction(function () use ($id, $run, $delivery) {
            $task = PLA_Core::get($id);
            $data = $task['data'];
            if ((int)($data['run_id'] ?? 0) !== (int)($run['id'] ?? 0) || !in_array($task['state'], ['dispatched','done','failed'], true)) {
                return PLA_Core::err('Lần chạy không khớp tác vụ.', 409);
            }
            $attempt = max(1, (int)($run['run_attempt'] ?? 1));
            $previous = (int)($data['run_attempt'] ?? 1);
            $status = $run['status'] ?? '';
            if (!in_array($status, ['queued','requested','waiting','pending','in_progress','completed'], true)) return PLA_Core::err('Trạng thái GitHub không hợp lệ.', 422);
            if (($delivery && $delivery === ($data['delivery'] ?? '')) || $attempt < $previous ||
                ($attempt === $previous && ($data['github_status'] ?? '') === 'completed' && ($status !== 'completed' || $delivery))) return $task;
            $data['run_attempt'] = $attempt;
            $data['github_status'] = $status;
            $data['conclusion'] = $run['conclusion'] ?? null;
            $data['head_sha'] = PLA_Core::text($run['head_sha'] ?? '', 64);
            $data['run_url'] = esc_url_raw($run['html_url'] ?? '', ['https']);
            if ($delivery) $data['delivery'] = $delivery;
            $state = $status === 'completed' ? ($data['conclusion'] === 'success' ? 'done' : 'failed') : 'dispatched';
            if(PLA_Workspace::task_archived($task)&&($attempt>$previous||$state==='dispatched')){
                $revision=(int)($data['task_archive']['revision']??0)+1;
                $data['task_archive']=['archived'=>false,'revision'=>$revision,'at'=>gmdate('c'),'actor'=>0,'reason'=>'GitHub run reopened'];
                if(!PLA_Workspace::audit('task.restored_remote',$id,['revision'=>$revision,'attempt'=>$attempt]))return PLA_Workspace::write_error();
            }
            if (!PLA_Core::update($id, $data, $state) || !PLA_Workspace::audit('github.run_updated', $id, ['status'=>$status,'attempt'=>$attempt])) return PLA_Workspace::write_error();
            return PLA_Core::get($id);
        }));
    }
}
add_action('rest_api_init', [PLA_Connectors::class, 'register']);
