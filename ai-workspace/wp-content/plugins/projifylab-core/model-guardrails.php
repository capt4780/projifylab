<?php
if (!defined('ABSPATH')) exit;

/** Runtime guardrails for owner-approved planner routes; no network calls or self-authorized activation. */
final class PLA_Model_Guard {
    const WINDOW=5;
    const PENDING_TIMEOUT=120;
    const SLOW_MS=20000;
    const RULES='planner-guard-v1';
    static function observations(int $policy,int $limit=self::WINDOW) {
        global $wpdb;$table=PLA_Core::table();
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE kind='model_observation' AND parent=%d ORDER BY id DESC LIMIT %d",$policy,$limit),ARRAY_A);
        return $wpdb->last_error||!is_array($rows)?PLA_Workspace::write_error():array_map([PLA_Core::class,'row'],$rows);
    }
    static function assess(array $rows,int $now):array {
        $m=['samples'=>count($rows),'valid'=>0,'invalid'=>0,'provider_errors'=>0,'unknown'=>0,'model_mismatches'=>0,'slow'=>0,'latency_samples'=>0,'token_samples'=>0,'tokens'=>0,'pending'=>0,'lost'=>0];
        foreach($rows as $r){
            $d=$r['data'];$out=$d['outcome']??'pending';
            if($out==='pending'){
                if($now-($d['started_at']??0)>=self::PENDING_TIMEOUT)$m['lost']++;
                else $m['pending']++;
                continue;
            }
            if($out==='valid_plan')$m['valid']++;
            elseif($out==='invalid_plan')$m['invalid']++;
            elseif($out==='model_mismatch')$m['model_mismatches']++;
            elseif($out==='provider_error')$m['provider_errors']++;
            elseif($out==='unconfirmed_response')$m['unknown']++;
            if(is_int($d['ms']??null)){$m['latency_samples']++;if($d['ms']>=self::SLOW_MS)$m['slow']++;}
            if(is_int($d['tokens']??null)){$m['token_samples']++;$m['tokens']+=$d['tokens'];}
        }
        // Absolute reliability thresholds, not comparisons to the synthetic suite or proof of model causality.
        $reason=$m['model_mismatches']?'model_mismatch':($m['lost']?'lost_checkpoint':($m['invalid']>=2?'repeated_invalid_plan':($m['provider_errors']+$m['unknown']>=3?'repeated_unavailable_response':($m['slow']>=3?'repeated_slow_response':null))));
        return ['rules'=>self::RULES,'metrics'=>$m,'suspend_reason'=>$reason,'blocked'=>$reason!==null||$m['pending']>0];
    }
    static function status(array $policy) {
        $rows=self::observations($policy['id']);if(is_wp_error($rows))return $rows;
        return self::assess($rows,time());
    }
    static function suspend(array $policy,string $reason,array $metrics):bool {
        if($policy['state']!=='active')return false;
        $d=$policy['data'];$d['guardrail']=['rules'=>self::RULES,'reason'=>$reason,'metrics'=>$metrics,'at'=>time(),'effect'=>'default_routing_future_plans_only'];
        $r=PLA_Workspace::transaction(function()use($policy,$reason,$d){
            $fresh=PLA_Core::get_for_update($policy['id']);
            if(!$fresh||$fresh['state']!=='active'||$fresh['kind']!=='model_route'||!hash_equals(PLA_Model_Trials::digest($fresh['data']),PLA_Model_Trials::digest($policy['data'])))return PLA_Core::err('Chính sách đã thay đổi.',409);
            if(!PLA_Core::update($policy['id'],$d,'suspended')||!PLA_Workspace::audit('model_guard.suspended',$policy['id'],['reason'=>$reason,'effect'=>$d['guardrail']['effect']]))return PLA_Workspace::write_error();
            return true;
        });
        return $r===true;
    }
    // Called only under model-trial:<project> lock. Fails closed even if suspension cannot be persisted.
    static function enforce(array $policy):bool {
        if($policy['kind']!=='model_route'||$policy['state']!=='active')return false;
        $d=$policy['data'];$scope=PLA_Performance_Optimization::scoped((int)($d['enterprise']??0),$policy['parent']);
        $s=self::status($policy);if(is_wp_error($s))return false;
        $reason=$s['suspend_reason'];
        if(!$reason&&time()>=($d['expires_at']??0))$reason='policy_expired';
        if(!$reason&&(is_wp_error($scope)||!PLA_Model_Trials::route([null,$scope[0],$scope[1]],[],false)))$reason='scope_or_policy_changed';
        if($reason){self::suspend($policy,$reason,$s['metrics']);return false;}
        return !$s['blocked'];
    }
    static function allowed(array $policy):bool {
        $result=PLA_Workspace::locked('model-trial:'.$policy['parent'],function()use($policy){
            $fresh=PLA_Core::get($policy['id']);
            return $fresh&&self::enforce($fresh);
        });
        return $result===true;
    }
    static function begin(array $chain,int $task,array $routing):?int {
        $project=$chain[1]['id'];$enterprise=$chain[2]['id'];
        $result=PLA_Workspace::locked('model-trial:'.$project,function()use($project,$enterprise,$task,$routing){
            $policy=PLA_Model_Trials::active_policy($project);
            $t=PLA_Core::get($task);$fresh=$t?PLA_Core::chain($t['parent']):null;
            if(!$policy||is_wp_error($policy)||$policy['id']!==($routing['policy']??0)||!$fresh||$fresh[1]['id']!==$project||$fresh[2]['id']!==$enterprise||
                $t['kind']!=='task'||$t['state']!=='running'||($t['data']['type']??null)!=='objective_plan'||!self::enforce($policy))return null;
            if(($policy['data']['model']??null)!==$routing['model']||!PLA_Workspace::allows_ai($fresh[2]))return null;
            // A durable intent before any candidate call; no raw goal, response or error.
            $d=['task'=>$task,'project'=>$project,'enterprise'=>$enterprise,'requested_model'=>$routing['model'],'started_at'=>time(),'outcome'=>'pending'];
            $id=PLA_Core::create('model_observation',$policy['id'],'Theo dõi model lập kế hoạch',$d,'running');
            return $id?:null;
        });
        return is_int($result)&&$result>0?$result:null;
    }
    static function finish(?int $id,string $outcome,$result=null):bool {
        if(!$id)return true;
        $n=PLA_Core::get($id);$p=$n?PLA_Core::get($n['parent']):null;
        if(!$n||$n['kind']!=='model_observation'||!$p||$p['kind']!=='model_route')return false;
        $r=PLA_Workspace::locked('model-trial:'.$p['parent'],function()use($id,$p,$outcome,$result){
            $n=PLA_Core::get($id);$policy=PLA_Core::get($p['id']);
            if(!$n||$n['kind']!=='model_observation'||$n['state']!=='running'||$n['parent']!==$p['id']||!$policy||$policy['kind']!=='model_route')return false;
            $d=$n['data'];
            if(!in_array($outcome,['valid_plan','invalid_plan','model_mismatch','scope_changed','provider_error','unconfirmed_response','local_or_unknown'],true))return false;
            $d['outcome']=$outcome;$d['finished_at']=time();
            if(is_array($result)){
                $d['tokens']=PLA_System_Health::count_value($result['usage']['total_tokens']??null);
                $d['ms']=PLA_System_Health::count_value($result['latency_ms']??null);
                if(PLA_Performance_Optimization::eligible($result['model']??null))$d['actual_model']=$result['model'];
            }elseif(is_wp_error($result)){
                $meta=$result->get_error_data();$d['http_status']=PLA_System_Health::count_value($meta['remote_status']??null);
            }
            if(!PLA_Core::update($id,$d,'done'))return false;
            if($policy['state']==='active')self::enforce($policy);
            return true;
        });
        return $r===true;
    }
    static function error_outcome($err):string {
        $meta=$err->get_error_data();
        if(($meta['phase']??null)==='preflight')return 'local_or_unknown';
        if($err->get_error_code()==='pla_invalid_ai_response'||!empty($meta['uncertain']))return 'unconfirmed_response';
        if(in_array($meta['remote_status']??null,[400,404,408,422,429,500,502,503,504],true))return 'provider_error';
        return 'local_or_unknown';
    }
    static function tick():void {
        global $wpdb;$table=PLA_Core::table();$cursor=(int)get_option('pla_guard_cursor',0);
        $rows=$wpdb->get_results($wpdb->prepare("SELECT id,parent FROM $table WHERE kind='model_route' AND state='active' AND id>%d ORDER BY id LIMIT 10",$cursor),ARRAY_A);
        if(!is_array($rows)||$wpdb->last_error)return;
        foreach($rows as $row){
            $cursor=(int)$row['id'];
            PLA_Workspace::locked('model-trial:'.(int)$row['parent'],function()use($cursor){$p=PLA_Core::get($cursor);if($p&&$p['kind']==='model_route'&&$p['state']==='active')self::enforce($p);});
        }
        update_option('pla_guard_cursor',count($rows)<10?0:$cursor,false);
    }
    static function history(int $project):array {
        $out=[];
        foreach(PLA_Workspace::visible_history('model_route',$project,10) as $p){
            $s=self::status($p);$out[]=['id'=>$p['id'],'state'=>$p['state'],'model'=>$p['data']['model']??null,'guardrail'=>$p['data']['guardrail']??null,
                'status'=>is_wp_error($s)?null:$s,'expires_at'=>$p['data']['expires_at']??null];
        }
        return $out;
    }
    static function count_suspended(int $project,int $since):?int {
        global $wpdb;$table=PLA_Core::table();
        $count=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE kind='model_route' AND parent=%d AND state='suspended' AND updated>=%s",$project,gmdate('Y-m-d H:i:s',$since)));
        return $wpdb->last_error?null:(int)$count;
    }
}
