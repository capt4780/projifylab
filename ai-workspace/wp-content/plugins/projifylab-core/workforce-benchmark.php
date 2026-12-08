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
            'QA'=>['title'=>'Kiểm định chất lượng','cases'=>[['prompt'=>'Quy tắc kiểm thử giả lập: A đạt cả 3 tiêu chí, B đạt 2, C đạt 0, D đạt 3. Chỉ đạt đủ 3 mới qua. Trả {pass: mã đạt theo A-D, fail: mã không đạt theo A-D}.','expected'=>['pass'=>['A','D'],'fail'=>['B','C']]],['prompt'=>'100 ca kiểm thử: 80 đạt, 12 lỗi, còn lại chưa chạy. Trả {not_run: số chưa chạy, failed: số lỗi, passed: số đạt}.','expected'=>['not_run'=>8,'failed'=>12,'passed'=>80]]]],
            'DAT'=>['title'=>'Phân tích dữ liệu','cases'=>[['prompt'=>'Các bản ghi cùng mã: A giá trị 10, B giá trị 20, A giá trị 10, C giá trị 30. Bỏ bản ghi trùng hoàn toàn. Trả {unique_count: số bản ghi, total: tổng giá trị, average: trung bình}.','expected'=>['unique_count'=>3,'total'=>60,'average'=>20]],['prompt'=>'Điểm giả lập A=12, B thiếu, C=0, D=8. Không thay thiếu bằng 0. Trả {valid: mã có số theo A-D, missing: mã thiếu, sum: tổng số hợp lệ}.','expected'=>['valid'=>['A','C','D'],'missing'=>['B'],'sum'=>20]]]],
            'FIN'=>['title'=>'Phân tích ngân sách giả lập','cases'=>[['prompt'=>'Ngân sách giả lập 500, đã chi 220, cam kết chưa chi 80. Trả {available: ngân sách chưa chi/chưa cam kết, spent: đã chi, committed: cam kết chưa chi}.','expected'=>['available'=>200,'spent'=>220,'committed'=>80]],['prompt'=>'Sổ giả lập: đầu kỳ 100, thu 70, chi 35, khoản dự kiến thu 20 chưa nhận. Trả {closing_cash: tiền cuối kỳ, pending: khoản chưa nhận}.','expected'=>['closing_cash'=>135,'pending'=>20]]]],
            'MKT'=>['title'=>'Truyền thông và đo lường','cases'=>[['prompt'=>'Chiến dịch giả lập A tiếp cận 200, chuyển đổi 10; B tiếp cận 100, chuyển đổi 10. Trả {rate_a: tỷ lệ phần trăm A, rate_b: tỷ lệ phần trăm B, higher: mảng mã tỷ lệ cao hơn}.','expected'=>['rate_a'=>5,'rate_b'=>10,'higher'=>['B']]],['prompt'=>'Chỉ phân phối khi có duyệt nội dung và quyền sử dụng hình. A có cả hai, B thiếu quyền, C thiếu duyệt, D có cả hai. Trả {ready: mã đủ điều kiện, hold: mã phải giữ theo A-D}.','expected'=>['ready'=>['A','D'],'hold'=>['B','C']]]]],
            'OPS'=>['title'=>'Phân tích vận hành','cases'=>[['prompt'=>'Một quy trình giả lập gồm ba bước tuần tự 4, 7, 3 phút. Giảm bước hai xuống 5 phút. Trả {before: tổng phút trước, after: tổng phút sau, saved: phút tiết kiệm}.','expected'=>['before'=>14,'after'=>12,'saved'=>2]],['prompt'=>'Công suất mỗi giờ A=20, B=12, C=18. Dòng tuần tự không tồn đệm. Trả {bottleneck: mảng mã điểm nghẽn, capacity: tối đa sản phẩm/giờ}.','expected'=>['bottleneck'=>['B'],'capacity'=>12]]]],
            'MED'=>['title'=>'Điều phối hành chính phòng khám','cases'=>[['prompt'=>'Lịch giả lập: chỉ gửi nhắc hẹn nếu có đồng ý, lịch còn hiệu lực. A có cả hai, B hủy lịch, C không đồng ý, D có cả hai. Trả {remind: mã được nhắc, hold: mã còn lại theo A-D}.','expected'=>['remind'=>['A','D'],'hold'=>['B','C']]],['prompt'=>'20 lịch hành chính giả lập, 12 đã xác nhận, 3 đã hủy, còn lại chưa xác nhận. Trả {unconfirmed: số chưa xác nhận, active: số lịch chưa hủy}.','expected'=>['unconfirmed'=>5,'active'=>17]]]],
            'INV'=>['title'=>'Phân tích danh mục và tồn kho','cases'=>[['prompt'=>'Tồn đầu 40, nhận 15, xuất 22, dự giữ 8 chưa xuất. Trả {physical: tồn vật lý, available: tồn có thể cấp, reserved: dự giữ}.','expected'=>['physical'=>33,'available'=>25,'reserved'=>8]],['prompt'=>'Ngưỡng đặt lại giả lập <=5: A tồn 2, B 6, C 5, D 9. Trả {reorder: mã đến ngưỡng, sufficient: mã trên ngưỡng theo A-D}.','expected'=>['reorder'=>['A','C'],'sufficient'=>['B','D']]]]],
            'ECOM'=>['title'=>'Vận hành đơn hàng','cases'=>[['prompt'=>'Đơn giả lập chỉ sẵn sàng giao nếu đã thanh toán và còn hàng. A đủ cả hai, B thiếu hàng, C chưa thanh toán, D đủ cả hai. Trả {ready: mã sẵn sàng, hold: mã còn lại theo A-D}.','expected'=>['ready'=>['A','D'],'hold'=>['B','C']]],['prompt'=>'50 đơn: 30 đã giao, 8 hủy, 12 còn xử lý. Trả {delivered_percent: phần trăm giao trên 50 đơn, active: số chưa hủy, processing: số còn xử lý}.','expected'=>['delivered_percent'=>60,'active'=>42,'processing'=>12]]]],
            'EDU'=>['title'=>'Thiết kế chương trình học','cases'=>[['prompt'=>'Bài A nền tảng, B cần A, C cần B, D độc lập. Học viên đã xong A. Trả {next: mã có thể học ngay theo A-D, blocked: mã bị chặn}.','expected'=>['next'=>['B','D'],'blocked'=>['C']]],['prompt'=>'4 phần học giả lập có thời lượng 15, 20, 10, 15 phút. Ngân sách 75 phút. Trả {total: tổng phút học, remaining: phút còn lại}.','expected'=>['total'=>60,'remaining'=>15]]]],
            'PROD'=>['title'=>'Phân tích sản phẩm','cases'=>[['prompt'=>'Yêu cầu giả lập chỉ vào sprint nếu có tiêu chí nghiệm thu và không bị chặn. A đủ hai, B thiếu tiêu chí, C bị chặn, D đủ hai. Trả {ready: mã đủ điều kiện, hold: mã còn lại theo A-D}.','expected'=>['ready'=>['A','D'],'hold'=>['B','C']]],['prompt'=>'100 người dùng thử: 40 hoàn thành luồng, 25 bỏ, 35 chưa xong. Trả {completed_percent: phần trăm hoàn thành, unfinished: số chưa hoàn thành gồm bỏ và chưa xong}.','expected'=>['completed_percent'=>40,'unfinished'=>60]]]],
            'SEC'=>['title'=>'Kiểm soát an toàn kỹ thuật','cases'=>[['prompt'=>'Quy tắc giả lập: chỉ cho đọc khi có chủ sở hữu hợp lệ và token đúng phạm vi. A đủ hai, B sai token, C không phải chủ, D đủ hai. Trả {allow: mã được đọc, deny: mã bị chặn theo A-D}.','expected'=>['allow'=>['A','D'],'deny'=>['B','C']]],['prompt'=>'Nhật ký giả lập A token hết hạn, B quyền còn hiệu lực, C quyền bị thu hồi, D quyền còn hiệu lực. Trả {deny: mã không được sử dụng, eligible: mã còn hiệu lực theo A-D}.','expected'=>['deny'=>['A','C'],'eligible'=>['B','D']]]]],
            'MFG'=>['title'=>'Kiểm định lô sản xuất giả lập','cases'=>[['prompt'=>'Lô giả lập 120 sản phẩm: 108 đạt, 7 lỗi phải loại, còn lại phải kiểm tra lại. Trả {recheck:số cần kiểm lại,reject:số loại,pass_percent:phần trăm đạt}.','expected'=>['recheck'=>5,'reject'=>7,'pass_percent'=>90]],['prompt'=>'Quy tắc giả lập: chỉ xuất lô đã kiểm định đủ và có bản ghi phê duyệt. A đủ cả hai, B thiếu kiểm định, C thiếu phê duyệt, D đủ cả hai. Trả {release:mã đủ điều kiện,hold:mã giữ lại theo A-D}.','expected'=>['release'=>['A','D'],'hold'=>['B','C']]]]],
            'LOG'=>['title'=>'Điều phối giao nhận giả lập','cases'=>[['prompt'=>'Chuyến giả lập sức chứa 80 kiện, đã phân 45 và 20. Trả {allocated:số đã phân,remaining:số còn lại}.','expected'=>['allocated'=>65,'remaining'=>15]],['prompt'=>'Chỉ giao nếu vận đơn hợp lệ và người nhận xác nhận. A đủ, B thiếu vận đơn, C thiếu xác nhận, D đủ. Trả {ready:mã đủ,hold:mã giữ lại theo A-D}.','expected'=>['ready'=>['A','D'],'hold'=>['B','C']]]]],
            'HOS'=>['title'=>'Điều phối lưu trú giả lập','cases'=>[['prompt'=>'Khách sạn giả lập 40 phòng, 8 phòng bảo trì, 24 phòng đang sử dụng. Trả {serviceable:số phòng có thể phục vụ,available:số phòng còn trống,occupancy:phần trăm sử dụng trên phòng có thể phục vụ}.','expected'=>['serviceable'=>32,'available'=>8,'occupancy'=>75]],['prompt'=>'Chỉ xác nhận yêu cầu giả lập nếu còn phòng và khách đã đồng ý điều kiện. A đủ, B thiếu phòng, C thiếu đồng ý, D đủ. Trả {eligible:mã có thể xác nhận,hold:mã giữ theo A-D}.','expected'=>['eligible'=>['A','D'],'hold'=>['B','C']]]]],
            'HR'=>['title'=>'Điều phối hồ sơ đào tạo giả lập','cases'=>[['prompt'=>'30 hồ sơ đào tạo giả lập: 18 hoàn tất, 7 đang học, còn lại chưa bắt đầu. Trả {not_started:số chưa bắt đầu,completed_percent:phần trăm hoàn tất}.','expected'=>['not_started'=>5,'completed_percent'=>60]],['prompt'=>'Quy tắc nội bộ giả lập: chỉ chia sẻ hồ sơ nếu có đồng ý và đúng phạm vi. A đủ, B thiếu đồng ý, C sai phạm vi, D đủ. Trả {share:mã được chia sẻ,deny:mã không chia sẻ theo A-D}.','expected'=>['share'=>['A','D'],'deny'=>['B','C']]]]],
            'ACC'=>['title'=>'Quản lý yêu cầu khách hàng','cases'=>[['prompt'=>'Yêu cầu giả lập chỉ được triển khai khi khách duyệt phạm vi và có tiêu chí nghiệm thu. A có cả hai, B thiếu phạm vi, C thiếu tiêu chí, D có cả hai. Trả {ready: mã đủ điều kiện, clarify: mã cần làm rõ theo A-D}.','expected'=>['ready'=>['A','D'],'clarify'=>['B','C']]],['prompt'=>'20 yêu cầu: 8 đã đóng, 4 đang chờ phản hồi, 8 đang thực hiện. Trả {open: số chưa đóng, waiting: số chờ phản hồi, closed_percent: phần trăm đã đóng}.','expected'=>['open'=>12,'waiting'=>4,'closed_percent'=>40]]]],
        ];
    }
    static function scope(int $agent,int $enterprise) {
        $a=PLA_Core::get($agent);$e=PLA_Core::get($enterprise);
        return $a&&$a['kind']==='agent'&&$a['state']==='active'&&$a['parent']===$enterprise&&$e&&$e['kind']==='enterprise'&&$e['state']==='active'&&$e['parent']===0?[$a,$e]:PLA_Core::err('Sai phạm vi nhân sự.',404);
    }
    static function profile(array $a):string {
        return PLA_Evolution::hash([$a['title'],$a['data']['code']??'', $a['data']['skills']??[], $a['data']['duties']??[], $a['data']['summary']??'', $a['data']['jd']??'', $a['data']['sop']??'', $a['data']['profile_revision']??0]);
    }
    static function track(array $a):?string {
        $code=$a['data']['code']??null;
        return is_string($code)&&preg_match('/^PLA-([A-Z]+)[0-9]+$/D',$code,$m)&&isset(self::suites()[$m[1]])?$m[1]:null;
    }
    static function digest(array $d):string{return PLA_Evolution::hash($d);}
    static function describe(array $n):array{return ['id'=>$n['id'],'state'=>$n['state'],'data'=>$n['data'],'digest'=>self::digest($n['data'])];}
    static function suite_digest(string $track):string{return self::digest([self::VERSION,$track,self::suites()[$track]??null]);}
    // Bounded, read-only evidence for the current role and profile. A synthetic
    // pass is not proof of professional competence, a score, or an authorization.
    static function assessment(array $agent,array $runs):array {
        $track=self::track($agent);
        $base=['track'=>$track,'basis'=>'synthetic_exercise_only','sample_limit'=>10,'run'=>null,'models'=>[]];
        if($track===null)return $base+['state'=>'no_track'];
        $profile=self::profile($agent);
        foreach($runs as $run){
            $d=$run['data']??[];
            if(($run['state']??null)!=='done'||($d['track']??null)!==$track||
                ($d['profile']??null)!==$profile||($d['suite']??null)!==self::VERSION||
                ($d['suite_digest']??null)!==self::suite_digest($track)||
                ($d['agent']??null)!==$agent['id']||($d['enterprise']??null)!==$agent['parent'])continue;
            $base['run']=$run['id'];
            $cases=self::suites()[$track]['cases'];
            $rows=$d['results']??null;$reviews=$d['reviews']??null;
            if(!is_array($rows)||!array_is_list($rows)||count($rows)!==4||
                !is_array($reviews)||!array_is_list($reviews)||count($reviews)!==2||
                !is_string($d['model_a']??null)||!is_string($d['model_b']??null)||
                $d['model_a']===$d['model_b'])return $base+['state'=>'invalid_evidence'];
            $hashes=[];$by_arm=['a'=>[],'b'=>[]];$models=[];
            foreach($rows as $i=>$row){
                $case=intdiv($i,2);$arm=(($i%2)===($case%2))?'a':'b';
                if(!is_array($row)||($row['case']??null)!==$case||($row['arm']??null)!==$arm||
                    ($row['model']??null)!==$d['model_'.$arm]||!is_array($row['checks']??null)||
                    !is_string($row['generation_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$row['generation_hash'])||
                    in_array($row['generation_hash'],$hashes,true))return $base+['state'=>'invalid_evidence'];
                $hashes[]=$row['generation_hash'];
                $actual=[];
                foreach($row['checks'] as $field=>$check){
                    if(!is_array($check)||!array_key_exists('actual',$check))return $base+['state'=>'invalid_evidence'];
                    $actual[$field]=$check['actual'];
                }
                $graded=self::grade($actual,$cases[$case]);
                if($graded!==$row['checks'])return $base+['state'=>'invalid_evidence'];
                $by_arm[$arm][]=$graded;
            }
            foreach($reviews as $i=>$review){
                $arm=$i===0?'b':'a';$subject=$arm==='a'?'b':'a';
                if(!is_array($review)||($review['arm']??null)!==$arm||($review['subject']??null)!==$subject||
                    ($review['model']??null)!==$d['model_'.$arm]||
                    !is_string($review['generation_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$review['generation_hash'])||
                    in_array($review['generation_hash'],$hashes,true))return $base+['state'=>'invalid_evidence'];
                $hashes[]=$review['generation_hash'];
                $expected=[];$total=0;$passed=0;
                foreach($by_arm[$subject] as $checks){
                    $failed=array_keys(array_filter($checks,fn($c)=>!$c['pass']));sort($failed,SORT_STRING);
                    $expected[]=$failed;$total+=count($checks);$passed+=count($checks)-count($failed);
                }
                $issues=self::review(['issues'=>$review['issues']??null],$cases);
                $agrees=$issues===null?null:$issues===$expected;
                if(!array_key_exists('agrees',$review)||$review['agrees']!==$agrees)return $base+['state'=>'invalid_evidence'];
                $models[]=['model'=>$d['model_'.$subject],'passed'=>$passed,'total'=>$total,
                    'review_agrees'=>$agrees,'gap'=>$passed!==$total?'exercise_errors':($agrees!==true?'review_unconfirmed':'none_observed')];
            }
            $base['models']=$models;
            return $base+['state'=>array_filter($models,fn($m)=>$m['gap']!=='none_observed')?'observed_gap':'synthetic_pass'];
        }
        return $base+['state'=>'no_current_evidence'];
    }
    static function endpoint($r) {
        $get=$r->get_method()==='GET';$x=$get?$r->get_query_params():($r->get_json_params()??[]);
        $agent=(int)$r['id'];$enterprise=(int)($x['enterprise']??0);
        $scope=self::scope($agent,$enterprise);if(is_wp_error($scope))return $scope;
        if($get){
            $suites=[];foreach(self::suites() as $key=>$s)$suites[]=['track'=>$key,'title'=>$s['title'],'digest'=>self::suite_digest($key),'prompts'=>array_column($s['cases'],'prompt')];
            $runs=array_map([self::class,'describe'],PLA_Workspace::visible_history('role_benchmark',$agent,10));
            return ['agent'=>$agent,'enterprise'=>$enterprise,'suite'=>self::VERSION,'profile'=>self::profile($scope[0]),'calls'=>self::CALLS,'recommended_track'=>self::track($scope[0]),'suites'=>$suites,'models'=>PLA_Model_Trials::models(),
                'runs'=>$runs,'assessment'=>self::assessment($scope[0],$runs)];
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
