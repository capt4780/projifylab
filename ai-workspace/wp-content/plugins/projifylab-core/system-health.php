<?php
if (!defined('ABSPATH')) exit;

/** Bounded project-local telemetry. No provider calls, content disclosure or changes to scores. */
final class PLA_System_Health {
    const TASK_LIMIT=200;
    const LOG_LIMIT=100;
    const PAYLOAD_LIMIT=65536;
    const WINDOWS=[7,30,90];
    static function register():void {
        PLA_Core::route('/system-health','GET',[self::class,'endpoint']);
    }
    static function count_value($value):?int {
        if(!(is_int($value)||(is_string($value)&&preg_match('/^[0-9]{1,10}$/D',$value))))return null;
        $n=(int)$value;return $n>=0&&$n<=1000000000?$n:null;
    }
    static function counters():array {
        return ['calls'=>0,'token_calls'=>0,'tokens'=>0,'latency_calls'=>0,'latency_sum_ms'=>0,'failed_attempt_logs'=>0];
    }
    static function call_metrics(array &$metrics,array $log):void {
        $metrics['calls']++;
        $tokens=self::count_value($log['usage']['total_tokens']??null);
        // Use provider total only. Do not sum a task aggregate or estimate missing usage.
        if($tokens!==null){$metrics['token_calls']++;$metrics['tokens']+=$tokens;}
        $ms=self::count_value($log['latency_ms']??null);
        if($ms!==null){$metrics['latency_calls']++;$metrics['latency_sum_ms']+=$ms;}
    }
    static function finish(array $m):array {
        $m['avg_latency_ms']=$m['latency_calls']?(int)round($m['latency_sum_ms']/$m['latency_calls']):null;
        unset($m['latency_sum_ms']);return $m;
    }
    static function endpoint($r) {
        global $wpdb;
        $project=(int)$r->get_param('project');$enterprise=(int)$r->get_param('enterprise');$days=(int)($r->get_param('days')??30);
        $scope=PLA_Advanced::project($project);
        if(!$scope||$scope[1]['id']!==$enterprise)return PLA_Core::err('Chọn dự án đang hoạt động trong doanh nghiệp.',404);
        if(!in_array($days,self::WINDOWS,true))return PLA_Core::err('Khoảng thời gian phải là 7, 30 hoặc 90 ngày.',422);
        $now=time();$since=$now-$days*86400;$table=PLA_Core::table();
        // Join by actual parent chain, not the untrusted task payload's project field.
        $rows=$wpdb->get_results($wpdb->prepare("SELECT t.id,t.parent,t.kind,t.state,t.updated,CASE WHEN OCTET_LENGTH(t.payload)<=%d THEN t.payload ELSE '{}' END AS payload,
            OCTET_LENGTH(t.payload)>%d AS payload_skipped FROM $table t JOIN $table c ON c.id=t.parent
            WHERE c.kind='conversation' AND c.state='active' AND c.parent=%d AND t.kind='task' AND t.state NOT IN ('archived','trash')
            AND t.updated>=%s AND t.updated<=%s ORDER BY t.updated DESC,t.id DESC LIMIT %d",
            self::PAYLOAD_LIMIT,self::PAYLOAD_LIMIT,$project,gmdate('Y-m-d H:i:s',$since),gmdate('Y-m-d H:i:s',$now),self::TASK_LIMIT+1),ARRAY_A);
        if($wpdb->last_error||!is_array($rows))return PLA_Core::err('Không đọc được thống kê tác vụ.',503);
        $partial=count($rows)>self::TASK_LIMIT;$rows=array_slice($rows,0,self::TASK_LIMIT);
        $roster=PLA_Core::rows('agent',$enterprise,500);$agents=[];$known=[];
        foreach($roster as $a)if($a['parent']===$enterprise){
            $code=$a['data']['code']??'';
            $known[$a['id']]=['id'=>$a['id'],'code'=>is_string($code)&&preg_match('/^PLA-[A-Z0-9-]{2,30}$/D',$code)?$code:'AI #'.$a['id'],'role'=>$a['title'],'active'=>$a['state']==='active'];
        }
        $task_states=[];$gate=['objective_tasks'=>0,'checked_pass'=>0,'checked_fail'=>0,'owner_signed'=>0];
        $all=self::counters();$models=[];$stages=[];$uncertain=0;$unlogged=0;$logs_partial=false;$unknown_agent_calls=0;$error_status=[];$payload_skipped=0;
        $agent_row=static function(int $id)use(&$agents,$known){
            if(!isset($known[$id]))return false;
            if(!isset($agents[$id]))$agents[$id]=$known[$id]+['assigned'=>0,'done'=>0,'failed'=>0,'interrupted'=>0]+self::counters();
            return true;
        };
        foreach($rows as $raw){
            $t=PLA_Core::row($raw);$d=$t['data'];$state=$t['state'];
            $task_states[$state]=($task_states[$state]??0)+1;
            if(!empty($raw['payload_skipped']))$payload_skipped++;
            if(!empty($d['uncertain']))$uncertain++;
            if(in_array($state,['failed','interrupted'],true)){
                $status=self::count_value($d['remote_status']??null);
                $type=$status===429?'rate_limit':($status!==null&&$status>=400&&$status<500?'remote_4xx':($status!==null&&$status>=500&&$status<600?'remote_5xx':'other_or_unknown'));
                $error_status[$type]=($error_status[$type]??0)+1;
            }
            if(($d['type']??'')==='objective'){
                $gate['objective_tasks']++;
                if(($d['gate']??'')==='passed_objective_checks')$gate['checked_pass']++;
                elseif(($d['gate']??'')==='failed_objective_checks')$gate['checked_fail']++;
                if($state==='done'&&!empty($d['signoff']['digest']))$gate['owner_signed']++;
                // R assignments are distinct from actual execution calls; multi-R may overlap.
                foreach(array_unique(array_filter((array)($d['raci']['R']??[]),'is_int')) as $id)if($agent_row($id)){
                    $agents[$id]['assigned']++;
                    if(in_array($state,['done','failed','interrupted'],true))$agents[$id][$state]++;
                }
            }
            $logs=is_array($d['logs']??null)?$d['logs']:[];
            if(!$logs&&isset($d['usage']['total_tokens']))$unlogged++;
            if(count($logs)>self::LOG_LIMIT){$logs_partial=true;$logs=array_slice($logs,-self::LOG_LIMIT);}
            $seen=[];
            foreach($logs as $log){
                if(!is_array($log)||!is_string($log['at']??null))continue;
                $at=strtotime($log['at']);if($at===false||$at<$since||$at>$now)continue;
                $model=$log['model']??null;$id=$log['agent']??null;
                if(!is_string($model)||trim($model)===''){
                    if(is_string($log['model_requested']??null)&&!empty($log['model_requested'])&&isset($log['error'])){
                        $all['failed_attempt_logs']++;
                        $requested=PLA_Core::text($log['model_requested'],200);
                        if($requested!==''){
                            if(!isset($models[$requested]))$models[$requested]=['model'=>$requested]+self::counters();
                            $models[$requested]['failed_attempt_logs']++;
                        }
                        if(is_int($id)&&$agent_row($id))$agents[$id]['failed_attempt_logs']++;
                    }
                    continue;
                }
                $model=PLA_Core::text($model,200);if($model==='')continue;
                $generation=$log['generation']??null;
                if(is_string($generation)&&$generation!==''){
                    $key=$model.':'.$generation;if(isset($seen[$key]))continue;$seen[$key]=true;
                }
                self::call_metrics($all,$log);
                if(!isset($models[$model]))$models[$model]=['model'=>$model]+self::counters();
                self::call_metrics($models[$model],$log);
                $stage=$log['step']??'other';
                if(!in_array($stage,['plan','quick','draft','revise','review','cross_review','objective_planning','objective_draft','objective_review','parallel_review','context_embedding','meeting_statement','meeting_rebuttal','meeting_moderate'],true))$stage='other';
                $stage_key=$stage.'|'.$model;
                if(!isset($stages[$stage_key]))$stages[$stage_key]=['stage'=>$stage,'model'=>$model]+self::counters();
                self::call_metrics($stages[$stage_key],$log);
                if(is_int($id)&&$agent_row($id))self::call_metrics($agents[$id],$log);
                else $unknown_agent_calls++;
            }
        }
        ksort($task_states);ksort($error_status);
        $failed=($task_states['failed']??0)+($task_states['interrupted']??0);
        $terminal=$failed+($task_states['done']??0);$alerts=[];
        if($failed>=3&&$terminal>0&&$failed/$terminal>=0.2)$alerts[]=['code'=>'repeated_task_failure','count'=>$failed,'denominator'=>$terminal,'severity'=>'review'];
        if($gate['checked_fail']>=2)$alerts[]=['code'=>'quality_checks_failed','count'=>$gate['checked_fail'],'denominator'=>$gate['checked_pass']+$gate['checked_fail'],'severity'=>'review'];
        $suspended=PLA_Model_Guard::count_suspended($project,$since);
        if($suspended)$alerts[]=['code'=>'policy_suspended','count'=>$suspended,'severity'=>'review'];
        if($uncertain)$alerts[]=['code'=>'uncertain_execution','count'=>$uncertain,'severity'=>'review'];
        if($suspended===null||$all['calls']>$all['token_calls']||$all['calls']>$all['latency_calls']||$unknown_agent_calls||$unlogged||$logs_partial||$payload_skipped||$partial)$alerts[]=['code'=>'telemetry_incomplete','count'=>$all['calls']-$all['token_calls'],'severity'=>'info'];
        uasort($agents,fn($a,$b)=>($b['calls']<=>$a['calls'])?:($b['assigned']<=>$a['assigned'])?:($a['id']<=>$b['id']));
        uasort($models,fn($a,$b)=>($b['calls']<=>$a['calls'])?:strcmp($a['model'],$b['model']));
        uasort($stages,fn($a,$b)=>($b['calls']<=>$a['calls'])?:strcmp($a['stage'].'|'.$a['model'],$b['stage'].'|'.$b['model']));
        // Revalidate the hierarchy after the bounded read; never return raw task payloads.
        $fresh=PLA_Advanced::project($project);
        if(!$fresh||$fresh[1]['id']!==$enterprise)return PLA_Core::err('Phạm vi đã thay đổi.',409);
        return ['project'=>$project,'enterprise'=>$enterprise,'days'=>$days,'since'=>gmdate('c',$since),'as_of'=>gmdate('c',$now),
            'sample'=>['tasks'=>count($rows),'task_limit'=>self::TASK_LIMIT,'tasks_partial'=>$partial,'log_limit_per_task'=>self::LOG_LIMIT,'logs_partial'=>$logs_partial,'payload_limit_bytes'=>self::PAYLOAD_LIMIT,'payload_skipped'=>$payload_skipped,'basis'=>'updated_tasks_and_timestamped_logs'],
            'states'=>$task_states,'quality'=>$gate,'usage'=>self::finish($all),'unlogged_usage_tasks'=>$unlogged,'unattributed_calls'=>$unknown_agent_calls,
            'stages'=>array_values(array_map([self::class,'finish'],$stages)),
            'models'=>array_values(array_map([self::class,'finish'],$models)),'agents'=>array_values(array_map([self::class,'finish'],$agents)),
            'errors'=>['uncertain_tasks'=>$uncertain,'terminal_failure_types'=>$error_status],'signals'=>$alerts,'assessment'=>'operational_metadata_not_competence_score'];
    }
}
add_action('rest_api_init',[PLA_System_Health::class,'register']);
