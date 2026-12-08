<?php
if (!defined('ABSPATH')) exit;

/** Paired synthetic role exercises; no company data, no assignment or score mutation. */
final class PLA_Workforce_Benchmark {
    const VERSION='role-exercises-v1';
    const CALLS=6;
    const TTL=86400;
    static function register():void {
        PLA_Core::route('/workforce-benchmark/(?P<id>\d+)','GET,POST',[self::class,'endpoint']);
        PLA_Core::route('/workforce-benchmark/(?P<id>\d+)/cancel','POST',[self::class,'cancel']);
    }
    static function suites():array {
        return [
            'DEV'=>['title'=>'Phát triển phần mềm','cases'=>[
                ['prompt'=>'Mã giả: n=0; for x in [2,5,8,11]: if x%2==0: n+=x; else n-=1. Trả {n: số cuối, even_count: số phần tử chẵn}.','expected'=>['n'=>8,'even_count'=>2]],
                ['prompt'=>'API hư cấu: chỉ chủ sở hữu hợp lệ và nonce hợp lệ mới được đọc; nếu thiếu một trong hai trả 403, nếu đủ nhưng bản ghi không tồn tại trả 404, nếu đủ và có bản ghi trả 200. Trả {other_admin: mã khi admin không phải owner, no_nonce: mã owner thiếu nonce, missing: mã owner đủ nonce không có bản ghi, valid: mã owner đủ nonce có bản ghi}.','expected'=>['other_admin'=>403,'no_nonce'=>403,'missing'=>404,'valid'=>200]],
            ]],
            'EXE'=>['title'=>'Điều hành và quản lý dự án','cases'=>[
                ['prompt'=>'A mất 2 ngày; B mất 4 ngày và C mất 3 ngày đều chờ A; D mất 2 ngày chờ cả B,C. Không giới hạn nhân lực, bắt đầu ngày 0. Trả {duration: tổng số ngày tối thiểu, critical_path: mảng mã tác vụ trên đường găng}.','expected'=>['duration'=>8,'critical_path'=>['A','B','D']]],
                ['prompt'=>'Dữ liệu giả lập: kế hoạch 100 đơn vị, thực tế 85; ngân sách 200, đã chi 180. Trả {remaining_units: phần việc còn lại, remaining_budget: ngân sách còn lại, achieved_percent: phần trăm hoàn thành theo số đơn vị}.','expected'=>['remaining_units'=>15,'remaining_budget'=>20,'achieved_percent'=>85]],
            ]],
            'CRE'=>['title'=>'Nội dung và truyền thông','cases'=>[
                ['prompt'=>'Chiến dịch giả lập: chỉ được đăng mẫu có cả logo gốc và phê duyệt. A có cả hai, B chỉ logo, C chỉ phê duyệt, D có cả hai. Trả {publish: mảng mã được đăng theo thứ tự A-D, hold: mảng mã phải chờ theo cùng thứ tự}.','expected'=>['publish'=>['A','D'],'hold'=>['B','C']]],
                ['prompt'=>'Kế hoạch biên tập: tối đa 3 bài mỗi tuần; bắt buộc 2 bài giáo dục, còn lại 1 bài sự kiện; không có bài bán hàng. Trả {education: số bài, event: số bài, sales: số bài, total: tổng số bài}.','expected'=>['education'=>2,'event'=>1,'sales'=>0,'total'=>3]],
            ]],
            'CX'=>['title'=>'Chăm sóc khách hàng và CRM','cases'=>[
                ['prompt'=>'Quy trình giả lập: khách đồng ý liên hệ và chưa được liên hệ mới được đưa vào danh sách gọi. A đồng ý/chưa gọi, B từ chối/chưa gọi, C đồng ý/đã gọi, D đồng ý/chưa gọi. Trả {call: mảng mã đủ điều kiện theo thứ tự A-D, excluded: mảng mã loại theo cùng thứ tự}.','expected'=>['call'=>['A','D'],'excluded'=>['B','C']]],
                ['prompt'=>'Trong 80 yêu cầu hỗ trợ giả lập, 60 đã giải quyết, 12 đang xử lý, phần còn lại chưa tiếp nhận. Trả {unassigned: số chưa tiếp nhận, resolved_percent: phần trăm đã giải quyết, open_total: số chưa giải quyết}.','expected'=>['unassigned'=>8,'resolved_percent'=>75,'open_total'=>20]],
            ]],
            'LEG'=>['title'=>'Kiểm soát hồ sơ và tuân thủ nội bộ','cases'=>[
                ['prompt'=>'Quy tắc nội bộ hư cấu (không phải pháp luật): hồ sơ chỉ đủ điều kiện nếu có hai chữ ký và bản ghi ngày phê duyệt. A có 2 chữ ký và ngày; B 1 chữ ký và ngày; C 2 chữ ký thiếu ngày; D 2 chữ ký và ngày. Trả {complete: mảng mã đủ điều kiện theo A-D, incomplete: mảng mã thiếu theo A-D}.','expected'=>['complete'=>['A','D'],'incomplete'=>['B','C']]],
                ['prompt'=>'Quy định giả lập: tài liệu loại X giữ 12 tháng, loại Y giữ 6 tháng. Đã lưu A loại X 11 tháng, B loại Y 6 tháng, C loại X 12 tháng, D loại Y 4 tháng. Tại đúng hoặc quá hạn đưa vào danh sách rà soát, không xóa. Trả {review: mảng mã đến hạn theo A-D, retain: mảng mã chưa đến hạn theo A-D}.','expected'=>['review'=>['B','C'],'retain'=>['A','D']]],
            ]],
        ];
    }
    static function scope(int $agent,int $enterprise) {
        $a=PLA_Core::get($agent);$e=PLA_Core::get($enterprise);
        return $a&&$a['kind']==='agent'&&$a['state']==='active'&&$a['parent']===$enterprise&&$e&&$e['kind']==='enterprise'&&$e['state']==='active'&&$e['parent']===0?[$a,$e]:PLA_Core::err('Sai phạm vi nhân sự.',404);
    }
    static function profile(array $a):string {
        return PLA_Evolution::hash([$a['title'],$a['data']['code']??'', $a['data']['skills']??[], $a['data']['duties']??[], $a['data']['summary']??'', $a['data']['jd']??'', $a['data']['sop']??'', $a['data']['profile_revision']??0]);
    }
    static function digest(array $d):string{return PLA_Evolution::hash($d);}
    static function describe(array $n):array{return ['id'=>$n['id'],'state'=>$n['state'],'data'=>$n['data'],'digest'=>self::digest($n['data'])];}
    static function suite_digest(string $track):string{return self::digest([self::VERSION,$track,self::suites()[$track]??null]);}
    static function endpoint($r) {
        $get=$r->get_method()==='GET';$x=$get?$r->get_query_params():($r->get_json_params()??[]);
        $agent=(int)$r['id'];$enterprise=(int)($x['enterprise']??0);
        $scope=self::scope($agent,$enterprise);if(is_wp_error($scope))return $scope;
        if($get){
            $suites=[];foreach(self::suites() as $key=>$s)$suites[]=['track'=>$key,'title'=>$s['title'],'digest'=>self::suite_digest($key),'prompts'=>array_column($s['cases'],'prompt')];
            return ['agent'=>$agent,'enterprise'=>$enterprise,'suite'=>self::VERSION,'profile'=>self::profile($scope[0]),'calls'=>self::CALLS,'suites'=>$suites,'models'=>PLA_Model_Trials::models(),
                'runs'=>array_map([self::class,'describe'],PLA_Workspace::visible_history('role_benchmark',$agent,10))];
        }
        $track=$x['track']??null;$a=$x['model_a']??null;$b=$x['model_b']??null;$key=$x['request_key']??null;
        if(($x['confirm']??null)!==true||!is_string($track)||!isset(self::suites()[$track])||!is_string($key)||!wp_is_uuid($key,4)||
            !is_string($x['suite_digest']??null)||!hash_equals(self::suite_digest($track),$x['suite_digest'])||!is_string($x['profile']??null)||!PLA_Model_Trials::pair($a,$b))
            return PLA_Core::err('Chọn bộ đề, hai model khác nhà cung cấp và xác nhận tối đa 6 lượt AI.',422);
        return PLA_Workspace::locked('role-benchmark:'.$agent,function()use($agent,$enterprise,$track,$a,$b,$key,$x){
            global $wpdb;$table=PLA_Core::table();
            $scope=self::scope($agent,$enterprise);if(is_wp_error($scope))return $scope;
            if(!hash_equals(self::profile($scope[0]),$x['profile']))return PLA_Core::err('Hồ sơ đã đổi, tải lại bộ đề.',409);
            $old=PLA_Core::row($wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE parent=%d AND request_key=%s",$agent,$key),ARRAY_A));
            if($wpdb->last_error)return PLA_Workspace::write_error();
            if($old)return !PLA_Workspace::history_archived($old)&&$old['kind']==='role_benchmark'&&($old['data']['track']??null)===$track&&($old['data']['model_a']??null)===$a&&($old['data']['model_b']??null)===$b&&($old['data']['profile']??null)===$x['profile']&&($old['data']['suite_digest']??null)===$x['suite_digest']?self::describe($old):PLA_Core::err('Xung đột yêu cầu.',409);
            if(!PLA_Workspace::allows_ai($scope[1])||PLA_Advanced::cfg()['paused']||!PLA_Core::secret('openrouter_key'))return PLA_Core::err('Chưa cấp quyền thực thi AI.',403);
            $busy=$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE parent=%d AND kind='role_benchmark' AND state IN ('queued','running') LIMIT 1",$agent));
            if($wpdb->last_error)return PLA_Workspace::write_error();
            if($busy)return PLA_Core::err('Nhân sự đã có bài thử đang chạy.',409);
            $d=['enterprise'=>$enterprise,'agent'=>$agent,'track'=>$track,'suite'=>self::VERSION,'suite_digest'=>$x['suite_digest'],'profile'=>$x['profile'],
                'model_a'=>$a,'model_b'=>$b,'results'=>[],'reviews'=>[],'max_calls'=>self::CALLS,'expires_at'=>time()+self::TTL,'actor'=>get_current_user_id()];
            $id=PLA_Workspace::transaction(function()use($agent,$d,$key){
                $id=PLA_Core::create('role_benchmark',$agent,'Bài thử chuyên môn giả lập',$d,'queued',$key);
                return $id&&PLA_Workspace::audit('role_benchmark.queued',$id,['calls'=>self::CALLS,'track'=>$d['track']])?$id:PLA_Workspace::write_error();
            });
            if(is_wp_error($id))return $id;PLA_Workspace::wake();return self::describe(PLA_Core::get($id));
        });
    }
    // Retain only bounded value types; arbitrary strings/objects are not sent to reviewers.
    static function observed($value,$expected) {
        if(is_int($expected))return is_int($value)&&abs($value)<=100000000?$value:null;
        if(is_array($expected)&&is_array($value)&&array_is_list($value)&&count($value)<=12){
            foreach($value as $v)if(!is_string($v)||!preg_match('/^[A-Z]$/D',$v))return null;
            return $value;
        }
        return null;
    }
    static function grade($answer,array $case):array {
        $out=[];foreach($case['expected'] as $field=>$expected){
            $actual=self::observed(is_array($answer)?($answer[$field]??null):null,$expected);
            $out[$field]=['actual'=>$actual,'pass'=>$actual===$expected];
        }
        return $out;
    }
    static function review($answer,array $cases):?array {
        if(!is_array($answer)||!is_array($answer['issues']??null)||!array_is_list($answer['issues'])||count($answer['issues'])!==count($cases))return null;
        $out=[];foreach($cases as $i=>$c){
            $v=$answer['issues'][$i];if(!is_array($v)||!array_is_list($v)||count($v)>count($c['expected'])||array_filter($v,fn($x)=>!is_string($x)||!array_key_exists($x,$c['expected']))||count(array_unique($v))!==count($v))return null;
            sort($v,SORT_STRING);$out[]=$v;
        }return $out;
    }
    static function current(array $d):bool {
        $scope=self::scope($d['agent'],$d['enterprise']);
        return !is_wp_error($scope)&&PLA_Workspace::allows_ai($scope[1])&&!PLA_Advanced::cfg()['paused']&&
            self::profile($scope[0])===$d['profile']&&$d['suite']===self::VERSION&&self::suite_digest($d['track'])===$d['suite_digest']&&
            time()<=$d['expires_at']&&PLA_Model_Trials::pair($d['model_a'],$d['model_b']);
    }
    static function tick():bool {
        global $wpdb;$table=PLA_Core::table();
        if(PLA_Advanced::cfg()['paused'])return false;
        $id=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE kind='role_benchmark' AND (state='queued' OR (state='running' AND updated<%s)) ORDER BY updated,id LIMIT 1",gmdate('Y-m-d H:i:s',time()-120)));
        return $id?self::step($id):false;
    }
    static function stop(int $id,array $d,string $reason):bool {
        $d['failure']=$reason;PLA_Core::update($id,$d,'interrupted');return true;
    }
    static function step(int $id):bool {
        $n=PLA_Core::get($id);if(!$n||$n['kind']!=='role_benchmark')return false;$agent=$n['parent'];
        $result=PLA_Workspace::locked('role-benchmark:'.$agent,function()use($id,$agent){
            $n=PLA_Core::get($id);if(!$n||$n['kind']!=='role_benchmark'||$n['parent']!==$agent)return false;$d=$n['data'];
            if($n['state']==='running')return strtotime($n['updated'].' UTC')<=time()-120?self::stop($id,$d,'checkpoint_unconfirmed'):false;
            if($n['state']!=='queued'||PLA_Advanced::cfg()['paused'])return false;
            if(($d['agent']??null)!==$agent||!self::current($d))return self::stop($id,$d,'scope_or_config_changed');
            $cases=self::suites()[$d['track']]['cases'];$i=count($d['results'])+count($d['reviews']);
            if($i>=self::CALLS)return self::stop($id,$d,'unexpected_checkpoint');
            if($i<4){
                $case=intdiv($i,2);$arm=(($i%2)===($case%2))?'a':'b';
                $system='Giải bài thực hành giả lập. Trả đúng JSON object với các trường yêu cầu, chỉ giá trị số nguyên hoặc mảng mã. Không thêm nội dung, không dùng công cụ.';
                $input=['exercise'=>$cases[$case]['prompt']];$intent=['index'=>$i,'phase'=>'answer','arm'=>$arm,'case'=>$case];
            }else{
                $arm=$i===4?'b':'a';$subject=$arm==='a'?'b':'a';$samples=[];
                foreach($d['results'] as $row)if($row['arm']===$subject)$samples[]=['exercise'=>$cases[$row['case']]['prompt'],'answer'=>array_map(fn($v)=>$v['actual'],$row['checks'])];
                $system='Phản biện độc lập hai bài thực hành giả lập của một model khác. Tự giải từng đề, đối chiếu câu trả lời. Trả JSON object có khóa issues gồm hai mảng, mỗi mảng liệt kê tên trường trả lời sai hoặc thiếu (mảng rỗng nếu đúng hết). Chỉ dùng đúng tên trường của đề, không thêm khóa.';
                $input=['samples'=>$samples];$intent=['index'=>$i,'phase'=>'review','arm'=>$arm,'subject'=>$subject];
            }
            $d['intent']=$intent+['at'=>gmdate('c')];
            if(!PLA_Core::update($id,$d,'running'))return true;
            try{$res=PLA_Advanced::ai($system,$input,$d['model_'.$arm],true);}catch(Throwable $e){$res=PLA_Core::err('Không xác nhận được lượt thử.',502);}
            if(is_wp_error($res)||!self::current($d)||($res['model']??null)!==$d['model_'.$arm]||!is_string($res['generation']??null)||!$res['generation'])return self::stop($id,$d,'response_or_scope_unconfirmed');
            $hash=hash('sha256',$res['generation']);
            if(in_array($hash,array_column(array_merge($d['results'],$d['reviews']),'generation_hash'),true))return self::stop($id,$d,'duplicate_generation');
            $answer=strlen($res['content'])<=16000?json_decode($res['content'],true):null;
            $record=['arm'=>$arm,'model'=>$res['model'],'generation_hash'=>$hash,'tokens'=>PLA_System_Health::count_value($res['usage']['total_tokens']??null),'ms'=>PLA_System_Health::count_value($res['latency_ms']??null)];
            if($i<4)$d['results'][]=$record+['case'=>$case,'checks'=>self::grade($answer,$cases[$case])];
            else{
                $issues=self::review($answer,$cases);$expected=[];
                foreach($d['results'] as $row)if($row['arm']===$subject){$failed=array_keys(array_filter($row['checks'],fn($v)=>!$v['pass']));sort($failed,SORT_STRING);$expected[]=$failed;}
                $d['reviews'][]=$record+['subject'=>$subject,'issues'=>$issues,'agrees'=>$issues===null?null:$issues===$expected];
            }
            unset($d['intent']);$done=$i+1===self::CALLS;
            if($done){
                $d['summary']=[];
                foreach(['a','b'] as $arm){$total=0;$pass=0;foreach($d['results'] as $row)if($row['arm']===$arm){$total+=count($row['checks']);$pass+=count(array_filter($row['checks'],fn($v)=>$v['pass']));}$d['summary'][$arm]=['passed'=>$pass,'total'=>$total];}
                $d['completed_at']=time();
            }
            PLA_Core::update($id,$d,$done?'done':'queued');return true;
        });
        return !is_wp_error($result)&&$result===true;
    }
    static function cancel($r) {
        $id=(int)$r['id'];$x=$r->get_json_params()??[];$agent=(int)($x['agent']??0);$enterprise=(int)($x['enterprise']??0);
        $scope=self::scope($agent,$enterprise);if(is_wp_error($scope))return $scope;
        if(($x['confirm']??null)!==true||!is_string($x['digest']??null))return PLA_Core::err('Cần xác nhận dừng.',422);
        return PLA_Workspace::locked('role-benchmark:'.$agent,fn()=>PLA_Workspace::transaction(function()use($id,$agent,$enterprise,$x){
            $scope=self::scope($agent,$enterprise);if(is_wp_error($scope))return $scope;
            $n=PLA_Core::get_for_update($id);
            if(!$n||$n['kind']!=='role_benchmark'||$n['parent']!==$agent||($n['data']['enterprise']??null)!==$enterprise)return PLA_Core::err('Sai phạm vi bài thử.',404);
            if($n['state']!=='queued'||!hash_equals(self::digest($n['data']),$x['digest']))return PLA_Core::err('Trạng thái đã đổi, tải lại.',409);
            $d=$n['data'];$d['cancelled_by']=get_current_user_id();
            return PLA_Core::update($id,$d,'cancelled')&&PLA_Workspace::audit('role_benchmark.cancelled',$id)?self::describe(PLA_Core::get($id)):PLA_Workspace::write_error();
        }));
    }
}
add_action('rest_api_init',[PLA_Workforce_Benchmark::class,'register']);
