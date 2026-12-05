<?php
if (!defined('ABSPATH')) exit;

/** Explicit per-agent tool capability, exact owner approval, durable write intent and readback. */
final class PLA_Objective_Tools {
    const NAME='drive.create_text_artifact';
    const MIME=['md'=>'text/markdown','txt'=>'text/plain','csv'=>'text/csv','json'=>'application/json'];
    const MAX_BYTES=16000;

    static function register(): void {
        PLA_Core::route('/agent/(?P<id>\d+)/tool-permission','POST',[self::class,'permission']);
        PLA_Core::route('/task-plan/(?P<id>\d+)/tool-decision','POST',[self::class,'decision']);
        PLA_Core::route('/task-plan/(?P<id>\d+)/tool-reconcile','POST',[self::class,'reconcile']);
    }
    static function permission($r) {
        $id=(int)$r['id'];$input=$r->get_json_params()??[];
        if(!is_bool($input['enabled']??null))return PLA_Core::err('Cần quyền công cụ bật/tắt rõ ràng.',422);
        return PLA_Workspace::locked('node:'.$id,fn()=>PLA_Workspace::transaction(function()use($id,$input){
            $agent=PLA_Core::get($id);
            if(!$agent||$agent['kind']!=='agent'||$agent['state']!=='active'||!PLA_Workspace::scope($agent))return PLA_Core::err('Nhân sự không khả dụng.',404);
            $data=$agent['data'];$data['drive_create_tool']=$input['enabled'];
            if(!PLA_Core::update($id,$data)||!PLA_Workspace::audit('agent.tool_permission',$id,['tool'=>self::NAME,'enabled'=>$input['enabled']]))return PLA_Workspace::write_error();
            return PLA_Core::get($id);
        }));
    }
    static function allowed(int $agent): bool {
        $a=PLA_Core::get($agent);
        return $a&&$a['kind']==='agent'&&$a['state']==='active'&&($a['data']['drive_create_tool']??null)===true;
    }
    static function proposal($raw,string $draft) {
        if(!is_array($raw)||($raw['name']??'')!==self::NAME||!is_string($raw['format']??null)||!isset(self::MIME[$raw['format']]))
            return PLA_Core::err('AI đề xuất công cụ hoặc định dạng không được phép.',422);
        $title=PLA_Core::text($raw['title']??'',180);
        if(!$title||trim($draft)===''||strlen($draft)>self::MAX_BYTES||!mb_check_encoding($draft,'UTF-8'))
            return PLA_Core::err('Nội dung công cụ cần UTF-8 và tối đa 16.000 byte.',422);
        if($raw['format']==='json'){json_decode($draft);if(json_last_error()!==JSON_ERROR_NONE)return PLA_Core::err('Nội dung JSON không hợp lệ.',422);}
        return ['name'=>self::NAME,'title'=>$title,'format'=>$raw['format'],'sha256'=>hash('sha256',$draft),'bytes'=>strlen($draft)];
    }
    static function digest(int $id,array $data): string {
        return hash('sha256',wp_json_encode(['task'=>$id,'project'=>$data['project'],'agent'=>$data['raci']['R'][0],'proposal'=>$data['tool_proposal']]));
    }
    static function validate(array $task,bool $require_approval=true) {
        $data=$task['data'];$chain=PLA_Objective_Tasks::validate_execution($task);
        if(is_wp_error($chain))return $chain;
        if(empty($data['allow_drive_tool'])||!self::allowed((int)($data['raci']['R'][0]??0))||!PLA_Workspace::allows_ai($chain[2]))
            return PLA_Core::err('Quyền công cụ, nhân sự hoặc quyền AI không còn hiệu lực.',403);
        $refs=PLA_Objective_Tasks::dependency_context($task,$chain[1]['id']);
        if(is_wp_error($refs)||$refs['refs']!==($data['handoff_refs']??[])||$refs['artifact_refs']!==($data['artifact_handoff_refs']??[]))
            return PLA_Core::err('Quyền bàn giao đã thay đổi từ lúc AI đề xuất.',409);
        $proposed=self::proposal($data['tool_proposal']??null,(string)($data['draft']??''));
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
                $data['stage']='tool_prepare';$data['gate']='tool_approved';$state='queued';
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

    static function reconcile($r) {
        $id=(int)$r['id'];$input=$r->get_json_params()??[];
        if(($input['confirm_read_only']??null)!==true)return PLA_Core::err('Cần xác nhận đối soát chỉ đọc.',422);
        $result=PLA_Workspace::locked('task:'.$id,fn()=>PLA_Workspace::transaction(function()use($id){
            $task=PLA_Core::get($id);
            if(!$task||$task['kind']!=='task'||($task['data']['type']??'')!=='objective'||!in_array($task['state'],['interrupted','failed'],true)||
                !in_array($task['data']['stage']??'',['tool_execute','tool_reconcile'],true)||empty($task['data']['tool_intent']['drive_id'])||!empty($task['data']['tool_result']))
                return PLA_Core::err('Không có file cần đối soát.',409);
            $valid=self::validate($task);if(is_wp_error($valid))return $valid;
            $data=$task['data'];$data['stage']='tool_reconcile';
            if(!PLA_Core::update($id,$data,'queued')||!PLA_Workspace::audit('objective.tool_reconcile_queued',$id,['drive_id'=>$data['tool_intent']['drive_id']]))return PLA_Workspace::write_error();
            return PLA_Core::get($id);
        }));
        if(!is_wp_error($result))PLA_Workspace::wake();
        return $result;
    }
}
add_action('rest_api_init',[PLA_Objective_Tools::class,'register']);
