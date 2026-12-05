<?php
if (!defined('ABSPATH')) exit;

/** Read-only, exact-version Drive handoffs. WordPress persists references, never file bodies. */
final class PLA_Objective_Artifacts {
    const FORMATS=['md','txt','csv','json'];
    const MAX_BYTES=16000;
    const MAX_FILES=2;

    static function register(): void {
        PLA_Core::route('/task-plan/(?P<id>\d+)/revoke-artifact-handoff','POST',[self::class,'revoke']);
    }

    static function pin(int $project,$input) {
        if(!is_array($input)||!is_int($input['artifact']??null)||!is_int($input['version']??null)||
            $input['version']<1||!is_string($input['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$input['sha256']))
            return PLA_Core::err('Chọn chính xác ID, phiên bản và SHA-256 của sản phẩm.',422);
        $node=PLA_Core::get($input['artifact']);
        if(!$node||$node['kind']!=='artifact'||$node['state']!=='active'||$node['parent']!==$project||!PLA_Advanced::project($project))
            return PLA_Core::err('Sản phẩm không thuộc dự án đang hoạt động.',404);
        $data=$node['data'];$snapshot=null;
        if((int)($data['version']??0)===$input['version'])$snapshot=$data;
        else foreach($data['versions']??[] as $old)if((int)$old['version']===$input['version']){$snapshot=$old;break;}
        if(!$snapshot||!in_array($snapshot['format']??'',self::FORMATS,true)||!is_string($snapshot['drive_id']??null)||!$snapshot['drive_id']||
            !is_string($snapshot['sha256']??null)||!hash_equals($input['sha256'],$snapshot['sha256']))
            return PLA_Core::err('Phiên bản không hợp lệ, chưa kiểm chứng hoặc định dạng không hỗ trợ.',409);
        return ['artifact'=>$node['id'],'version'=>$input['version'],'format'=>$snapshot['format'],'sha256'=>$snapshot['sha256'],'drive_id'=>$snapshot['drive_id']];
    }

    static function digest(int $source,array $grant): string {
        return hash('sha256',wp_json_encode(['source'=>$source,'actor'=>$grant['actor'],'signoff'=>$grant['signoff_digest'],'pin'=>$grant['pin']]));
    }

    static function grant(int $source,int $project,$input,array $signoff) {
        $pin=self::pin($project,$input);
        if(is_wp_error($pin))return $pin;
        $grant=['pin'=>$pin,'actor'=>$signoff['actor'],'signoff_digest'=>$signoff['digest'],'at'=>gmdate('c')];
        $grant['digest']=self::digest($source,$grant);
        return $grant;
    }

    // Resolve metadata separately from downloading. Rechecks have no remote side effects.
    static function reference(array $source,array $recipient,int $project) {
        if(empty($recipient['data']['receive_artifacts']))return null;
        $grant=$source['data']['artifact_handoff']??null;
        if(($source['data']['type']??'')!=='objective'||!is_array($grant)||!empty($grant['revoked_at']))return null;
        if($source['state']!=='done'||(PLA_Workspace::scope($source)['project']??null)!==$project||
            !is_int($grant['actor']??null)||$grant['actor']!==($source['data']['signoff']['actor']??null)||
            !is_string($grant['signoff_digest']??null)||!hash_equals($source['data']['signoff']['digest']??'',$grant['signoff_digest'])||
            !is_array($grant['pin']??null)||!is_string($grant['digest']??null)||!hash_equals(self::digest($source['id'],$grant),$grant['digest']))
            return PLA_Core::err('Quyền bàn giao sản phẩm không còn nguyên vẹn.',409);
        $pin=self::pin($project,$grant['pin']);
        if(is_wp_error($pin))return $pin;
        if($pin!==$grant['pin'])return PLA_Core::err('Tham chiếu phiên bản Drive đã thay đổi.',409);
        $ref='artifact:'.$pin['artifact'].'@'.$pin['version'].'#'.$pin['sha256'];
        return ['source'=>$source['id'],'ref'=>$ref,'artifact'=>$pin['artifact'],'version'=>$pin['version'],'format'=>$pin['format'],
            'sha256'=>$pin['sha256'],'grant_digest'=>$grant['digest'],'recipient_R'=>$recipient['data']['raci']['R'][0]??0];
    }

    static function hydrate(array $dependencies,array $refs,int $project) {
        if(!$refs)return $dependencies;
        if(count($refs)>self::MAX_FILES)return PLA_Core::err('Tối đa hai tệp bàn giao cho mỗi tác vụ; chia nhỏ tác vụ.',422);
        $token=PLA_Core::google_token();
        if(is_wp_error($token))return $token;
        foreach($refs as $ref){
            $pin=self::pin($project,$ref);
            if(is_wp_error($pin))return $pin;
            $body=PLA_Core::request('https://www.googleapis.com/drive/v3/files/'.rawurlencode($pin['drive_id']).'?alt=media','GET',
                ['Authorization'=>'Bearer '.$token],null,10,false,self::MAX_BYTES+1);
            if(is_wp_error($body))return $body;
            if(!is_string($body)||strlen($body)>self::MAX_BYTES||!mb_check_encoding($body,'UTF-8')||!hash_equals($ref['sha256'],hash('sha256',$body)))
                return PLA_Core::err('Tệp bàn giao quá lớn, không phải UTF-8 hoặc sai checksum; không gửi AI.',422);
            foreach($dependencies as &$entry)if($entry['id']===$ref['source']){
                $entry['artifact_handoff']=['ref'=>$ref['ref'],'format'=>$ref['format'],'content'=>$body,'basis'=>'owner_approved_exact_drive_version'];
                break;
            }
            unset($entry);
        }
        return $dependencies;
    }

    static function revoke($request) {
        $id=(int)$request['id'];$input=$request->get_json_params()??[];
        if(($input['confirm']??null)!==true)return PLA_Core::err('Cần xác nhận thu hồi quyền bàn giao file.',422);
        return PLA_Workspace::locked('task:'.$id,fn()=>PLA_Workspace::transaction(function()use($id){
            $task=PLA_Core::get($id);
            if(!$task||$task['kind']!=='task'||($task['data']['type']??'')!=='objective'||$task['state']!=='done'||!PLA_Workspace::scope($task)||empty($task['data']['artifact_handoff']))
                return PLA_Core::err('Không tìm thấy quyền bàn giao file.',404);
            $data=$task['data'];if(!empty($data['artifact_handoff']['revoked_at']))return $task;
            $data['artifact_handoff']['revoked_at']=gmdate('c');$data['artifact_handoff']['revoked_by']=get_current_user_id();
            if(!PLA_Core::update($id,$data,'done')||!PLA_Workspace::audit('objective.artifact_handoff_revoked',$id,['digest'=>$data['artifact_handoff']['digest']]))return PLA_Workspace::write_error();
            return PLA_Core::get($id);
        }));
    }
}
add_action('rest_api_init',[PLA_Objective_Artifacts::class,'register']);
