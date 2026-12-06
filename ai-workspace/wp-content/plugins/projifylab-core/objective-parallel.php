<?php
if (!defined('ABSPATH')) exit;

/** Bounded same-project parallel drafts. No tool actions, no shared context between jobs. */
final class PLA_Objective_Parallel {
    static function available():bool {
        $cfg=PLA_Advanced::cfg();
        return !empty($cfg['parallel_objectives'])&&!$cfg['paused']&&PLA_Parallel_Review::available();
    }
    // Only ordinary text drafts with completed metadata-only dependencies. All other
    // tasks stay on the normal worker, including any potential artifact or repair call.
    private static function prepare(array $task,string $state):?array {
        $d=$task['data'];
        if($task['kind']!=='task'||$task['state']!==$state||($d['type']??'')!=='objective'||($d['stage']??'')!=='objective_draft'||
            empty($d['auto_execute'])||empty($d['require_signoff'])||count($d['raci']['R']??[])!==1||
            !empty($d['not_before'])||!empty($d['parallel_dispatch'])||!empty($d['model_override']))return null;
        foreach(['knowledge_refs','code_pin','repair','allow_drive_tool','allow_office_tool','allow_code_tool'] as $key)if(!empty($d[$key]))return null;
        $chain=PLA_Objective_Tasks::validate_execution($task);
        if(is_wp_error($chain)||!PLA_Workspace::allows_ai($chain[2])||$chain[1]['id']!==($d['project']??null)||$chain[2]['id']!==($d['enterprise']??null))return null;
        $agent=PLA_Core::get($d['raci']['R'][0]);
        if(!$agent||$agent['state']!=='active')return null;
        $handoffs=PLA_Objective_Tasks::dependency_context($task,$chain[1]['id']);
        if(is_wp_error($handoffs)||$handoffs['refs']||$handoffs['artifact_refs'])return null;
        $route=PLA_Advanced::route_model('draft',$d);
        $model=$route['model'];
        if(!is_string($model)||!PLA_Context_Search::valid_model($model)||!preg_match('~^(openai/gpt-|google/gemini-)~',$model))return null;
        $input=['title'=>$task['title'],'instructions'=>$d['instructions'],'role'=>$agent['title'],'criteria'=>$d['checks'],'dependencies'=>$handoffs['dependencies']];
        $content=wp_json_encode($input,JSON_UNESCAPED_UNICODE);
        if(!is_string($content)||mb_strlen($content)>85000)return null;
        $body=wp_json_encode(['model'=>$model,'messages'=>[['role'=>'system','content'=>PLA_Objective_Tasks::DRAFT_SYSTEM],['role'=>'user','content'=>$content]],'max_tokens'=>3500]);
        if(!is_string($body))return null;
        return ['id'=>$task['id'],'project'=>$chain[1]['id'],'agent'=>$agent['id'],'route'=>$route,'body'=>$body,
            'digest'=>PLA_Evolution::hash([$body,$d['raci'],$d['depends_on'],$agent['data']['code']??null,$chain[2]['id']])];
    }
    static function run_next(int $first):bool {
        if(!self::available())return false;
        global $wpdb;$table=PLA_Core::table();
        $ids=array_map('intval',$wpdb->get_col("SELECT id FROM $table WHERE kind='task' AND state='queued' AND (ready_at IS NULL OR ready_at<=UTC_TIMESTAMP()) ORDER BY updated,id LIMIT 2"));
        return count($ids)===2&&$ids[0]===$first&&self::run_pair($ids[0],$ids[1]);
    }
    private static function pair(array $a,array $b):bool {
        return $a['id']!==$b['id']&&$a['project']===$b['project']&&$a['agent']!==$b['agent'];
    }
    static function run_pair(int $first,int $second):bool {
        if(!self::available()||$first===$second)return false;
        $ids=[$first,$second];sort($ids);
        $batch=PLA_Workspace::locked('task:'.$ids[0],fn()=>PLA_Workspace::locked('task:'.$ids[1],fn()=>PLA_Workspace::transaction(function()use($ids){
            $jobs=[];$plans=[];
            foreach($ids as $id){
                $task=PLA_Core::get_for_update($id);$p=$task?self::prepare($task,'queued'):null;
                if(!$p)return false;
                $jobs[$id]=$task;$plans[$id]=$p;
            }
            if(!self::pair(...array_values($plans)))return false;
            $batch_id=wp_generate_uuid4();
            foreach($jobs as $id=>&$task){
                $d=$task['data'];$d['parallel_dispatch']=['batch'=>$batch_id,'status'=>'dispatching','at'=>gmdate('c')];
                $d['routing']=$plans[$id]['route'];$d['handoff_refs']=[];$d['artifact_handoff_refs']=[];
                $task['data']=$d;
                if(!PLA_Core::update($id,$d,'running')||!PLA_Workspace::audit('objective.parallel_dispatch',$id,['batch'=>$batch_id]))return PLA_Workspace::write_error();
            }
            unset($task);return ['jobs'=>$jobs,'plans'=>$plans];
        })));
        if(!is_array($batch))return false;
        $jobs=$batch['jobs'];$plans=$batch['plans'];
        // At this point both durable intents exist. Never fall through to the normal
        // worker, even if budget, permission, or a network call fails.
        try {
            $secret=PLA_Core::secret('openrouter_key');
            if(!$secret||is_wp_error(PLA_Core::ai_budget($secret))||is_wp_error(PLA_Advanced::reserve(2))||!self::available()){
                foreach($jobs as $id=>$task)self::finish_error($id,$task['data'],'Không đủ ngân sách hoặc chế độ song song đã tắt.',false);
                return true;
            }
            foreach($plans as $id=>$p)if(!self::still_valid($id,$p)){
                foreach($jobs as $job=>$task)self::finish_error($job,$task['data'],'Điều kiện tác vụ thay đổi trước khi gửi AI.',false);
                return true;
            }
            $payloads=array_map(fn($p)=>$p['body'],$plans);
            $raw=PHP_SAPI==='cli'&&wp_get_environment_type()==='local'?apply_filters('pla_objective_parallel_fixture',null,$payloads):null;
            if(!is_array($raw))$raw=PLA_Parallel_Review::transport($payloads,$secret);
            $decoded=[];foreach($jobs as $id=>$task)$decoded[$id]=self::decode($raw[$id]??null);
            $generations=array_column(array_values($decoded),'generation');
            $duplicate=count($generations)!==count(array_unique($generations));
            foreach($jobs as $id=>$task){
                $d=$task['data'];$result=$decoded[$id];$p=$plans[$id];
                if(isset($result['content'])&&$result['model']===$p['route']['model']){
                    PLA_Advanced::log($d,$result,'objective_draft',$p['agent']);
                    if(!$duplicate&&self::still_valid($id,$p)){
                        $d['draft']=mb_substr(trim($result['content']),0,30000);$d['stage']='draft_ready';$d['error']='';$d['gate']='awaiting_owner_evidence';
                        $d['parallel_dispatch']['status']='complete';
                        PLA_Workspace::checkpoint($id,$d,'needs_review');continue;
                    }
                }else{
                    foreach(['prompt_tokens','completion_tokens','total_tokens','cost'] as $metric)
                        if(is_numeric($result['usage'][$metric]??null))$d['usage'][$metric]=($d['usage'][$metric]??0)+$result['usage'][$metric];
                }
                self::finish_error($id,$d,'Phản hồi song song không hợp lệ hoặc điều kiện đã thay đổi; không tự gọi lại.',!empty($result['uncertain']));
            }
        }catch(Throwable $e){
            foreach($jobs as $id=>$task)if(in_array(PLA_Core::get($id)['state']??null,['running','cancelling'],true))
                self::finish_error($id,$task['data'],'Không xác nhận được lượt thực thi song song; không tự gọi lại.',true);
        }
        return true;
    }
    private static function still_valid(int $id,array $p):bool {
        $live=PLA_Core::get($id);
        if(!$live||!self::available()||empty($live['data']['parallel_dispatch']))return false;
        unset($live['data']['parallel_dispatch']);
        $fresh=self::prepare($live,'running');
        return $fresh&&hash_equals($p['digest'],$fresh['digest']);
    }
    private static function decode($raw):array {
        if(!is_array($raw)||isset($raw['error']))return ['uncertain'=>!is_array($raw)||!empty($raw['uncertain'])];
        $body=$raw['body']??null;$d=is_string($body)&&strlen($body)<=PLA_Parallel_Review::RESPONSE_LIMIT?json_decode($body,true):null;
        $choice=$d['choices'][0]??[];$content=$choice['message']['content']??null;$gen=$d['id']??null;$model=$d['model']??null;
        $usage=is_array($d['usage']??null)?$d['usage']:[];
        if(!is_string($content)||trim($content)===''||!is_string($gen)||trim($gen)===''||!is_string($model)||($choice['finish_reason']??null)!=='stop')
            return ['usage'=>$usage,'uncertain'=>false];
        return ['content'=>$content,'model'=>$model,'generation'=>$gen,'usage'=>$usage,'latency_ms'=>(int)($raw['latency_ms']??0)];
    }
    private static function finish_error(int $id,array $d,string $error,bool $uncertain):void {
        $d['parallel_dispatch']['status']=$uncertain?'uncertain':'failed';$d['error']=$error;$d['uncertain']=$uncertain;
        PLA_Workspace::checkpoint($id,$d,$uncertain?'interrupted':'failed');
    }
}
