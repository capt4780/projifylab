<?php
if (!defined('ABSPATH')) exit;

/** Local, bounded monitoring. No remote calls and no authority to edit target content. */
final class PLA_Evolution_Monitor {
    const OPTION='pla_evolution_monitor';
    const PAGE=20;
    // E1 records an observed metadata condition; E2 rechecks and resolves the same
    // condition. E3 recommendations cannot grant approval; E4 owner content approval
    // lives in PLA_Evolution; E5 production/security changes remain blocked.
    static function policy():array {
        return ['E1'=>'metadata_discovery','E2'=>'deterministic_signal_resolution',
            'E3'=>'recommendation_only_not_authorized','E4'=>'owner_content_approval','E5'=>'protected_system_blocked'];
    }
    static function config():array {
        return array_replace(['enabled'=>false,'cursor'=>0,'next_at'=>0,'last_completed'=>0,'checked'=>0,'errors'=>0],(array)get_option(self::OPTION,[]));
    }
    static function settings($r) {
        if($r->get_method()==='GET')return self::config()+['policy'=>self::policy()];
        $x=$r->get_json_params()??[];
        if(!is_bool($x['enabled']??null)||($x['confirm']??null)!==true)return PLA_Core::err('Cần xác nhận bật hoặc tắt rà soát tự động.',422);
        return PLA_Workspace::locked('evolution-monitor',function()use($x){
            $cfg=self::config();$cfg['enabled']=$x['enabled'];
            if($cfg['enabled']&&($x['scan_now']??null)===true){
                $cfg['cursor']=0;$cfg['next_at']=0;$cfg['checked']=0;$cfg['errors']=0;
            }
            update_option(self::OPTION,$cfg,false);
            if(!PLA_Workspace::audit('evolution.monitor_settings',0,['enabled'=>$cfg['enabled']]))return PLA_Workspace::write_error();
            if($cfg['enabled'])PLA_Workspace::wake();
            return $cfg+['policy'=>self::policy()];
        });
    }
    private static function key():string {return 'evolution-monitor-v1';}
    private static function scope(array $node):?array {
        if(!isset(PLA_Evolution::FIELDS[$node['kind']])||$node['state']!=='active')return null;
        $s=PLA_Workspace::scope($node);
        $e=$s?PLA_Core::get($s['enterprise']??0):null;
        $p=!empty($s['project'])?PLA_Core::get($s['project']):null;
        if(!$e||$e['state']!=='active'||$e['parent']!==0||(!empty($s['project'])&&(!$p||$p['state']!=='active'||$p['parent']!==$e['id'])))return null;
        return ['enterprise'=>$e['id'],'project'=>$p?$p['id']:0];
    }
    static function observe(int $id) {
        $node=PLA_Core::get($id);if(!$node||!self::scope($node))return true;
        return PLA_Workspace::locked(PLA_Evolution::lock($node),fn()=>PLA_Workspace::transaction(function()use($id){
            global $wpdb;
            $target=PLA_Core::get_for_update($id);$scope=$target?self::scope($target):null;
            if(!$scope)return true;
            $table=PLA_Core::table();
            $old=PLA_Core::row($wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE parent=%d AND kind='evolution_signal' AND request_key=%s FOR UPDATE",$id,self::key()),ARRAY_A));
            if($wpdb->last_error)return PLA_Workspace::write_error();
            $flags=PLA_Evolution::flags($target);
            // Hash only metadata conditions + scoped target. A changed title or model usage
            // does not reopen a dismissed signal; a changed condition does.
            $digest=PLA_Evolution::hash([$id,$scope,$flags]);
            // Archived observations stay immutable. A changed condition gets a new
            // canonical signal; the old ID and its linked intents remain available.
            if($old&&PLA_Workspace::history_archived($old)){
                if(($old['data']['digest']??null)===$digest)return true;
                if($wpdb->update($table,['request_key'=>null],['id'=>$old['id']])!==1)return PLA_Workspace::write_error();
                if(!PLA_Workspace::audit('evolution.signal_superseded',$old['id'],['target'=>$id]))return PLA_Workspace::write_error();
                $old=null;
            }
            if(!$flags){
                if(!$old||$old['state']==='resolved')return true;
                $d=$old['data'];$d['flags']=[];$d['digest']=$digest;$d['level']='E2';$d['resolved_at']=gmdate('c');
                return PLA_Core::update($old['id'],$d,'resolved')&&PLA_Workspace::audit('evolution.signal_resolved',$old['id'],['target'=>$id])?true:PLA_Workspace::write_error();
            }
            if($old&&$old['data']['digest']===$digest&&in_array($old['state'],['open','dismissed'],true))return true;
            $d=$scope+['target'=>$id,'flags'=>$flags,'digest'=>$digest,'level'=>'E1',
                'assessment'=>'metadata_only_not_verified','observed_at'=>gmdate('c')];
            if($old){$sid=$old['id'];if(!PLA_Core::update($sid,$d,'open'))return PLA_Workspace::write_error();}
            else {$sid=PLA_Core::create('evolution_signal',$id,'Tín hiệu cải tiến',$d,'open',self::key());if(!$sid)return PLA_Workspace::write_error();}
            return PLA_Workspace::audit('evolution.signal_opened',$sid,['target'=>$id,'digest'=>$digest])?true:PLA_Workspace::write_error();
        }));
    }
    static function tick():void {
        if(!self::config()['enabled']||PLA_Advanced::cfg()['paused'])return;
        PLA_Workspace::locked('evolution-monitor',function(){
            global $wpdb;$cfg=self::config();$now=time();
            if(!$cfg['enabled']||$cfg['next_at']>$now)return;
            $table=PLA_Core::table();
            $ids=$wpdb->get_col($wpdb->prepare("SELECT id FROM $table WHERE state='active' AND kind IN ('agent','skill','memory') AND id>%d ORDER BY id ASC LIMIT %d",$cfg['cursor'],self::PAGE));
            if($wpdb->last_error||!is_array($ids)){$cfg['errors']++;$cfg['next_at']=$now+300;update_option(self::OPTION,$cfg,false);return;}
            foreach($ids as $id){
                $result=self::observe((int)$id);
                if(is_wp_error($result)){
                    // Preserve the cursor before this target; a transient lock or database failure
                    // must not permanently skip it. Retry after a delay, bounded per tick.
                    $cfg['errors']++;$cfg['next_at']=$now+300;update_option(self::OPTION,$cfg,false);return;
                }
                $cfg['cursor']=(int)$id;$cfg['checked']++;
            }
            if(count($ids)<self::PAGE){$cfg['last_completed']=$now;$cfg['cursor']=0;$cfg['next_at']=$now+86400;}
            else $cfg['next_at']=$now+60;
            update_option(self::OPTION,$cfg,false);
        });
    }
    static function listing($r) {
        global $wpdb;
        $enterprise=(int)$r->get_param('enterprise');$project=(int)$r->get_param('project');
        $company=PLA_Core::get($enterprise);
        if(!$company||$company['kind']!=='enterprise'||$company['parent']!==0||$company['state']!=='active')return PLA_Core::err('Doanh nghiệp không khả dụng.',404);
        if($project){$s=PLA_Advanced::project($project);if(!$s||$s[1]['id']!==$enterprise)return PLA_Core::err('Sai phạm vi dự án.',404);}
        $table=PLA_Core::table();$after=max(0,(int)$r->get_param('after'));
        $parents=$project?[$enterprise,$project]:[$enterprise];
        $placeholders=implode(',',array_fill(0,count($parents),'%d'));
        $rows=$wpdb->get_results($wpdb->prepare("SELECT s.* FROM $table s JOIN $table t ON t.id=s.parent WHERE s.kind='evolution_signal' AND s.state='open' AND t.state='active' AND t.kind IN ('agent','memory','skill') AND t.parent IN ($placeholders) AND s.id>%d ORDER BY s.id ASC LIMIT 21",...array_merge($parents,[$after])),ARRAY_A);
        if($wpdb->last_error||!is_array($rows))return PLA_Core::err('Không đọc được tín hiệu.',503);
        $more=count($rows)>20;$rows=array_slice($rows,0,20);$out=[];$last=$after;
        foreach($rows as $row){
            $signal=PLA_Core::row($row);$last=$signal['id'];$target=PLA_Core::get($signal['parent']);
            $scope=$target?self::scope($target):null;
            if(!$scope||$scope['enterprise']!==$enterprise||!in_array($scope['project'],[0,$project],true))continue;
            $d=$signal['data'];
            if(($d['enterprise']??0)!==$scope['enterprise']||($d['project']??0)!==$scope['project'])continue;
            $out[]=['id'=>$signal['id'],'target'=>$target['id'],'title'=>$target['title'],'kind'=>$target['kind'],'project'=>$scope['project'],
                'flags'=>$d['flags'],'digest'=>$d['digest'],'observed_at'=>$d['observed_at'],'level'=>'E1'];
        }
        return ['signals'=>$out,'next_after'=>$more?$last:null,'assessment'=>'last_observed_metadata_only'];
    }
    // A signal grants no authority. Match exact scope, flags, selected field and observation.
    static function link_valid(array $link,array $node,int $enterprise,int $project):bool {
        $sig=PLA_Core::get((int)($link['signal']??0));$scope=self::scope($node);
        if(!$sig||$sig['kind']!=='evolution_signal'||$sig['state']!=='open'||PLA_Workspace::history_archived($sig)||$sig['parent']!==$node['id']||
            !$scope||$scope!==['enterprise'=>$enterprise,'project'=>$project]||
            !empty($node['data']['locked'])||($sig['data']['digest']??'')!==($link['digest']??null))return false;
        $flags=PLA_Evolution::flags($node);
        $chosen=array_values(array_filter($flags,fn($f)=>$f['field']===($link['field']??null)));
        return $chosen&&$chosen===($link['flags']??null)&&hash_equals(PLA_Evolution::hash([$node['id'],$scope,$flags]),$link['digest']);
    }
    static function propose($r) {
        $id=(int)$r['id'];$x=$r->get_json_params()??[];
        if(($x['share_evidence']??null)!==true||!is_string($x['digest']??null)||!is_string($x['base_digest']??null)||
            !is_string($x['field']??null)||!is_string($x['evidence']??null)||mb_strlen($x['evidence'])>4000)
            return PLA_Core::err('Cần xác nhận chia sẻ đúng tín hiệu, trường và bằng chứng đã kiểm tra.',422);
        $evidence=PLA_Core::text($x['evidence'],4000);if(!$evidence)return PLA_Core::err('Cần dữ kiện do chủ sở hữu cung cấp; không suy diễn năng lực từ metadata.',422);
        $sig=PLA_Core::get($id);$enterprise=(int)($x['enterprise']??0);$project=(int)($x['project']??0);
        if(!$sig||$sig['kind']!=='evolution_signal')return PLA_Core::err('Tín hiệu không khả dụng.',404);
        $node=PLA_Evolution::target($sig['parent'],$enterprise,$project);if(is_wp_error($node))return $node;
        $link=['signal'=>$id,'digest'=>$x['digest'],'field'=>$x['field'],
            'flags'=>array_values(array_filter($sig['data']['flags']??[],fn($f)=>$f['field']===$x['field']))];
        return PLA_Workspace::locked('evolution-signal-proposal:'.$id,function()use($id,$x,$node,$enterprise,$project,$link,$evidence){
            global $wpdb;$table=PLA_Core::table();
            $current=PLA_Core::get($id);if(!$current||PLA_Workspace::history_archived($current))return PLA_Core::err('Tín hiệu đã lưu trữ.',409);
            $h=PLA_Evolution::hash([$link,$x['base_digest']]);$key=substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);$owner_digest=PLA_Evolution::hash($evidence);
            $existing=PLA_Core::row($wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE parent=%d AND request_key=%s",$id,$key),ARRAY_A));
            if($wpdb->last_error)return PLA_Workspace::write_error();
            if($existing){
                if($existing['kind']!=='evolution_intent'||($existing['data']['owner_digest']??null)!==$owner_digest||($existing['data']['link']??null)!==$link||($existing['data']['base_digest']??null)!==$x['base_digest'])
                    return PLA_Core::err('Tín hiệu/trường này đã có yêu cầu khác cho cùng phiên bản.',409);
                $proposal=PLA_Core::get((int)($existing['data']['proposal']??0));
                if(!PLA_Workspace::history_archived($existing)&&$existing['state']==='complete'&&$proposal&&!PLA_Workspace::history_archived($proposal)&&$proposal['kind']==='evolution'&&$proposal['parent']===$node['id']&&($proposal['data']['signal_link']??null)===$link)
                    return PLA_Evolution::describe($proposal);
                return PLA_Core::err('Yêu cầu AI đã được gửi hoặc gián đoạn; không tự gửi lại. Có thể lập đề xuất thủ công.',409);
            }
            $fresh=PLA_Evolution::target($node['id'],$enterprise,$project);
            if(is_wp_error($fresh)||!self::link_valid($link,$fresh,$enterprise,$project)||!hash_equals(PLA_Evolution::hash(PLA_Evolution::snapshot($fresh)),$x['base_digest']))
                return PLA_Core::err('Tín hiệu hoặc hồ sơ đã thay đổi. Rà soát lại.',409);
            $company=PLA_Core::get($enterprise);
            if(!$company||!PLA_Workspace::allows_ai($company)||($fresh['kind']!=='agent'&&empty($fresh['data']['share_ai']))||PLA_Advanced::cfg()['paused'])
                return PLA_Core::err('Chưa cấp quyền AI hoặc thực thi đã dừng.',403);
            $intent=['link'=>$link,'base_digest'=>$x['base_digest'],'owner_digest'=>$owner_digest,'actor'=>get_current_user_id()];
            $iid=PLA_Workspace::transaction(function()use($id,$key,$intent){
                $iid=PLA_Core::create('evolution_intent',$id,'AI đề xuất từ tín hiệu',$intent,'running',$key);
                return $iid&&PLA_Workspace::audit('evolution.signal_ai_dispatched',$iid,['signal'=>$id,'digest'=>$intent['link']['digest'],'field'=>$intent['link']['field']])?$iid:PLA_Workspace::write_error();
            });
            if(is_wp_error($iid))return $iid;
            $req=new WP_REST_Request('POST');$req->set_url_params(['id'=>$fresh['id']]);$req->set_header('Content-Type','application/json');
            $req->set_body(wp_json_encode(['enterprise'=>$enterprise,'project'=>$project,'base_digest'=>$x['base_digest'],'field'=>$link['field'],'mode'=>'ai',
                'source'=>'Tín hiệu rà soát #'.$id.' (metadata, không phải đánh giá chuyên môn)','evidence'=>$evidence,'share_evidence'=>true]));
            try{$result=PLA_Evolution::endpoint($req,$link);}catch(Throwable $error){$result=PLA_Core::err('Không xác nhận được phản hồi AI.',502);}
            if(is_wp_error($result)){
                $intent['error']=$result->get_error_message();PLA_Core::update($iid,$intent,'interrupted');
                return $result;
            }
            $intent['proposal']=$result['id'];
            if(!PLA_Core::update($iid,$intent,'complete'))return PLA_Workspace::write_error();
            return $result;
        });
    }
    static function dismiss($r) {
        $id=(int)$r['id'];$x=$r->get_json_params()??[];
        if(($x['confirm']??null)!==true||!is_string($x['digest']??null))return PLA_Core::err('Cần xác nhận bỏ qua đúng tín hiệu.',422);
        $sig=PLA_Core::get($id);$target=$sig&&$sig['kind']==='evolution_signal'?PLA_Core::get($sig['parent']):null;
        if(!$target||!self::scope($target))return PLA_Core::err('Không tìm thấy tín hiệu.',404);
        return PLA_Workspace::locked(PLA_Evolution::lock($target),fn()=>PLA_Workspace::transaction(function()use($id,$x,$target){
            $sig=PLA_Core::get_for_update($id);$fresh=PLA_Core::get($target['id']);$scope=$fresh?self::scope($fresh):null;
            if(!$scope||$scope['enterprise']!==(int)($x['enterprise']??0)||$scope['project']!==(int)($x['project']??0))return PLA_Core::err('Sai phạm vi tín hiệu.',404);
            if(!$sig||$sig['kind']!=='evolution_signal'||$sig['state']!=='open'||!hash_equals($sig['data']['digest'],$x['digest']))return PLA_Core::err('Tín hiệu đã thay đổi.',409);
            $d=$sig['data'];$d['dismissed_at']=gmdate('c');$d['dismissed_by']=get_current_user_id();
            if(!PLA_Core::update($id,$d,'dismissed')||!PLA_Workspace::audit('evolution.signal_dismissed',$id,['target'=>$target['id']]))return PLA_Workspace::write_error();
            return ['id'=>$id,'state'=>'dismissed'];
        }));
    }
}
