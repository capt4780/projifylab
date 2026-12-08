<?php
if (!defined('ABSPATH')) exit;

/** Fixed repository, read-only CI evidence and explicit staging authorization.
 * No execution, merge, production write or privilege escalation is available here.
 */
final class PLA_Self_Development {
    const REPO='capt4780/projifylab';
    const BRANCH='projifylab-ai-workspace';
    const WORKFLOW='.github/workflows/ai-workspace-ci.yml';
    static function register():void {
        PLA_Core::route('/release-candidates','GET,POST',[self::class,'endpoint']);
        PLA_Core::route('/release-candidates/(?P<id>\d+)/review','POST',[self::class,'review']);
    }
    static function hash(array $data):string {
        return hash('sha256',wp_json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
    }
    static function describe(array $record):array {
        return ['id'=>$record['id'],'state'=>$record['state'],'data'=>$record['data'],'digest'=>self::hash($record['data'])];
    }
    static function verify_run(array $run,array $artifacts,int $run_id,string $sha,int $now,string $branch=self::BRANCH) {
        if(($branch!==self::BRANCH&&!preg_match('/^projifylab-rd-[a-f0-9]{24}$/D',$branch))||!preg_match('/^[a-f0-9]{40}$/D',$sha)||$run_id<1||($run['id']??null)!==$run_id||
            ($run['repository']['full_name']??'')!==self::REPO||($run['head_repository']['full_name']??'')!==self::REPO||
            ($run['path']??'')!==self::WORKFLOW||($run['head_branch']??'')!==$branch||
            ($run['head_sha']??'')!==$sha||($run['status']??'')!=='completed'||($run['conclusion']??'')!=='success'||
            !in_array($run['event']??'',['push','workflow_dispatch'],true)||!is_int($run['run_attempt']??null)||$run['run_attempt']<1)
            return PLA_Core::err('CI không khớp đúng repository, nhánh, SHA hoặc chưa thành công.',409);
        $name='projifylab-ci-'.$sha;
        $matches=array_values(array_filter($artifacts,fn($item)=>is_array($item)&&($item['name']??'')===$name));
        if(count($matches)!==1)return PLA_Core::err('Không xác nhận được duy nhất một gói CI.',409);
        $artifact=$matches[0];$link=$artifact['workflow_run']??[];
        $expiry=strtotime($artifact['expires_at']??'');
        if(!is_int($artifact['id']??null)||$artifact['id']<1||($artifact['expired']??null)!==false||
            !$expiry||$expiry<=$now||!is_string($artifact['digest']??null)||!preg_match('/^sha256:[a-f0-9]{64}$/D',$artifact['digest'])||
            ($link['id']??null)!==$run_id||($link['head_sha']??'')!==$sha||($link['head_branch']??'')!==$branch||
            !is_int($run['repository']['id']??null)||($link['repository_id']??null)!==$run['repository']['id']||
            ($link['head_repository_id']??null)!==$run['repository']['id']||
            !is_int($artifact['size_in_bytes']??null)||$artifact['size_in_bytes']<1||$artifact['size_in_bytes']>64*1024*1024)
            return PLA_Core::err('Gói CI đã hết hạn, thiếu checksum hoặc không khớp lần chạy.',409);
        return ['repo'=>self::REPO,'branch'=>$branch,'workflow'=>self::WORKFLOW,'sha'=>$sha,
            'run_id'=>$run_id,'run_attempt'=>$run['run_attempt'],'artifact_id'=>$artifact['id'],'artifact_name'=>$name,
            'archive_digest'=>$artifact['digest'],'size_in_bytes'=>$artifact['size_in_bytes'],'expires_at'=>gmdate('c',$expiry),
            'verification'=>'github_metadata_only','scope'=>'staging_review_only'];
    }
    static function evidence(int $run_id,string $sha,string $branch=self::BRANCH) {
        if($run_id<1||!preg_match('/^[a-f0-9]{40}$/D',$sha))return PLA_Core::err('Cần run ID và SHA đầy đủ.',422);
        $token=PLA_Core::github_token();if(is_wp_error($token))return $token;
        $base='repos/'.self::REPO.'/actions/runs/'.$run_id;
        $run=PLA_Core::gh($token,$base);if(is_wp_error($run))return $run;
        $artifacts=PLA_Core::gh($token,$base.'/artifacts?per_page=100');if(is_wp_error($artifacts))return $artifacts;
        if(!is_array($run)||!is_array($artifacts['artifacts']??null)||($artifacts['total_count']??101)>100)
            return PLA_Core::err('Không đọc đủ dữ liệu CI.',502);
        return self::verify_run($run,$artifacts['artifacts'],$run_id,$sha,time(),$branch);
    }
    static function endpoint($request) {
        if($request->get_method()==='GET')return array_map([self::class,'describe'],PLA_Workspace::visible_history('release_candidate',0,30));
        $x=$request->get_json_params()??[];
        $sha=$x['sha']??null;$run=$x['run_id']??null;$proposal=(int)($x['proposal']??0);
        if(!is_string($sha)||!is_int($run)||($x['confirm']??null)!==true)return PLA_Core::err('Cần xác nhận kiểm tra ứng viên cập nhật.',422);
        if($proposal){
            $p=PLA_Core::get($proposal);
            if(!$p||$p['kind']!=='proposal'||$p['parent']!==0||$p['state']!=='approved'||PLA_Workspace::history_archived($p))
                return PLA_Core::err('Đề xuất hệ thống chưa được phê duyệt.',409);
        }
        $rd=(int)($x['rd_draft']??0);$branch=self::BRANCH;
        if($rd){$draft=PLA_Core::get($rd);if(!$draft||$draft['kind']!=='rd_draft'||$draft['parent']!==0||$draft['state']!=='published'||PLA_Workspace::history_archived($draft)||($draft['data']['commit']??'')!==$sha)return PLA_Core::err('Nhánh R&D chưa được xác nhận đúng commit.',409);$branch=$draft['data']['branch'];}
        $evidence=self::evidence($run,$sha,$branch);if(is_wp_error($evidence))return $evidence;
        return PLA_Workspace::locked('release-candidates',fn()=>PLA_Workspace::transaction(function()use($evidence,$proposal,$rd){
            if($proposal){$p=PLA_Core::get($proposal);if(!$p||$p['kind']!=='proposal'||$p['parent']!==0||$p['state']!=='approved'||PLA_Workspace::history_archived($p))return PLA_Core::err('Đề xuất không còn khả dụng.',409);}
            if($rd){$draft=PLA_Core::get($rd);if(!$draft||$draft['kind']!=='rd_draft'||$draft['parent']!==0||$draft['state']!=='published'||PLA_Workspace::history_archived($draft)||($draft['data']['commit']??'')!==$evidence['sha'])return PLA_Core::err('Bản R&D không còn khả dụng.',409);}
            $data=$evidence+['proposal'=>$proposal,'rd_draft'=>$rd,'production'=>'blocked','live_acceptance'=>'not_verified'];
            foreach(PLA_Core::rows('release_candidate',0,100) as $old)
                if($old['state']==='pending'&&self::hash($old['data'])===self::hash($data))return self::describe($old);
            $id=PLA_Core::create('release_candidate',0,'CI candidate '.substr($data['sha'],0,12),$data,'pending');
            if(!$id||!PLA_Workspace::audit('release.candidate',$id,['sha'=>$data['sha'],'archive_digest'=>$data['archive_digest']]))return PLA_Workspace::write_error();
            return self::describe(PLA_Core::get($id));
        }));
    }
    static function review($request) {
        $id=(int)$request['id'];$x=$request->get_json_params()??[];
        $decision=$x['decision']??'';$reason=PLA_Core::text($x['reason']??'',1000);
        if(!in_array($decision,['approve_staging','reject'],true)||!$reason||($x['confirm']??null)!==true)
            return PLA_Core::err('Chỉ cho phép duyệt đánh giá staging hoặc từ chối, có lý do.',422);
        $candidate=PLA_Core::get($id);
        if(!$candidate||$candidate['kind']!=='release_candidate'||$candidate['parent']!==0||$candidate['state']!=='pending')
            return PLA_Core::err('Ứng viên không còn chờ duyệt.',409);
        $d=$candidate['data'];
        if(!is_string($x['digest']??null)||!hash_equals(self::hash($d),$x['digest']))return PLA_Core::err('Ứng viên đã thay đổi.',409);
        // Recheck the actual GitHub evidence: approval cannot float to a rerun or replacement archive.
        if($decision==='approve_staging'){
            $fresh=self::evidence($d['run_id'],$d['sha'],$d['branch']??self::BRANCH);if(is_wp_error($fresh))return $fresh;
            if(!hash_equals(self::hash(array_intersect_key($d,$fresh)),self::hash($fresh)))return PLA_Core::err('Bằng chứng CI đã thay đổi. Tạo ứng viên mới.',409);
        }
        return PLA_Workspace::locked('release:'.$id,fn()=>PLA_Workspace::transaction(function()use($id,$x,$decision,$reason){
            $node=PLA_Core::get_for_update($id);
            if(!$node||$node['kind']!=='release_candidate'||$node['state']!=='pending'||!hash_equals(self::hash($node['data']),$x['digest']))
                return PLA_Core::err('Ứng viên đã được xử lý hoặc thay đổi.',409);
            $data=$node['data'];
            if($decision==='approve_staging'&&strtotime($data['expires_at'])<=time())return PLA_Core::err('Gói CI hết hạn.',409);
            $data['approval']=['decision'=>$decision,'reason'=>$reason,'actor'=>get_current_user_id(),
                'candidate_digest'=>$x['digest'],'at'=>gmdate('c'),'scope'=>'staging_review_only'];
            $state=$decision==='approve_staging'?'staging_approved':'rejected';
            if(!PLA_Core::update($id,$data,$state)||!PLA_Workspace::audit('release.'.$state,$id,['sha'=>$data['sha'],'digest'=>$x['digest']]))return PLA_Workspace::write_error();
            return self::describe(PLA_Core::get($id));
        }));
    }
}
add_action('rest_api_init',[PLA_Self_Development::class,'register']);
