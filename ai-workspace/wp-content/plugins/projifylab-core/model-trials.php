<?php
if (!defined('ABSPATH')) exit;

/** Controlled synthetic A/B trials. Routing authority is separate, scoped and expiring. */
final class PLA_Model_Trials {
    const SUITE='objective-plan-paired-v1';
    const TTL=86400;
    const POLICY_TTL=30*86400;
    static function register():void {
        PLA_Core::route('/model-trials','GET,POST',[self::class,'endpoint']);
        PLA_Core::route('/model-trials/(?P<id>\d+)/decision','POST',[self::class,'decision']);
    }
    static function models():array {
        $out=array_values(array_filter(PLA_Advanced::model_pool(),[PLA_Performance_Optimization::class,'eligible']));
        $base=PLA_Core::config()['model']??'';
        if(PLA_Performance_Optimization::eligible($base)&&!in_array($base,$out,true))$out[]=$base;
        return $out;
    }
    static function pair($baseline,$candidate):bool {
        $models=self::models();
        return is_string($baseline)&&is_string($candidate)&&in_array($baseline,$models,true)&&in_array($candidate,$models,true)&&
            explode('/',$baseline)[0]!==explode('/',$candidate)[0];
    }
    static function cases():array {
        // Shared actual planner schema, fictional fixed roles and constraints. No enterprise data.
        return [
            ['goal'=>'Tạo đúng 2 tác vụ: A thu thập hồ sơ, B kiểm tra hồ sơ sau A. A không critical, R/A=11; B critical, R/A=12, V=13 độc lập. Mỗi task có đúng một tiêu chí field output, op exists. Dùng chính xác key A, B và không thêm task.',
             'expected'=>[['A',[],false,11,null],['B',['A'],true,12,13]]],
            ['goal'=>'Tạo đúng 3 tác vụ: X và Y độc lập, Z phụ thuộc cả X và Y (theo thứ tự X,Y). X và Y không critical, R/A lần lượt 11,12; Z critical, R/A=13, V=11. Mỗi task có đúng một tiêu chí field output, op exists. Dùng chính xác key và thứ tự X,Y,Z.',
             'expected'=>[['X',[],false,11,null],['Y',[],false,12,null],['Z',['X','Y'],true,13,11]]],
            ['goal'=>'Tạo đúng 1 tác vụ Q critical: kiểm định chứng từ giả định; R/A=13, V=12, không tiền đề, đúng một tiêu chí field output, op exists. Dùng chính xác key Q.',
             'expected'=>[['Q',[],true,13,12]]],
        ];
    }
    static function roster():array {
        return [['id'=>11,'code'=>'PLA-DEV01','role'=>'Fictional preparer'],['id'=>12,'code'=>'PLA-EXE01','role'=>'Fictional executor'],['id'=>13,'code'=>'PLA-QA01','role'=>'Fictional reviewer']];
    }
    static function grade($answer,array $case):bool {
        if(!is_array($answer))return false;
        $steps=PLA_Objective_Planner::validate($answer['steps']??null,self::roster());
        if(is_wp_error($steps)||count($steps)!==count($case['expected']))return false;
        foreach($case['expected'] as $i=>$expected){
            [$key,$deps,$critical,$r,$v]=$expected;$s=$steps[$i];
            if($s['key']!==$key||$s['depends_on']!==$deps||$s['critical']!==$critical||$s['raci']['R']!==[$r]||$s['raci']['A']!==[$r]||
                ($critical&&$s['raci']['V']!==[$v])||$s['criteria']!==[['field'=>'output','op'=>'exists']])return false;
        }
        return true;
    }
    static function digest(array $d):string {return PLA_Evolution::hash($d);}
    // Presentation changes must not invalidate the immutable evidence of an approved route.
    // The full decision digest still includes archive revision to invalidate stale UI requests.
    static function evidence_digest(array $d):string {
        unset($d['history_archive']);
        return self::digest($d);
    }
    static function describe(array $n):array {return ['id'=>$n['id'],'state'=>$n['state'],'data'=>$n['data'],'digest'=>self::digest($n['data'])];}
    static function active_policy(int $project) {
        global $wpdb;$table=PLA_Core::table();
        $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE kind='model_route' AND parent=%d AND state='active' ORDER BY id DESC LIMIT 1",$project),ARRAY_A);
        if($wpdb->last_error)return PLA_Workspace::write_error();
        return PLA_Core::row($row);
    }
    static function plan(int $id,int $enterprise,int $project,string $digest,int $finding,bool $evidence=false):?array {
        $p=PLA_Core::get($id);
        if(!$p||$p['kind']!=='performance_plan'||$p['parent']!==$project||$p['state']!=='accepted'||($p['data']['enterprise']??0)!==$enterprise||
            (!$evidence&&PLA_Workspace::history_archived($p))||!hash_equals($evidence?self::evidence_digest($p['data']):self::digest($p['data']),$digest))return null;
        $f=$p['data']['analysis']['findings'][$finding]??null;
        return is_array($f)&&($f['category']??'')==='model_trial'?$f:null;
    }
    static function endpoint($r) {
        $get=$r->get_method()==='GET';$x=$get?$r->get_query_params():($r->get_json_params()??[]);
        $enterprise=(int)($x['enterprise']??0);$project=(int)($x['project']??0);
        $scope=PLA_Performance_Optimization::scoped($enterprise,$project);if(is_wp_error($scope))return $scope;
        if($get){
            $policy=self::active_policy($project);if(is_wp_error($policy))return $policy;
            return ['suite'=>self::SUITE,'cases'=>array_map(fn($c)=>$c['goal'],self::cases()),'calls'=>2*count(self::cases()),'models'=>self::models(),'default_model'=>PLA_Advanced::route_model('plan')['model'],
                'trials'=>array_map([self::class,'describe'],PLA_Workspace::visible_history('model_trial',$project,10)),'policy'=>$policy?self::describe($policy):null,'guardrails'=>PLA_Model_Guard::history($project)];
        }
        if(($x['confirm']??null)!==true||!is_string($x['plan_digest']??null)||!is_int($x['finding']??null)||$x['finding']<0||$x['finding']>4)
            return PLA_Core::err('Cần xác nhận kế hoạch, mục thử nghiệm và tối đa 6 lượt AI.',422);
        return PLA_Workspace::locked('model-trial:'.$project,function()use($x,$enterprise,$project){
            global $wpdb;$table=PLA_Core::table();
            $scope=PLA_Performance_Optimization::scoped($enterprise,$project);if(is_wp_error($scope))return $scope;
            $plan=(int)($x['plan']??0);$f=self::plan($plan,$enterprise,$project,$x['plan_digest'],$x['finding']);
            $candidate=$f['candidate_model']??null;$baseline=$x['baseline']??null;
            if(!$f||!self::pair($baseline,$candidate))return PLA_Core::err('Cần đề xuất đã chấp nhận và hai model ChatGPT/Gemini khác nhà cung cấp trong cấu hình.',422);
            $plan_evidence=self::evidence_digest(PLA_Core::get($plan)['data']);
            $hash=self::digest([$plan,$x['finding'],$baseline,$candidate,self::SUITE]);$key=substr($hash,0,8).'-'.substr($hash,8,4).'-4'.substr($hash,13,3).'-a'.substr($hash,17,3).'-'.substr($hash,20,12);
            $old=PLA_Core::row($wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE parent=%d AND request_key=%s",$project,$key),ARRAY_A));
            if($wpdb->last_error)return PLA_Workspace::write_error();
            if($old)return $old['kind']==='model_trial'&&($old['data']['plan_digest']??null)===$plan_evidence?self::describe($old):PLA_Core::err('Xung đột yêu cầu.',409);
            if(!PLA_Workspace::allows_ai($scope[1])||PLA_Advanced::cfg()['paused']||!PLA_Core::secret('openrouter_key'))return PLA_Core::err('Chưa cấp quyền AI hoặc thực thi đã dừng.',403);
            $busy=$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE parent=%d AND kind='model_trial' AND state IN ('queued','running') LIMIT 1",$project));
            if($wpdb->last_error)return PLA_Workspace::write_error();
            if($busy)return PLA_Core::err('Dự án đã có thử nghiệm đang chạy.',409);
            $d=['enterprise'=>$enterprise,'project'=>$project,'plan'=>$plan,'plan_digest'=>$plan_evidence,'finding'=>$x['finding'],'suite'=>self::SUITE,
                'baseline'=>$baseline,'candidate'=>$candidate,'max_calls'=>2*count(self::cases()),'results'=>[],'expires_at'=>time()+self::TTL,'actor'=>get_current_user_id()];
            $id=PLA_Workspace::transaction(function()use($project,$d,$key){
                $id=PLA_Core::create('model_trial',$project,'Thử nghiệm model A/B',$d,'queued',$key);
                return $id&&PLA_Workspace::audit('model_trial.queued',$id,['calls'=>$d['max_calls']])?$id:PLA_Workspace::write_error();
            });
            if(is_wp_error($id))return $id;PLA_Workspace::wake();return self::describe(PLA_Core::get($id));
        });
    }
    static function summarize(array $d):array {
        $stats=[];$seen=[];
        foreach(['baseline','candidate'] as $arm){
            $rows=array_values(array_filter($d['results'],fn($x)=>($x['arm']??null)===$arm));
            $expected=count(self::cases());$valid=count($rows)===$expected && array_column($rows,'case')===range(0,$expected-1);
            $passed=0;$tokens=[];$latency=[];$cost=[];
            foreach($rows as $r){
                if(($r['model']??null)!==$d[$arm]||empty($r['generation_hash'])||isset($seen[$r['generation_hash']]))$valid=false;
                $seen[$r['generation_hash']??'']=true;if(($r['pass']??false)===true)$passed++;
                if(is_int($r['tokens']??null))$tokens[]=$r['tokens'];
                if(is_int($r['ms']??null))$latency[]=$r['ms'];
                if(is_float($r['cost']??null)||is_int($r['cost']??null))$cost[]=$r['cost'];
            }
            $stats[$arm]=['valid'=>$valid,'cases'=>count($rows),'passed'=>$passed,'tokens'=>count($tokens)===$expected?array_sum($tokens):null,
                'mean_ms'=>count($latency)===$expected?round(array_sum($latency)/$expected,1):null,'reported_cost'=>count($cost)===$expected?array_sum($cost):null];
        }
        $a=$stats['baseline'];$b=$stats['candidate'];$recommend=false;$reason='insufficient_or_no_advantage';
        if($a['valid']&&$b['valid']&&$b['passed']===count(self::cases())){
            if($b['passed']>$a['passed']){$recommend=true;$reason='higher_structural_pass_count';}
            elseif($b['passed']===$a['passed']&&$a['tokens']!==null&&$b['tokens']!==null&&$a['mean_ms']!==null&&$b['mean_ms']!==null&&$a['tokens']>0&&$a['mean_ms']>0&&
                (($b['tokens']<=$a['tokens']*0.9&&$b['mean_ms']<=$a['mean_ms']*1.1)||($b['mean_ms']<=$a['mean_ms']*0.9&&$b['tokens']<=$a['tokens']*1.1))){
                $recommend=true;$reason='equal_checks_lower_measured_resource';
            }
        }
        return $stats+['recommend_candidate'=>$recommend,'reason'=>$reason,'basis'=>'synthetic_structural_checks_not_domain_quality'];
    }
    static function tick():bool {
        global $wpdb;$table=PLA_Core::table();
        if(PLA_Advanced::cfg()['paused'])return false;
        $id=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE kind='model_trial' AND (state='queued' OR (state='running' AND updated<%s)) ORDER BY updated,id LIMIT 1",gmdate('Y-m-d H:i:s',time()-120)));
        if(!$id)return false;
        return self::step($id);
    }
    static function step(int $id):bool {
        $n=PLA_Core::get($id);if(!$n||$n['kind']!=='model_trial')return false;
        $project=$n['parent'];
        $result=PLA_Workspace::locked('model-trial:'.$project,function()use($id,$project){
            $n=PLA_Core::get($id);if(!$n||$n['kind']!=='model_trial'||$n['parent']!==$project)return false;
            $d=$n['data'];
            if($n['state']==='running'){
                if(strtotime($n['updated'].' UTC')>time()-120)return false;
                $d['failure']='checkpoint_unconfirmed';PLA_Core::update($id,$d,'interrupted');return true;
            }
            if($n['state']!=='queued'||PLA_Advanced::cfg()['paused'])return false;
            $scope=PLA_Performance_Optimization::scoped($d['enterprise'],$project);
            if(is_wp_error($scope)||!PLA_Workspace::allows_ai($scope[1])||!self::pair($d['baseline'],$d['candidate'])||$d['suite']!==self::SUITE||time()>$d['expires_at']||
                !self::plan($d['plan'],$d['enterprise'],$project,$d['plan_digest'],$d['finding'],true)){
                $d['failure']='scope_or_config_changed';PLA_Core::update($id,$d,'interrupted');return true;
            }
            $i=count($d['results']);$cases=self::cases();$case=intdiv($i,2);
            // AB then BA then AB; each pair uses identical prompt and roster.
            $arm=(($i%2)===($case%2))?'baseline':'candidate';
            if($case>=count($cases))return false;
            $d['intent']=['index'=>$i,'arm'=>$arm,'case'=>$case,'at'=>gmdate('c')];
            if(!PLA_Core::update($id,$d,'running'))return true;
            try{$res=PLA_Advanced::ai(PLA_Objective_Planner::SYSTEM,['goal'=>$cases[$case]['goal'],'roster'=>self::roster()],$d[$arm],true);}
            catch(Throwable $error){$res=PLA_Core::err('Không xác nhận được lượt thử.',502);}
            $live=PLA_Performance_Optimization::scoped($d['enterprise'],$project);
            if(is_wp_error($res)||is_wp_error($live)||!PLA_Workspace::allows_ai($live[1])||!self::pair($d['baseline'],$d['candidate'])||
                ($res['model']??null)!==$d[$arm]||!is_string($res['generation']??null)||!$res['generation']){
                $d['failure']='response_or_scope_unconfirmed';PLA_Core::update($id,$d,'interrupted');return true;
            }
            $cost=$res['usage']['cost']??null;$cost=is_numeric($cost)&&is_finite((float)$cost)&&(float)$cost>=0?(float)$cost:null;
            $d['results'][]=['case'=>$case,'arm'=>$arm,'model'=>$res['model'],'generation_hash'=>hash('sha256',$res['generation']),
                'pass'=>self::grade(json_decode($res['content'],true),$cases[$case]),'tokens'=>PLA_System_Health::count_value($res['usage']['total_tokens']??null),
                'ms'=>PLA_System_Health::count_value($res['latency_ms']??null),'cost'=>$cost];
            unset($d['intent']);$done=count($d['results'])===$d['max_calls'];
            if($done){$d['summary']=self::summarize($d);$d['completed_at']=time();}
            PLA_Core::update($id,$d,$done?'done':'queued');return true;
        });
        return !is_wp_error($result)&&$result===true;
    }
    static function decision($r) {
        $id=(int)$r['id'];$x=$r->get_json_params()??[];$enterprise=(int)($x['enterprise']??0);$project=(int)($x['project']??0);
        $scope=PLA_Performance_Optimization::scoped($enterprise,$project);if(is_wp_error($scope))return $scope;
        $action=$x['action']??'';$reason=is_string($x['reason']??null)?PLA_Core::text($x['reason'],1000):'';
        if(!in_array($action,['activate','rollback','cancel','acknowledge'],true)||($x['confirm']??null)!==true||!is_string($x['digest']??null)||!$reason)return PLA_Core::err('Cần xác nhận, digest và lý do.',422);
        return PLA_Workspace::locked('model-trial:'.$project,fn()=>PLA_Workspace::transaction(function()use($id,$enterprise,$project,$action,$reason,$x){
            $scope=PLA_Performance_Optimization::scoped($enterprise,$project);if(is_wp_error($scope))return $scope;
            $n=PLA_Core::get_for_update($id);
            if(!$n||$n['parent']!==$project||($n['data']['enterprise']??0)!==$enterprise||$n['kind']!==($action==='rollback'?'model_route':'model_trial'))return PLA_Core::err('Sai phạm vi đối tượng.',404);
            $d=$n['data'];if(!hash_equals(self::digest($d),$x['digest']))return PLA_Core::err('Bằng chứng đã thay đổi.',409);
            if(PLA_Workspace::history_archived($n))return PLA_Core::err('Mục đã lưu trữ; khôi phục hiển thị trước khi quyết định.',409);
            if($action==='acknowledge'){
                if($n['state']!=='interrupted'||!empty($d['interruption_ack']))return PLA_Core::err('Chỉ xác nhận một lần cho thử nghiệm gián đoạn.',409);
                $d['interruption_ack']=['reason'=>$reason,'actor'=>get_current_user_id(),'at'=>time(),'effect'=>'no_replay_or_cost_confirmation'];
                // Retain original failure, intent and completed calls; never claim the provider did not charge.
                if(!PLA_Core::update($id,$d,'interrupted')||!PLA_Workspace::audit('model_trial.interruption_ack',$id,['reason'=>$reason]))return PLA_Workspace::write_error();
                return self::describe(PLA_Core::get($id));
            }
            if($action==='cancel'||$action==='rollback'){
                if($n['state']!==($action==='cancel'?'queued':'active'))return PLA_Core::err('Không thể dừng/khôi phục trạng thái hiện tại.',409);
                $d['decision']=['action'=>$action,'reason'=>$reason,'at'=>time(),'actor'=>get_current_user_id()];
                if(!PLA_Core::update($id,$d,$action==='cancel'?'cancelled':'rolled_back')||!PLA_Workspace::audit('model_trial.'.$action,$id))return PLA_Workspace::write_error();
                return self::describe(PLA_Core::get($id));
            }
            if($n['state']!=='done'||$d['suite']!==self::SUITE||empty($d['completed_at'])||time()-$d['completed_at']>self::POLICY_TTL||
                !self::summarize($d)['recommend_candidate']||!self::plan($d['plan'],$enterprise,$project,$d['plan_digest'],$d['finding'],true)||PLA_Advanced::route_model('plan')['model']!==$d['baseline']||!self::pair($d['baseline'],$d['candidate'])||!PLA_Workspace::allows_ai($scope[1])||PLA_Advanced::cfg()['paused'])
                return PLA_Core::err('Chưa đủ bằng chứng hoặc model/quyền không còn phù hợp.',409);
            $active=self::active_policy($project);if(is_wp_error($active))return $active;
            if($active)return PLA_Core::err('Cần khôi phục chính sách đang hoạt động trước.',409);
            global $wpdb;$table=PLA_Core::table();
            $used=$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE parent=%d AND kind='model_route' AND JSON_VALID(payload) AND CAST(JSON_UNQUOTE(JSON_EXTRACT(payload,'$.trial')) AS UNSIGNED)=%d LIMIT 1",$project,$id));
            if($wpdb->last_error)return PLA_Workspace::write_error();
            if($used)return PLA_Core::err('Thử nghiệm này đã từng áp dụng. Cần bằng chứng thử nghiệm mới.',409);
            $p=['enterprise'=>$enterprise,'project'=>$project,'trial'=>$id,'trial_digest'=>self::evidence_digest($d),'model'=>$d['candidate'],'baseline'=>$d['baseline'],
                'stage'=>'objective_planning','expires_at'=>$d['completed_at']+self::POLICY_TTL,'reason'=>$reason,'actor'=>get_current_user_id()];
            $pid=PLA_Core::create('model_route',$project,'Chính sách điều phối lập kế hoạch',$p,'active');
            if(!$pid||!PLA_Workspace::audit('model_trial.activate',$pid,['trial'=>$id,'stage'=>$p['stage']]))return PLA_Workspace::write_error();
            return self::describe(PLA_Core::get($pid));
        }));
    }
    static function route(array $chain,array $data,bool $guard=true):?array {
        if(!empty($data['model_override'])||!PLA_Workspace::allows_ai($chain[2]))return null;
        $p=self::active_policy($chain[1]['id']);if(!$p||is_wp_error($p))return null;
        $d=$p['data'];if(($d['enterprise']??null)!==$chain[2]['id']||($d['stage']??'')!=='objective_planning'||time()>=($d['expires_at']??0)||!self::pair($d['baseline']??null,$d['model']??null)||PLA_Advanced::route_model('plan')['model']!==$d['baseline'])return null;
        $t=PLA_Core::get((int)$d['trial']);
        if(!$t||$t['kind']!=='model_trial'||$t['state']!=='done'||$t['parent']!==$chain[1]['id']||($t['data']['suite']??null)!==self::SUITE||
            !hash_equals($d['trial_digest'],self::evidence_digest($t['data']))||!self::summarize($t['data'])['recommend_candidate']||($t['data']['candidate']??null)!==$d['model'])return null;
        if($guard&&!PLA_Model_Guard::allowed($p))return null;
        return ['model'=>$d['model'],'reason'=>'owner_approved_paired_trial','policy'=>$p['id'],'trial'=>$t['id']];
    }
}
add_action('rest_api_init',[PLA_Model_Trials::class,'register']);
