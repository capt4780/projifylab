<?php
if (!defined('ABSPATH')) exit;

/** Project-scoped, read-only GitHub source and Actions evidence. No remote execution. */
final class PLA_GitHub_Studio {
    const TREE_LIMIT=2*1024*1024;
    static function register():void {
        PLA_Core::route('/github-snapshots','GET,POST',[self::class,'snapshots']);
        PLA_Core::route('/github-snapshots/(?P<id>\d+)/file','GET',[self::class,'file']);
        PLA_Core::route('/github-snapshots/(?P<id>\d+)/builds','GET,POST',[self::class,'builds']);
    }
    static function repo($v):bool {
        return is_string($v)&&strlen($v)<=180&&preg_match('~^[A-Za-z0-9][A-Za-z0-9-]{0,38}/[A-Za-z0-9_.-]{1,100}$~D',$v)&&
            !in_array(explode('/',$v)[1],['.','..'],true);
    }
    static function sha($v):bool{return is_string($v)&&preg_match('/^[a-f0-9]{40}$/D',$v)===1;}
    static function blob(string $bytes):string{return sha1('blob '.strlen($bytes)."\0".$bytes);}
    private static function token(array $restriction) {
        $t=PLA_Core::github_token($restriction);
        return is_wp_error($t)?$t:(is_string($t)&&$t!==''?$t:PLA_Core::err('GitHub không xác nhận token.',502));
    }
    private static function get(string $token,string $repo,string $suffix='',int $limit=262144) {
        if(!self::repo($repo))return PLA_Core::err('Repository không hợp lệ.',422);
        return PLA_Core::request('https://api.github.com/repos/'.$repo.$suffix,'GET',
            ['Authorization'=>'Bearer '.$token,'Accept'=>'application/vnd.github+json','User-Agent'=>'ProjifyLab','X-GitHub-Api-Version'=>'2022-11-28'],null,10,true,$limit);
    }
    static function target(int $id,int $project):?array {
        $n=PLA_Core::get($id);
        return $n&&$n['kind']==='github_snapshot'&&$n['parent']===$project&&$n['state']==='active'&&PLA_Advanced::project($project)?$n:null;
    }
    static function snapshots($r) {
        $x=$r->get_json_params()??[];$project=(int)($r->get_method()==='POST'?($x['project']??0):$r->get_param('project'));
        if(!PLA_Advanced::project($project))return PLA_Core::err('Dự án không khả dụng.',404);
        if($r->get_method()==='GET')return PLA_Workspace::visible_history('github_snapshot',$project,50);
        $repo=$x['repo']??null;$commit=$x['commit']??null;$paths=$x['paths']??null;$key=$x['request_key']??null;
        if(($x['confirm']??null)!==true||!self::repo($repo)||!self::sha($commit)||!is_array($paths)||!array_is_list($paths)||
            !is_string($key)||!wp_is_uuid($key,4))return PLA_Core::err('Cần repository, SHA commit đầy đủ, danh sách file và xác nhận chỉ đọc.',422);
        $probe=[];foreach($paths as $path)$probe[]=['path'=>$path,'content'=>''];
        $normalized=PLA_Developer_Studio::normalize($probe);if(is_wp_error($normalized))return $normalized;
        $paths=array_column($normalized,'path');
        if(PLA_Advanced::cfg()['paused'])return PLA_Core::err('Đang dừng thực thi.',409);
        return PLA_Workspace::locked('github-snapshot:'.$project,function()use($project,$repo,$commit,$paths,$key){
            global $wpdb;$table=PLA_Core::table();
            $old=PLA_Core::row($wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE parent=%d AND request_key=%s",$project,$key),ARRAY_A));
            if($wpdb->last_error)return PLA_Workspace::write_error();
            if($old){
                if($old['kind']!=='github_snapshot'||$old['state']!=='active'||strcasecmp($old['data']['repo'],$repo)!==0||
                    $old['data']['commit']!==$commit||array_column($old['data']['files'],'path')!==$paths)
                    return PLA_Core::err('Mã yêu cầu đã dùng cho dữ liệu khác.',409);
                return $old;
            }
            // First restrict token by name, then bind the returned immutable repository ID.
            $token=self::token(['repositories'=>[explode('/',$repo)[1]],'permissions'=>['contents'=>'read']]);if(is_wp_error($token))return $token;
            $info=self::get($token,$repo);if(is_wp_error($info))return $info;
            if(!is_array($info)||!is_int($info['id']??null)||$info['id']<1||!is_string($info['full_name']??null)||strcasecmp($info['full_name'],$repo)!==0)
                return PLA_Core::err('Không xác minh được repository.',409);
            $repo=$info['full_name'];$repo_id=$info['id'];
            $token=self::token(['repository_ids'=>[$repo_id],'permissions'=>['contents'=>'read']]);if(is_wp_error($token))return $token;
            $git=self::get($token,$repo,'/git/commits/'.$commit);if(is_wp_error($git))return $git;
            $tree=$git['tree']['sha']??null;
            if(($git['sha']??null)!==$commit||!self::sha($tree))return PLA_Core::err('GitHub không xác nhận commit nguồn.',409);
            $listing=self::get($token,$repo,'/git/trees/'.$tree.'?recursive=1',self::TREE_LIMIT);
            if(is_wp_error($listing))return $listing;
            if(!is_array($listing)||($listing['sha']??null)!==$tree||($listing['truncated']??null)!==false||!is_array($listing['tree']??null))
                return PLA_Core::err('Cây mã nguồn không đầy đủ hoặc vượt giới hạn. Không nhập một phần âm thầm.',422);
            $wanted=array_fill_keys($paths,true);$files=[];$total=0;
            foreach($listing['tree'] as $entry){
                if(!is_array($entry)||!is_string($entry['path']??null)||!isset($wanted[$entry['path']]))continue;
                $path=$entry['path'];
                if(isset($files[$path])||($entry['type']??'')!=='blob'||!in_array($entry['mode']??'',['100644','100755'],true)||
                    !self::sha($entry['sha']??null)||!is_int($entry['size']??null)||$entry['size']<0||$entry['size']>PLA_Developer_Studio::MAX_FILE)
                    return PLA_Core::err('File nguồn không hợp lệ, là symlink/submodule hoặc vượt giới hạn.',422);
                $total+=$entry['size'];if($total>PLA_Developer_Studio::MAX_TOTAL)return PLA_Core::err('Tổng dung lượng nguồn vượt giới hạn.',422);
                $files[$path]=['path'=>$path,'blob'=>$entry['sha'],'size'=>$entry['size'],'mode'=>$entry['mode']];
            }
            if(count($files)!==count($paths))return PLA_Core::err('Không tìm đủ file đã chọn tại commit này.',404);
            $files=array_map(fn($path)=>$files[$path],$paths);
            return PLA_Workspace::transaction(function()use($project,$repo,$repo_id,$commit,$tree,$files,$key){
                if(!PLA_Advanced::project($project))return PLA_Core::err('Dự án không còn hiệu lực.',409);
                $data=['repo'=>$repo,'repo_id'=>$repo_id,'commit'=>$commit,'tree'=>$tree,'files'=>$files,'verified_at'=>gmdate('c'),
                    'scope'=>'selected_source_files','owner'=>get_current_user_id()];
                $id=PLA_Core::create('github_snapshot',$project,$repo.' @ '.substr($commit,0,12),$data,'active',$key);
                if(!$id||!PLA_Workspace::audit('github.snapshot',$id,['repo_id'=>$repo_id,'commit'=>$commit,'files'=>count($files)]))return PLA_Workspace::write_error();
                return PLA_Core::get($id);
            });
        });
    }
    static function file($r) {
        $project=(int)$r->get_param('project');$snapshot=self::target((int)$r['id'],$project);
        if(!$snapshot)return PLA_Core::err('Không tìm thấy nguồn GitHub trong dự án.',404);
        $path=$r->get_param('path');$entry=null;
        foreach($snapshot['data']['files'] as $f)if($f['path']===$path){$entry=$f;break;}
        if(!$entry)return PLA_Core::err('File không nằm trong nguồn đã chọn.',404);
        $d=$snapshot['data'];$token=self::token(['repository_ids'=>[$d['repo_id']],'permissions'=>['contents'=>'read']]);
        if(is_wp_error($token))return $token;
        $r=self::get($token,$d['repo'],'/git/blobs/'.$entry['blob'],PLA_Developer_Studio::MAX_FILE*2+16384);
        if(is_wp_error($r))return $r;
        $bytes=($r['encoding']??'')==='base64'&&is_string($r['content']??null)?base64_decode($r['content'],true):false;
        if(!is_string($bytes)||($r['sha']??null)!==$entry['blob']||strlen($bytes)!==$entry['size']||self::blob($bytes)!==$entry['blob'])
            return PLA_Core::err('Nội dung GitHub không khớp Git blob.',409);
        $valid=PLA_Developer_Studio::normalize([['path'=>$entry['path'],'content'=>$bytes]]);
        if(is_wp_error($valid))return $valid;
        if(!self::target($snapshot['id'],$project))return PLA_Core::err('Phạm vi đã thay đổi.',409);
        return ['snapshot'=>$snapshot['id'],'commit'=>$d['commit'],'path'=>$entry['path'],'blob'=>$entry['blob'],'content'=>$bytes];
    }
    static function origin(int $snapshot,int $project,array $files) {
        if(!$snapshot)return null;
        $n=self::target($snapshot,$project);if(!$n)return PLA_Core::err('Nguồn GitHub không thuộc dự án.',404);
        $original=$n['data']['files'];$exact=count($files)===count($original);
        foreach($original as $i=>$f){
            if(!$exact||($files[$i]['path']??null)!==$f['path']||strlen($files[$i]['content'])!==$f['size']||
                self::blob($files[$i]['content'])!==$f['blob']){$exact=false;break;}
        }
        return ['snapshot'=>$snapshot,'repo'=>$n['data']['repo'],'repo_id'=>$n['data']['repo_id'],'commit'=>$n['data']['commit'],
            'exact_selected_files'=>$exact,'scope'=>'selected_files_not_entire_repository'];
    }
    // Discover only push runs belonging to this exact published candidate branch and SHA.
    static function discover_candidate_runs(array $snapshot,array $candidate) {
        $d=$snapshot['data'];
        if(!PLA_Source_Control::permitted_repo($candidate)||!preg_match('/^pla-candidate-[a-f0-9]{24}$/D',$candidate['branch']??'')||
            $d['repo']!==$candidate['repo']||$d['repo_id']!==$candidate['repo_id']||$d['commit']!==$candidate['commit'])
            return PLA_Core::err('Ứng viên không khớp nguồn build.',409);
        $token=self::token(['repository_ids'=>[$d['repo_id']],'permissions'=>['actions'=>'read']]);
        if(is_wp_error($token))return $token;
        $query=http_build_query(['head_sha'=>$d['commit'],'branch'=>$candidate['branch'],'event'=>'push','per_page'=>20],'','&',PHP_QUERY_RFC3986);
        $remote=self::get($token,$d['repo'],'/actions/runs?'.$query,524288);
        if(is_wp_error($remote))return $remote;
        if(!is_array($remote)||!is_int($remote['total_count']??null)||!is_array($remote['workflow_runs']??null)||
            count($remote['workflow_runs'])>20||$remote['total_count']<count($remote['workflow_runs']))return PLA_Core::err('Danh sách run không hợp lệ.',502);
        $runs=[];$seen=[];
        foreach($remote['workflow_runs'] as $run){
            $id=$run['id']??null;$path=$run['path']??null;
            if(!is_int($id)||$id<1||isset($seen[$id])||!is_string($path)||!preg_match('~^\.github/workflows/[A-Za-z0-9_.-]{1,120}\.ya?ml$~D',$path)||
                ($run['event']??null)!=='push'||($run['head_branch']??null)!==$candidate['branch'])
                return PLA_Core::err('Run không khớp nhánh hoặc workflow.',409);
            $e=self::run_evidence($run,$d,$id,$path);if(is_wp_error($e))return $e;
            $seen[$id]=true;$runs[]=$e;
        }
        if(!self::target($snapshot['id'],$snapshot['parent']))return PLA_Core::err('Phạm vi đã thay đổi.',409);
        return ['snapshot'=>$snapshot['id'],'branch'=>$candidate['branch'],'runs'=>$runs,'listing'=>$remote['total_count']>count($runs)?'partial':'complete'];
    }
    // Read job metadata for the exact failed attempt; never fetch raw log archives or follow redirects.
    static function failure_jobs(array $snap,array $b) {
        $d=$snap['data'];$run=$b['run_id'];$attempt=$b['run_attempt'];
        $token=self::token(['repository_ids'=>[$d['repo_id']],'permissions'=>['actions'=>'read']]);if(is_wp_error($token))return $token;
        $check=static function()use($token,$d,$b,$run,$attempt){
            $r=self::get($token,$d['repo'],'/actions/runs/'.$run);if(is_wp_error($r))return $r;
            $e=self::run_evidence($r,$d,$run,$b['workflow']);
            return !is_wp_error($e)&&$e['run_attempt']===$attempt&&$e['status']==='completed'&&$e['conclusion']==='failure'?true:PLA_Core::err('Lần chạy lỗi đã thay đổi; cập nhật bằng chứng.',409);
        };
        $before=$check();if(is_wp_error($before))return $before;
        $j=self::get($token,$d['repo'],'/actions/runs/'.$run.'/attempts/'.$attempt.'/jobs?per_page=30',524288);
        if(is_wp_error($j))return $j;
        if(!is_array($j)||!is_int($j['total_count']??null)||!is_array($j['jobs']??null)||count($j['jobs'])>30||$j['total_count']<count($j['jobs']))
            return PLA_Core::err('Metadata job không hợp lệ.',502);
        $out=[];$seen=[];$allowed=['failure','timed_out','cancelled','action_required','startup_failure'];
        foreach($j['jobs'] as $job){
            $id=$job['id']??null;
            if(!is_int($id)||$id<1||isset($seen[$id])||($job['run_id']??null)!==$run||($job['run_attempt']??null)!==$attempt||($job['head_sha']??null)!==$d['commit']||
                ($job['status']??null)!=='completed'||!is_string($job['name']??null)||!is_array($job['steps']??null)||count($job['steps'])>100)
                return PLA_Core::err('Job không khớp lần chạy lỗi.',409);
            $seen[$id]=true;
            if(!in_array($job['conclusion']??null,$allowed,true))continue;
            $steps=[];
            foreach($job['steps'] as $step)if(in_array($step['conclusion']??null,$allowed,true)){
                if(!is_int($step['number']??null)||!is_string($step['name']??null))return PLA_Core::err('Step lỗi không hợp lệ.',502);
                $steps[]=['number'=>$step['number'],'name'=>PLA_Core::text($step['name'],120),'conclusion'=>$step['conclusion']];
            }
            $out[]=['id'=>$id,'name'=>PLA_Core::text($job['name'],120),'conclusion'=>$job['conclusion'],'steps'=>$steps];
        }
        $after=$check();if(is_wp_error($after))return $after;
        if(strlen(wp_json_encode($out))>12000)return PLA_Core::err('Báo cáo lỗi lớn hơn giới hạn; chọn đoạn log thủ công.',422);
        return ['jobs'=>$out,'listing'=>$j['total_count']>count($j['jobs'])?'partial':'complete'];
    }
    static function builds($r) {
        $x=$r->get_json_params()??[];$project=(int)($r->get_method()==='POST'?($x['project']??0):$r->get_param('project'));
        $snapshot=self::target((int)$r['id'],$project);
        if(!$snapshot)return PLA_Core::err('Không tìm thấy nguồn GitHub trong dự án.',404);
        if($r->get_method()==='GET')return PLA_Workspace::visible_history('github_build',$snapshot['id'],30);
        $run=$x['run_id']??null;$workflow=$x['workflow']??null;
        if(($x['confirm']??null)!==true||!is_int($run)||$run<1||!is_string($workflow)||!preg_match('~^\.github/workflows/[A-Za-z0-9_.-]{1,120}\.ya?ml$~D',$workflow))
            return PLA_Core::err('Cần run ID, đường dẫn workflow và xác nhận chỉ đọc.',422);
        return PLA_Workspace::locked('github-build:'.$snapshot['id'].':'.$run,function()use($snapshot,$project,$run,$workflow){
            $d=$snapshot['data'];$token=self::token(['repository_ids'=>[$d['repo_id']],'permissions'=>['actions'=>'read']]);
            if(is_wp_error($token))return $token;
            $remote=self::get($token,$d['repo'],'/actions/runs/'.$run,262144);if(is_wp_error($remote))return $remote;
            $evidence=self::run_evidence($remote,$d,$run,$workflow);if(is_wp_error($evidence))return $evidence;
            $evidence['artifacts']=[];$evidence['artifact_listing']='not_checked';$evidence['artifact_scope']='run_not_attempt';
            if($evidence['status']==='completed'){
                $a=self::get($token,$d['repo'],'/actions/runs/'.$run.'/artifacts?per_page=30',524288);
                if(is_wp_error($a))return $a;
                $items=self::artifacts($a,$d,$run);
                if(is_wp_error($items))return $items;
                // A rerun can begin while listing artifacts; do not persist mixed observations.
                $again=self::get($token,$d['repo'],'/actions/runs/'.$run,262144);
                if(is_wp_error($again))return $again;
                $latest=self::run_evidence($again,$d,$run,$workflow);
                if(is_wp_error($latest))return $latest;
                foreach(['run_attempt','status','conclusion'] as $field)if($latest[$field]!==$evidence[$field])
                    return PLA_Core::err('Lần chạy thay đổi trong lúc đọc artifact. Kiểm tra lại.',409);
                $evidence['artifacts']=$items;$evidence['artifact_listing']=$a['total_count']>count($items)?'partial':'complete';
            }
            return PLA_Workspace::transaction(function()use($snapshot,$project,$run,$evidence){
                global $wpdb;$table=PLA_Core::table();
                if(!self::target($snapshot['id'],$project))return PLA_Core::err('Phạm vi đã đổi.',409);
                $key='github-run-'.$run;
                $old=PLA_Core::row($wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE parent=%d AND request_key=%s FOR UPDATE",$snapshot['id'],$key),ARRAY_A));
                if($wpdb->last_error)return PLA_Workspace::write_error();
                if($old){
                    if($old['kind']!=='github_build'||$old['data']['workflow']!==$evidence['workflow']||$old['data']['run_attempt']>$evidence['run_attempt']||($old['data']['run_attempt']===$evidence['run_attempt']&&$old['data']['status']==='completed'&&$evidence['status']!=='completed'))
                        return PLA_Core::err('Bằng chứng build không khớp lần chạy.',409);
                    // Keep archive history on re-observation; a new attempt becomes visible.
                    if(isset($old['data']['history_archive'])){
                        $evidence['history_archive']=$old['data']['history_archive'];
                        if(PLA_Workspace::history_archived($old)&&$old['data']['run_attempt']!==$evidence['run_attempt']){
                            $evidence['history_archive']=['archived'=>false,'revision'=>(int)$old['data']['history_archive']['revision']+1,
                                'at'=>gmdate('c'),'actor'=>get_current_user_id(),'reason'=>'New observed run attempt'];
                            if(!PLA_Workspace::audit('history.new_attempt',$old['id'],['attempt'=>$evidence['run_attempt']]))return PLA_Workspace::write_error();
                        }
                    }
                    $id=$old['id'];if(!PLA_Core::update($id,$evidence,'active'))return PLA_Workspace::write_error();
                }else{$id=PLA_Core::create('github_build',$snapshot['id'],'Actions #'.$run,$evidence,'active',$key);}
                if(!$id||!PLA_Workspace::audit('github.build_observed',$id,['run_id'=>$run,'attempt'=>$evidence['run_attempt'],'status'=>$evidence['status'],'conclusion'=>$evidence['conclusion']]))return PLA_Workspace::write_error();
                return PLA_Core::get($id);
            });
        });
    }
    static function run_evidence($remote,array $source,int $run,string $workflow) {
        if(!is_array($remote)||($remote['id']??null)!==$run||($remote['repository']['id']??null)!==$source['repo_id']||
            ($remote['head_repository']['id']??null)!==$source['repo_id']||($remote['repository']['full_name']??null)!==$source['repo']||
            ($remote['head_sha']??null)!==$source['commit']||($remote['path']??null)!==$workflow||
            (isset($source['source_branch'])&&(($remote['head_branch']??null)!==$source['source_branch']||($remote['event']??null)!==($source['source_event']??'push')))||
            !is_int($remote['run_attempt']??null)||$remote['run_attempt']<1||
            !in_array($remote['status']??null,['queued','in_progress','completed','requested','waiting','pending'],true))
            return PLA_Core::err('Lần chạy không khớp repository, commit hoặc workflow đã chọn.',409);
        $status=$remote['status'];$conclusion=$remote['conclusion']??null;
        if(($status!=='completed'&&$conclusion!==null)||($status==='completed'&&!in_array($conclusion,['success','failure','cancelled','skipped','timed_out','neutral','action_required','stale','startup_failure'],true)))
            return PLA_Core::err('Trạng thái Actions chưa xác minh được.',502);
        return ['repo'=>$source['repo'],'repo_id'=>$source['repo_id'],'commit'=>$source['commit'],'run_id'=>$run,'run_attempt'=>$remote['run_attempt'],
            'workflow'=>$workflow,'status'=>$status,'conclusion'=>$conclusion,'checked_at'=>gmdate('c'),
            'verification'=>'github_metadata_only','local_build'=>'not_executed','production'=>'blocked'];
    }
    static function artifacts($a,array $source,int $run) {
        if(!is_array($a)||!is_int($a['total_count']??null)||!is_array($a['artifacts']??null)||count($a['artifacts'])>30||
            $a['total_count']<count($a['artifacts']))return PLA_Core::err('Không đọc được danh sách artifact.',502);
        $out=[];$seen=[];
        foreach($a['artifacts'] as $item){
            $id=$item['id']??null;$link=$item['workflow_run']??[];
            if(!is_int($id)||$id<1||isset($seen[$id])||!is_string($item['name']??null)||!is_int($item['size_in_bytes']??null)||$item['size_in_bytes']<0||
                !is_bool($item['expired']??null)||($link['id']??null)!==$run||($link['repository_id']??null)!==$source['repo_id']||
                ($link['head_repository_id']??null)!==$source['repo_id']||($link['head_sha']??null)!==$source['commit'])
                return PLA_Core::err('Artifact không khớp nguồn build.',409);
            $seen[$id]=true;$digest=$item['digest']??null;
            $out[]=['id'=>$id,'name'=>PLA_Core::text($item['name'],200),'bytes'=>$item['size_in_bytes'],'expired'=>$item['expired'],
                'digest'=>is_string($digest)&&preg_match('/^sha256:[a-f0-9]{64}$/D',$digest)?$digest:null,'bytes_verified'=>false];
        }
        return $out;
    }
}
add_action('rest_api_init',[PLA_GitHub_Studio::class,'register']);
