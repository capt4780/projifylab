<?php
if (!defined('ABSPATH')) exit;

/** Read-only historical workflow evidence, not a domain benchmark or routing score. */
final class PLA_Workforce_Evidence {
    const LIMIT=50;
    static function register():void {
        PLA_Core::route('/workforce-evidence/(?P<id>\d+)','GET',[self::class,'report']);
    }
    static function report($request) {
        global $wpdb;
        $id=(int)$request['id'];$enterprise=(int)$request->get_param('enterprise');
        $project=(int)$request->get_param('project');
        $a=PLA_Core::get($id);$e=PLA_Core::get($enterprise);$p=$project?PLA_Core::get($project):null;
        if(!$a||$a['kind']!=='agent'||$a['state']!=='active'||$a['parent']!==$enterprise||
           !$e||$e['kind']!=='enterprise'||$e['state']!=='active'||$e['parent']!==0||
           ($project&&(!$p||$p['kind']!=='project'||$p['state']!=='active'||$p['parent']!==$enterprise)))
            return PLA_Core::err('Không tìm thấy nhân sự hoặc phạm vi hoạt động.',404);
        $table=PLA_Core::table();
        // Scope via live hierarchy, not a payload-selected enterprise. Only a
        // sole R can be attributed; no counting manual work as AI output.
        $where=$project?' AND p.id=%d':'';
        $args=[$enterprise,$id];if($project)$args[]=$project;$args[]=self::LIMIT+1;
        $rows=$wpdb->get_results($wpdb->prepare("SELECT t.id,t.state,p.id AS project,
            CASE WHEN OCTET_LENGTH(t.payload)<=350000 THEN t.payload ELSE NULL END AS payload
            FROM $table t JOIN $table c ON t.parent=c.id JOIN $table p ON c.parent=p.id
            WHERE p.parent=%d AND p.kind='project' AND p.state='active'
            AND c.kind='conversation' AND c.state='active' AND t.kind='task'
            AND t.state NOT IN ('trash','archived') AND JSON_VALID(t.payload)
            AND JSON_UNQUOTE(JSON_EXTRACT(t.payload,'$.type'))='objective'
            AND JSON_LENGTH(JSON_EXTRACT(t.payload,'$.raci.R'))=1
            AND JSON_TYPE(JSON_EXTRACT(t.payload,'$.raci.R[0]'))='INTEGER'
            AND JSON_UNQUOTE(JSON_EXTRACT(t.payload,'$.raci.R[0]'))=%d$where
            ORDER BY t.id DESC LIMIT %d",...$args),ARRAY_A);
        if(!is_array($rows)||$wpdb->last_error)return PLA_Core::err('Không đọc được lịch sử thực thi.',503);
        $truncated=count($rows)>self::LIMIT;
        $counts=array_fill_keys(['signed_off','checks_passed','checks_failed','draft_only','no_draft','stopped','unverified'],0);
        $records=[];$models=[];
        foreach(array_slice($rows,0,self::LIMIT) as $row){
            $d=json_decode($row['payload']??'',true);
            $record=self::record((int)$row['id'],(int)$row['project'],$row['state'],is_array($d)?$d:[], $id,$enterprise);
            $counts[$record['outcome']]++;
            if($record['model']!==null)$models[$record['model']]=($models[$record['model']]??0)+1;
            $records[]=$record;
        }
        arsort($models);
        $model_rows=[];foreach($models as $model=>$count)$model_rows[]=['model'=>(string)$model,'tasks'=>$count];
        return ['agent'=>$id,'enterprise'=>$enterprise,'project'=>$project,'limit'=>self::LIMIT,
            'sample_size'=>count($records),'truncated'=>$truncated,'counts'=>$counts,'models'=>$model_rows,'records'=>$records,
            'basis'=>'observed_objective_workflow_only'];
    }

    static function record(int $id,int $project,string $state,array $d,int $agent,int $enterprise):array {
        $r=['task'=>$id,'project'=>$project,'state'=>$state,'model'=>null,'outcome'=>'unverified','independent_review'=>false];
        if(($d['project']??null)!==$project||($d['enterprise']??null)!==$enterprise||($d['raci']['R']??null)!==[$agent])return $r;
        $drafts=array_values(array_filter((array)($d['logs']??[]),fn($l)=>is_array($l)&&($l['step']??null)==='objective_draft'));
        $log=end($drafts);
        $has_draft=($d['auto_execute']??null)===true&&is_array($log)&&($log['agent']??null)===$agent&&
            is_string($log['model']??null)&&trim($log['model'])!==''&&strlen($log['model'])<=200&&
            is_string($d['draft']??null)&&trim($d['draft'])!=='';
        if($has_draft)$r['model']=$log['model'];
        if(in_array($state,['failed','interrupted','cancelled','cancelling'],true)){$r['outcome']='stopped';return $r;}
        if(!$has_draft){$r['outcome']='no_draft';return $r;}
        $attempts=$d['attempts']??null;
        if($attempts===[]){$r['outcome']='draft_only';return $r;}
        // Validate the last owner evidence checkpoint and recompute the actual
        // criteria results. Never treat the model's text as proof of success.
        if(!is_array($attempts)||!array_is_list($attempts)||count($attempts)>3||
           !is_array($d['checks']??null)||!$d['checks']||!is_array($d['depends_on']??null)||
           !is_bool($d['critical']??null))return $r;
        $attempt=end($attempts);$checks=PLA_Objective_Tasks::criteria($d['checks']);
        if(is_wp_error($checks)||$checks!==$d['checks']||!is_array($attempt)||
           ($attempt['validation']??null)!=='server_evaluated_owner_evidence'||
           ($attempt['actor']??null)!==(int)get_option('pla_owner')||
           !is_array($attempt['evidence']??null)||!is_string($d['evidence_digest']??null)||
           !hash_equals(PLA_Objective_Tasks::evidence_digest($id,$d),$d['evidence_digest']))return $r;
        $results=PLA_Objective_Tasks::evaluate($checks,$attempt['evidence']);
        if(($attempt['results']??null)!==$results)return $r;
        $pass=!array_filter($results,fn($x)=>!$x['pass']);
        if(!$pass&&($d['gate']??null)==='failed_objective_checks'&&$state==='needs_review'){$r['outcome']='checks_failed';return $r;}
        if(!$pass||($d['gate']??null)!=='passed_objective_checks')return $r;
        $review=$d['review']??null;$verifier=$d['raci']['V']??[];
        $r['independent_review']=is_array($review)&&($review['kind']??null)==='ai_review_of_owner_evidence'&&
            ($review['pass']??null)===true&&is_array($verifier)&&array_is_list($verifier)&&count($verifier)===1&&is_int($verifier[0])&&$verifier[0]!==$agent&&
            ($review['agent']??null)===$verifier[0]&&($review['evidence_digest']??null)===$d['evidence_digest']&&
            (bool)array_filter((array)($d['logs']??[]),fn($l)=>is_array($l)&&($l['step']??null)==='objective_review'&&
                ($l['agent']??null)===$verifier[0]&&is_string($l['model']??null)&&$l['model']!==''&&$l['model']===($review['model']??null));
        if($state!=='done'){$r['outcome']='checks_passed';return $r;}
        $sign=$d['signoff']??null;
        if(is_array($sign)&&($sign['basis']??null)==='owner_attested_external_evidence'&&
            ($sign['actor']??null)===(int)get_option('pla_owner')&&is_string($sign['digest']??null)&&
            hash_equals(PLA_Objective_Tasks::signoff_digest($id,$d),$sign['digest'])&&
            (!$d['critical']||$r['independent_review']))$r['outcome']='signed_off';
        return $r;
    }
}
add_action('rest_api_init',[PLA_Workforce_Evidence::class,'register']);
