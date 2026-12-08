<?php
if (!defined('ABSPATH')) exit;

/** Explicit per-agent tool capability, exact owner approval, durable write intent and readback. */
final class PLA_Objective_Tools {
    const NAME='drive.create_text_artifact';
    const OFFICE='workspace.create_native';
    const CODE='developer.create_code_bundle';
    const EDIT='developer.revise_code_bundle';
    const GRANTS=[self::NAME=>'drive_create_tool',self::OFFICE=>'office_create_tool',self::CODE=>'code_create_tool',self::EDIT=>'code_edit_tool'];
    const MIME=['md'=>'text/markdown','txt'=>'text/plain','csv'=>'text/csv','json'=>'application/json'];
    const MAX_BYTES=16000;

    static function register(): void {
        PLA_Core::route('/agent/(?P<id>\d+)/tool-permission','POST',[self::class,'permission']);
        PLA_Core::route('/task-plan/(?P<id>\d+)/tool-decision','POST',[self::class,'decision']);
        PLA_Core::route('/task-plan/(?P<id>\d+)/tool-reconcile','POST',[self::class,'reconcile']);
    }
    static function permission($r) {
        $id=(int)$r['id'];$input=$r->get_json_params()??[];
        $tool=$input['tool']??self::NAME;
        if(!is_string($tool)||!isset(self::GRANTS[$tool]))return PLA_Core::err('Công cụ không được hỗ trợ.',422);
        if(!is_bool($input['enabled']??null))return PLA_Core::err('Cần quyền công cụ bật/tắt rõ ràng.',422);
        return PLA_Workspace::locked('node:'.$id,fn()=>PLA_Workspace::transaction(function()use($id,$input,$tool){
            $agent=PLA_Core::get($id);
            if(!$agent||$agent['kind']!=='agent'||$agent['state']!=='active'||!PLA_Workspace::scope($agent))return PLA_Core::err('Nhân sự không khả dụng.',404);
            $data=$agent['data'];$data[self::GRANTS[$tool]]=$input['enabled'];
            if(!PLA_Core::update($id,$data)||!PLA_Workspace::audit('agent.tool_permission',$id,['tool'=>$tool,'enabled'=>$input['enabled']]))return PLA_Workspace::write_error();
            return PLA_Core::get($id);
        }));
    }
    static function allowed(int $agent,string $tool=self::NAME,int $project=0): bool {
        $a=PLA_Core::get($agent);
        if(!$a||$a['kind']!=='agent'||$a['state']!=='active'||!isset(self::GRANTS[$tool])||($a['data'][self::GRANTS[$tool]]??null)!==true)return false;
        if(!$project)return true; // profile-only checks, never a project authorization
        $scope=PLA_Workforce_Policy::scope($project,$a['parent']);
        return !is_wp_error($scope)&&in_array($agent,array_column($scope[2],'id'),true)&&PLA_Workforce_Policy::tool_permitted($scope[0],$agent,$tool);
    }
    static function proposal($raw,string $draft,?array $pin=null,array $manifest=[]) {
        if(!is_array($raw)||!is_string($raw['name']??null)||!isset(self::GRANTS[$raw['name']])||!is_string($raw['format']??null)||
            !in_array($raw['format'],(in_array($raw['name'],[self::CODE,self::EDIT],true)?['bundle']:array_keys($raw['name']===self::OFFICE?PLA_Office::MIME:self::MIME)),true))
            return PLA_Core::err('AI đề xuất công cụ hoặc định dạng không được phép.',422);
        $title=PLA_Core::text($raw['title']??'',180);
        if(!$title||trim($draft)===''||strlen($draft)>self::MAX_BYTES||!mb_check_encoding($draft,'UTF-8'))
            return PLA_Core::err('Nội dung công cụ cần UTF-8 và tối đa 16.000 byte.',422);
        if(in_array($raw['name'],[self::CODE,self::EDIT],true)){
            $files=PLA_Developer_Studio::normalize(json_decode($draft,true));
            if(is_wp_error($files))return $files;
            $out=['name'=>$raw['name'],'title'=>$title,'format'=>'bundle','sha256'=>hash('sha256',$draft),'bytes'=>strlen($draft),'content_sha256'=>hash('sha256',PLA_Developer_Studio::payload($files)),'file_count'=>count($files)];
            if($raw['name']===self::EDIT){
                if(!$pin||!$manifest||array_column($manifest,'path')!==array_column($files,'path'))
                    return PLA_Core::err('Chỉ được sửa nội dung đúng tập đường dẫn đã cấp quyền.',422);
                $changed=[];$new=self::manifest($files);
                foreach($manifest as $i=>$old)if($old['sha256']!==$new[$i]['sha256'])$changed[]=['path'=>$old['path'],'before'=>$old['sha256'],'after'=>$new[$i]['sha256'],'bytes_before'=>$old['bytes'],'bytes_after'=>$new[$i]['bytes']];
                if(!$changed)return PLA_Core::err('Gói mã không có thay đổi.',422);
                $out['title']=$pin['title'];$out['target']=$pin;$out['changes']=$changed;
            }
            return $out;
        }
        if($raw['name']===self::OFFICE){
            $normalized=PLA_Office::normalize($raw['format'],$draft);
            if(is_wp_error($normalized))return $normalized;
            return ['name'=>self::OFFICE,'title'=>$title,'format'=>$raw['format'],'sha256'=>hash('sha256',$draft),'bytes'=>strlen($draft),'content_sha256'=>PLA_Office::digest($normalized)];
        }
        if($raw['format']==='json'){json_decode($draft);if(json_last_error()!==JSON_ERROR_NONE)return PLA_Core::err('Nội dung JSON không hợp lệ.',422);}
        return ['name'=>self::NAME,'title'=>$title,'format'=>$raw['format'],'sha256'=>hash('sha256',$draft),'bytes'=>strlen($draft)];
    }
    static function manifest(array $files): array {
        return array_map(fn($f)=>['path'=>$f['path'],'sha256'=>hash('sha256',$f['content']),'bytes'=>strlen($f['content'])],$files);
    }
    static function pin(int $project,int $id,int $version) {
        $node=PLA_Developer_Studio::target($id,$project);
        if(!$node||$version<1||$version!==$node['data']['version']||$version>=PLA_Developer_Studio::MAX_REVISIONS)
            return PLA_Core::err('Chọn phiên bản hiện tại của gói mã cùng dự án (chưa đạt giới hạn).',409);
        $v=$node['data']['versions'][$version-1]??[];
        if(($v['version']??0)!==$version||!preg_match('/^[a-f0-9]{64}$/D',$v['sha256']??''))return PLA_Core::err('Phiên bản chưa xác minh.',409);
        $pin=['bundle'=>$id,'version'=>$version,'sha256'=>$v['sha256'],'title'=>$v['title'],'snapshot'=>$v['github_origin']['snapshot']??0];
        if(!empty($node['data']['lifecycle_revision']))$pin['lifecycle_revision']=$node['data']['lifecycle_revision'];
        return $pin;
    }
    // Only the pinned base or the exact revision already committed by this intent may be current.
    static function pin_valid(array $data,bool $committed=false): bool {
        $p=$data['code_pin']??null;
        if(!$p||empty($data['share_code'])||!self::allowed((int)($data['raci']['R'][0]??0),self::EDIT,(int)($data['project']??0)))return false;
        $n=PLA_Developer_Studio::target($p['bundle'],$data['project']);
        if(!$n||($n['data']['lifecycle_revision']??0)!==($p['lifecycle_revision']??0))return false;
        $v=$n['data']['versions'][$p['version']-1]??[];
        if(($v['version']??0)!==$p['version']||($v['sha256']??'')!==$p['sha256']||($v['title']??'')!==$p['title']||($v['github_origin']['snapshot']??0)!==$p['snapshot'])return false;
        if($n['data']['version']===$p['version'])return true;
        $next=$n['data']['versions'][$p['version']]??[];
        return $committed&&$n['data']['version']===$p['version']+1&&!empty($data['tool_intent']['request_key'])&&
            ($next['request_key']??'')===$data['tool_intent']['request_key']&&($next['sha256']??'')===($data['tool_proposal']['content_sha256']??null);
    }
    static function read_pin(array $data,bool $committed=false) {
        if(!self::pin_valid($data,$committed))return PLA_Core::err('Quyền hoặc phiên bản gói mã đã thay đổi.',409);
        $p=$data['code_pin'];$node=PLA_Developer_Studio::target($p['bundle'],$data['project']);
        $loaded=$node?PLA_Developer_Studio::load($node,$p['version']):PLA_Core::err('Gói mã không còn hiệu lực.',409);
        if(is_wp_error($loaded))return $loaded;
        if($loaded['sha256']!==$p['sha256']||strlen(PLA_Developer_Studio::payload($loaded['files']))>self::MAX_BYTES||!self::pin_valid($data,$committed))
            return PLA_Core::err('Gói nguồn vượt 16 KB hoặc phiên bản đã thay đổi.',409);
        return $loaded['files'];
    }
    static function digest(int $id,array $data): string {
        $bound=['task'=>$id,'project'=>$data['project'],'agent'=>$data['raci']['R'][0],'proposal'=>$data['tool_proposal']];
        if(!empty($data['workforce_digest']))$bound['workforce_digest']=$data['workforce_digest'];
        return hash('sha256',wp_json_encode($bound));
    }
    static function validate(array $task,bool $require_approval=true) {
        $data=$task['data'];$chain=PLA_Objective_Tasks::validate_execution($task);
        if(!PLA_Self_Fix::valid($data))return PLA_Core::err('Báo cáo lỗi đã cũ hoặc phạm vi sửa thay đổi.',409);
        if(is_wp_error($chain))return $chain;
        $name=$data['tool_proposal']['name']??'';
        $enabled=$name===self::NAME?!empty($data['allow_drive_tool']):($name===self::OFFICE?!empty($data['allow_office_tool']):($name===self::CODE?!empty($data['allow_code_tool']):($name===self::EDIT&&self::pin_valid($data,$require_approval))));
        if(!$enabled||!self::allowed((int)($data['raci']['R'][0]??0),$name,$chain[1]['id'])||!PLA_Workspace::allows_ai($chain[2]))
            return PLA_Core::err('Quyền công cụ, nhân sự hoặc quyền AI không còn hiệu lực.',403);
        $refs=PLA_Objective_Tasks::dependency_context($task,$chain[1]['id']);
        if(is_wp_error($refs)||$refs['refs']!==($data['handoff_refs']??[])||$refs['artifact_refs']!==($data['artifact_handoff_refs']??[]))
            return PLA_Core::err('Quyền bàn giao đã thay đổi từ lúc AI đề xuất.',409);
        $proposed=self::proposal($data['tool_proposal']??null,(string)($data['draft']??''),$data['code_pin']??null,$data['code_manifest']??[]);
        if(is_wp_error($proposed)||$proposed!==($data['tool_proposal']??null))return PLA_Core::err('Bản nội dung công cụ đã thay đổi.',409);
        if($require_approval&&!hash_equals(self::digest($task['id'],$data),$data['tool_approval']['digest']??''))
            return PLA_Core::err('Thiếu phê duyệt đúng phiên bản.',409);
        return $chain;
    }
    static function decision($r) {
        $id=(int)$r['id'];$input=$r->get_json_params()??[];
        $result=PLA_Workspace::locked('task:'.$id,fn()=>PLA_Workspace::transaction(function()use($id,$input){
            $task=PLA_Core::get($id);
            if(!$task||$task['kind']!=='task'||($task['data']['type']??'')!=='objective'||$task['state']!=='needs_review'||($task['data']['stage']??'')!=='tool_proposed')
                return PLA_Core::err('Không còn đề xuất công cụ chờ duyệt.',409);
            $data=$task['data'];
            if(!is_string($input['digest']??null)||!hash_equals(self::digest($id,$data),$input['digest']))return PLA_Core::err('Phiên bản đề xuất đã đổi.',409);
            $decision=$input['decision']??'';
            if(!in_array($decision,['approve','reject'],true))return PLA_Core::err('Chọn duyệt hoặc bỏ qua công cụ.',422);
            if($decision==='approve'){
                if(($input['confirm_write']??null)!==true)return PLA_Core::err('Cần xác nhận tạo file Drive.',403);
                $valid=self::validate($task,false);if(is_wp_error($valid))return $valid;
                $data['tool_approval']=['digest'=>$input['digest'],'actor'=>get_current_user_id(),'at'=>gmdate('c')];
                if(in_array($data['tool_proposal']['name'],[self::OFFICE,self::CODE,self::EDIT],true)){
                    $data['tool_intent']=['request_key'=>wp_generate_uuid4(),'digest'=>$input['digest']];
                    $data['stage']=in_array($data['tool_proposal']['name'],[self::CODE,self::EDIT],true)?'tool_code_create':'tool_office_create';
                }else $data['stage']='tool_prepare';
                $data['gate']='tool_approved';$state='queued';
            }else{
                $data['tool_rejected']=true;$data['stage']='draft_ready';$data['gate']='awaiting_owner_evidence';$state='needs_review';
            }
            if(!PLA_Core::update($id,$data,$state)||!PLA_Workspace::audit('objective.tool_'.$decision,$id,['digest'=>$input['digest']]))return PLA_Workspace::write_error();
            return PLA_Core::get($id);
        }));
        if(!is_wp_error($result)&&$result['state']==='queued')PLA_Workspace::wake();
        return $result;
    }
    static function fail(int $id,array $data,$error,bool $uncertain=false): void {
        $data['error']=is_wp_error($error)?$error->get_error_message():(string)$error;
        $data['uncertain']=$uncertain;
        PLA_Workspace::checkpoint($id,$data,$uncertain?'interrupted':'failed');
    }
    static function read(string $token,string $file) {
        return PLA_Core::request('https://www.googleapis.com/drive/v3/files/'.rawurlencode($file).'?alt=media','GET',
            ['Authorization'=>'Bearer '.$token],null,10,false,self::MAX_BYTES+1);
    }
    static function run(int $id,array $task,array $data): void {
        if(in_array($data['stage']??'',['tool_code_create','tool_code_reconcile'],true)){self::run_code($id,$task,$data);return;}
        if(in_array($data['stage']??'',['tool_office_create','tool_office_reconcile'],true)){self::run_office($id,$task,$data);return;}
        $chain=self::validate($task);
        if(is_wp_error($chain)){self::fail($id,$data,$chain,!empty($data['tool_intent']['drive_id']));return;}
        $token=PLA_Core::google_token();if(is_wp_error($token)){self::fail($id,$data,$token,!empty($data['tool_intent']['drive_id']));return;}
        if($data['stage']==='tool_prepare'){
            $folder=PLA_Core::drive_folder($token,$chain[2],$chain[1]);
            if(is_wp_error($folder)){self::fail($id,$data,$folder);return;}
            $ids=PLA_Core::drive($token,'drive/v3/files/generateIds?count=1&space=drive');
            $file=is_wp_error($ids)?null:($ids['ids'][0]??null);
            if(!is_string($file)||!preg_match('/^[A-Za-z0-9_-]{1,200}$/D',$file)){self::fail($id,$data,'Drive chưa cấp ID hợp lệ.');return;}
            $data['tool_intent']=['drive_id'=>$file,'folder'=>$folder,'digest'=>$data['tool_approval']['digest']];
            $data['stage']='tool_execute';
            PLA_Workspace::checkpoint($id,$data,'queued');return;
        }
        $intent=$data['tool_intent']??null;
        if(!$intent||!hash_equals($data['tool_approval']['digest'],$intent['digest']??'')){self::fail($id,$data,'Thiếu ý định ghi đã lưu.');return;}
        $file=$intent['drive_id'];$remote=self::read($token,$file);
        if($data['stage']==='tool_execute'&&is_wp_error($remote)&&($remote->get_error_data()['remote_status']??null)===404){
            $live=PLA_Core::get($id);$valid=$live?self::validate($live):null;
            if(!$valid||is_wp_error($valid)||$live['state']!=='running'){
                self::fail($id,$data,'Quyền công cụ đã thay đổi trước khi ghi file.');return;
            }
            if(!PLA_Workspace::audit('objective.tool_write_dispatched',$id,['drive_id'=>$file,'digest'=>$intent['digest']])){
                self::fail($id,$data,'Không lưu được nhật ký ghi file.');return;
            }
            $p=$data['tool_proposal'];
            // A preallocated ID prevents duplicate files; never issue another POST after an ambiguous write.
            PLA_Core::drive_file($token,$p['title'].'-v1.'.$p['format'],self::MIME[$p['format']],$data['draft'],$intent['folder'],'',$file);
            $remote=self::read($token,$file);
        }
        if(is_wp_error($remote)||!is_string($remote)||!hash_equals($data['tool_proposal']['sha256'],hash('sha256',$remote))){
            self::fail($id,$data,'Chưa xác minh được file Drive. Đối soát bằng ID đã lưu, không tự ghi lại.',true);return;
        }
        $result=PLA_Workspace::locked('task:'.$id,fn()=>PLA_Workspace::transaction(function()use($id,$data,$file){
            $live=PLA_Core::get($id);$valid=$live?self::validate($live):null;
            if(!$live||!in_array($live['state'],['running','cancelling'],true))return PLA_Core::err('Checkpoint không còn hiệu lực.',409);
            if(!$valid||is_wp_error($valid)||$live['state']==='cancelling'){
                $data['error']='Đã đọc lại file nhưng quyền hoặc trạng thái thay đổi. Không đăng ký sản phẩm.';
                $data['uncertain']=true;
                if(!PLA_Core::update($id,$data,$live['state']==='cancelling'?'cancelled':'interrupted'))return PLA_Workspace::write_error();
                return true;
            }
            $p=$data['tool_proposal'];
            $artifact=PLA_Core::create('artifact',$data['project'],$p['title'],[
                'drive_id'=>$file,'mime'=>self::MIME[$p['format']],'format'=>$p['format'],'version'=>1,
                'sha256'=>$p['sha256'],'size'=>$p['bytes'],'category'=>'artifact','versions'=>[],
                'origin_task'=>$id,'tool_approval_digest'=>$data['tool_approval']['digest']
            ]);
            if(!$artifact)return PLA_Workspace::write_error();
            $data['tool_result']=['artifact'=>$artifact,'version'=>1,'sha256'=>$p['sha256'],'verified_at'=>gmdate('c')];
            $data['stage']='draft_ready';$data['gate']='awaiting_owner_evidence';$data['error']='';$data['uncertain']=false;
            if(!PLA_Core::update($id,$data,'needs_review')||!PLA_Workspace::audit('objective.tool_verified',$id,$data['tool_result'])||
               !PLA_Workspace::audit('artifact.version_verified',$artifact,['version'=>1,'sha256'=>$p['sha256']]))return PLA_Workspace::write_error();
            return true;
        }));
        if(is_wp_error($result))self::fail($id,$data,$result,true);
    }

    static function office_record(array $data) {
        global $wpdb;
        $key=$data['tool_intent']['request_key']??'';
        if(!is_string($key)||!wp_is_uuid($key,4))return null;
        $table=PLA_Core::table();
        $node=PLA_Core::row($wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE parent=%d AND request_key=%s",$data['project'],$key),ARRAY_A));
        if(!$node||$node['kind']!=='file'||$node['state']!=='active'||($node['data']['office_kind']??null)!==$data['tool_proposal']['format']||
            $node['title']!==$data['tool_proposal']['title']||($node['data']['content_sha256']??'')!==$data['tool_proposal']['content_sha256'])return null;
        return $node;
    }
    static function run_office(int $id,array $task,array $data): void {
        $valid=self::validate($task);
        $intent=$data['tool_intent']??[];
        if(is_wp_error($valid)||!is_string($intent['request_key']??null)||!wp_is_uuid($intent['request_key'],4)||
            !hash_equals($data['tool_approval']['digest']??'',$intent['digest']??'')){
            self::fail($id,$data,'Quyền hoặc ý định tạo tài liệu native không còn hợp lệ.',true);return;
        }
        $guard=static function()use($id){
            $fresh=PLA_Core::get($id);
            return $fresh&&$fresh['state']==='running'&&!is_wp_error(self::validate($fresh));
        };
        $p=$data['tool_proposal'];
        if($data['stage']==='tool_office_create'){
            if(!PLA_Workspace::audit('objective.office_write_dispatched',$id,['key'=>$intent['request_key'],'digest'=>$intent['digest']])){
                self::fail($id,$data,'Không ghi được nhật ký công cụ.');return;
            }
            $r=new WP_REST_Request('POST');
            $r->set_header('Content-Type','application/json');
            $r->set_body(wp_json_encode(['project'=>$data['project'],'kind'=>$p['format'],'title'=>$p['title'],'content'=>$data['draft'],'request_key'=>$intent['request_key']]));
            $response=PLA_Office::create($r,$guard);
            if(is_wp_error($response)){self::fail($id,$data,$response,true);return;}
        }else{
            $node=self::office_record($data);
            if(!$node||empty($node['data']['drive_id'])){self::fail($id,$data,'Chưa xác định được ID tài liệu; cần đối chiếu ngoài ứng dụng. Không tạo lại.',true);return;}
            $r=new WP_REST_Request('POST');
            $r->set_url_params(['id'=>$node['id']]);$r->set_header('Content-Type','application/json');
            $r->set_body(wp_json_encode(['project'=>$data['project']]));
            $response=PLA_Office::recheck($r);
            if(is_wp_error($response)){self::fail($id,$data,$response,true);return;}
        }
        $node=self::office_record($data);
        if(!$node||empty($node['data']['drive_id'])||($node['data']['office_status']??'')!=='verified'||($response['status']??'')!=='verified'){
            self::fail($id,$data,'Tài liệu native chưa xác minh; chỉ được đối soát đọc lại, không tự ghi lại.',true);return;
        }
        $result=PLA_Workspace::locked('task:'.$id,fn()=>PLA_Workspace::transaction(function()use($id,$data,$node,$p){
            $live=PLA_Core::get($id);
            if(!$live||!in_array($live['state'],['running','cancelling'],true))return PLA_Core::err('Checkpoint không còn hiệu lực.',409);
            if($live['state']==='cancelling'||is_wp_error(self::validate($live))){
                $data['error']='Tài liệu đã xác minh nhưng quyền hoặc trạng thái thay đổi; cần đối chiếu.';
                $data['uncertain']=true;
                if(!PLA_Core::update($id,$data,$live['state']==='cancelling'?'cancelled':'interrupted'))return PLA_Workspace::write_error();
                return true;
            }
            $meta=$node['data'];$meta['origin_task']=$id;$meta['tool_approval_digest']=$data['tool_approval']['digest'];
            $data['tool_result']=['file'=>$node['id'],'kind'=>$p['format'],'content_sha256'=>$p['content_sha256'],'verified_at'=>gmdate('c')];
            $data['stage']='draft_ready';$data['gate']='awaiting_owner_evidence';$data['error']='';$data['uncertain']=false;
            if(!PLA_Core::update($node['id'],$meta)||!PLA_Core::update($id,$data,'needs_review')||
                !PLA_Workspace::audit('objective.office_verified',$id,$data['tool_result']))return PLA_Workspace::write_error();
            return true;
        }));
        if(is_wp_error($result))self::fail($id,$data,$result,true);
    }

    static function run_code(int $id,array $task,array $data): void {
        $intent=$data['tool_intent']??[];$p=$data['tool_proposal'];
        if(is_wp_error(self::validate($task))||!wp_is_uuid($intent['request_key']??'',4)||
            !hash_equals($data['tool_approval']['digest']??'',$intent['digest']??'')){
            self::fail($id,$data,'Quyền tạo gói mã không còn hiệu lực.',true);return;
        }
        $guard=static function()use($id){
            $fresh=PLA_Core::get($id);
            return $fresh&&$fresh['state']==='running'&&!is_wp_error(self::validate($fresh));
        };
        $read_only=$data['stage']==='tool_code_reconcile';
        if(!$read_only&&!PLA_Workspace::audit('objective.code_write_dispatched',$id,['key'=>$intent['request_key'],'digest'=>$intent['digest']])){
            self::fail($id,$data,'Không ghi được nhật ký công cụ.');return;
        }
        if(!PLA_Self_Fix::current($data)){self::fail($id,$data,'Lần chạy lỗi đã đổi hoặc không thể kiểm tra lại.',true);return;}
        $target=$p['target']??null;$base=$target['version']??0;
        if($p['name']===self::EDIT){
            $files=self::read_pin($data,true);
            if(is_wp_error($files)||self::manifest($files)!==($data['code_manifest']??null)){
                self::fail($id,$data,'Nguồn mã đã đổi hoặc không thể xác minh; không ghi phiên bản.',true);return;
            }
        }
        $bundle=PLA_Developer_Studio::save($data['project'],$target['bundle']??0,['title'=>$p['title'],'base_version'=>$base,'request_key'=>$intent['request_key'],
            'base_lifecycle'=>$target['lifecycle_revision']??0,'source_snapshot'=>$target['snapshot']??0,'files'=>json_decode($data['draft'],true)],$guard,$read_only);
        if(is_wp_error($bundle)){self::fail($id,$data,$bundle,true);return;}
        $v=$bundle['data']['versions'][$base]??[];
        if(($v['request_key']??'')!==$intent['request_key']||($v['sha256']??'')!==$p['content_sha256']||($v['version']??0)!==$base+1){
            self::fail($id,$data,'Không xác nhận được phiên bản gói mã.',true);return;
        }
        $result=PLA_Workspace::locked('task:'.$id,fn()=>PLA_Workspace::transaction(function()use($id,$data,$bundle,$p,$base){
            $live=PLA_Core::get($id);
            if(!$live||!in_array($live['state'],['running','cancelling'],true))return PLA_Core::err('Checkpoint không còn hiệu lực.',409);
            if($live['state']==='cancelling'||is_wp_error(self::validate($live))){
                $data['error']='Gói mã đã xác minh nhưng quyền hoặc trạng thái thay đổi; cần đối chiếu.';$data['uncertain']=true;
                return PLA_Core::update($id,$data,$live['state']==='cancelling'?'cancelled':'interrupted')?true:PLA_Workspace::write_error();
            }
            $data['tool_result']=['bundle'=>$bundle['id'],'version'=>$base+1,'sha256'=>$p['content_sha256'],'verified_at'=>gmdate('c')];
            $data['stage']='draft_ready';$data['gate']='awaiting_owner_evidence';$data['error']='';$data['uncertain']=false;
            if(!PLA_Core::update($id,$data,'needs_review')||!PLA_Workspace::audit('objective.code_verified',$id,$data['tool_result']))return PLA_Workspace::write_error();
            return true;
        }));
        if(is_wp_error($result))self::fail($id,$data,$result,true);
    }

    static function reconcile($r) {
        $id=(int)$r['id'];$input=$r->get_json_params()??[];
        if(($input['confirm_read_only']??null)!==true)return PLA_Core::err('Cần xác nhận đối soát chỉ đọc.',422);
        $result=PLA_Workspace::locked('task:'.$id,fn()=>PLA_Workspace::transaction(function()use($id){
            $task=PLA_Core::get($id);
            if(!$task||$task['kind']!=='task'||($task['data']['type']??'')!=='objective'||PLA_Workspace::task_archived($task)||!in_array($task['state'],['interrupted','failed'],true)||
                !in_array($task['data']['stage']??'',['tool_execute','tool_reconcile','tool_office_create','tool_office_reconcile','tool_code_create','tool_code_reconcile'],true)||
                (empty($task['data']['tool_intent']['drive_id'])&&empty($task['data']['tool_intent']['request_key']))||!empty($task['data']['tool_result']))
                return PLA_Core::err('Không có file cần đối soát.',409);
            $valid=self::validate($task);if(is_wp_error($valid))return $valid;
            $data=$task['data'];unset($data['interruption_ack']);$data['stage']=in_array($data['tool_proposal']['name']??'',[self::CODE,self::EDIT],true)?'tool_code_reconcile':(($data['tool_proposal']['name']??'')===self::OFFICE?'tool_office_reconcile':'tool_reconcile');
            if(!PLA_Core::update($id,$data,'queued')||!PLA_Workspace::audit('objective.tool_reconcile_queued',$id,['drive_id'=>$data['tool_intent']['drive_id']??null,'request_key'=>$data['tool_intent']['request_key']??null]))return PLA_Workspace::write_error();
            return PLA_Core::get($id);
        }));
        if(!is_wp_error($result))PLA_Workspace::wake();
        return $result;
    }
}
add_action('rest_api_init',[PLA_Objective_Tools::class,'register']);
