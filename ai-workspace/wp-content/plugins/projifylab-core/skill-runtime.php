<?php
if (!defined('ABSPATH')) exit;

/** Executable declarative quality skills: no arbitrary code, network, or hidden tool calls. */
final class PLA_Skill_Runtime {
    static function register(): void {
        PLA_Core::route('/skill-runtime/(?P<id>\d+)', 'POST', [self::class,'endpoint']);
    }

    private static function object($value,int $limit):bool {
        if(!is_array($value)||array_is_list($value))return false;
        $json=wp_json_encode($value);
        return is_string($json)&&strlen($json)<=$limit;
    }

    static function validate($check_input,$test_input) {
        $checks=PLA_Objective_Tasks::criteria($check_input);
        if(is_wp_error($checks))return $checks;
        // Drop unrecognized fields rather than persisting instructions/scripts with the contract.
        $canonical=[];
        foreach($checks as $check){
            $rule=['field'=>$check['field'],'op'=>$check['op']];
            if($rule['op']!=='exists'){
                $rule['value']=json_decode(wp_json_encode($check['value']),true);
                if(in_array($rule['op'],['min','max'],true)&&!(is_int($rule['value'])||is_float($rule['value'])))
                    return PLA_Core::err('Ngưỡng phải là số JSON, không phải chuỗi.',422);
                if(is_string($rule['value'])&&strlen($rule['value'])>1000)return PLA_Core::err('Giá trị kiểm định quá dài.',422);
            }
            $canonical[]=$rule;
        }
        if(!is_array($test_input)||!array_is_list($test_input)||count($test_input)<2||count($test_input)>10)
            return PLA_Core::err('Cần 2–10 ca kiểm thử với đầu vào mẫu và kết quả mong đợi.',422);
        $tests=[];$coverage=array_fill(0,count($canonical),[false,false]);
        foreach($test_input as $index=>$test){
            if(!is_array($test)||!self::object($test['input']??null,4000)||!is_array($test['expected']??null)||
                !array_is_list($test['expected'])||count($test['expected'])!==count($canonical)||
                count(array_filter($test['expected'],'is_bool'))!==count($canonical))
                return PLA_Core::err('Ca kiểm thử #'.($index+1).' cần đối tượng input và expected boolean theo đúng số tiêu chí.',422);
            $fixture=json_decode(wp_json_encode($test['input']),true);
            $actual=array_column(PLA_Objective_Tasks::evaluate($canonical,$fixture),'pass');
            if($actual!==$test['expected'])return PLA_Core::err('Ca kiểm thử #'.($index+1).' không khớp kết quả mong đợi.',422);
            foreach($actual as $i=>$pass)$coverage[$i][$pass?1:0]=true;
            $tests[]=['input'=>$fixture,'expected'=>$test['expected']];
        }
        foreach($coverage as $i=>$covered)if(!$covered[0]||!$covered[1])
            return PLA_Core::err('Tiêu chí #'.($i+1).' cần cả ca đạt và ca không đạt.',422);
        $contract=['format'=>'quality-checks.v1','checks'=>$canonical,'tests'=>$tests];
        $digest=hash('sha256',wp_json_encode($contract,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        return $contract+['sha256'=>$digest,'test_count'=>count($tests)];
    }

    // Reference only the current active tested version; never include fixture data in AI prompts.
    static function resolve(int $project,$ref,bool $share_ai=false) {
        if(!is_array($ref)||!is_int($ref['id']??null)||!is_int($ref['version']??null)||
            !is_string($ref['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$ref['sha256']))
            return PLA_Core::err('Tham chiếu kỹ năng không hợp lệ.',422);
        $scope=PLA_Advanced::project($project);$node=PLA_Core::get($ref['id']);
        if(!$scope||!$node||$node['kind']!=='skill'||$node['parent']!==$project||$node['state']!=='active')
            return PLA_Core::err('Kỹ năng không thuộc dự án hoặc không hoạt động.',404);
        if($share_ai&&empty($node['data']['share_ai']))return PLA_Core::err('Kỹ năng chưa cho phép gửi tiêu chí đến AI.',403);
        $runtime=$node['data']['runtime']??null;
        if((int)($node['data']['version']??0)!==$ref['version']||!is_array($runtime)||
            !is_string($runtime['sha256']??null)||!hash_equals($runtime['sha256'],$ref['sha256']))
            return PLA_Core::err('Phiên bản kỹ năng không còn hiệu lực.',409);
        $verified=self::validate($runtime['checks']??null,$runtime['tests']??null);
        if(is_wp_error($verified)||!hash_equals($verified['sha256'],$ref['sha256']))
            return PLA_Core::err('Kiểm thử kỹ năng không còn khớp hợp đồng.',409);
        return ['ref'=>['id'=>$node['id'],'version'=>$ref['version'],'sha256'=>$ref['sha256']],'checks'=>$verified['checks']];
    }

    static function endpoint($request) {
        $id=(int)$request['id'];$input=$request->get_json_params()??[];
        $project=$input['project']??null;$version=$input['version']??null;$action=$input['action']??'';
        if(!is_int($project)||!is_int($version)||$version<1||!in_array($action,['configure','run'],true))
            return PLA_Core::err('Cần dự án, phiên bản và thao tác hợp lệ.',422);
        return PLA_Workspace::locked('records:'.$project,fn()=>PLA_Workspace::transaction(function()use($id,$project,$version,$action,$input){
            $scope=PLA_Advanced::project($project);$node=PLA_Core::get_for_update($id);
            if(!$scope||!$node||$node['kind']!=='skill'||$node['state']!=='active'||$node['parent']!==$project)
                return PLA_Core::err('Không tìm thấy kỹ năng đang hoạt động trong dự án.',404);
            $data=$node['data'];
            if((int)($data['version']??0)!==$version)return PLA_Core::err('Phiên bản kỹ năng đã đổi.',409);
            if($action==='configure'){
                if(($input['confirm']??null)!==true)return PLA_Core::err('Cần xác nhận kích hoạt kỹ năng kiểm định.',422);
                $runtime=self::validate($input['checks']??null,$input['tests']??null);
                if(is_wp_error($runtime))return $runtime;
                $archive=PLA_Core::create('record_version',$id,$node['title'],$data+['previous_state'=>$node['state']],'archived');
                $data['version']=$version+1;
                $data['runtime']=$runtime;
                if(!$archive||!PLA_Core::update($id,$data)||!PLA_Workspace::audit('skill.runtime_configured',$id,['version'=>$data['version'],'sha256'=>$runtime['sha256'],'test_count'=>$runtime['test_count']]))
                    return PLA_Workspace::write_error();
                return PLA_Core::get($id);
            }
            if(PLA_Advanced::cfg()['paused'])return PLA_Core::err('Đã bật dừng thực thi.',409);
            $runtime=$data['runtime']??null;
            if(!is_array($runtime)||!is_string($input['sha256']??null)||!is_string($runtime['sha256']??null)||
                !hash_equals($runtime['sha256'],$input['sha256']))return PLA_Core::err('Cần chọn đúng hợp đồng kỹ năng đã kiểm thử.',409);
            $verified=self::validate($runtime['checks']??null,$runtime['tests']??null);
            if(is_wp_error($verified)||!hash_equals($runtime['sha256'],$verified['sha256']))
                return PLA_Core::err('Hợp đồng hoặc kiểm thử kỹ năng đã thay đổi.',409);
            $evidence=$input['input']??null;
            if(!self::object($evidence,32000))return PLA_Core::err('Đầu vào phải là đối tượng JSON tối đa 32 KB.',422);
            $checks=PLA_Objective_Tasks::evaluate($verified['checks'],json_decode(wp_json_encode($evidence),true));
            $pass=!in_array(false,array_column($checks,'pass'),true);
            if(!PLA_Workspace::audit('skill.runtime_executed',$id,['version'=>$version,'sha256'=>$verified['sha256'],'pass'=>$pass]))
                return PLA_Workspace::write_error();
            return ['skill'=>$id,'version'=>$version,'sha256'=>$verified['sha256'],'test_count'=>$verified['test_count'],'pass'=>$pass,'results'=>$checks,
                'authority'=>'deterministic_validation_only'];
        }));
    }
}
add_action('rest_api_init',[PLA_Skill_Runtime::class,'register']);
