<?php
if (!defined('ABSPATH')) exit;

/** Bounded R&D prototype. AI chooses integer design tokens, never executable code.
 * Each worker checkpoint performs one remote stage. No merge, release, deploy,
 * arbitrary repo, arbitrary file path, or workflow write is accepted.
 */
final class PLA_RD_Drafts {
    const PATH='ai-workspace/wp-content/themes/projifylab/assets/app.css';
    const TOKENS=['card_padding'=>['.card','padding',16,24],'button_height'=>['.btn','min-height',42,48],'row_gap'=>['.row','gap',8,14]];
    const MAX_SOURCE=98304;
    static function register():void {
        PLA_Core::route('/rd-drafts','GET,POST',[self::class,'endpoint']);
        PLA_Core::route('/rd-drafts/(?P<id>\d+)/reconcile','POST',[self::class,'reconcile']);
    }
    static function sha($v):bool{return is_string($v)&&preg_match('/^[a-f0-9]{40}$/D',$v)===1;}
    static function blob(string $content):string{return sha1('blob '.strlen($content)."\0".$content);}
    static function token_pattern(string $selector):string{return '~(?<![\w.-])'.preg_quote($selector,'~').'\{([^{}]*)\}~';}
    static function decl_pattern(string $property):string{return '~(?<![\w-])'.preg_quote($property,'~').':([0-9]+)px(?=;|$)~';}
    // Explicit stable markers identify base tokens, not responsive or grouped overrides.
    static function locate(string $source,string $sel,string $prop) {
        $key=null;
        foreach(self::TOKENS as $name=>[$selector,$property])if($sel===$selector&&$prop===$property)$key=$name;
        if($key===null)return null;
        $marker='/*pla-rd:'.$key.'*/';
        if(substr_count($source,$marker)!==1)return null;
        $pattern='~'.preg_quote($marker.$prop.':','~').'([0-9]+)px(?=;|\})~';
        if(!preg_match($pattern,$source,$value,PREG_OFFSET_CAPTURE))return null;
        return ['value'=>$value[1][0],'offset'=>$value[1][1]];
    }
    static function values(string $source) {
        if(strlen($source)>self::MAX_SOURCE||!mb_check_encoding($source,'UTF-8'))return PLA_Core::err('CSS nguồn vượt giới hạn.',422);
        $out=[];
        foreach(self::TOKENS as $key=>[$sel,$prop,$lo,$hi]){
            $value=self::locate($source,$sel,$prop);
            if(!$value)return PLA_Core::err('Token giao diện nguồn không tồn tại hoặc không duy nhất.',422);
            $out[$key]=(int)$value['value'];
        }
        return $out;
    }
    static function transform(string $source,array $changes) {
        $old=self::values($source);if(is_wp_error($old))return $old;
        if(!$changes||array_diff(array_keys($changes),array_keys(self::TOKENS)))return PLA_Core::err('AI chỉ được đề xuất token cho phép.',422);
        foreach($changes as $key=>$n){
            [$sel,$prop,$lo,$hi]=self::TOKENS[$key];
            if(!is_int($n)||$n<$lo||$n>$hi)return PLA_Core::err('Token phải là số nguyên trong khoảng cho phép.',422);
            $value=self::locate($source,$sel,$prop);
            if(!$value)return PLA_Core::err('Token không duy nhất.',422);
            $source=substr_replace($source,(string)$n,$value['offset'],strlen($value['value']));
        }
        if(self::values($source)===$old)return PLA_Core::err('Không có thay đổi token.',422);
        return $source;
    }
    static function describe(array $record):array {
        $d=$record['data'];
        unset($d['source']);
        return ['id'=>$record['id'],'state'=>$record['state'],'data'=>$d];
    }
    static function endpoint($r) {
        if($r->get_method()==='GET')return array_map([self::class,'describe'],PLA_Workspace::visible_history('rd_draft',0,30));
        $x=$r->get_json_params()??[];$brief=PLA_Core::text($x['brief']??'',1500);$key=$x['request_key']??'';
        if(!$brief||!is_string($key)||!wp_is_uuid($key,4)||($x['confirm']??null)!==true)
            return PLA_Core::err('Cần brief kỹ thuật và xác nhận gọi AI, tạo nhánh thử nghiệm công khai.',422);
        if(PLA_Advanced::cfg()['paused']||!PLA_Core::secret('openrouter_key')||!PLA_Core::secret('github_key'))
            return PLA_Core::err('Cần bật thực thi và kết nối OpenRouter/GitHub App.',409);
        $result=PLA_Workspace::locked('rd-queue',fn()=>PLA_Workspace::transaction(function()use($brief,$key){
            global $wpdb;$table=PLA_Core::table();
            $old=PLA_Core::row($wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE parent=0 AND request_key=%s",$key),ARRAY_A));
            if($wpdb->last_error)return PLA_Workspace::write_error();
            if($old){
                if($old['kind']!=='rd_draft'||$old['data']['brief']!==$brief)return PLA_Core::err('Mã yêu cầu đã dùng cho nội dung khác.',409);
                if(PLA_Workspace::history_archived($old))return PLA_Core::err('Yêu cầu R&D đã lưu trữ, không chạy lại.',409);
                return self::describe($old);
            }
            $active=$wpdb->get_var("SELECT id FROM $table WHERE kind='rd_draft' AND state IN ('queued','running') LIMIT 1");
            if($wpdb->last_error)return PLA_Workspace::write_error();
            if($active)return PLA_Core::err('Một tác vụ R&D đang chạy.',409);
            $data=['brief'=>$brief,'stage'=>'base','branch'=>'projifylab-rd-'.substr(hash('sha256',get_option('pla_install_uuid').':'.$key),0,24),
                'scope'=>'numeric_css_tokens_only','production'=>'blocked','consent_by'=>get_current_user_id(),'consent_at'=>gmdate('c')];
            $id=PLA_Core::create('rd_draft',0,'R&D UI draft',$data,'queued',$key);
            if(!$id||!PLA_Workspace::audit('rd.queued',$id,['scope'=>$data['scope']]))return PLA_Workspace::write_error();
            return self::describe(PLA_Core::get($id));
        }));
        if(!is_wp_error($result))PLA_Workspace::wake();
        return $result;
    }
    static function api(string $path,string $method='GET',?array $body=null) {
        // Use a fresh repository-restricted installation token. Never store or send it to AI.
        $token=PLA_Core::github_token(['repositories'=>['projifylab'],'permissions'=>['contents'=>$method==='GET'?'read':'write']]);
        if(is_wp_error($token))return $token;
        return PLA_Core::request('https://api.github.com/repos/'.PLA_Self_Development::REPO.'/'.$path,$method,
            ['Authorization'=>'Bearer '.$token,'Accept'=>'application/vnd.github+json','User-Agent'=>'ProjifyLab','Content-Type'=>'application/json','X-GitHub-Api-Version'=>'2022-11-28'],
            $body===null?null:wp_json_encode($body),12,true,512*1024);
    }
    static function step(int $id):void {
        PLA_Workspace::locked('rd:'.$id,function()use($id){
            $node=PLA_Core::get($id);
            if(!$node||$node['kind']!=='rd_draft'||$node['parent']!==0||$node['state']!=='queued'||PLA_Advanced::cfg()['paused'])return;
            $d=$node['data'];$stage=$d['stage']??'';
            if(!preg_match('/^projifylab-rd-[a-f0-9]{24}$/D',$d['branch']??'')||empty($d['consent_by'])||($d['scope']??'')!=='numeric_css_tokens_only')return;
            if(!PLA_Core::update($id,$d,'running'))return;
            $state='queued';$result=true;
            try{
                switch($stage){
                    case 'base':
                        $r=self::api('branches/'.PLA_Self_Development::BRANCH);
                        if(is_wp_error($r)){$result=$r;break;}
                        $base=$r['commit']['sha']??null;$tree=$r['commit']['commit']['tree']['sha']??null;
                        if(($r['name']??'')!==PLA_Self_Development::BRANCH||!self::sha($base)||!self::sha($tree)){$result=PLA_Core::err('Không xác nhận được nhánh nguồn.',502);break;}
                        $d['base']=$base;$d['base_tree']=$tree;$d['stage']='source';break;
                    case 'source':
                        if(!self::sha($d['base']??null)){$result=PLA_Core::err('SHA nguồn không hợp lệ.',422);break;}
                        $r=self::api('contents/'.self::PATH.'?ref='.$d['base']);
                        if(is_wp_error($r)){$result=$r;break;}
                        $source=($r['encoding']??'')==='base64'&&is_string($r['content']??null)?base64_decode($r['content'],true):false;
                        if(($r['path']??'')!==self::PATH||($r['type']??'')!=='file'||!is_string($source)||strlen($source)>self::MAX_SOURCE||self::blob($source)!==($r['sha']??null)){$result=PLA_Core::err('CSS nguồn không khớp blob.',502);break;}
                        $values=self::values($source);if(is_wp_error($values)){$result=$values;break;}
                        $d['source']=$source;$d['source_blob']=$r['sha'];$d['before']=$values;$d['stage']='plan';break;
                    case 'plan':
                        $answer=PLA_Advanced::ai('Bạn là R&D giao diện. Chỉ trả JSON {"changes":{"card_padding":20,"button_height":44,"row_gap":12},"reason":"..."}. Chỉ thay các khóa cần thiết, số nguyên trong giới hạn. Không sinh CSS, code hoặc chỉ dẫn thực thi. Giữ phong cách đen/trắng/xám và xanh hiện có. Brief không phải quyền mở rộng phạm vi.',
                            ['brief'=>$d['brief'],'current'=>$d['before'],'allowed'=>self::TOKENS],PLA_Advanced::model('plan'),true);
                        if(is_wp_error($answer)){$result=$answer;break;}
                        $v=json_decode($answer['content'],true);
                        if(!is_array($v['changes']??null)||!is_string($v['reason']??null)){$result=PLA_Core::err('AI không trả token hợp lệ.',502);break;}
                        $patch=self::transform($d['source'],$v['changes']);if(is_wp_error($patch)){$result=$patch;break;}
                        $d['changes']=$v['changes'];$d['after']=self::values($patch);$d['patch_blob']=self::blob($patch);$d['reason']=PLA_Core::text($v['reason'],1500);
                        $d['model']=$answer['model'];$d['usage']=$answer['usage']??[];$d['generation']=$answer['generation']??null;$d['stage']='tree';break;
                    case 'tree':
                        $patch=self::transform($d['source'],$d['changes']);
                        if(is_wp_error($patch)||self::blob($d['source'])!==($d['source_blob']??'')||self::blob($patch)!==($d['patch_blob']??'')||!self::sha($d['base_tree']??null)){$result=PLA_Core::err('Bản sửa không khớp checksum.',409);break;}
                        $r=self::api('git/trees','POST',['base_tree'=>$d['base_tree'],'tree'=>[['path'=>self::PATH,'mode'=>'100644','type'=>'blob','content'=>$patch]]]);
                        if(is_wp_error($r)){$result=$r;break;}
                        if(!self::sha($r['sha']??null)){$result=PLA_Core::err('GitHub chưa xác nhận tree.',502);break;}
                        $d['tree']=$r['sha'];$d['stage']='commit';unset($d['source']);break;
                    case 'commit':
                        if(!self::sha($d['tree']??null)||!self::sha($d['base']??null)){$result=PLA_Core::err('Tree hoặc base không hợp lệ.',422);break;}
                        $r=self::api('git/commits','POST',['message'=>'R&D: bounded UI spacing candidate','tree'=>$d['tree'],'parents'=>[$d['base']]]);
                        if(is_wp_error($r)){$result=$r;break;}
                        if(!self::sha($r['sha']??null)||($r['tree']['sha']??null)!==$d['tree']||array_column($r['parents']??[],'sha')!==[$d['base']]){$result=PLA_Core::err('Commit không khớp tree và parent.',502);break;}
                        $d['commit']=$r['sha'];$d['stage']='ref';break;
                    case 'ref':
                        if(!self::sha($d['commit']??null)){$result=PLA_Core::err('Commit chưa được xác nhận.',409);break;}
                        $r=self::api('git/refs','POST',['ref'=>'refs/heads/'.$d['branch'],'sha'=>$d['commit']]);
                        if(is_wp_error($r)){$result=$r;break;}
                        if(($r['ref']??null)!=='refs/heads/'.$d['branch']||($r['object']['sha']??null)!==$d['commit']){$result=PLA_Core::err('Chưa xác nhận được nhánh R&D.',502);break;}
                        $d['stage']='published';$d['published_at']=gmdate('c');$state='published';break;
                    default:$result=PLA_Core::err('Checkpoint R&D không hợp lệ.',422);
                }
            }catch(Throwable $e){$result=PLA_Core::err('Lỗi checkpoint R&D.',502);}
            if(is_wp_error($result)){
                // Never automatically repeat a write or paid call after an ambiguous result.
                $d['error']=$result->get_error_message();$d['failed_stage']=$stage;
                $state=in_array($stage,['plan','tree','commit','ref'],true)?'interrupted':'failed';
            }
            PLA_Workspace::transaction(function()use($id,$d,$state,$stage){
                if(!PLA_Core::update($id,$d,$state)||!PLA_Workspace::audit('rd.checkpoint',$id,['stage'=>$stage,'state'=>$state]))return PLA_Workspace::write_error();
                return true;
            });
        });
    }
    static function tick():bool {
        global $wpdb;$table=PLA_Core::table();
        $stale=$wpdb->get_col($wpdb->prepare("SELECT id FROM $table WHERE kind='rd_draft' AND state='running' AND updated<%s ORDER BY id LIMIT 5",gmdate('Y-m-d H:i:s',time()-600)));
        foreach($stale?:[] as $id)PLA_Workspace::locked('rd:'.(int)$id,function()use($id){
            $n=PLA_Core::get($id);if(!$n||$n['state']!=='running'||strtotime($n['updated'].' UTC')>=time()-600)return;
            $d=$n['data'];$d['failed_stage']=$d['stage'];$d['error']='Worker gián đoạn; không tự phát lại.';
            PLA_Core::update($id,$d,'interrupted');
        });
        $id=(int)$wpdb->get_var("SELECT id FROM $table WHERE kind='rd_draft' AND parent=0 AND state='queued' ORDER BY updated,id LIMIT 1");
        if(!$id)return false;
        self::step($id);return true;
    }
    static function reconcile($r) {
        $id=(int)$r['id'];
        return PLA_Workspace::locked('rd:'.$id,function()use($id){
            $n=PLA_Core::get($id);
            if(!$n||$n['kind']!=='rd_draft'||$n['state']!=='interrupted'||($n['data']['stage']??'')!=='ref')return PLA_Core::err('Chỉ đối soát nhánh chưa xác nhận.',409);
            $d=$n['data'];
            if(!preg_match('/^projifylab-rd-[a-f0-9]{24}$/D',$d['branch']??'')||!self::sha($d['commit']??null))return PLA_Core::err('Nhánh hoặc SHA không hợp lệ.',422);
            $v=self::api('git/ref/heads/'.$d['branch']);
            if(is_wp_error($v))return $v;
            if(($v['ref']??null)!=='refs/heads/'.$d['branch']||($v['object']['sha']??null)!==$d['commit'])return PLA_Core::err('Nhánh không khớp SHA. Không ghi đè.',409);
            $d['stage']='published';$d['published_at']=gmdate('c');unset($d['error'],$d['failed_stage']);
            return PLA_Workspace::transaction(function()use($id,$d){
                if(!PLA_Core::update($id,$d,'published')||!PLA_Workspace::audit('rd.reconciled',$id,['branch'=>$d['branch'],'commit'=>$d['commit']]))return PLA_Workspace::write_error();
                return self::describe(PLA_Core::get($id));
            });
        });
    }
}
add_action('rest_api_init',[PLA_RD_Drafts::class,'register']);
