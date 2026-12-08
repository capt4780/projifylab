<?php
if (!defined('ABSPATH')) exit;

/** Source bundles are data, never executable files on the WordPress host. */
final class PLA_Developer_Studio {
    const MAX_FILES=20;
    const MAX_FILE=131072;
    const MAX_TOTAL=524288;
    const MAX_JSON=1100000;
    const MAX_REVISIONS=30;
    static function register():void {
        PLA_Core::route('/code-bundles','GET,POST',[self::class,'endpoint']);
        PLA_Core::route('/code-bundles/(?P<id>\d+)','GET,POST',[self::class,'bundle']);
        PLA_Core::route('/code-bundles/(?P<id>\d+)/revisions','GET',[self::class,'revisions']);
        PLA_Core::route('/code-revisions/(?P<id>\d+)/resolve','POST',[self::class,'resolve_revision']);
        PLA_Core::route('/code-bundles/(?P<id>\d+)/zip','GET',[self::class,'zip']);
    }
    static function normalize($files) {
        if(!is_array($files)||!array_is_list($files)||!count($files)||count($files)>self::MAX_FILES)
            return PLA_Core::err('Cần 1–20 tệp mã nguồn.',422);
        $seen=[];$total=0;$out=[];
        foreach($files as $file){
            if(!is_array($file))return PLA_Core::err('Cấu trúc file không hợp lệ.',422);
            $path=$file['path']??null;$content=$file['content']??null;
            if(!is_string($path)||strlen($path)>180||!preg_match('~^[A-Za-z0-9_][A-Za-z0-9_.-]*(?:/[A-Za-z0-9_][A-Za-z0-9_.-]*){0,7}$~D',$path)||
                !is_string($content)||strlen($content)>self::MAX_FILE||!mb_check_encoding($content,'UTF-8')||str_contains($content,"\0"))
                return PLA_Core::err('Đường dẫn hoặc nội dung tệp không hợp lệ (UTF-8, tối đa 128 KiB/tệp).',422);
            foreach(explode('/',$path) as $part){
                if(str_ends_with($part,'.')||preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i',$part))
                    return PLA_Core::err('Tên tệp không an toàn khi giải nén.',422);
            }
            $key=strtolower($path);
            foreach($seen as $other=>$_)if($key===$other||str_starts_with($key,$other.'/')||str_starts_with($other,$key.'/'))
                return PLA_Core::err('Tên tệp bị trùng hoặc xung đột thư mục.',422);
            $seen[$key]=true;$total+=strlen($content);
            if($total>self::MAX_TOTAL)return PLA_Core::err('Tổng mã nguồn vượt 512 KiB.',422);
            $out[]=['path'=>$path,'content'=>$content];
        }
        usort($out,fn($a,$b)=>strcmp($a['path'],$b['path']));
        return $out;
    }
    static function payload(array $files):string {
        return wp_json_encode(['format'=>'projifylab.source.v1','files'=>$files],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    static function target(int $id,int $project) {
        $n=PLA_Core::get($id);
        return $n&&$n['kind']==='code_bundle'&&$n['parent']===$project&&$n['state']==='active'&&PLA_Advanced::project($project)?$n:null;
    }
    static function endpoint($r) {
        $project=(int)$r->get_param('project');
        if($r->get_method()==='POST')$project=(int)($r->get_json_params()['project']??0);
        if(!PLA_Advanced::project($project))return PLA_Core::err('Dự án không khả dụng.',404);
        if($r->get_method()==='GET'){
            global $wpdb;$table=PLA_Core::table();
            $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE kind='code_bundle' AND parent=%d AND state='active' ORDER BY id DESC LIMIT 50",$project),ARRAY_A);
            if($wpdb->last_error)return PLA_Workspace::write_error();
            return array_map([PLA_Core::class,'row'],$rows?:[]);
        }
        return self::save($project,0,$r->get_json_params()??[]);
    }
    static function bundle($r) {
        $id=(int)$r['id'];$x=$r->get_json_params()??[];
        $project=(int)($r->get_method()==='POST'?($x['project']??0):$r->get_param('project'));
        $n=self::target($id,$project);if(!$n)return PLA_Core::err('Không tìm thấy gói mã trong dự án.',404);
        if($r->get_method()==='POST')return self::save($project,$id,$x);
        return self::load($n,(int)$r->get_param('version'));
    }
    static function load(array $n,int $version=0) {
        $v=null;$version=$version?:$n['data']['version'];
        if($version<1)return PLA_Core::err('Chưa có phiên bản xác minh.',404);
        foreach($n['data']['versions']??[] as $entry)if($entry['version']===$version){$v=$entry;break;}
        if(!$v||!preg_match('/^[a-f0-9]{64}$/D',$v['sha256']??''))return PLA_Core::err('Phiên bản chưa được xác minh.',404);
        $token=PLA_Core::google_token();if(is_wp_error($token))return $token;
        $raw=self::read($token,$v['drive_id']);if(is_wp_error($raw))return $raw;
        if(!is_string($raw)||strlen($raw)>self::MAX_JSON||!hash_equals($v['sha256'],hash('sha256',$raw)))return PLA_Core::err('Mã nguồn Drive không khớp checksum.',409);
        $doc=json_decode($raw,true);
        if(($doc['format']??null)!=='projifylab.source.v1')return PLA_Core::err('Định dạng gói không hợp lệ.',422);
        $files=self::normalize($doc['files']??null);
        if(is_wp_error($files)||self::payload($files)!==$raw)return PLA_Core::err('Nội dung gói không hợp lệ.',422);
        $fresh=self::target($n['id'],$n['parent']);
        if(!$fresh||($fresh['data']['lifecycle_revision']??0)!==($n['data']['lifecycle_revision']??0))return PLA_Core::err('Phạm vi đã thay đổi.',409);
        return ['bundle'=>$n,'version'=>$version,'sha256'=>$v['sha256'],'files'=>$files];
    }
    private static function read(string $token,string $file) {
        return PLA_Core::request('https://www.googleapis.com/drive/v3/files/'.rawurlencode($file).'?alt=media','GET',['Authorization'=>'Bearer '.$token],null,15,false,self::MAX_JSON+1);
    }
    static function save(int $project,int $id,array $x,?callable $authorize=null,bool $read_only=false) {
        $title=PLA_Core::text($x['title']??'',180);$key=$x['request_key']??null;$base=$x['base_version']??null;
        if(!$title||!is_string($key)||!wp_is_uuid($key,4)||!is_int($base)||$base<0||(!$id&&$base!==0))
            return PLA_Core::err('Cần tên, mã yêu cầu và phiên bản gốc hợp lệ.',422);
        $life=$x['base_lifecycle']??0;
        if(!is_int($life)||$life<0||(!$id&&$life!==0))return PLA_Core::err('Phiên bản vòng đời không hợp lệ.',422);
        $restore=$x['restore_version']??0;$snapshot=$x['source_snapshot']??0;
        if(!is_int($snapshot)||$snapshot<0||($restore&&$snapshot))return PLA_Core::err('Nguồn GitHub không hợp lệ.',422);
        if(!is_int($restore)||$restore<0||($restore&&(!$id||$restore>=$base||($x['confirm']??null)!==true)))
            return PLA_Core::err('Chọn phiên bản cũ và xác nhận khôi phục.',422);
        return PLA_Workspace::locked('code-bundle:'.$project,function()use($project,$id,$title,$key,$base,$life,$restore,$snapshot,$x,$authorize,$read_only){
            global $wpdb;$table=PLA_Core::table();
            $scope=PLA_Advanced::project($project);if(!$scope)return PLA_Core::err('Dự án không khả dụng.',404);
            $node=$id?self::target($id,$project):null;
            if($id&&!$node)return PLA_Core::err('Sai phạm vi gói mã.',404);
            if(!$id){
                $old=PLA_Core::row($wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE parent=%d AND request_key=%s",$project,$key),ARRAY_A));
                if($wpdb->last_error)return PLA_Workspace::write_error();
                if($old){
                    if($old['kind']!=='code_bundle'||$old['state']!=='active')return PLA_Core::err('Mã yêu cầu đã được sử dụng.',409);
                    $node=$old;$id=$old['id'];
                }
            }
            if($node&&($node['data']['lifecycle_revision']??0)!==$life)return PLA_Core::err('Gói mã đã lưu trữ hoặc khôi phục. Mở lại gói mã.',409);
            if($restore){$loaded=self::load($node,$restore);if(is_wp_error($loaded))return $loaded;$files=$loaded['files'];}
            else $files=self::normalize($x['files']??null);
            if(is_wp_error($files))return $files;
            $raw=self::payload($files);if(strlen($raw)>self::MAX_JSON)return PLA_Core::err('JSON gói vượt giới hạn.',422);
            $sha=hash('sha256',$raw);
            $origin=PLA_GitHub_Studio::origin($snapshot,$project,$files);if(is_wp_error($origin))return $origin;
            if($restore)foreach($node['data']['versions'] as $prior)if($prior['version']===$restore){$origin=$prior['github_origin']??null;break;}
            if($node){
                foreach($node['data']['versions']??[] as $v)if(($v['request_key']??'')===$key){
                    if($v['sha256']!==$sha||$v['version']!==$base+1||($v['title']??'')!==$title||($v['restored_from']??0)!==$restore||($v['github_origin']??null)!==$origin)
                        return PLA_Core::err('Mã yêu cầu đã dùng cho dữ liệu khác.',409);
                    if($read_only||$authorize){$verified=self::load($node,$v['version']);if(is_wp_error($verified))return $verified;}
                    return $node;
                }
                if($node['data']['version']!==$base)return PLA_Core::err('Có phiên bản mới. Mở lại gói mã.',409);
            }
            if($base>=self::MAX_REVISIONS)return PLA_Core::err('Gói đạt 30 phiên bản; tạo gói mới để tiếp tục.',409);
            // Reserve a durable local index before any remote write, so a timed-out upload
            // can be reconciled by its exact Drive ID on an explicit retry.
            if($authorize&&!$authorize())return PLA_Core::err('Quyền tạo gói mã không còn hiệu lực.',403);
            if(!$node){
                if($read_only)return PLA_Core::err('Chưa có gói mã để đối soát.',409);
                $id=PLA_Core::create('code_bundle',$project,$title,['version'=>0,'versions'=>[]],'active',$key);
                if(!$id)return PLA_Workspace::write_error();
                $node=PLA_Core::get($id);
            }
            $rev=PLA_Core::row($wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE parent=%d AND request_key=%s",$id,$key),ARRAY_A));
            if($wpdb->last_error)return PLA_Workspace::write_error();
            $intent=['base'=>$base,'title'=>$title,'sha256'=>$sha,'restored_from'=>$restore,'request_key'=>$key,'github_origin'=>$origin];
            if($rev){
                if($rev['kind']!=='code_revision'||$rev['state']!=='pending'||($rev['data']['intent']??null)!==$intent)
                    return PLA_Core::err('Lần lưu trước không khớp yêu cầu.',409);
            }else{
                if($read_only)return PLA_Core::err('Chưa có phiên bản để đối soát.',409);
                $rid=PLA_Core::create('code_revision',$id,'v'.($base+1),['intent'=>$intent],'pending',$key);
                if(!$rid)return PLA_Workspace::write_error();
                $rev=PLA_Core::get($rid);
            }
            $token=PLA_Core::google_token();if(is_wp_error($token))return $token;
            $meta=$rev['data'];
            if(empty($meta['drive_id'])){
                if($read_only)return PLA_Core::err('Chưa có Drive ID; không tạo lại.',409);
                $folder=PLA_Core::drive_folder($token,$scope[1],$scope[0],$authorize);if(is_wp_error($folder))return $folder;
                $ids=PLA_Core::drive($token,'drive/v3/files/generateIds?count=1&space=drive');
                if(is_wp_error($ids))return $ids;
                $file=$ids['ids'][0]??null;
                if(!is_string($file)||!preg_match('/^[A-Za-z0-9_-]{1,200}$/D',$file))return PLA_Core::err('Drive không cấp ID hợp lệ.',502);
                $meta['drive_id']=$file;$meta['folder']=$folder;
                if(!PLA_Core::update($rev['id'],$meta))return PLA_Workspace::write_error();
            }
            $file=$meta['drive_id'];$remote=self::read($token,$file);
            if(is_wp_error($remote)&&($remote->get_error_data()['remote_status']??null)===404){
                if($read_only)return $remote;
                if($authorize&&!$authorize())return PLA_Core::err('Quyền ghi mã đã bị thu hồi.',403);
                $uploaded=PLA_Core::drive_file($token,'SRC-'.$id.'-v'.($base+1).'.json','application/json',$raw,$meta['folder'],'',$file);
                if(is_wp_error($uploaded)&&empty($uploaded->get_error_data()['uncertain'])&&($uploaded->get_error_data()['remote_status']??null)!==409)return $uploaded;
                $remote=self::read($token,$file);
            }
            if(is_wp_error($remote))return $remote;
            if(!is_string($remote)||!hash_equals($sha,hash('sha256',$remote)))return PLA_Core::err('Drive không xác nhận đúng nội dung; chưa tạo phiên bản.',409);
            return PLA_Workspace::transaction(function()use($id,$project,$base,$life,$title,$rev,$meta,$file,$sha,$key,$restore,$files,$origin){
                $fresh=PLA_Core::get_for_update($id);
                if(!$fresh||$fresh['kind']!=='code_bundle'||$fresh['state']!=='active'||$fresh['parent']!==$project||!PLA_Advanced::project($project)||$fresh['data']['version']!==$base||($fresh['data']['lifecycle_revision']??0)!==$life)
                    return PLA_Core::err('Phạm vi hoặc phiên bản đã đổi.',409);
                $data=$fresh['data'];$data['version']=$base+1;$data['file_count']=count($files);
                $data['versions'][]=['version'=>$base+1,'drive_id'=>$file,'sha256'=>$sha,'title'=>$title,'request_key'=>$key,'restored_from'=>$restore,'github_origin'=>$origin,'verified_at'=>gmdate('c')];
                if(!PLA_Core::update($id,$data,'active',$title)||!PLA_Core::update($rev['id'],$meta,'active')||
                    !PLA_Workspace::audit('code_bundle.verified',$id,['version'=>$base+1,'sha256'=>$sha,'restored_from'=>$restore]))return PLA_Workspace::write_error();
                return PLA_Core::get($id);
            });
        });
    }
    private static function revision_summary(array $n):array {
        return ['id'=>$n['id'],'state'=>$n['state'],'title'=>$n['title'],'intent'=>$n['data']['intent']??null,'drive_id'=>$n['data']['drive_id']??null,
            'resolution'=>$n['data']['resolution']??null,'digest'=>hash('sha256',wp_json_encode([$n['id'],$n['parent'],$n['state'],$n['data']]))];
    }
    static function revisions($r) {
        global $wpdb;$id=(int)$r['id'];$project=(int)$r->get_param('project');
        if(!self::target($id,$project))return PLA_Core::err('Không tìm thấy gói mã.',404);
        $before=max(0,(int)$r->get_param('before'));$table=PLA_Core::table();
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE parent=%d AND kind='code_revision' AND (%d=0 OR id<%d) ORDER BY id DESC LIMIT 51",$id,$before,$before),ARRAY_A);
        if(!is_array($rows))return PLA_Workspace::write_error();
        $items=array_map(fn($r)=>self::revision_summary(PLA_Core::row($r)),array_slice($rows,0,50));
        return ['items'=>$items,'next'=>count($rows)>50?end($items)['id']:null];
    }
    static function resolve_revision($r) {
        $id=(int)$r['id'];$x=$r->get_json_params()??[];$project=(int)($x['project']??0);$action=$x['action']??null;$digest=$x['digest']??null;
        $reason=is_string($x['reason']??null)?PLA_Core::text($x['reason'],400):'';
        if(!in_array($action,['reconcile','abandon'],true)||!$reason||($x['confirm']??null)!==true||!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest))return PLA_Core::err('Cần xác nhận, lý do và đối soát đúng phiên bản.',422);
        return PLA_Workspace::locked('code-bundle:'.$project,function()use($id,$project,$action,$digest,$reason){
            $rev=PLA_Core::get($id);$bundle=$rev&&$rev['kind']==='code_revision'?self::target($rev['parent'],$project):null;
            if(!$bundle)return PLA_Core::err('Sai phạm vi phiên bản.',404);
            if($rev['state']!=='pending'||!hash_equals(self::revision_summary($rev)['digest'],$digest))return PLA_Core::err('Phiên bản đã thay đổi.',409);
            $meta=$rev['data'];$intent=$meta['intent']??[];$file=$meta['drive_id']??null;
            if(!is_int($intent['base']??null)||!is_string($intent['title']??null)||!is_string($intent['request_key']??null)||!wp_is_uuid($intent['request_key'],4)||!preg_match('/^[a-f0-9]{64}$/D',$intent['sha256']??''))return PLA_Core::err('Thiếu bằng chứng phiên bản.',409);
            $files=null;$remote_status='not_dispatched';
            if($file!==null){
                if(!is_string($file)||!preg_match('/^[A-Za-z0-9_-]{1,200}$/D',$file))return PLA_Core::err('Drive ID không hợp lệ.',409);
                $token=PLA_Core::google_token();if(is_wp_error($token))return $token;
                $raw=self::read($token,$file);
                if(is_wp_error($raw)){
                    if($action!=='abandon'||($raw->get_error_data()['remote_status']??null)!==404)return $raw;
                    $remote_status='not_found_or_not_accessible';
                }else{
                    if(!is_string($raw)||strlen($raw)>self::MAX_JSON||!hash_equals($intent['sha256'],hash('sha256',$raw)))return PLA_Core::err('Drive không khớp checksum; không đóng hoặc ghi đè.',409);
                    if($action==='abandon')return PLA_Core::err('Drive đã có đúng dữ liệu; chọn đối soát, không bỏ qua.',409);
                    $doc=json_decode($raw,true);$files=self::normalize($doc['files']??null);
                    if(is_wp_error($files)||self::payload($files)!==$raw)return PLA_Core::err('Nội dung gói không đúng chuẩn.',409);
                    $remote_status='verified';
                }
            }
            if($action==='reconcile'&&$files===null)return PLA_Core::err('Chưa có dữ liệu Drive đã xác minh.',409);
            return PLA_Workspace::transaction(function()use($id,$project,$bundle,$digest,$action,$reason,$meta,$intent,$file,$files,$remote_status){
                $fresh=PLA_Core::get_for_update($bundle['id']);$rev=PLA_Core::get_for_update($id);
                if(!$fresh||!self::target($fresh['id'],$project)||!$rev||$rev['state']!=='pending'||!hash_equals(self::revision_summary($rev)['digest'],$digest))return PLA_Core::err('Phạm vi hoặc phiên bản đã đổi.',409);
                $meta['resolution']=['action'=>$action,'remote_status'=>$remote_status,'reason'=>$reason,'actor'=>get_current_user_id(),'at'=>gmdate('c'),'remote_deleted'=>false];
                if($action==='reconcile'){
                    $base=$intent['base'];$data=$fresh['data'];
                    if($base<0||$base>=self::MAX_REVISIONS||($data['version']??null)!==$base)return PLA_Core::err('Không được đối soát đè lên phiên bản mới.',409);
                    $data['version']=$base+1;$data['file_count']=count($files);
                    $data['versions'][]=['version'=>$base+1,'drive_id'=>$file,'sha256'=>$intent['sha256'],'title'=>$intent['title'],'request_key'=>$intent['request_key'],'restored_from'=>$intent['restored_from']??0,'github_origin'=>$intent['github_origin']??null,'verified_at'=>gmdate('c')];
                    if(!PLA_Core::update($fresh['id'],$data,'active',$intent['title']))return PLA_Workspace::write_error();
                }
                if(!PLA_Core::update($id,$meta,$action==='reconcile'?'active':'abandoned')||!PLA_Workspace::audit('code_revision.'.$action,$id,$meta['resolution']))return PLA_Workspace::write_error();
                return self::revision_summary(PLA_Core::get($id));
            });
        });
    }

    static function zip($r) {
        $n=self::target((int)$r['id'],(int)$r->get_param('project'));if(!$n)return PLA_Core::err('Không tìm thấy gói mã.',404);
        if(!class_exists('ZipArchive'))return PLA_Core::err('Hosting thiếu ZipArchive.',503);
        $loaded=self::load($n,(int)$r->get_param('version'));if(is_wp_error($loaded))return $loaded;
        if(!function_exists('wp_tempnam'))require_once ABSPATH.'wp-admin/includes/file.php';
        $tmp=wp_tempnam('pla-source.zip');if(!$tmp)return PLA_Core::err('Không tạo được tệp tạm.',503);
        try{
            $zip=new ZipArchive();
            if($zip->open($tmp,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)return PLA_Core::err('Không tạo được ZIP.',503);
            foreach($loaded['files'] as $f)if(!$zip->addFromString($f['path'],$f['content'])){$zip->close();return PLA_Core::err('Không thêm được tệp ZIP.',503);}
            if(!$zip->close())return PLA_Core::err('Không đóng được ZIP.',503);
            $raw=file_get_contents($tmp);
            if(!is_string($raw)||strlen($raw)>self::MAX_JSON)return PLA_Core::err('ZIP vượt giới hạn.',503);
            return ['filename'=>'source-'.$n['id'].'-v'.$loaded['version'].'.zip','base64'=>base64_encode($raw),'sha256'=>hash('sha256',$raw),'version'=>$loaded['version']];
        }finally{@unlink($tmp);}
    }
}
add_action('rest_api_init',[PLA_Developer_Studio::class,'register']);
