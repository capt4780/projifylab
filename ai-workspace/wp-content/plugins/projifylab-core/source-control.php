<?php
if (!defined('ABSPATH')) exit;

/** Publish saved, selected source files into a new PRIVATE sandbox branch only.
 * Branch creation can trigger the repository's existing workflows. Never dispatch,
 * modify workflows, merge, update existing refs, deploy, or execute code locally.
 */
final class PLA_Source_Control {
    const PROTECTED_ID=1466104401;
    static function register():void {
        PLA_Core::route('/source-candidates','GET,POST',[self::class,'endpoint']);
        PLA_Core::route('/task-plan/(?P<id>\d+)/source-candidate','POST',[self::class,'from_task']);
        PLA_Core::route('/source-candidates/(?P<id>\d+)/runs','GET',[self::class,'runs']);
        PLA_Core::route('/source-candidates/(?P<id>\d+)/review','POST',[self::class,'review']);
        PLA_Core::route('/source-candidates/(?P<id>\d+)/reconcile','POST',[self::class,'reconcile']);
        PLA_Core::route('/source-candidates/(?P<id>\d+)/abandon','POST',[self::class,'abandon']);
    }
    static function target(int $id,int $project):?array {
        $n=PLA_Core::get($id);
        return $n&&$n['kind']==='source_candidate'&&$n['parent']===$project&&PLA_Advanced::project($project)?$n:null;
    }
    static function permitted_repo(array $d):bool {
        return PLA_GitHub_Studio::repo($d['repo']??null)&&
            preg_match('~-pla-sandbox$~iD',$d['repo'])===1&&
            strcasecmp($d['repo'],'capt4780/projifylab')!==0&&
            is_int($d['repo_id']??null)&&$d['repo_id']>0&&$d['repo_id']!==self::PROTECTED_ID;
    }
    static function safe_path(string $path):bool {
        // No workflow/config files, hidden paths, executables or package/build scripts.
        // Static website source only for this initial controlled publication flow.
        return preg_match('~\.(html|css|md|txt)$~iD',$path)===1&&
            !preg_match('~(?:^|/)[.]~',$path);
    }
    static function changes(array $snapshot,array $files) {
        $old=$snapshot['data']['files']??[];
        if(count($old)!==count($files)||array_column($old,'path')!==array_column($files,'path'))
            return PLA_Core::err('Phải giữ nguyên tập file đã chọn; chưa hỗ trợ thêm/xóa file GitHub.',422);
        $patch=[];$expected=[];
        foreach($files as $i=>$file){
            $f=$old[$i];
            if(!self::safe_path($file['path'])||($f['mode']??null)!=='100644'||!PLA_GitHub_Studio::sha($f['blob']??null))
                return PLA_Core::err('Chỉ hỗ trợ file HTML/CSS/MD/TXT thường. Chọn lại nguồn nếu thiếu mode.',422);
            $blob=PLA_GitHub_Studio::blob($file['content']);
            $expected[]=['path'=>$file['path'],'blob'=>$blob,'size'=>strlen($file['content']),'mode'=>'100644'];
            if($blob!==$f['blob'])$patch[]=['path'=>$file['path'],'mode'=>'100644','type'=>'blob','content'=>$file['content']];
        }
        if(!$patch)return PLA_Core::err('Phiên bản chưa có thay đổi so với nguồn GitHub.',422);
        return ['patch'=>$patch,'expected'=>$expected,'changed'=>array_column($patch,'path')];
    }
    static function describe(array $n):array {
        if($n['state']==='awaiting_approval')$n['data']['approval_digest']=self::digest($n['data']);
        if(self::can_abandon($n))$n['data']['abandon_digest']=self::abandon_digest($n);
        return $n;
    }
    private static function can_abandon(array $n):bool {
        return $n['state']==='interrupted'&&in_array($n['data']['stage']??null,['tree','verify','commit'],true)&&
            empty($n['data']['approval'])&&empty($n['data']['published_snapshot']);
    }
    private static function abandon_digest(array $n):string {
        return hash('sha256',wp_json_encode([$n['id'],$n['parent'],$n['state'],$n['data']]));
    }
    // A pre-ref interruption may leave unreachable Git objects; never replay or delete them.
    static function abandon($r) {
        $x=$r->get_json_params()??[];$id=(int)$r['id'];$project=(int)($x['project']??0);
        $reason=PLA_Core::text($x['reason']??'',400);
        if(($x['confirm']??null)!==true||!$reason||!is_string($x['digest']??null))return PLA_Core::err('Cần xác nhận, lý do và bản đối soát ứng viên.',422);
        return PLA_Workspace::locked('source:'.$id,fn()=>PLA_Workspace::transaction(function()use($id,$project,$x,$reason){
            $n=self::target($id,$project);
            if(!$n||!self::can_abandon($n)||!hash_equals(self::abandon_digest($n),$x['digest']))return PLA_Core::err('Không thể đóng ứng viên; trạng thái đã đổi hoặc cần đối soát nhánh.',409);
            $d=$n['data'];$d['abandoned']=['reason'=>$reason,'actor'=>get_current_user_id(),'at'=>gmdate('c'),'stage'=>$d['stage'],'remote_objects'=>'not_reconciled'];
            if(!PLA_Core::update($id,$d,'failed')||!PLA_Workspace::audit('source.abandoned',$id,['stage'=>$d['stage'],'reason'=>$reason]))return PLA_Workspace::write_error();
            return PLA_Core::get($id);
        }));
    }
    static function digest(array $d):string {
        $parts=[$d['project'],$d['bundle'],$d['version'],$d['bundle_sha'],$d['snapshot'],$d['repo'],$d['repo_id'],
            $d['base'],$d['base_tree'],$d['tree'],$d['commit'],$d['branch'],$d['expected']];
        if(isset($d['task_origin']))$parts[]=$d['task_origin'];
        if(!empty($d['lifecycle_revision']))$parts[]=$d['lifecycle_revision'];
        return hash('sha256',wp_json_encode($parts));
    }
    static function endpoint($r) {
        $x=$r->get_json_params()??[];$project=(int)($r->get_method()==='POST'?($x['project']??0):$r->get_param('project'));
        if(!PLA_Advanced::project($project))return PLA_Core::err('Dự án không khả dụng.',404);
        if($r->get_method()==='GET')return array_map([self::class,'describe'],PLA_Workspace::visible_history('source_candidate',$project,30));
        $bundle=$x['bundle']??null;$version=$x['version']??null;$key=$x['request_key']??null;
        if(($x['confirm']??null)!==true||!is_int($bundle)||!is_int($version)||$version<1||!is_string($key)||!wp_is_uuid($key,4))
            return PLA_Core::err('Cần phiên bản đã lưu và xác nhận tạo Git object trên sandbox riêng tư.',422);
        $life=$x['base_lifecycle']??0;
        if(!is_int($life)||$life<0)return PLA_Core::err('Phiên bản vòng đời không hợp lệ.',422);
        return self::prepare($project,$bundle,$version,$key,null,$life);
    }
    static function prepare(int $project,int $bundle,int $version,string $key,?array $origin_task=null,int $life=0) {
        // Use the same lock as code writes and lifecycle changes, before the source queue lock.
        return PLA_Workspace::locked('code-bundle:'.$project,fn()=>self::prepare_locked($project,$bundle,$version,$key,$origin_task,$life));
    }
    private static function prepare_locked(int $project,int $bundle,int $version,string $key,?array $origin_task,int $life) {
        if(PLA_Advanced::cfg()['paused'])return PLA_Core::err('Đang dừng thực thi.',409);
        $node=PLA_Developer_Studio::target($bundle,$project);$v=null;
        if(!$node||($node['data']['lifecycle_revision']??0)!==$life)return PLA_Core::err('Gói mã đã đổi vòng đời; cần xác nhận lại.',409);
        foreach($node['data']['versions']??[] as $entry)if($entry['version']===$version){$v=$entry;break;}
        $origin=$v['github_origin']??null;$snapshot=is_array($origin)?PLA_GitHub_Studio::target((int)$origin['snapshot'],$project):null;
        if(!$v||!$snapshot||!self::permitted_repo($snapshot['data'])||$origin['commit']!==$snapshot['data']['commit']||
            $origin['repo_id']!==$snapshot['data']['repo_id']||!empty($origin['exact_selected_files']))
            return PLA_Core::err('Cần phiên bản đã chỉnh sửa có nguồn GitHub từ repo riêng tư tên kết thúc -pla-sandbox. Repo chính bị chặn.',422);
        $s=$snapshot['data'];
        foreach($s['files'] as $f)if(!self::safe_path($f['path'])||($f['mode']??null)!=='100644')
            return PLA_Core::err('Nguồn phải là file HTML/CSS/MD/TXT thường, không workflow. Chọn lại snapshot.',422);
        return PLA_Workspace::locked('source-queue:'.$project,fn()=>PLA_Workspace::transaction(function()use($project,$bundle,$version,$key,$v,$snapshot,$s,$origin_task,$life){
            global $wpdb;$table=PLA_Core::table();
            $old=PLA_Core::row($wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE parent=%d AND request_key=%s",$project,$key),ARRAY_A));
            if($wpdb->last_error)return PLA_Workspace::write_error();
            if($old){
                if($old['kind']!=='source_candidate'||$old['data']['bundle']!==$bundle||$old['data']['version']!==$version||$old['data']['bundle_sha']!==$v['sha256']||($old['data']['task_origin']??null)!==$origin_task||($old['data']['lifecycle_revision']??0)!==$life)
                    return PLA_Core::err('Mã yêu cầu đã dùng cho phiên bản khác.',409);
                return self::describe($old);
            }
            if($wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE kind='source_candidate' AND parent=%d AND state IN ('queued','running','awaiting_approval') LIMIT 1",$project)))
                return PLA_Core::err('Dự án đang có ứng viên chưa hoàn tất.',409);
            $d=['project'=>$project,'bundle'=>$bundle,'version'=>$version,'bundle_sha'=>$v['sha256'],'snapshot'=>$snapshot['id'],
                'repo'=>$s['repo'],'repo_id'=>$s['repo_id'],'base'=>$s['commit'],'base_tree'=>$s['tree'],
                'branch'=>'pla-candidate-'.substr(hash('sha256',get_option('pla_install_uuid').':'.$project.':'.$key),0,24),
                'stage'=>'tree','consent_by'=>get_current_user_id(),'consent_at'=>gmdate('c'),'production'=>'blocked'];
            if($life)$d['lifecycle_revision']=$life;
            if($origin_task){
                $d['task_origin']=$origin_task;
                if(!self::task_valid($d))return PLA_Core::err('Nghiệm thu hoặc kết quả mã nguồn không còn khớp.',409);
            }
            $id=PLA_Core::create('source_candidate',$project,'Source candidate v'.$version,$d,'queued',$key);
            if(!$id||!PLA_Workspace::audit('source.queued',$id,['bundle'=>$bundle,'version'=>$version,'sha256'=>$v['sha256']]))return PLA_Workspace::write_error();
            PLA_Workspace::wake();return PLA_Core::get($id);
        }));
    }
    // The owner can prepare only the exact verified, signed-off AI output, never an arbitrary revision.
    static function task_origin(array $task):?array {
        $d=$task['data'];$result=$d['tool_result']??[];
        if($task['kind']!=='task'||($d['type']??'')!=='objective'||$task['state']!=='done'||($d['stage']??'')!=='complete'||
            ($d['gate']??'')!=='passed_objective_checks'||($d['tool_proposal']['name']??'')!==PLA_Objective_Tools::EDIT||
            !is_int($result['bundle']??null)||!is_int($result['version']??null)||!preg_match('/^[a-f0-9]{64}$/D',$result['sha256']??'')||
            ($result['sha256']??null)!==($d['tool_proposal']['content_sha256']??'')||
            ($result['bundle']??null)!==($d['tool_proposal']['target']['bundle']??0)||
            ($result['version']??0)!==($d['tool_proposal']['target']['version']??0)+1||
            empty($d['signoff']['actor'])||!hash_equals(PLA_Objective_Tasks::signoff_digest($task['id'],$d),$d['signoff']['digest']??'')||
            !hash_equals(PLA_Objective_Tools::digest($task['id'],$d),$d['tool_approval']['digest']??'')||
            is_wp_error(PLA_Objective_Tasks::validate_execution($task)))return null;
        $origin=['task'=>$task['id'],'signoff'=>$d['signoff']['digest'],'tool_approval'=>$d['tool_approval']['digest']];
        if(!empty($d['repair']))$origin['repair_depth']=$d['repair']['report']['depth'];
        return $origin;
    }
    static function task_valid(array $d):bool {
        if(!isset($d['task_origin']))return true;
        $task=PLA_Core::get($d['task_origin']['task']);
        if(!$task||self::task_origin($task)!==$d['task_origin'])return false;
        $r=$task['data']['tool_result'];
        return $task['data']['project']===$d['project']&&$r['bundle']===$d['bundle']&&$r['version']===$d['version']&&$r['sha256']===$d['bundle_sha'];
    }
    static function from_task($r) {
        $x=$r->get_json_params()??[];$id=(int)$r['id'];
        if(($x['confirm']??null)!==true)return PLA_Core::err('Cần xác nhận tạo Git object riêng, chưa tạo nhánh.',422);
        $task=PLA_Core::get($id);$origin=$task?self::task_origin($task):null;
        if(!$origin||($x['project']??null)!==$task['data']['project']||($x['signoff']??null)!==$origin['signoff'])
            return PLA_Core::err('Cần kết quả sửa mã đã nghiệm thu đúng dự án.',409);
        $out=$task['data']['tool_result'];
        // Deterministic UUID per signed output: retries cannot prepare duplicate candidates.
        $h=hash('sha256','pla-task-source:'.get_option('pla_install_uuid').':'.$id.':'.$origin['signoff'].':'.$origin['tool_approval']);
        $key=substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);
        return self::prepare($task['data']['project'],$out['bundle'],$out['version'],$key,$origin,$task['data']['code_pin']['lifecycle_revision']??0);
    }
    static function runs($r) {
        $id=(int)$r['id'];$project=(int)$r->get_param('project');$n=self::target($id,$project);
        if(!$n||$n['state']!=='published'||!self::permitted_repo($n['data']))return PLA_Core::err('Chưa có nhánh sandbox xác minh.',409);
        $d=$n['data'];$snapshot=PLA_GitHub_Studio::target($d['published_snapshot'],$project);
        if(!$snapshot||$snapshot['data']['commit']!==$d['commit']||$snapshot['data']['repo_id']!==$d['repo_id']||
            ($snapshot['data']['source_candidate']??null)!==$id)return PLA_Core::err('Snapshot không khớp ứng viên.',409);
        return PLA_GitHub_Studio::discover_candidate_runs($snapshot,$d);
    }
    static function api(array $d,string $token,string $path='',string $method='GET',?array $body=null,int $limit=262144) {
        if(!self::permitted_repo($d))return PLA_Core::err('Repository không được phép.',403);
        return PLA_Core::request('https://api.github.com/repos/'.$d['repo'].$path,$method,
            ['Authorization'=>'Bearer '.$token,'Accept'=>'application/vnd.github+json','User-Agent'=>'ProjifyLab','Content-Type'=>'application/json','X-GitHub-Api-Version'=>'2022-11-28'],
            $body===null?null:wp_json_encode($body),10,true,$limit);
    }
    static function sandbox(array $d,bool $write) {
        if(!self::permitted_repo($d))return PLA_Core::err('Repository không được phép.',403);
        $token=PLA_Core::github_token(['repository_ids'=>[$d['repo_id']],'permissions'=>['contents'=>$write?'write':'read']]);
        if(is_wp_error($token))return $token;
        if(!is_string($token)||!$token)return PLA_Core::err('Không xác nhận token.',502);
        $info=self::api($d,$token);
        if(is_wp_error($info))return $info;
        if(!is_array($info)||($info['id']??null)!==$d['repo_id']||($info['full_name']??null)!==$d['repo']||
            ($info['private']??null)!==true||($info['visibility']??null)!=='private'||($info['fork']??null)!==false||
            ($info['archived']??null)!==false||($info['disabled']??null)!==false)
            return PLA_Core::err('Repository phải là sandbox riêng tư, độc lập, đang hoạt động.',403);
        return $token;
    }
    static function source(array $d) {
        $snap=PLA_GitHub_Studio::target($d['snapshot'],$d['project']);$bundle=PLA_Developer_Studio::target($d['bundle'],$d['project']);
        if(!$snap||!$bundle||($bundle['data']['lifecycle_revision']??0)!==($d['lifecycle_revision']??0)||$snap['data']['repo_id']!==$d['repo_id']||$snap['data']['commit']!==$d['base']||$snap['data']['tree']!==$d['base_tree'])
            return PLA_Core::err('Nguồn hoặc phạm vi đã thay đổi.',409);
        $loaded=PLA_Developer_Studio::load($bundle,$d['version']);if(is_wp_error($loaded))return $loaded;
        if(!hash_equals($d['bundle_sha'],$loaded['sha256']))return PLA_Core::err('Checksum phiên bản đã thay đổi.',409);
        return self::changes($snap,$loaded['files']);
    }
    // Compare all non-directory entries; no path outside the approved patch may differ.
    static function tree_entries($r,string $sha) {
        if(!is_array($r)||($r['sha']??null)!==$sha||($r['truncated']??null)!==false||!is_array($r['tree']??null))
            return PLA_Core::err('Cây Git không đầy đủ.',422);
        $entries=[];
        foreach($r['tree'] as $f){
            if(!is_array($f)||!is_string($f['path']??null)||!PLA_GitHub_Studio::sha($f['sha']??null)||!is_string($f['mode']??null)||!is_string($f['type']??null))
                return PLA_Core::err('Cấu trúc tree không hợp lệ.',422);
            if($f['type']==='tree')continue;
            if(isset($entries[$f['path']]))return PLA_Core::err('Tree có đường dẫn trùng.',422);
            $entries[$f['path']]=[$f['mode'],$f['type'],$f['sha']];
        }
        ksort($entries,SORT_STRING);return $entries;
    }
    static function verify_tree(array $d,string $token) {
        $base=self::api($d,$token,'/git/trees/'.$d['base_tree'].'?recursive=1','GET',null,PLA_GitHub_Studio::TREE_LIMIT);
        if(is_wp_error($base))return $base;
        $expected=self::tree_entries($base,$d['base_tree']);if(is_wp_error($expected))return $expected;
        foreach($d['expected'] as $entry){
            if(!isset($expected[$entry['path']])||$expected[$entry['path']][0]!=='100644'||$expected[$entry['path']][1]!=='blob')
                return PLA_Core::err('File không thuộc tree nguồn.',409);
            $expected[$entry['path']]=['100644','blob',$entry['blob']];
        }
        $new=self::api($d,$token,'/git/trees/'.$d['tree'].'?recursive=1','GET',null,PLA_GitHub_Studio::TREE_LIMIT);
        if(is_wp_error($new))return $new;
        $actual=self::tree_entries($new,$d['tree']);if(is_wp_error($actual))return $actual;
        return $actual===$expected?true:PLA_Core::err('Tree ứng viên có thay đổi ngoài phạm vi.',409);
    }
    static function publish_record(int $id,array $d) {
        return PLA_Workspace::transaction(function()use($id,$d){
            if(!self::target($id,$d['project']))return PLA_Core::err('Dự án không còn hiệu lực.',409);
            $snapshot=PLA_Core::create('github_snapshot',$d['project'],$d['repo'].' @ '.substr($d['commit'],0,12),
                ['repo'=>$d['repo'],'repo_id'=>$d['repo_id'],'commit'=>$d['commit'],'tree'=>$d['tree'],'files'=>$d['expected'],
                 'verified_at'=>gmdate('c'),'scope'=>'selected_source_files','source_candidate'=>$id,'source_branch'=>$d['branch'],'source_event'=>'push','owner'=>$d['consent_by']]);
            if(!$snapshot)return PLA_Workspace::write_error();
            $d['published_snapshot']=$snapshot;$d['stage']='published';$d['published_at']=gmdate('c');
            unset($d['error']);
            if(!PLA_Core::update($id,$d,'published')||!PLA_Workspace::audit('source.published',$id,['commit'=>$d['commit'],'branch'=>$d['branch'],'snapshot'=>$snapshot]))
                return PLA_Workspace::write_error();
            return PLA_Core::get($id);
        });
    }
    static function step(int $id):void {
        PLA_Workspace::locked('source:'.$id,function()use($id){
            $n=PLA_Core::get($id);
            if(!$n||$n['kind']!=='source_candidate'||$n['state']!=='queued'||PLA_Advanced::cfg()['paused'])return;
            $d=$n['data'];$stage=$d['stage'];
            if(!self::target($id,$d['project'])||!self::task_valid($d)||!self::permitted_repo($d)||!preg_match('/^pla-candidate-[a-f0-9]{24}$/D',$d['branch'])||empty($d['consent_by'])){
                $d['error']='Phạm vi hoặc quyền đã mất hiệu lực.';PLA_Core::update($id,$d,'failed');return;
            }
            if(!PLA_Core::update($id,$d,'running'))return;
            $state='queued';$result=true;
            try {
                // Revalidate privacy, repository ID and token scope on each remote stage.
                $token=self::sandbox($d,in_array($stage,['tree','commit','ref'],true));
                if(is_wp_error($token))$result=$token;
                else switch($stage){
                    case 'tree':
                        $patch=self::source($d);if(is_wp_error($patch)){$result=$patch;break;}
                        if(!self::target($id,$d['project'])||!self::task_valid($d)||PLA_Advanced::cfg()['paused']){$result=PLA_Core::err('Quyền thực thi đã đổi.',409);break;}
                        $r=self::api($d,$token,'/git/trees','POST',['base_tree'=>$d['base_tree'],'tree'=>$patch['patch']]);
                        if(is_wp_error($r)){$result=$r;break;}
                        if(!PLA_GitHub_Studio::sha($r['sha']??null)){$result=PLA_Core::err('Chưa xác nhận tree.',502);break;}
                        $d['tree']=$r['sha'];$d['expected']=$patch['expected'];$d['changed']=$patch['changed'];$d['stage']='verify';break;
                    case 'verify':
                        $result=self::verify_tree($d,$token);
                        if(!is_wp_error($result))$d['stage']='commit';break;
                    case 'commit':
                        if(!self::target($id,$d['project'])||!self::task_valid($d)||PLA_Advanced::cfg()['paused']){$result=PLA_Core::err('Quyền thực thi đã đổi.',409);break;}
                        $r=self::api($d,$token,'/git/commits','POST',['message'=>'ProjifyLab: reviewed source candidate v'.$d['version'],'tree'=>$d['tree'],'parents'=>[$d['base']]]);
                        if(is_wp_error($r)){$result=$r;break;}
                        if(!PLA_GitHub_Studio::sha($r['sha']??null)||($r['tree']['sha']??null)!==$d['tree']||array_column($r['parents']??[],'sha')!==[$d['base']]){
                            $result=PLA_Core::err('Commit không khớp tree và parent.',409);break;}
                        $d['commit']=$r['sha'];$d['stage']='ref';$state='awaiting_approval';break;
                    case 'ref':
                        if(($d['approval']['action']??null)!=='publish'||!hash_equals(self::digest($d),$d['approval']['digest']??'')){
                            $result=PLA_Core::err('Chưa duyệt đúng SHA ứng viên.',403);break;}
                        if(!self::target($id,$d['project'])||!self::task_valid($d)||PLA_Advanced::cfg()['paused']){
                            $result=PLA_Core::err('Phạm vi hoặc quyền thực thi đã thay đổi.',409);break;}
                        $r=self::api($d,$token,'/git/refs','POST',['ref'=>'refs/heads/'.$d['branch'],'sha'=>$d['commit']]);
                        if(is_wp_error($r)){$result=$r;break;}
                        if(($r['ref']??null)!=='refs/heads/'.$d['branch']||($r['object']['sha']??null)!==$d['commit']){
                            $result=PLA_Core::err('Nhánh chưa xác nhận đúng SHA.',409);break;}
                        $result=self::publish_record($id,$d);
                        if(!is_wp_error($result))return;
                        break;
                    default:$result=PLA_Core::err('Checkpoint không hợp lệ.',422);
                }
            }catch(Throwable $e){$result=PLA_Core::err('Lỗi checkpoint nguồn.',502);}
            if(is_wp_error($result)){
                $d['error']=$result->get_error_message();$state=in_array($stage,['tree','commit','ref'],true)?'interrupted':'failed';
            }
            PLA_Workspace::transaction(function()use($id,$d,$state,$stage){
                return PLA_Core::update($id,$d,$state)&&PLA_Workspace::audit('source.checkpoint',$id,['stage'=>$stage,'state'=>$state])?true:PLA_Workspace::write_error();
            });
        });
    }
    static function review($r) {
        $x=$r->get_json_params()??[];$id=(int)$r['id'];$project=(int)($x['project']??0);
        return PLA_Workspace::locked('source:'.$id,fn()=>PLA_Workspace::transaction(function()use($x,$id,$project){
            $n=self::target($id,$project);
            if(!$n||$n['state']!=='awaiting_approval')return PLA_Core::err('Ứng viên không chờ duyệt.',409);
            $d=$n['data'];$action=$x['action']??null;
            if(($x['confirm']??null)!==true||!is_string($x['digest']??null)||!hash_equals(self::digest($d),$x['digest'])||!in_array($action,['publish','reject'],true))
                return PLA_Core::err('Cần xác nhận đúng digest ứng viên.',409);
            if($action==='publish'&&(($x['sandbox_confirmed']??null)!==true||PLA_Advanced::cfg()['paused']||!self::task_valid($d)))
                return PLA_Core::err('Xác nhận sandbox không có dữ liệu, secret hay luồng Production và cho phép workflow push hiện có chạy.',422);
            $d['approval']=['action'=>$action,'digest'=>$x['digest'],'actor'=>get_current_user_id(),'at'=>gmdate('c')];
            $state=$action==='publish'?'queued':'rejected';
            if(!PLA_Core::update($id,$d,$state)||!PLA_Workspace::audit('source.review',$id,['action'=>$action,'commit'=>$d['commit']]))return PLA_Workspace::write_error();
            if($state==='queued')PLA_Workspace::wake();
            return PLA_Core::get($id);
        }));
    }
    static function reconcile($r) {
        $x=$r->get_json_params()??[];$id=(int)$r['id'];$project=(int)($x['project']??0);
        return PLA_Workspace::locked('source:'.$id,function()use($id,$project){
            $n=self::target($id,$project);
            if(!$n||$n['state']!=='interrupted'||($n['data']['stage']??'')!=='ref')return PLA_Core::err('Chỉ đối soát ref chưa xác nhận.',409);
            $d=$n['data'];
            if(($d['approval']['action']??null)!=='publish'||!hash_equals(self::digest($d),$d['approval']['digest']??''))return PLA_Core::err('Thiếu duyệt ref.',403);
            $token=self::sandbox($d,false);if(is_wp_error($token))return $token;
            $v=self::api($d,$token,'/git/ref/heads/'.$d['branch']);if(is_wp_error($v))return $v;
            if(($v['ref']??null)!=='refs/heads/'.$d['branch']||($v['object']['sha']??null)!==$d['commit'])return PLA_Core::err('Nhánh không khớp SHA; không ghi đè.',409);
            return self::publish_record($id,$d);
        });
    }
    static function tick():bool {
        global $wpdb;$table=PLA_Core::table();
        $stale=$wpdb->get_col($wpdb->prepare("SELECT id FROM $table WHERE kind='source_candidate' AND state='running' AND updated<%s ORDER BY id LIMIT 5",gmdate('Y-m-d H:i:s',time()-600)));
        foreach($stale?:[] as $id)PLA_Workspace::locked('source:'.(int)$id,function()use($id){
            $n=PLA_Core::get($id);if(!$n||$n['state']!=='running'||strtotime($n['updated'].' UTC')>=time()-600)return;
            $d=$n['data'];$d['error']='Worker gián đoạn, không tự phát lại.';PLA_Core::update($id,$d,'interrupted');
        });
        $id=(int)$wpdb->get_var("SELECT id FROM $table WHERE kind='source_candidate' AND state='queued' ORDER BY updated,id LIMIT 1");
        if(!$id)return false;
        self::step($id);return true;
    }
}
add_action('rest_api_init',[PLA_Source_Control::class,'register']);
