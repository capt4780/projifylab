<?php
if (!defined('ABSPATH')) exit;

final class PLA_Memory_Store {
    private const BATCH = 40;
    private const RETAIN_LOCAL = 100;
    private const AUTO_SCHEMA = 2;

    static function register(): void {
        PLA_Core::route('/memory-segments/(?P<id>\d+)', 'GET,POST', [self::class, 'endpoint']);
        PLA_Core::route('/memory-archive/(?P<id>\d+)', 'GET', [self::class, 'archive']);
        PLA_Core::route('/memory-search/(?P<id>\d+)', 'POST', [self::class, 'search']);
        PLA_Core::route('/memory-compact/(?P<id>\d+)', 'POST', [self::class, 'compact']);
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

    private static function verified_archive(int $conversation, array $segment) {
        $token = PLA_Core::google_token();
        if (is_wp_error($token)) return $token;
        $remote = self::read($token, $segment['data']['drive_id']);
        if (is_wp_error($remote)) return $remote;
        if (!is_string($remote)||strlen($remote)>8*1024*1024||!hash_equals($segment['data']['sha256'], hash('sha256', $remote))) return PLA_Core::err('Đoạn Drive không khớp checksum hoặc vượt giới hạn.', 422);
        $archive = json_decode($remote, true);
        $chain = PLA_Core::chain($conversation);
        if (!$chain || ($archive['format'] ?? '') !== 'projifylab.conversation.v1' || ($archive['conversation'] ?? null) !== $conversation ||
            ($archive['project'] ?? null) !== $chain[1]['id'] || ($archive['enterprise'] ?? null) !== $chain[2]['id'] ||
            ($archive['previous'] ?? null) !== $segment['data']['previous'] || ($archive['last'] ?? null) !== $segment['data']['last'] ||
            !is_array($archive['messages'] ?? null) || !array_is_list($archive['messages']) || !$archive['messages'] || count($archive['messages']) > self::BATCH) {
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
        return $archive;
    }

    private static function restore(int $conversation, array $segment) {
        return PLA_Workspace::locked('sync:' . $conversation,function()use($conversation,$segment){
        $segment=self::scoped_segment($conversation,$segment['id']);
        if(is_wp_error($segment))return $segment;
        $archive=self::verified_archive($conversation,$segment);
        if(is_wp_error($archive))return $archive;
        return PLA_Workspace::locked('conversation:' . $conversation, fn() => PLA_Workspace::transaction(function () use ($conversation, $archive, $segment) {
            global $wpdb;
            $chain=PLA_Core::chain($conversation);
            if (!$chain || $chain[1]['id']!==$archive['project'] || $chain[2]['id']!==$archive['enterprise']) return PLA_Core::err('Phạm vi hội thoại đã thay đổi.', 404);
            $fresh=PLA_Core::get_for_update($segment['id']);
            if(!$fresh||$fresh['state']!=='active'||$fresh['parent']!==$conversation||$fresh['data']!==$segment['data'])
                return PLA_Core::err('Đoạn Drive đã thay đổi trong khi đọc.',409);
            $table = PLA_Core::messages();
            $restored = 0;
            foreach ($archive['messages'] as $message) {
                $id = (int)$message['id'];
                $stored = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d FOR UPDATE", $id), ARRAY_A);
                if ($wpdb->last_error) return PLA_Workspace::write_error();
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
            if(!empty($segment['data']['compacted_at'])){
                $meta=$fresh['data'];unset($meta['compacted_at'],$meta['compacted_count']);
                if(!PLA_Core::update($segment['id'],$meta))return PLA_Workspace::write_error();
            }
            return ['restored'=>$restored,'segment'=>$segment['id']];
        }));
        });
    }

    private static function scoped_segment(int $conversation,int $id) {
        $node=PLA_Core::get($id);
        if(!$node||$node['kind']!=='memory_segment'||$node['parent']!==$conversation||$node['state']!=='active'||
           empty($node['data']['verified_at'])||!is_string($node['data']['sha256']??null)||
           !preg_match('/^[a-f0-9]{64}$/D',$node['data']['sha256'])||!is_string($node['data']['drive_id']??null)||!$node['data']['drive_id'])
            return PLA_Core::err('Không tìm thấy đoạn Drive đã xác minh trong hội thoại.',404);
        return $node;
    }

    // Explicit per-task reference; a different source must be an active conversation in the same project.
    static function reference(int $conversation,$input) {
        if($input===null)return null;
        if(is_array($input)&&in_array($input['mode']??null,['auto','auto_all','auto_agent','auto_semantic'],true)){
            if(($input['confirm']??null)!==true|| (count($input)!==2&& !($input['mode']==='auto_semantic'&&count($input)===3&&isset($input['embedding_model']))))
                return PLA_Core::err('Cần xác nhận tìm lịch sử tự động trong dự án.',422);
            if(!PLA_Core::chain($conversation))return PLA_Core::err('Hội thoại không khả dụng.',404);
            if($input['mode']==='auto_semantic'){
                $model=PLA_Advanced::cfg()['embedding_model'];
                if(!PLA_Context_Search::valid_model($model))return PLA_Core::err('Cấu hình model embedding cụ thể trước khi tìm ngữ nghĩa.',422);
                if(isset($input['embedding_model'])&&$input['embedding_model']!==$model)return PLA_Core::err('Model embedding đã đổi.',409);
                return ['mode'=>'auto_semantic','confirm'=>true,'embedding_model'=>$model];
            }
            return ['mode'=>$input['mode'],'confirm'=>true];
        }
        if(!is_array($input)||($input['confirm']??null)!==true||!is_int($input['segment']??null)||
            !is_string($input['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$input['sha256']))
            return PLA_Core::err('Cần chọn đoạn Drive và xác nhận chia sẻ cho yêu cầu này.',422);
        $source=$input['source']??$conversation;
        if(!is_int($source)||$source<1)return PLA_Core::err('Nguồn lịch sử không hợp lệ.',422);
        $target_chain=PLA_Core::chain($conversation);$source_chain=PLA_Core::chain($source);
        if(!$target_chain||!$source_chain||$target_chain[1]['id']!==$source_chain[1]['id']||
            $target_chain[2]['id']!==$source_chain[2]['id'])
            return PLA_Core::err('Nguồn lịch sử không thuộc dự án.',404);
        $segment=self::scoped_segment($source,$input['segment']);
        if(is_wp_error($segment))return $segment;
        if(!hash_equals($segment['data']['sha256'],$input['sha256']))return PLA_Core::err('Đoạn lịch sử đã thay đổi.',409);
        $reference=['segment'=>$segment['id'],'sha256'=>$segment['data']['sha256'],'confirm'=>true];
        if($source!==$conversation)$reference['source']=$source;
        return $reference;
    }
    static function cache_key(int $task):string {return 'pla_archive_context_'.$task;}
    static function context_fingerprint(array $ref,int $conversation):string {
        return hash_hmac('sha256',wp_json_encode([$conversation,$ref,PLA_Core::config()]),wp_salt('auth'));
    }
    static function cached_context(int $task,int $conversation,array $ref) {
        $valid=self::reference($conversation,$ref);
        if(is_wp_error($valid))return $valid;
        $chain=PLA_Core::chain($conversation);
        if(!$chain||!PLA_Workspace::allows_ai($chain[2]))return PLA_Core::err('Quyền chia sẻ lịch sử không còn hiệu lực.',403);
        $cache=get_transient(self::cache_key($task));
        if(!is_array($cache)||($cache['fingerprint']??'')!==self::context_fingerprint($ref,$conversation))return null;
        if(in_array($ref['mode']??'',['auto','auto_all','auto_agent','auto_semantic'],true)){
            if(($cache['schema']??null)!==self::AUTO_SCHEMA)return PLA_Core::err('Phiên tìm lịch sử cũ đã hết hiệu lực.',409);
            if($ref['mode']==='auto_semantic'&&($cache['semantic_model']??null)!==PLA_Advanced::cfg()['embedding_model'])
                return PLA_Core::err('Model embedding đã đổi.',409);
            $inventory=self::auto_inventory($chain[1]['id'],(int)$cache['upper'],(in_array($ref['mode'],['auto_all','auto_agent','auto_semantic'],true))?$chain[2]['id']:0);
            if(is_wp_error($inventory))return $inventory;
            if($inventory['total']!==$cache['total'])return PLA_Core::err('Kho lịch sử đã thay đổi trong lúc tìm.',409);
            foreach($cache['sources']??[] as $source){
                $valid=self::auto_pin_current($conversation,$source);
                if(is_wp_error($valid))return $valid;
            }
            if(!empty($cache['pending']))return null;
        }
        return $cache['records'];
    }
    // Extractive compression: search the whole verified message, then retain a
    // bounded exact source window. Never synthesize or rewrite historical facts.
    static function excerpt(string $content,string $query,array $terms):array {
        $length=mb_strlen($content,'UTF-8');
        $position=null;$score=0;
        if($query!==''&&mb_strlen($query,'UTF-8')<=120){
            $match=mb_stripos($content,$query,0,'UTF-8');
            if($match!==false){$position=$match;$score=100;}
        }
        $first=null;
        foreach(array_slice($terms,0,12) as $term){
            if(!is_string($term)||$term==='')continue;
            $match=mb_stripos($content,$term,0,'UTF-8');
            if($match===false)continue;
            $score++;
            if($first===null||$match<$first)$first=$match;
        }
        $anchor=$position??$first??0;
        $start=min(max(0,$length-2000),max(0,$anchor-300));
        $excerpt=mb_substr($content,$start,2000,'UTF-8');
        return ['content'=>$excerpt,'score'=>$score,'excerpt_start'=>$start,
            'original_chars'=>$length,'truncated'=>$length>2000];
    }

    // Scope an anchored scan at the initial highest segment ID. New uploads
    // do not extend an in-flight scan; changes in eligible source count fail
    // closed. Only the six winning excerpts and their exact pins are retained.
    // SQL discovers IDs only; PHP rechecks every selected head and exact
    // snapshot bytes. Company-wide scope is memory only, like local context.
    private static function auto_where(int $project,int $enterprise):string {
        global $wpdb;
        $history=$wpdb->prepare("(c.kind='conversation' AND c.parent=%d AND s.kind='memory_segment')",$project);
        if(!$enterprise)return $history;
        $head="IF(JSON_VALID(c.payload),c.payload,'{}')";
        $snapshot="IF(JSON_VALID(s.payload),s.payload,'{}')";
        $knowledge=$wpdb->prepare("(s.kind='knowledge_snapshot' AND ((c.parent=%d AND c.kind IN ('decision','requirement','skill','memory')) OR (c.parent=%d AND c.kind='memory'))
            AND JSON_UNQUOTE(JSON_EXTRACT($head,'$.share_ai')) IN ('true','1')
            AND JSON_UNQUOTE(JSON_EXTRACT($head,'$.version'))=JSON_UNQUOTE(JSON_EXTRACT($snapshot,'$.version')))",$project,$enterprise);
        return "($history OR $knowledge)";
    }
    private static function auto_inventory(int $project,?int $upper=null,int $enterprise=0) {
        global $wpdb;
        $table=PLA_Core::table();$where=self::auto_where($project,$enterprise);
        $filter=$upper===null?'':$wpdb->prepare(' AND s.id<=%d',$upper);
        $row=$wpdb->get_row("SELECT COUNT(*) AS total,COALESCE(MAX(s.id),0) AS upper FROM $table s INNER JOIN $table c ON c.id=s.parent
             WHERE c.state='active' AND s.state='active' AND $where".$filter,ARRAY_A);
        if($wpdb->last_error||!is_array($row))return PLA_Core::err('Không đọc được phạm vi kho lịch sử.',503);
        return ['total'=>(int)$row['total'],'upper'=>(int)$row['upper']];
    }
    private static function auto_page(int $project,int $upper,?int $before,int $enterprise=0) {
        global $wpdb;
        $table=PLA_Core::table();$where=self::auto_where($project,$enterprise);
        $filter=$before===null?'':$wpdb->prepare(' AND s.id<%d',$before);
        $rows=$wpdb->get_results("SELECT s.id,s.parent,s.kind FROM $table s INNER JOIN $table c ON c.id=s.parent
             WHERE c.state='active' AND s.state='active' AND $where".$wpdb->prepare(' AND s.id<=%d',$upper).$filter." ORDER BY s.id DESC LIMIT 2",ARRAY_A);
        if($wpdb->last_error||!is_array($rows))return PLA_Core::err('Không đọc được trang lịch sử.',503);
        return $rows;
    }
    private static function auto_pin_current(int $conversation,array $pin) {
        if(($pin['kind']??'')!=='knowledge_snapshot')return self::reference($conversation,$pin);
        $chain=PLA_Core::chain($conversation);
        if(!$chain)return PLA_Core::err('Hội thoại không khả dụng.',409);
        $now=PLA_Advanced::knowledge_context_pin($pin['segment'],$chain[1]['id'],$chain[2]['id']);
        return $now===$pin?$now:PLA_Core::err('Kiến thức đã đổi hoặc hết quyền.',409);
    }
    static function prepare_auto(int $task,int $conversation,array $ref,string $query,bool $started) {
        $chain=PLA_Core::chain($conversation);
        if(!$chain||!PLA_Workspace::allows_ai($chain[2]))return PLA_Core::err('Quyền chia sẻ lịch sử không còn hiệu lực.',403);
        $project=$chain[1]['id'];$enterprise=(in_array($ref['mode'],['auto_all','auto_agent','auto_semantic'],true))?$chain[2]['id']:0;$fingerprint=self::context_fingerprint($ref,$conversation);
        $semantic=$ref['mode']==='auto_semantic';$model=$semantic?($ref['embedding_model']??''):'';$embedding=null;
        $cache=get_transient(self::cache_key($task));
        if($started){
            if(!is_array($cache)||($cache['schema']??null)!==self::AUTO_SCHEMA||($cache['fingerprint']??'')!==$fingerprint||empty($cache['pending']))
                return PLA_Core::err('Checkpoint lịch sử tự động hết hạn hoặc cấu hình đã đổi.',409);
        }else{
            $inventory=self::auto_inventory($project,null,$enterprise);
            if(is_wp_error($inventory))return $inventory;
            $cache=['schema'=>self::AUTO_SCHEMA,'fingerprint'=>$fingerprint,'sources'=>[],'scanned'=>0,
                'pending'=>true,'ranked'=>[],'upper'=>$inventory['upper'],'total'=>$inventory['total'],'before'=>null,'offset'=>0,'semantic_model'=>$model,'semantic_compared'=>0,'semantic_batches'=>0];
        }
        if($semantic&&(!PLA_Context_Search::valid_model($model)||($cache['semantic_model']??null)!==$model||$model!==PLA_Advanced::cfg()['embedding_model']))
            return PLA_Core::err('Model embedding đã đổi hoặc chưa cấu hình.',409);
        foreach($cache['sources'] as $pin){
            $valid=self::auto_pin_current($conversation,$pin);
            if(is_wp_error($valid))return $valid;
        }
        $inventory=self::auto_inventory($project,$cache['upper'],$enterprise);
        if(is_wp_error($inventory))return $inventory;
        if($inventory['total']!==$cache['total'])return PLA_Core::err('Kho lịch sử đã thay đổi trong lúc tìm.',409);
        $page=self::auto_page($project,$cache['upper'],$cache['before'],$enterprise);
        if(is_wp_error($page))return $page;
        $segment_complete=true;
        if($page){
            $candidates=[];
            $row=$page[0];$source=(int)$row['parent'];$segment_id=(int)$row['id'];
            $query=trim(mb_substr($query,0,1500,'UTF-8'));
            $terms=array_slice(PLA_Advanced::terms($query),0,12);
            if($row['kind']==='knowledge_snapshot'){
                $value=PLA_Advanced::knowledge_context_pin($segment_id,$project,$enterprise,true);
                if(is_wp_error($value))return $value;
                $pin=$value['pin'];$record=$value['record'];
                $excerpt=self::excerpt($record['content'],$query,$terms);
                if(trim($excerpt['content'])!==''&&($semantic||$excerpt['score']>=min(2,max(1,count($terms))))){
                    $candidates[]=['ref'=>'knowledge:'.$record['record'].'@'.$record['version'].':snapshot:'.$segment_id,
                        'kind'=>$record['kind'],'title'=>$record['title'],'scope'=>$record['project']?'project':'enterprise',
                        'source'=>$record['source'],'locked'=>$record['locked'],'id'=>$segment_id,'pin'=>$pin]+$excerpt;
                }
            }else{
                $segment=self::scoped_segment($source,$segment_id);
                if(is_wp_error($segment))return $segment;
                $pin=self::reference($conversation,['segment'=>$segment_id,'source'=>$source,
                    'sha256'=>$segment['data']['sha256'],'confirm'=>true]);
                if(is_wp_error($pin))return $pin;
                $archive=self::verified_archive($source,$segment);
                if(is_wp_error($archive))return $archive;
                foreach($archive['messages'] as $message){
                    if(!in_array($message['role'],['user','assistant'],true))continue;
                    $excerpt=self::excerpt($message['content'],$query,$terms);
                    if(trim($excerpt['content'])===''||(!$semantic&&$excerpt['score']<min(2,max(1,count($terms)))))continue;
                    $candidates[]=['ref'=>'archive:'.$segment_id.':message:'.$message['id'],
                        'role'=>$message['role'],'source_conversation'=>$source,'created'=>$message['created'],
                        'id'=>(int)$message['id'],'pin'=>$pin]+$excerpt;
                }
            }
            if($semantic){
                if(isset($cache['current_pin'])&&$cache['current_pin']!==$pin)
                    return PLA_Core::err('Đoạn đang quét đã đổi phiên bản.',409);
                $cache['current_pin']=$pin;
                $offset=(int)($cache['offset']??0);$batch=array_slice($candidates,$offset,8);
                if($batch){
                    $valid=self::auto_pin_current($conversation,$pin);$fresh=PLA_Core::chain($conversation);
                    if(is_wp_error($valid)||!$fresh||!PLA_Workspace::allows_ai($fresh[2])||
                       $fingerprint!==self::context_fingerprint($ref,$conversation)||$model!==PLA_Advanced::cfg()['embedding_model'])
                        return PLA_Core::err('Phạm vi hoặc model đã đổi trước embedding.',409);
                    $embedding=PLA_Context_Search::archive_batch($query,array_map(fn($r)=>($r['title']??'')."\n".$r['content'],$batch),
                        $model,$cache['resolved_model']??null,$cache['semantic_dimension']??null,
                        function()use($conversation,$pin,$fingerprint,$ref,$model){
                            $fresh=PLA_Core::chain($conversation);
                            return $fresh&&PLA_Workspace::allows_ai($fresh[2])&&!is_wp_error(self::auto_pin_current($conversation,$pin))&&
                                $fingerprint===self::context_fingerprint($ref,$conversation)&&$model===PLA_Advanced::cfg()['embedding_model'];
                        });
                    if(is_wp_error($embedding))return $embedding;
                    $cache['resolved_model']=$embedding['model'];$cache['semantic_dimension']=$embedding['dimension'];$cache['semantic_batches']++;
                    $cache['semantic_compared']+=count($batch);
                    foreach($batch as $index=>$record){
                        $similarity=$embedding['scores'][$index];
                        if($similarity<0.45&&$record['score']<min(2,max(1,count($terms))))continue;
                        $record['semantic_score']=$similarity;
                        $record['score']+=12*max(0,$similarity);
                        $cache['ranked'][]=$record;
                    }
                }
                $cache['offset']=$offset+count($batch);
                $segment_complete=$cache['offset']>=count($candidates);
                if($segment_complete){$cache['offset']=0;unset($cache['current_pin']);}
            }else $cache['ranked']=array_merge($cache['ranked'],$candidates);
            // Prefer higher relevance and then newer message. Deduplicate an
            // overlapping segment by conversation/message ID before limiting.
            usort($cache['ranked'],fn($a,$b)=>($b['score']<=>$a['score'])?:($b['id']<=>$a['id']));
            $seen=[];$ranked=[];
            foreach($cache['ranked'] as $record){
                $key=isset($record['source_conversation'])?'message:'.$record['source_conversation'].':'.$record['id']:'knowledge:'.$record['pin']['record'].':'.$record['pin']['version'];
                if(isset($seen[$key]))continue;
                $seen[$key]=true;$ranked[]=$record;
                if(count($ranked)===6)break;
            }
            $cache['ranked']=$ranked;if($segment_complete){$cache['scanned']++;$cache['before']=$segment_id;}
            $cache['sources']=array_values(array_column(array_column($ranked,'pin'),null,'segment'));
            // Check the just-read source even if no excerpt was retained.
            $valid=self::auto_pin_current($conversation,$pin);
            if(is_wp_error($valid))return $valid;
        }
        foreach($cache['sources'] as $pin){
            $valid=self::auto_pin_current($conversation,$pin);
            if(is_wp_error($valid))return $valid;
        }
        $chain=PLA_Core::chain($conversation);
        if(!$chain||!PLA_Workspace::allows_ai($chain[2])||$chain[1]['id']!==$project||($fingerprint!==self::context_fingerprint($ref,$conversation)||($semantic&&$model!==PLA_Advanced::cfg()['embedding_model'])))
            return PLA_Core::err('Phạm vi hoặc cấu hình đã đổi khi đọc lịch sử.',409);
        $inventory=self::auto_inventory($project,$cache['upper'],$enterprise);
        if(is_wp_error($inventory))return $inventory;
        if($inventory['total']!==$cache['total'])return PLA_Core::err('Kho lịch sử đã thay đổi trong lúc tìm.',409);
        $cache['pending']=!$segment_complete||count($page)>1;
        if(!$cache['pending']){
            if($cache['scanned']!==$cache['total'])return PLA_Core::err('Không xác nhận được độ phủ kho lịch sử.',409);
            $records=$cache['ranked'];
            usort($records,fn($a,$b)=>$a['id']<=>$b['id']);
            foreach($records as &$record)unset($record['score'],$record['id'],$record['pin']);unset($record);
            $cache['records']=$records;unset($cache['ranked']);
        }
        if(!set_transient(self::cache_key($task),$cache,900))return PLA_Core::err('Không lưu được cache lịch sử tự động.',503);
        return ['selection'=>$semantic?'auto_semantic_archive_scan':($enterprise?'auto_multilayer_archive_scan':'auto_project_archive_scan'),
            'pending'=>$cache['pending'],'scanned'=>$cache['scanned'],'total'=>$cache['total'],'upper'=>$cache['upper'],'partial'=>$cache['pending'],
            'count'=>count($cache['records']??[]),'refs'=>array_column($cache['records']??[],'ref')]+($semantic?[
                'semantic_compared'=>$cache['semantic_compared'],'semantic_batches'=>$cache['semantic_batches'],
                'semantic_model'=>$cache['resolved_model']??$model,'embedding_batch'=>$embedding]:[]);
    }

    static function prepare_context(int $task,int $conversation,array $ref,string $query) {
        $valid=self::reference($conversation,$ref);if(is_wp_error($valid))return $valid;
        $chain=PLA_Core::chain($conversation);
        if(!$chain||!PLA_Workspace::allows_ai($chain[2]))return PLA_Core::err('Quyền chia sẻ lịch sử không còn hiệu lực.',403);
        $fingerprint=self::context_fingerprint($ref,$conversation);
        $source=$valid['source']??$conversation;
        $segment=self::scoped_segment($source,$ref['segment']);
        if(is_wp_error($segment))return $segment;
        $archive=self::verified_archive($source,$segment);
        if(is_wp_error($archive))return $archive;
        $query=trim(mb_substr($query,0,1500,'UTF-8'));
        $terms=array_slice(PLA_Advanced::terms($query),0,12);$ranked=[];
        foreach($archive['messages'] as $message){
            if(!in_array($message['role'],['user','assistant'],true))continue;
            $excerpt=self::excerpt($message['content'],$query,$terms);
            if(trim($excerpt['content'])==='')continue;
            $ranked[]=['ref'=>'archive:'.$segment['id'].':message:'.$message['id'],'role'=>$message['role'],
                'source_conversation'=>$source,'created'=>$message['created'],'id'=>(int)$message['id']]+$excerpt;
        }
        usort($ranked,fn($a,$b)=>($b['score']<=>$a['score'])?:($b['id']<=>$a['id']));
        $records=array_slice($ranked,0,6);
        if(!$records)return PLA_Core::err('Đoạn đã chọn không có nội dung hội thoại sử dụng được.',422);
        usort($records,fn($a,$b)=>$a['id']<=>$b['id']);
        foreach($records as &$record)unset($record['score'],$record['id']);unset($record);
        $fresh=self::reference($conversation,$ref);$chain=PLA_Core::chain($conversation);
        if(is_wp_error($fresh)||!$chain||!PLA_Workspace::allows_ai($chain[2])||$fingerprint!==self::context_fingerprint($ref,$conversation))
            return PLA_Core::err('Phạm vi hoặc cấu hình đã đổi khi đọc lịch sử.',409);
        if(!set_transient(self::cache_key($task),['fingerprint'=>$fingerprint,'records'=>$records],900))
            return PLA_Core::err('Không lưu được cache ngữ cảnh tạm.',503);
        return ['segment'=>$segment['id'],'source_conversation'=>$source,'sha256'=>$ref['sha256'],'refs'=>array_column($records,'ref'),'count'=>count($records),
            'truncated'=>count(array_filter($records,fn($r)=>$r['truncated'])),'selection'=>'exact_phrase_then_keyword_then_recent_within_selected_segment'];
    }

    static function archive($request) {
        global $wpdb;
        $conversation=(int)$request['id'];
        if(!PLA_Core::chain($conversation))return PLA_Core::err('Hội thoại không khả dụng.',404);
        $id=(int)$request->get_param('segment');
        if($id){
            $segment=self::scoped_segment($conversation,$id);
            if(is_wp_error($segment))return $segment;
            $archive=self::verified_archive($conversation,$segment);
            if(is_wp_error($archive))return $archive;
            return ['segment'=>$segment['id'],'sha256'=>$segment['data']['sha256'],'messages'=>$archive['messages'],
                'compacted'=>!empty($segment['data']['compacted_at'])];
        }
        $before=(int)$request->get_param('before');
        $table=PLA_Core::table();
        $filter=$before>0?$wpdb->prepare(' AND id<%d',$before):'';
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE kind='memory_segment' AND parent=%d AND state='active'".$filter." ORDER BY id DESC LIMIT 21",$conversation),ARRAY_A);
        if($wpdb->last_error||!is_array($rows))return PLA_Core::err('Không đọc được chỉ mục Drive.',503);
        $more=count($rows)>20;$rows=array_slice($rows,0,20);
        $segments=array_map([PLA_Core::class,'row'],$rows);
        return ['segments'=>$segments,'next_before'=>$more?(int)end($segments)['id']:null,'retain_local'=>self::RETAIN_LOCAL];
    }

    // Owner-only, read-only, project-scoped archive lookup. One remote segment per
    // request keeps memory/latency bounded on shared hosting. No AI calls, local
    // rehydration, or persistent content index; unreadable segments are explicit.
    static function search($request) {
        global $wpdb;
        $target=(int)$request['id'];
        $chain=PLA_Core::chain($target);
        if(!$chain)return PLA_Core::err('Hội thoại không khả dụng.',404);
        $input=$request->get_json_params()??[];
        $query=$input['query']??null;$before=$input['before']??0;
        if(!is_string($query)||!is_int($before)||$before<0||!mb_check_encoding($query,'UTF-8'))
            return PLA_Core::err('Truy vấn hoặc con trỏ không hợp lệ.',422);
        $query=trim($query);
        if(mb_strlen($query)<2||mb_strlen($query)>120)
            return PLA_Core::err('Nhập từ khóa từ 2 đến 120 ký tự.',422);
        $project=$chain[1]['id'];$enterprise=$chain[2]['id'];$table=PLA_Core::table();
        $filter=$before>0?$wpdb->prepare(' AND s.id<%d',$before):'';
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT s.id,s.parent FROM $table s INNER JOIN $table c ON c.id=s.parent
             WHERE c.kind='conversation' AND c.state='active' AND c.parent=%d
             AND s.kind='memory_segment' AND s.state='active'".$filter." ORDER BY s.id DESC LIMIT 2",$project),ARRAY_A);
        if($wpdb->last_error||!is_array($rows))return PLA_Core::err('Không đọc được chỉ mục lịch sử.',503);
        if(!$rows)return ['segment'=>null,'matches'=>[],'match_count'=>0,'next_before'=>null,'status'=>'empty'];
        $id=(int)$rows[0]['id'];$source=(int)$rows[0]['parent'];
        $source_chain=PLA_Core::chain($source);
        if(!$source_chain||$source_chain[1]['id']!==$project||$source_chain[2]['id']!==$enterprise)
            return PLA_Core::err('Phạm vi hội thoại đã thay đổi.',409);
        $segment=self::scoped_segment($source,$id);
        $archive=is_wp_error($segment)?$segment:self::verified_archive($source,$segment);
        // Recheck both scopes and the immutable version after remote I/O.
        $current=PLA_Core::chain($target);$source_chain=PLA_Core::chain($source);
        if(!$current||!$source_chain||$current[1]['id']!==$project||$current[2]['id']!==$enterprise||
            $source_chain[1]['id']!==$project||$source_chain[2]['id']!==$enterprise)
            return PLA_Core::err('Phạm vi hội thoại đã thay đổi.',409);
        $fresh=self::scoped_segment($source,$id);
        if(!is_wp_error($segment)&&(is_wp_error($fresh)||$fresh['data']!==$segment['data']))
            return PLA_Core::err('Phiên bản đoạn lưu trữ đã đổi.',409);
        $result=['segment'=>$id,'conversation'=>$source,'conversation_title'=>$source_chain[0]['title'],
            'matches'=>[],'match_count'=>0,'next_before'=>count($rows)>1?$id:null,'status'=>'verified'];
        if(is_wp_error($archive)){
            $result['status']='unreadable';
            return $result;
        }
        $result['sha256']=$segment['data']['sha256'];
        foreach($archive['messages'] as $message){
            if(!in_array($message['role'],['user','assistant'],true))continue;
            $position=mb_stripos($message['content'],$query,0,'UTF-8');
            if($position===false)continue;
            $result['match_count']++;
            if(count($result['matches'])>=12)continue;
            $start=max(0,$position-80);
            $excerpt=mb_substr($message['content'],$start,320,'UTF-8');
            $result['matches'][]=['message'=>(int)$message['id'],'role'=>$message['role'],'created'=>$message['created'],
                'excerpt'=>($start>0?'…':'').$excerpt.(mb_strlen($message['content'],'UTF-8')>$start+320?'…':'')];
        }
        return $result;
    }

    // Owner-triggered eviction only, never part of automatic sync. Keep a full recent
    // context window and verify both the remote archive and every local row before deleting.
    static function compact($request) {
        global $wpdb;
        $conversation=(int)$request['id'];$input=$request->get_json_params()??[];
        if(($input['confirm']??null)!==true||!is_string($input['sha256']??null))
            return PLA_Core::err('Cần xác nhận giải phóng bản sao MySQL đã kiểm chứng.',422);
        if(!PLA_Core::chain($conversation))return PLA_Core::err('Hội thoại không khả dụng.',404);
        $id=(int)($input['segment']??0);
        return PLA_Workspace::locked('sync:'.$conversation,function()use($conversation,$id,$input){
            $segment=self::scoped_segment($conversation,$id);if(is_wp_error($segment))return $segment;
            if(!hash_equals($segment['data']['sha256'],$input['sha256']))return PLA_Core::err('Phiên bản đoạn lưu trữ đã đổi.',409);
            $archive=self::verified_archive($conversation,$segment);if(is_wp_error($archive))return $archive;
            return PLA_Workspace::locked('conversation:'.$conversation,fn()=>PLA_Workspace::transaction(function()use($conversation,$segment,$archive){
                global $wpdb;
                $chain=PLA_Core::chain($conversation);
                if(!$chain||$chain[1]['id']!==$archive['project']||$chain[2]['id']!==$archive['enterprise'])
                    return PLA_Core::err('Phạm vi hội thoại đã thay đổi.',409);
                $current=PLA_Core::get_for_update($conversation);
                $fresh=PLA_Core::get_for_update($segment['id']);
                if(!$current||!$fresh||$fresh['state']!=='active'||$fresh['parent']!==$conversation||
                    $fresh['data']!==$segment['data']||(int)($current['data']['drive_cursor']??0)<(int)$archive['last'])
                    return PLA_Core::err('Checkpoint hoặc đoạn Drive đã thay đổi.',409);
                $table=PLA_Core::messages();$last=(int)$archive['last'];
                $recent=$wpdb->get_col($wpdb->prepare("SELECT id FROM $table WHERE conversation=%d AND id>%d ORDER BY id DESC LIMIT %d",$conversation,$last,self::RETAIN_LOCAL));
                if($wpdb->last_error||count($recent)<self::RETAIN_LOCAL)return PLA_Core::err('Phải giữ ít nhất 100 tin nhắn mới hơn trong MySQL.',409);
                $rows=$wpdb->get_results($wpdb->prepare("SELECT id,role,content,model,created FROM $table WHERE conversation=%d AND id>%d AND id<=%d ORDER BY id ASC FOR UPDATE",
                    $conversation,(int)$archive['previous'],$last),ARRAY_A);
                if($wpdb->last_error||!is_array($rows))return PLA_Core::err('Không đọc được bản sao cục bộ.',503);
                if(!$rows&&!empty($fresh['data']['compacted_at']))return ['removed'=>0,'segment'=>$fresh['id'],'retained'=>self::RETAIN_LOCAL];
                if(count($rows)!==count($archive['messages']))return PLA_Core::err('Bản sao cục bộ không đầy đủ. Khôi phục và đối chiếu trước.',409);
                foreach($rows as $i=>$row){
                    $expected=$archive['messages'][$i];
                    if((int)$row['id']!==(int)$expected['id']||$row['content']!==$expected['content']||$row['role']!==$expected['role']||
                        $row['model']!==$expected['model']||$row['created']!==$expected['created'])
                        return PLA_Core::err('Dữ liệu cục bộ khác Drive; không xóa.',409);
                }
                $removed=$wpdb->query($wpdb->prepare("DELETE FROM $table WHERE conversation=%d AND id>%d AND id<=%d",$conversation,(int)$archive['previous'],$last));
                if($removed!==count($rows))return PLA_Workspace::write_error();
                $meta=$fresh['data'];$meta['compacted_at']=gmdate('c');$meta['compacted_count']=$removed;
                if(!PLA_Core::update($fresh['id'],$meta)||!PLA_Workspace::audit('memory.compacted',$conversation,['segment'=>$fresh['id'],'messages'=>$removed,'sha256'=>$meta['sha256']]))return PLA_Workspace::write_error();
                return ['removed'=>$removed,'segment'=>$fresh['id'],'retained'=>self::RETAIN_LOCAL];
            }));
        });
    }

    private static function segment(int $conversation, int $cursor): ?array {
        $latest = PLA_Core::rows('memory_segment', $conversation, 1)[0] ?? null;
        return $latest && (int)$latest['data']['previous'] === $cursor ? $latest : null;
    }

    private static function read(string $token, string $file) {
        return PLA_Core::request('https://www.googleapis.com/drive/v3/files/' . rawurlencode($file) . '?alt=media', 'GET',
            ['Authorization'=>'Bearer ' . $token], null, 20, false, 8*1024*1024+1);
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
