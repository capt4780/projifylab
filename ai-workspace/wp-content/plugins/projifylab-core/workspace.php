<?php
if (!defined('ABSPATH')) exit;

final class PLA_Workspace {
    private const PARENTS = [
        'enterprise' => [], 'project' => ['enterprise'], 'conversation' => ['project'],
        'agent' => ['enterprise'], 'task' => ['conversation'], 'file' => ['project'],
        'brand_asset' => ['project'], 'decision' => ['project'], 'requirement' => ['project'], 'skill' => ['project'],
        'memory' => ['project','enterprise'], 'memory_segment' => ['conversation'], 'automation' => ['project'], 'artifact' => ['project'], 'code_bundle' => ['project'], 'code_revision' => ['code_bundle'], 'github_snapshot' => ['project'], 'github_build' => ['github_snapshot'], 'source_candidate' => ['project'],
        'proposal' => [], 'release_candidate' => [], 'rd_draft' => [], 'evolution' => ['agent','skill','memory'], 'evolution_signal' => ['agent','skill','memory'], 'setup_draft' => [], 'record_version' => ['decision', 'requirement', 'skill', 'memory', 'automation'],
    ];

    static function register() {
        PLA_Core::route('/task/(?P<id>\d+)', 'GET,PATCH', [self::class, 'task']);
        PLA_Core::route('/setup-draft', 'GET,POST,DELETE', [self::class, 'draft']);
        PLA_Core::route('/setup-draft-history','GET,POST',[self::class,'draft_history']);
        PLA_Core::route('/agent', 'POST', [self::class, 'add_agent']);
        PLA_Core::route('/items', 'GET', [self::class, 'items']);
        PLA_Core::route('/task-lifecycle', 'GET', [self::class, 'task_inventory']);
        PLA_Core::route('/task-lifecycle/(?P<id>\d+)', 'POST', [self::class, 'task_transition']);
        PLA_Core::route('/task-lifecycle/(?P<id>\d+)/close', 'POST', [self::class, 'meeting_close']);
        PLA_Core::route('/role-benchmark-history', 'GET', [self::class, 'benchmark_history']);
        PLA_Core::route('/role-benchmark-history/(?P<id>\d+)', 'POST', [self::class, 'benchmark_transition']);
        PLA_Core::route('/model-observation-history','GET',[self::class,'observation_history']);
        PLA_Core::route('/special-history', 'GET', [self::class, 'special_history']);
        PLA_Core::route('/special-history/(?P<id>\d+)', 'POST', [self::class, 'special_transition']);
        PLA_Core::route('/resource-lifecycle', 'GET', [self::class, 'resource_list']);
        PLA_Core::route('/resource-lifecycle/(?P<id>\d+)', 'POST', [self::class, 'resource_transition']);
        PLA_Core::route('/resource-lifecycle/(?P<id>\d+)/close', 'POST', [self::class, 'history_close']);
    }

    static function scope(array $node, bool $include_inactive = false): ?array {
        $scope = [];
        while (isset(self::PARENTS[$node['kind']])) {
            $kind = $node['kind'];
            if (isset($scope[$kind]) || (!$include_inactive && in_array($node['state'], ['archived', 'trash'], true))) return null;
            $scope[$kind] = $node['id'];
            if (!$node['parent']) {
                $root_task = $kind === 'task' && in_array($node['data']['type'] ?? '', ['workflow','benchmark'], true);
                return !self::PARENTS[$kind] || $root_task ? $scope : null;
            }
            $node = PLA_Core::get($node['parent']);
            if (!$node || !in_array($node['kind'], self::PARENTS[$kind], true)) return null;
        }
        return null;
    }

    static function allows_ai(array $enterprise): bool {
        return !empty($enterprise['data']['ai_allowed']);
    }

    static function transaction(callable $operation) {
        global $wpdb;
        if ($wpdb->query('START TRANSACTION') === false) return PLA_Core::err('Không thể bắt đầu giao dịch.', 503);
        try {
            $result = $operation();
            if (is_wp_error($result)) {
                $wpdb->query('ROLLBACK');
                return $result;
            }
            if ($wpdb->query('COMMIT') !== false) return $result;
            $wpdb->query('ROLLBACK');
            return PLA_Core::err('Không xác nhận được giao dịch. Kiểm tra trạng thái trước khi thử lại.', 503);
        } catch (Throwable $error) {
            $wpdb->query('ROLLBACK');
            throw $error;
        }
    }

    static function locked(string $scope, callable $operation) {
        global $wpdb;
        $key = 'pla:' . substr(hash('sha256', $wpdb->prefix . ':' . $scope), 0, 55);
        $locked = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $key));
        if ((string)$locked !== '1') return PLA_Core::err('Đang có thao tác khác trong phạm vi này.', 409);
        try {
            return $operation();
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key));
        }
    }

    static function write_error() {
        return PLA_Core::err('Không lưu được dữ liệu ProjifyLab.', 500);
    }

    static function audit(string $event, int $object, array $details = []): bool {
        global $wpdb;
        return (bool)$wpdb->insert($wpdb->prefix . 'pla_audit', [
            'event' => $event,
            'object_id' => $object,
            'actor' => get_current_user_id(),
            'details' => wp_json_encode($details),
            'created' => current_time('mysql', true),
        ]);
    }

    static function audit_schema(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'pla_audit';
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $table (
 id bigint unsigned NOT NULL AUTO_INCREMENT,
 event varchar(100) NOT NULL,
 object_id bigint unsigned NOT NULL,
 actor bigint unsigned NOT NULL,
 details text NOT NULL,
 created datetime NOT NULL,
 PRIMARY KEY  (id),
 KEY object_id (object_id,id)
 ) ENGINE=InnoDB $charset;");
    }

    static function wake(): void {
        if (!wp_next_scheduled('pla_tick_once')) wp_schedule_single_event(time(), 'pla_tick_once');
    }

    static function enqueue(int $conversation, string $text, int $agent, string $key, array $extra = []) {
        return self::locked('conversation:' . $conversation, fn() => self::transaction(function () use ($conversation, $text, $agent, $key, $extra) {
            global $wpdb;
            $chain = PLA_Core::chain($conversation);
            if (!$chain) return PLA_Core::err('Chọn cuộc trò chuyện đang hoạt động.', 404);
            [$c, $p, $e] = $chain;
            if (!self::allows_ai($e)) return PLA_Core::err('Chủ sở hữu cần xác nhận quyền gửi ngữ cảnh doanh nghiệp đến OpenRouter.', 403);
            if ($agent) {
                $candidate = PLA_Core::get($agent);
                if (!$candidate || $candidate['kind'] !== 'agent' || $candidate['parent'] !== $e['id'] || $candidate['state'] !== 'active') {
                    return PLA_Core::err('Nhân sự không khả dụng trong doanh nghiệp này.', 404);
                }
                $team = array_map('intval', (array)($p['data']['team'] ?? []));
                if ($team && !in_array($agent, $team, true)) return PLA_Core::err('Nhân sự chưa được phân công vào dự án.', 403);
            }
            $digest=PLA_Workforce_Policy::task_digest($p,$e);
            if(array_key_exists('workforce_digest',$extra)&&$extra['workforce_digest']!==$digest)return PLA_Core::err('Ma trận RACI-VS đã thay đổi. Tải lại.',409);
            $extra['workforce_digest']=$digest;
            if($digest!==null){
                $ids=array_column(PLA_Advanced::roster($p,$e),'id');
                if(!PLA_Workforce_Policy::task_current($chain,$extra+['requested_agent'=>$agent])||
                    (($extra['type']??'chat')==='chat'&&!PLA_Workforce_Policy::candidates($p,$ids,'R')))
                    return PLA_Core::err('Ma trận RACI-VS không cấp quyền thực thi cho nhân sự được chọn.',403);
            }
            $table = PLA_Core::table();
            $previous = PLA_Core::row($wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE parent=%d AND request_key=%s", $conversation, $key), ARRAY_A));
            if(!empty($extra['archive_reference'])){
                $ref=PLA_Memory_Store::reference($conversation,$extra['archive_reference']);
                if(is_wp_error($ref))return $ref;
            }
            if(!empty($extra['attachment_refs'])){
                $refs=PLA_Chat_Context::references($conversation,$extra['attachment_refs']);
                if(is_wp_error($refs))return $refs;
            }
            if(!empty($extra['conversation_refs'])){
                $carry=PLA_Conversation_Context::references($conversation,$extra['conversation_refs']);
                if(is_wp_error($carry))return $carry;
            }
            if ($previous) {
                if (($previous['data']['type']??'chat')!==($extra['type']??'chat')||
                    ($previous['data']['meeting_digest']??null)!==($extra['meeting_digest']??null)||
                    ($previous['data']['prompt'] ?? null) !== $text || (int)($previous['data']['requested_agent'] ?? 0) !== $agent ||
                    ($previous['data']['archive_reference']??null)!==($extra['archive_reference']??null)||
                    ($previous['data']['attachment_refs']??[])!==($extra['attachment_refs']??[])||
                    ($previous['data']['conversation_refs']??[])!==($extra['conversation_refs']??[])) {
                    return PLA_Core::err('Mã yêu cầu đã dùng cho nội dung khác.', 409);
                }
                return ['task' => $previous['id']];
            }
            $active = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE parent=%d AND kind='task' AND state IN ('queued','running','cancelling') LIMIT 1", $conversation));
            if ($active) return PLA_Core::err('Hội thoại đang xử lý.', 409);
            $task = PLA_Core::create('task', $conversation, mb_substr($text, 0, 100), $extra + [
                'type' => 'chat', 'agent' => $agent, 'requested_agent' => $agent,
                'request_key' => $key, 'prompt' => $text, 'model' => '', 'error' => '',
                'enterprise' => $e['id'], 'project' => $p['id'],
            ], 'queued', $key);
            if (!$task || !PLA_Core::message($conversation, 'user', $text)) return self::write_error();
            $data = PLA_Core::get_for_update($conversation)['data'];
            $data['sync_pending'] = true;
            $title = $c['title'] === 'Cuộc trò chuyện mới' ? mb_substr($text, 0, 70) : null;
            if (!PLA_Core::update($conversation, $data, null, $title) || !self::audit('task.queued', $task)) return self::write_error();
            return ['task' => $task];
        }));
    }

    static function checkpoint(int $id, array $data, string $state, ?string $answer = null) {
        return self::locked('task:' . $id, fn() => self::transaction(function () use ($id, $data, $state, $answer) {
            $current = PLA_Core::get($id);
            if (!$current || !in_array($current['state'], ['running', 'cancelling'], true)) return PLA_Core::err('Checkpoint đã hết hiệu lực.', 409);
            if ($current['state'] === 'cancelling') {
                $data['cancelled_at'] = gmdate('c');
                unset($data['draft'], $data['result']);
                $state = 'cancelled';
                $answer = null;
            }
            if($current['state']!=='cancelling'&&in_array($current['data']['type']??'',['chat','meeting'],true)&&($answer!==null||$state==='queued'||$state==='running')){
                $chain=PLA_Core::chain($current['parent']);
                if(!$chain||!PLA_Workforce_Policy::task_current($chain,$data)){
                    $data['error']='Ma trận RACI-VS hoặc đội ngũ đã thay đổi trong lúc thực thi.';
                    unset($data['draft'],$data['result'],$data['plan'],$data['review'],$data['cross_review']);
                    if(($data['type']??'')==='meeting')$data['turns']=$current['data']['turns']??[];
                    $data['stage']='workforce_revoked';$data['gate']='needs_review';$state='failed';$answer=null;
                }
            }
            if($current['state']!=='cancelling'&&!empty($current['data']['conversation_refs'])&&($answer!==null||$state==='queued')){
                $chain=PLA_Core::chain($current['parent']);
                if(!$chain||!self::allows_ai($chain[2])||is_wp_error(PLA_Conversation_Context::hydrate($current['parent'],$current['data']['conversation_refs']))){
                    $data['error']='Ngữ cảnh hội thoại nguồn đã đổi hoặc hết quyền trong lúc thực thi.';
                    unset($data['draft'],$data['result'],$data['plan'],$data['review'],$data['cross_review']);
                    $data['stage']='context_invalid';$state='failed';$answer=null;
                }
            }
            if($current['state']!=='cancelling'&&isset($data['agent_context'])&&($answer!==null||$state==='queued')){
                $chain=PLA_Core::chain($current['parent']);
                if(!$chain||!PLA_Agent_Knowledge::chat_current($chain,$data)){
                    $data['error']='Nguồn kiến thức nhân sự đã đổi hoặc hết quyền trong lúc thực thi.';
                    unset($data['draft'],$data['result'],$data['plan'],$data['review'],$data['cross_review']);
                    $data['stage']='context_invalid';$state='failed';$answer=null;
                }
            }
            if($current['state']!=='cancelling'&&!empty($current['data']['automation'])&&($answer!==null||$state==='queued')&&!PLA_Advanced::automation_current($current)){
                $data['error']='Lịch tự động hóa đã dừng hoặc thay đổi trong lúc thực thi.';
                unset($data['draft'],$data['result'],$data['plan'],$data['review'],$data['cross_review']);
                $data['stage']='automation_revoked';$state='failed';$answer=null;
            }
            if ($answer !== null) {
                $chain = PLA_Core::chain($current['parent']);
                if (!$chain || !self::allows_ai($chain[2])) {
                    $data['error'] = 'Phạm vi hoặc quyền AI đã thay đổi trong lúc thực thi.';
                    $state = 'failed';
                } else {
                    $conversation = PLA_Core::get_for_update($chain[0]['id']);
                    $context = $conversation['data'];
                    $context['sync_pending'] = true;
                    if (!PLA_Core::message($conversation['id'], 'assistant', $answer, $data['model'] ?? '')) return self::write_error();
                    if(($data['type']??'')==='chat'){
                        global $wpdb;
                        $data['answer_message']=(int)$wpdb->insert_id;
                        $data['answer_sha256']=hash('sha256',$answer);
                        if($state==='needs_review')$data['chat_review_digest']=PLA_Chat_Context::digest($id,$conversation['id'],$data);
                    }
                    if(!PLA_Core::update($conversation['id'], $context)) return self::write_error();
                }
            }
            if (!PLA_Core::update($id, $data, $state) || !self::audit('task.' . $state, $id, ['stage' => $data['stage'] ?? ''])) return self::write_error();
            if(!in_array($state,['queued','running','cancelling'],true)&&!empty($data['archive_reference'])){delete_transient(PLA_Memory_Store::cache_key($id));delete_transient(PLA_Agent_Knowledge::chat_cache_key($id));}
            return true;
        }));
    }

    static function protect_requirement(array $old, array $input, array $new, string $title, string $state) {
        if ((int)($input['version'] ?? 0) !== (int)($old['data']['version'] ?? 0)) return PLA_Core::err('Phiên bản đã thay đổi. Tải lại trước khi lưu.', 409);
        if (($old['data']['locked'] ?? false) && (
            $old['title'] !== $title || $old['state'] !== $state ||
            ($old['data']['content'] ?? '') !== $new['content'] || (bool)($old['data']['share_ai'] ?? false) !== $new['share_ai'] || !$new['locked']
        )) {
            if (($input['approve_replacement'] ?? null) !== true || PLA_Core::text($input['reason'] ?? '', 400) === '') {
                return PLA_Core::err('Thay đổi yêu cầu đã khóa cần xác nhận và lý do của chủ sở hữu.', 409);
            }
        }
        return true;
    }

    static function task($r) {
        $id = (int)$r['id'];
        $node = PLA_Core::get($id);
        if (!$node || $node['kind'] !== 'task' || !self::scope($node)) return PLA_Core::err('Không tìm thấy tác vụ.', 404);
        if ($r->get_method() === 'GET') return $node;
        if (($r->get_json_params()['action'] ?? '') !== 'cancel' || !in_array($node['data']['type'] ?? '', ['chat','objective','objective_plan','cloud','meeting'],true)) {
            return PLA_Core::err('Tác vụ không hỗ trợ thao tác này.', 409);
        }
        return self::locked('task:' . $id, fn() => self::transaction(function () use ($id) {
            $current = PLA_Core::get($id);
            if(self::task_archived($current))return PLA_Core::err('Khôi phục hiển thị trước khi thay đổi tác vụ.',409);
            if ($current['state'] === 'cancelled' || $current['state'] === 'cancelling') return $current;
            $allowed=in_array($current['data']['type']??'',['objective','objective_plan'],true)?['waiting','planned','needs_review','queued','running','failed','interrupted']:['queued','running'];
            if (!in_array($current['state'], $allowed, true)) return PLA_Core::err('Tác vụ đã kết thúc.', 409);
            $state = $current['state'] === 'running' ? 'cancelling' : 'cancelled';
            if (!PLA_Core::update($id, $current['data'], $state) || !self::audit('task.' . $state, $id)) return self::write_error();
            if($state==='cancelled'&&!empty($current['data']['archive_reference'])){delete_transient(PLA_Memory_Store::cache_key($id));delete_transient(PLA_Agent_Knowledge::chat_cache_key($id));}
            return PLA_Core::get($id);
        }));
    }

    static function add_agent($request) {
        $input = $request->get_json_params();
        $enterprise = (int)($input['enterprise']??0);
        $title = PLA_Core::text($input['role']??'',180);
        if (!$title) return PLA_Core::err('Cần chức danh.');
        return self::locked('workforce:' . $enterprise, fn() => self::transaction(function () use ($enterprise,$title,$input) {
            $parent = PLA_Core::get_for_update($enterprise);
            if (!$parent || $parent['kind']!=='enterprise' || $parent['parent']!==0 || $parent['state']!=='active') return PLA_Core::err('Doanh nghiệp không khả dụng.',404);
            global $wpdb;
            $group = PLA_Core::role_group($input['group']??'');
            $table = PLA_Core::table();
            $latest = 0;
            foreach ($wpdb->get_col($wpdb->prepare("SELECT payload FROM $table WHERE kind='agent' AND parent=%d AND payload LIKE %s",$enterprise,'%PLA-' . $group . '%')) as $payload) {
                $old = json_decode($payload,true);
                if (preg_match('/^PLA-' . $group . '(\d+)$/D',$old['code']??'',$match)) $latest=max($latest,(int)$match[1]);
            }
            $code = 'PLA-' . $group . str_pad((string)($latest+1),2,'0',STR_PAD_LEFT);
            $id = PLA_Core::create('agent',$enterprise,$title,PLA_Core::agent_profile($input,$code));
            if (!$id || !self::audit('agent.created',$id,['enterprise'=>$enterprise,'code'=>$code])) return self::write_error();
            return PLA_Core::get($id);
        }));
    }

    static function draft($r) {
        return self::locked('setup', function () use ($r) {
            $draft = PLA_Core::rows('setup_draft', 0, 1)[0] ?? null;
            if ($r->get_method() === 'GET') return ['draft' => $draft && $draft['state'] === 'active' ? $draft['data'] : null];
            if ($r->get_method() === 'DELETE') {
                if ($draft && $draft['state']==='active' && !PLA_Core::update($draft['id'], $draft['data'], 'archived')) return self::write_error();
                return ['draft' => null];
            }
            $data = $r->get_json_params();
            if (!is_array($data) || strlen(wp_json_encode($data)) > 256000) return PLA_Core::err('Bản nháp vượt giới hạn.', 413);
            $saved = $draft && $draft['state']==='active' ? PLA_Core::update($draft['id'], $data, 'active') : PLA_Core::create('setup_draft', 0, 'Thiết lập doanh nghiệp', $data);
            return $saved ? ['draft' => $data] : self::write_error();
        });
    }

    private static function draft_digest(array $d):string {
        return hash('sha256',wp_json_encode([$d['id'],$d['state'],$d['data']]));
    }
    static function draft_history($r) {
        if($r->get_method()==='GET'){
            global $wpdb;$table=PLA_Core::table();$before=max(0,(int)$r->get_param('before'));
            $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE parent=0 AND kind='setup_draft' AND state IN ('archived','consumed') AND (%d=0 OR id<%d) ORDER BY id DESC LIMIT 51",$before,$before),ARRAY_A);
            if(!is_array($rows))return self::write_error();
            $items=array_map(function($row){$d=PLA_Core::row($row);return ['id'=>$d['id'],'state'=>$d['state'],'name'=>PLA_Core::text($d['data']['name']??'',200),'updated'=>$d['updated'],'digest'=>self::draft_digest($d)];},array_slice($rows,0,50));
            return ['items'=>$items,'next'=>count($rows)>50?end($items)['id']:null];
        }
        $x=$r->get_json_params()??[];$id=(int)($x['id']??0);$digest=$x['digest']??null;
        if(($x['confirm']??null)!==true||!is_string($digest))return PLA_Core::err('Cần xác nhận bản nháp.',422);
        return self::locked('setup',fn()=>self::transaction(function()use($id,$digest){
            $old=PLA_Core::get_for_update($id);$latest=PLA_Core::rows('setup_draft',0,1)[0]??null;
            if(!$old||$old['kind']!=='setup_draft'||$old['parent']!==0||$old['state']!=='archived'||!hash_equals(self::draft_digest($old),$digest)||($latest&&$latest['state']==='active'))return PLA_Core::err('Bản nháp đã đổi, đã sử dụng hoặc đang có bản nháp mới.',409);
            $d=$old['data'];$d['ai_allowed']=false;unset($d['approved']);
            $new=PLA_Core::create('setup_draft',0,'Thiết lập doanh nghiệp',$d,'active');
            if(!$new||!self::audit('setup.draft_restored',$new,['source'=>$id,'consent_reset'=>true]))return self::write_error();
            return ['draft'=>$d,'id'=>$new];
        }));
    }

    // Archive is a presentation flag, not an execution state. Never break a completed dependency.
    static function task_archived(array $task):bool {
        return ($task['data']['task_archive']['archived']??false)===true;
    }
    static function task_archivable(array $task):bool {
        $d=$task['data'];$state=$task['state'];
        $type=$d['type']??'';
        if($type==='workflow'&&!empty($d['run_id']))return in_array($state,['done','failed'],true)&&($d['github_status']??'')==='completed';
        if(!in_array($type,['chat','cloud','objective','objective_plan','meeting','benchmark','workflow'],true)||!in_array($state,['done','failed','cancelled','interrupted'],true))return false;
        if($state==='done'&&(!empty($d['uncertain'])||($d['parallel_status']??'')==='dispatching'))return false;
        if(self::task_needs_ack($task))return !empty($d['interruption_ack']['actor']);
        return in_array($state,['done','failed','cancelled'],true);
    }
    private static function task_needs_ack(array $task):bool {
        $d=$task['data'];$type=$d['type']??'';
        if(!in_array($type,['chat','cloud','objective','objective_plan','meeting','benchmark','workflow'],true)||!in_array($task['state'],['failed','cancelled','interrupted'],true))return false;
        if($type==='workflow'&&!empty($d['run_id']))return false;
        return $task['state']==='interrupted'||!empty($d['uncertain'])||($d['parallel_status']??'')==='dispatching'||
            (!empty($d['tool_intent'])&&empty($d['tool_result']))||($type==='workflow'&&empty($d['run_id']))||
            ($type==='meeting'&&(!empty($d['intent'])||count(array_filter($d['parallel_batches']??[],fn($b)=>in_array($b['status']??'',['dispatching','uncertain'],true)))>0));
    }
    private static function task_summary(array $task):array {
        $d=$task['data'];$archived=self::task_archived($task);
        return ['id'=>$task['id'],'title'=>$task['title'],'state'=>$task['state'],'type'=>$d['type']??'',
            'parent'=>$task['parent'],'updated'=>$task['updated'],'archived'=>$archived,'can_archive'=>self::task_archivable($task),
            'can_close'=>self::task_needs_ack($task)&&!$archived&&empty($d['interruption_ack']),
            'revision'=>(int)($d['task_archive']['revision']??0),
            'digest'=>hash('sha256',wp_json_encode([$task['id'],$task['parent'],$task['state'],$task['title'],$d]))];
    }
    private static function task_in_scope(array $task,int $project):bool {
        if($task['kind']!=='task')return false;
        if($project===0)return $task['parent']===0&&in_array($task['data']['type']??'',['workflow','benchmark'],true)&&self::scope($task)!==null;
        $chain=PLA_Core::chain($task['parent']);
        return $chain&&$chain[1]['id']===$project&&self::scope($task)!==null;
    }
    static function task_inventory($r) {
        global $wpdb;
        $raw=$r->get_param('project');
        if(!is_scalar($raw)||!preg_match('/^(0|[1-9][0-9]*)$/D',(string)$raw))return PLA_Core::err('Cần phạm vi tác vụ.',422);
        $project=(int)$raw;$state=$r->get_param('state')?:'active';$before=max(0,(int)$r->get_param('before'));
        if($project&&!PLA_Advanced::project($project))return PLA_Core::err('Dự án không khả dụng.',404);
        if(!in_array($state,['active','archived'],true))return PLA_Core::err('Trạng thái không hợp lệ.',422);
        $table=PLA_Core::table();
        $json="IF(JSON_VALID(t.payload),t.payload,'{}')";
        $flag="COALESCE(JSON_UNQUOTE(JSON_EXTRACT($json,'$.task_archive.archived')),'false')";
        $compare=$state==='archived'?"$flag='true'":"$flag<>'true'";
        $scope=$project?"INNER JOIN $table c ON c.id=t.parent AND c.kind='conversation' AND c.state='active' AND c.parent=%d":"";
        $root=$project?"":" AND t.parent=0 AND JSON_UNQUOTE(JSON_EXTRACT($json,'$.type')) IN ('workflow','benchmark')";
        $args=$project?[$project,$before,$before]:[$before,$before];
        $rows=$wpdb->get_results($wpdb->prepare("SELECT t.* FROM $table t $scope WHERE t.kind='task' AND t.state NOT IN ('trash','archived') $root AND $compare AND (%d=0 OR t.id<%d) ORDER BY t.id DESC LIMIT 51",...$args),ARRAY_A);
        if(!is_array($rows))return self::write_error();
        $items=array_map(fn($r)=>self::task_summary(PLA_Core::row($r)),array_slice($rows,0,50));
        return ['items'=>$items,'next'=>count($rows)>50?end($items)['id']:null];
    }
    static function task_transition($r) {
        global $wpdb;
        $id=(int)$r['id'];$x=$r->get_json_params()??[];$project=$x['project']??null;
        $target=$x['archived']??null;$digest=$x['digest']??null;$reason=PLA_Core::text($x['reason']??'',400);
        if(!is_int($project)||$project<0||!is_bool($target)||!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest)||!$reason||($x['confirm']??null)!==true)
            return PLA_Core::err('Cần phạm vi, bản đối soát, lý do và xác nhận.',422);
        return self::locked('task:'.$id,fn()=>self::transaction(function()use($id,$project,$target,$digest,$reason,$wpdb){
            $task=PLA_Core::get_for_update($id);
            if(!$task||!self::task_in_scope($task,$project))return PLA_Core::err('Không tìm thấy tác vụ trong phạm vi.',404);
            if(!hash_equals(self::task_summary($task)['digest'],$digest)||self::task_archived($task)===$target)
                return PLA_Core::err('Tác vụ đã thay đổi; tải lại.',409);
            if($target&&!self::task_archivable($task))return PLA_Core::err('Tác vụ chưa kết thúc an toàn hoặc cần đối soát.',409);
            $d=$task['data'];$revision=(int)($d['task_archive']['revision']??0)+1;
            $d['task_archive']=['archived'=>$target,'revision'=>$revision,'at'=>gmdate('c'),'actor'=>get_current_user_id(),'reason'=>$reason];
            // Deliberately preserve execution timestamp, state, request key, evidence and external IDs.
            $ok=$wpdb->update(PLA_Core::table(),['payload'=>wp_json_encode($d,JSON_UNESCAPED_UNICODE)],['id'=>$id]);
            if($ok!==1||!self::audit($target?'task.archived':'task.restored',$id,['project'=>$project,'revision'=>$revision,'reason'=>$reason]))return self::write_error();
            return self::task_summary(PLA_Core::get($id));
        }));
    }

    static function meeting_close($r) {
        $id=(int)$r['id'];$x=$r->get_json_params()??[];$project=$x['project']??null;
        $reason=is_string($x['reason']??null)?PLA_Core::text($x['reason'],400):'';$digest=$x['digest']??null;
        if(!is_int($project)||$project<0||!$reason||($x['confirm']??null)!==true||!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest))return PLA_Core::err('Cần phạm vi, lý do và xác nhận.',422);
        return self::locked('task:'.$id,fn()=>self::transaction(function()use($id,$project,$reason,$digest){
            $n=PLA_Core::get_for_update($id);
            if(!$n||!self::task_in_scope($n,$project))return PLA_Core::err('Không tìm thấy tác vụ.',404);
            $summary=self::task_summary($n);
            if(!$summary['can_close']||!hash_equals($summary['digest'],$digest))return PLA_Core::err('Tác vụ chưa kết thúc hoặc đã được xác nhận.',409);
            $d=$n['data'];$d['interruption_ack']=['reason'=>$reason,'actor'=>get_current_user_id(),'at'=>gmdate('c'),'effect'=>'no_replay_or_cost_confirmation'];
            if(!PLA_Core::update($id,$d,$n['state'])||!self::audit(($d['type']??'')==='meeting'?'meeting.interruption_ack':'task.interruption_ack',$id,['reason'=>$reason]))return self::write_error();
            return self::task_summary(PLA_Core::get($id));
        }));
    }

    // Evidence must retain its operational state and immutable references.
    private const HISTORY_KINDS = ['github_snapshot','github_build','source_candidate','model_trial','model_route','performance_plan','customer_simulation'];
    static function history_archived(array $n):bool {
        return ($n['data']['history_archive']['archived']??false)===true;
    }
    static function history_archivable(array $n):bool {
        return match($n['kind']){
            'evolution'=>in_array($n['state'],['applied','rejected','rolled_back'],true),
            'evolution_signal'=>in_array($n['state'],['dismissed','resolved'],true),
            'evolution_intent'=>$n['state']==='complete'||($n['state']==='interrupted'&&!empty($n['data']['interruption_ack']['actor'])),
            'proposal'=>in_array($n['state'],['approved','rejected'],true),
            'release_candidate'=>in_array($n['state'],['staging_approved','rejected'],true),
            'rd_draft'=>in_array($n['state'],['published','failed','cancelled'],true)||($n['state']==='interrupted'&&($n['data']['stage']??'')!=='ref'&&!empty($n['data']['interruption_ack']['actor'])),
            'github_snapshot'=>$n['state']==='active',
            'github_build'=>$n['state']==='active'&&($n['data']['status']??null)==='completed',
            'source_candidate'=>in_array($n['state'],['published','rejected','failed'],true),
            'role_benchmark'=>in_array($n['state'],['done','cancelled'],true)||($n['state']==='interrupted'&&!empty($n['data']['interruption_ack']['actor'])),
            'model_trial'=>in_array($n['state'],['done','cancelled'],true)||($n['state']==='interrupted'&&!empty($n['data']['interruption_ack']['actor'])),
            'model_route'=>in_array($n['state'],['rolled_back','suspended'],true),
            'performance_plan'=>in_array($n['state'],['accepted','rejected'],true)||($n['state']==='interrupted'&&!empty($n['data']['interruption_ack']['actor'])),
            'customer_simulation'=>in_array($n['state'],['reviewed','closed'],true)||($n['state']==='interrupted'&&!empty($n['data']['interruption_ack']['actor'])),
            default=>false
        };
    }
    // A crashed synchronous worker cannot be replayed. The same project lock
    // excludes a still-running request; the delay protects uncertain checkpoints.
    private static function history_closable(array $n):bool {
        if(self::history_archived($n))return false;
        if(in_array($n['kind'],['evolution_intent','rd_draft'],true)){
            if($n['kind']==='rd_draft'&&$n['state']==='queued')return true;
            if($n['kind']==='rd_draft'&&($n['data']['stage']??'')==='ref')return false;
            if($n['state']==='interrupted')return empty($n['data']['interruption_ack']);
            $time=strtotime($n['updated'].' UTC');
            return $n['state']==='running'&&$time!==false&&$time<=time()-($n['kind']==='rd_draft'?600:120);
        }
        if(!in_array($n['kind'],['performance_plan','customer_simulation','role_benchmark'],true)||self::history_archived($n))return false;
        if($n['kind']==='customer_simulation'&&$n['state']==='awaiting_advocate')return true;
        if($n['state']==='interrupted')return empty($n['data']['interruption_ack']);
        $time=strtotime($n['updated'].' UTC');
        return in_array($n['state'],['running','review_running'],true)&&$time!==false&&$time<=time()-120;
    }
    private static function history_in_scope(array $n,int $project):bool {
        if(!in_array($n['kind'],self::HISTORY_KINDS,true)||!PLA_Advanced::project($project))return false;
        if($n['kind']==='github_build')return PLA_GitHub_Studio::target($n['parent'],$project)!==null&&$n['state']==='active';
        return $n['parent']===$project&&!in_array($n['state'],['trash','archived'],true);
    }
    // Filter prior to LIMIT so archived history cannot hide older visible records.
    static function visible_history(string $kind,int $parent,int $limit):array {
        global $wpdb;$table=PLA_Core::table();
        $json="IF(JSON_VALID(payload),payload,'{}')";
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE parent=%d AND kind=%s AND state NOT IN ('trash','archived') AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT($json,'$.history_archive.archived')),'false')<>'true' ORDER BY id DESC LIMIT %d",$parent,$kind,$limit),ARRAY_A);
        return array_map([PLA_Core::class,'row'],$rows?:[]);
    }
    private static function history_summary(array $n):array {
        $d=$n['data'];
        return ['id'=>$n['id'],'kind'=>$n['kind'],'title'=>$n['title'],'state'=>self::history_archived($n)?'archived':'active',
            'mode'=>'history','execution_state'=>$n['kind']==='github_build'?($d['status']??$n['state']):$n['state'],
            'can_archive'=>self::history_archivable($n),'can_close'=>self::history_closable($n),'category'=>$d['repo']??($d['candidate']??($d['model']??'')),'version'=>0,'office_status'=>'',
            'lifecycle_revision'=>(int)($d['history_archive']['revision']??0),
            'digest'=>hash('sha256',wp_json_encode([$n['id'],$n['parent'],$n['kind'],$n['state'],$n['title'],$d]))];
    }
    private static function history_list(int $project,string $kind,string $state,int $before) {
        global $wpdb;$table=PLA_Core::table();
        $json="IF(JSON_VALID(n.payload),n.payload,'{}')";
        $flag="COALESCE(JSON_UNQUOTE(JSON_EXTRACT($json,'$.history_archive.archived')),'false')";
        $test=$state==='archived'?"$flag='true'":"$flag<>'true'";
        $join=$kind==='github_build'?"INNER JOIN $table p ON p.id=n.parent AND p.kind='github_snapshot' AND p.state='active'":"";
        $scope=$kind==='github_build'?'p.parent':'n.parent';
        $rows=$wpdb->get_results($wpdb->prepare("SELECT n.* FROM $table n $join WHERE $scope=%d AND n.kind=%s AND n.state NOT IN ('trash','archived') AND $test AND (%d=0 OR n.id<%d) ORDER BY n.id DESC LIMIT 51",$project,$kind,$before,$before),ARRAY_A);
        if(!is_array($rows))return self::write_error();
        $items=array_map(fn($x)=>self::history_summary(PLA_Core::row($x)),array_slice($rows,0,50));
        return ['items'=>$items,'next'=>count($rows)>50?end($items)['id']:null];
    }
    private static function history_transition(array $node,int $project,string $target,string $reason,string $digest) {
        $id=$node['id'];$lock=match($node['kind']){
            'github_snapshot'=>'github-snapshot:'.$project,
            'github_build'=>'github-build:'.$node['parent'].':'.(int)($node['data']['run_id']??0),
            'source_candidate'=>'source:'.$id,
            'model_trial','model_route'=>'model-trial:'.$project,
            'performance_plan'=>'performance-plan:'.$project,
            'customer_simulation'=>'customer-simulation:'.$project
        };
        $change=fn()=>self::locked($lock,fn()=>self::transaction(function()use($id,$project,$target,$reason,$digest){
            global $wpdb;
            $n=PLA_Core::get_for_update($id);
            if(!$n||!self::history_in_scope($n,$project))return PLA_Core::err('Phạm vi không còn hiệu lực.',404);
            $current=self::history_summary($n);$archive=$target==='archived';
            if(!hash_equals($current['digest'],$digest)||$current['state']===$target||($archive&&!$current['can_archive']))
                return PLA_Core::err('Bằng chứng đã đổi, chưa hoàn tất hoặc cần đối soát; tải lại.',409);
            $d=$n['data'];$revision=$current['lifecycle_revision']+1;
            $d['history_archive']=['archived'=>$archive,'revision'=>$revision,'at'=>gmdate('c'),'actor'=>get_current_user_id(),'reason'=>$reason];
            // Only presentation metadata, no remote calls, state changes or replay.
            $ok=$wpdb->update(PLA_Core::table(),['payload'=>wp_json_encode($d,JSON_UNESCAPED_UNICODE)],['id'=>$id]);
            if($ok!==1||!self::audit($archive?'history.archived':'history.restored',$id,['project'=>$project,'kind'=>$n['kind'],'revision'=>$revision,'reason'=>$reason]))return self::write_error();
            return self::history_summary(PLA_Core::get($id));
        }));
        return $node['kind']==='performance_plan'?self::locked('model-trial:'.$project,$change):$change();
    }

    // Runtime observations are append-only evidence, not user-editable work items.
    // Archiving a retired route never removes samples from the guardrail window.
    static function observation_history($r) {
        global $wpdb;$project=(int)$r->get_param('project');$policy=(int)$r->get_param('policy');
        $node=PLA_Core::get($policy);
        if(!$node||$node['kind']!=='model_route'||$node['parent']!==$project||!PLA_Advanced::project($project))return PLA_Core::err('Không tìm thấy chính sách trong dự án.',404);
        $before=max(0,(int)$r->get_param('before'));$table=PLA_Core::table();
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE parent=%d AND kind='model_observation' AND (%d=0 OR id<%d) ORDER BY id DESC LIMIT 51",$policy,$before,$before),ARRAY_A);
        if(!is_array($rows))return self::write_error();
        $items=array_map(function($raw){$n=PLA_Core::row($raw);$d=$n['data'];return ['id'=>$n['id'],'state'=>$n['state'],'outcome'=>$d['outcome']??null,'started_at'=>$d['started_at']??null,'finished_at'=>$d['finished_at']??null,'tokens'=>$d['tokens']??null,'ms'=>$d['ms']??null,'task'=>$d['task']??null];},array_slice($rows,0,50));
        return ['items'=>$items,'next'=>count($rows)>50?end($items)['id']:null,'mode'=>'protected_evidence'];
    }

    private const SYSTEM_HISTORY=['proposal','release_candidate','rd_draft'];
    private const EVOLUTION_HISTORY=['evolution','evolution_signal','evolution_intent'];

    // Scope by exact parent and active ancestry. Never expose global records via a project route.
    private static function special_scope(string $kind,int $parent,int $enterprise,int $project) {
        if(in_array($kind,self::SYSTEM_HISTORY,true))return !$parent&&!$enterprise&&!$project?true:PLA_Core::err('Sai phạm vi hệ thống.',404);
        if(!in_array($kind,self::EVOLUTION_HISTORY,true))return PLA_Core::err('Loại lịch sử không hợp lệ.',422);
        if($kind==='evolution_intent'){
            $signal=PLA_Core::get($parent);
            if(!$signal||$signal['kind']!=='evolution_signal')return PLA_Core::err('Không tìm thấy tín hiệu.',404);
            $parent=$signal['parent'];
        }
        return PLA_Evolution::target($parent,$enterprise,$project);
    }
    static function special_history($r) {
        $kind=(string)$r->get_param('kind');$parent=(int)$r->get_param('parent');
        $scope=self::special_scope($kind,$parent,(int)$r->get_param('enterprise'),(int)$r->get_param('project'));
        if(is_wp_error($scope))return $scope;
        $state=$r->get_param('state')?:'active';
        if(!in_array($state,['active','archived'],true))return PLA_Core::err('Trạng thái không hợp lệ.',422);
        return self::history_list($parent,$kind,$state,max(0,(int)$r->get_param('before')));
    }
    static function special_transition($r) {
        $id=(int)$r['id'];$x=$r->get_json_params()??[];
        $enterprise=(int)($x['enterprise']??0);$project=(int)($x['project']??0);
        $state=$x['state']??null;$digest=$x['digest']??null;
        $reason=is_string($x['reason']??null)?PLA_Core::text($x['reason'],400):'';
        if(!in_array($state,['active','archived','close'],true)||!$reason||($x['confirm']??null)!==true||!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest))return PLA_Core::err('Cần trạng thái, lý do, đối soát và xác nhận.',422);
        $n=PLA_Core::get($id);
        if(!$n)return PLA_Core::err('Không tìm thấy lịch sử.',404);
        $kind=$n['kind'];$parent=$n['parent'];
        $scope=self::special_scope($kind,$parent,$enterprise,$project);if(is_wp_error($scope))return $scope;
        $lock=match($kind){
            'proposal'=>'proposal:'.$id,'release_candidate'=>'release:'.$id,'rd_draft'=>'rd:'.$id,
            'evolution'=>'evolution-advice:'.$id,'evolution_signal'=>'evolution-signal-proposal:'.$id,'evolution_intent'=>'evolution-signal-proposal:'.$parent
        };
        $change=fn()=>self::transaction(function()use($id,$kind,$parent,$enterprise,$project,$state,$digest,$reason){
            global $wpdb;
            $scope=self::special_scope($kind,$parent,$enterprise,$project);if(is_wp_error($scope))return $scope;
            $n=PLA_Core::get_for_update($id);
            if(!$n||$n['kind']!==$kind||$n['parent']!==$parent)return PLA_Core::err('Phạm vi đã thay đổi.',404);
            $summary=self::history_summary($n);$d=$n['data'];
            if(!hash_equals($summary['digest'],$digest))return PLA_Core::err('Bằng chứng đã thay đổi.',409);
            $record=['reason'=>$reason,'actor'=>get_current_user_id(),'at'=>gmdate('c')];
            if($state==='close'){
                if(!$summary['can_close'])return PLA_Core::err('Chưa thể đóng; cần đối soát hoặc đợi tác vụ kết thúc.',409);
                $next='interrupted';
                if($kind==='rd_draft'&&$n['state']==='queued')$next='cancelled';
                elseif($n['state']==='running')$d['failure']='checkpoint_unconfirmed';
                $d['interruption_ack']=$record+['effect'=>'no_replay_or_cost_confirmation'];
                if(!PLA_Core::update($id,$d,$next)||!self::audit('special.closed',$id,$record+['kind'=>$kind]))return self::write_error();
            }else{
                if($summary['state']===$state||($state==='archived'&&!$summary['can_archive']))return PLA_Core::err('Chưa hoàn tất hoặc cần đối soát.',409);
                $d['history_archive']=$record+['archived'=>$state==='archived','revision'=>$summary['lifecycle_revision']+1];
                if($wpdb->update(PLA_Core::table(),['payload'=>wp_json_encode($d,JSON_UNESCAPED_UNICODE)],['id'=>$id])!==1||!self::audit('special.'.$state,$id,$record+['kind'=>$kind]))return self::write_error();
            }
            return self::history_summary(PLA_Core::get($id));
        });
        // Match existing writer order: signal/advice lock before target lock.
        if(is_array($scope))return self::locked($lock,fn()=>self::locked(PLA_Evolution::lock($scope),$change));
        // Candidate registration rechecks linked objects under this same outer lock.
        return self::locked('release-candidates',fn()=>self::locked($lock,$change));
    }

    static function benchmark_history($r) {
        $agent=(int)$r->get_param('agent');$enterprise=(int)$r->get_param('enterprise');
        $scope=PLA_Workforce_Benchmark::scope($agent,$enterprise);
        if(is_wp_error($scope))return $scope;
        $state=$r->get_param('state')?:'active';
        if(!in_array($state,['active','archived'],true))return PLA_Core::err('Trạng thái không hợp lệ.',422);
        return self::history_list($agent,'role_benchmark',$state,max(0,(int)$r->get_param('before')));
    }
    static function benchmark_transition($r) {
        $id=(int)$r['id'];$x=$r->get_json_params()??[];$agent=(int)($x['agent']??0);$enterprise=(int)($x['enterprise']??0);
        $target=$x['state']??null;$reason=is_string($x['reason']??null)?PLA_Core::text($x['reason'],400):'';$digest=$x['digest']??null;
        if(!in_array($target,['active','archived','close'],true)||!$reason||($x['confirm']??null)!==true||!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest))return PLA_Core::err('Cần trạng thái, lý do, đối soát và xác nhận.',422);
        return self::locked('role-benchmark:'.$agent,fn()=>self::transaction(function()use($id,$agent,$enterprise,$target,$reason,$digest){
            global $wpdb;
            $scope=PLA_Workforce_Benchmark::scope($agent,$enterprise);if(is_wp_error($scope))return $scope;
            $n=PLA_Core::get_for_update($id);
            if(!$n||$n['kind']!=='role_benchmark'||$n['parent']!==$agent||($n['data']['enterprise']??null)!==$enterprise)return PLA_Core::err('Không tìm thấy bài thử trong phạm vi.',404);
            $summary=self::history_summary($n);
            if(!hash_equals($summary['digest'],$digest))return PLA_Core::err('Bằng chứng đã đổi.',409);
            $d=$n['data'];$record=['reason'=>$reason,'actor'=>get_current_user_id(),'at'=>gmdate('c')];
            if($target==='close'){
                if(!$summary['can_close'])return PLA_Core::err('Bài thử chưa kết thúc hoặc đã được xác nhận.',409);
                if($n['state']!=='interrupted')$d['failure']='checkpoint_unconfirmed';
                $d['interruption_ack']=$record+['effect'=>'no_replay_or_cost_confirmation'];
                if(!PLA_Core::update($id,$d,'interrupted')||!self::audit('role_benchmark.interruption_ack',$id,$record))return self::write_error();
            }else{
                if($summary['state']===$target||($target==='archived'&&!$summary['can_archive']))return PLA_Core::err('Bài thử chưa hoàn tất hoặc cần đối soát.',409);
                $d['history_archive']=$record+['archived'=>$target==='archived','revision'=>$summary['lifecycle_revision']+1];
                if($wpdb->update(PLA_Core::table(),['payload'=>wp_json_encode($d,JSON_UNESCAPED_UNICODE)],['id'=>$id])!==1||!self::audit('role_benchmark.'.$target,$id,$record))return self::write_error();
            }
            return self::history_summary(PLA_Core::get($id));
        }));
    }

    static function history_close($r) {
        $id=(int)$r['id'];$x=$r->get_json_params()??[];$project=(int)($x['project']??0);
        $n=PLA_Core::get($id);
        if(!$n||!in_array($n['kind'],['performance_plan','customer_simulation'],true)||!self::history_in_scope($n,$project))
            return PLA_Core::err('Không tìm thấy workflow trong dự án.',404);
        $reason=is_string($x['reason']??null)?PLA_Core::text($x['reason'],400):'';
        $digest=$x['digest']??null;
        if(!$reason||($x['confirm']??null)!==true||!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest))
            return PLA_Core::err('Cần lý do, bản đối soát và xác nhận.',422);
        $lock=($n['kind']==='performance_plan'?'performance-plan:':'customer-simulation:').$project;
        return self::locked($lock,fn()=>self::transaction(function()use($id,$project,$reason,$digest){
            $n=PLA_Core::get_for_update($id);
            if(!$n||!self::history_in_scope($n,$project))return PLA_Core::err('Phạm vi không còn hiệu lực.',404);
            if(!hash_equals(self::history_summary($n)['digest'],$digest)||!self::history_closable($n))return PLA_Core::err('Workflow đã đổi hoặc còn đang xử lý.',409);
            $d=$n['data'];$state=$n['state']==='awaiting_advocate'?'closed':'interrupted';
            $record=['reason'=>$reason,'actor'=>get_current_user_id(),'at'=>gmdate('c')];
            if($state==='closed')$d['closure']=$record+['effect'=>'no_advocate_call'];
            else {
                if($n['state']!=='interrupted')$d['failure']='checkpoint_unconfirmed';
                $d['interruption_ack']=$record+['effect'=>'no_replay_or_cost_confirmation'];
            }
            if(!PLA_Core::update($id,$d,$state)||!self::audit('history.closed',$id,['kind'=>$n['kind'],'state'=>$state,'reason'=>$reason]))return self::write_error();
            return self::history_summary(PLA_Core::get($id));
        }));
    }

    private const RESOURCE_KINDS = ['artifact','file','brand_asset','code_bundle'];

    private static function resource_summary(array $node):array {
        $data=$node['data'];
        return ['id'=>$node['id'],'kind'=>$node['kind'],'title'=>$node['title'],'state'=>$node['state'],
            'version'=>(int)($data['version']??0),'lifecycle_revision'=>(int)($data['lifecycle_revision']??0),
            'category'=>$data['category']??($data['format']??''),'office_status'=>$data['office_status']??'',
            'digest'=>hash('sha256',wp_json_encode([$node['id'],$node['parent'],$node['kind'],$node['state'],$node['title'],$data]))];
    }

    static function resource_list($r) {
        global $wpdb;
        $project=(int)$r->get_param('project');
        $kind=$r->get_param('kind');
        $state=$r->get_param('state')?:'active';
        $before=max(0,(int)$r->get_param('before'));
        if(!PLA_Advanced::project($project))return PLA_Core::err('Dự án không khả dụng.',404);
        if(!in_array($state,['active','archived'],true))return PLA_Core::err('Trạng thái không hợp lệ.',422);
        if(in_array($kind,self::HISTORY_KINDS,true))return self::history_list($project,$kind,$state,$before);
        if(!in_array($kind,self::RESOURCE_KINDS,true))return PLA_Core::err('Loại không hợp lệ.',422);
        $table=PLA_Core::table();
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE parent=%d AND kind=%s AND state=%s AND (%d=0 OR id<%d) ORDER BY id DESC LIMIT 51",$project,$kind,$state,$before,$before),ARRAY_A)?:[];
        $items=array_map(fn($x)=>self::resource_summary(PLA_Core::row($x)),array_slice($rows,0,50));
        return ['items'=>$items,'next'=>count($rows)>50?end($items)['id']:null];
    }

    static function resource_transition($r) {
        $id=(int)$r['id'];$x=$r->get_json_params()??[];$project=(int)($x['project']??0);
        $node=PLA_Core::get($id);
        $history=$node&&in_array($node['kind'],self::HISTORY_KINDS,true);
        if(!$node||($history?!self::history_in_scope($node,$project):(!in_array($node['kind'],self::RESOURCE_KINDS,true)||$node['parent']!==$project||!PLA_Advanced::project($project))))
            return PLA_Core::err('Không tìm thấy tài nguyên trong dự án.',404);
        $target=$x['state']??null;$reason=PLA_Core::text($x['reason']??'',400);$digest=$x['digest']??null;
        if(!in_array($target,['active','archived'],true)||!$reason||($x['confirm']??null)!==true||!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest))
            return PLA_Core::err('Cần trạng thái, lý do, bản đối soát và xác nhận.',422);
        if($history)return self::history_transition($node,$project,$target,$reason,$digest);
        $lock=match($node['kind']){'artifact'=>'artifact:'.$id,'file'=>'office:'.$project,'brand_asset'=>'brand-catalog:'.$project,'code_bundle'=>'code-bundle:'.$project};
        return self::locked($lock,fn()=>self::transaction(function()use($id,$project,$target,$reason,$digest){
            $node=PLA_Core::get_for_update($id);
            if(!$node||$node['parent']!==$project||!in_array($node['kind'],self::RESOURCE_KINDS,true)||!PLA_Advanced::project($project))
                return PLA_Core::err('Phạm vi không còn hiệu lực.',404);
            if(!hash_equals(self::resource_summary($node)['digest'],$digest)||!in_array($node['state'],['active','archived'],true)||$node['state']===$target)
                return PLA_Core::err('Tài nguyên đã thay đổi hoặc trạng thái không hợp lệ; tải lại.',409);
            $data=$node['data'];
            if($node['kind']==='file'&&in_array($data['office_status']??'',['creating','writing'],true))
                return PLA_Core::err('Tài liệu đang ghi hoặc chưa xác nhận trạng thái; không lưu trữ.',409);
            if($node['kind']==='code_bundle'&&$target==='archived'){
                global $wpdb;$table=PLA_Core::table();
                $pending=$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE parent=%d AND kind='code_revision' AND state='pending' LIMIT 1",$id));
                if($wpdb->last_error)return self::write_error();
                if($pending)return PLA_Core::err('Phiên bản mã đang ghi hoặc chưa đối soát; không lưu trữ.',409);
                $json="IF(JSON_VALID(payload),payload,'{}')";
                $candidate=$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE parent=%d AND kind='source_candidate' AND state NOT IN ('published','rejected','failed') AND JSON_UNQUOTE(JSON_EXTRACT($json,'$.bundle'))=%d LIMIT 1",$project,$id));
                if($wpdb->last_error)return self::write_error();
                if($candidate)return PLA_Core::err('Ứng viên GitHub chưa hoàn tất hoặc chưa đối soát; không lưu trữ.',409);
            }
            $data['lifecycle_revision']=(int)($data['lifecycle_revision']??0)+1;
            if(!PLA_Core::update($id,$data,$target)||!self::audit('resource.'.$target,$id,['kind'=>$node['kind'],'project'=>$project,'reason'=>$reason,'lifecycle_revision'=>$data['lifecycle_revision']]))
                return self::write_error();
            return self::resource_summary(PLA_Core::get($id));
        }));
    }

    static function items($r) {
        global $wpdb;
        $kind = (string)$r->get_param('kind');
        $parents = self::PARENTS[$kind] ?? null;
        if ($parents === null || in_array($kind, ['setup_draft','memory_segment'], true)) return PLA_Core::err('Loại dữ liệu không hợp lệ.');
        $parent = (int)$r->get_param('parent');
        $before = max(0, (int)$r->get_param('before'));
        if ($parent) {
            $node = PLA_Core::get($parent);
            if (!$node || !in_array($node['kind'], $parents, true) || !self::scope($node)) return PLA_Core::err('Không tìm thấy phạm vi.', 404);
        } elseif ($parents && $kind !== 'task') {
            return PLA_Core::err('Cần phạm vi đối tượng.');
        }
        $table = PLA_Core::table();
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE kind=%s AND parent=%d AND (%d=0 OR id<%d) ORDER BY id DESC LIMIT 51", $kind, $parent, $before, $before), ARRAY_A);
        $items = array_map([PLA_Core::class, 'row'], array_slice($rows ?: [], 0, 50));
        return ['items' => $items, 'next' => count($rows ?: []) > 50 ? end($items)['id'] : null];
    }
}
add_action('rest_api_init', [PLA_Workspace::class, 'register']);
