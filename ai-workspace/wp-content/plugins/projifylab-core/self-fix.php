<?php
if (!defined('ABSPATH')) exit;

/** Bounded remediation: review metadata and an optional owner-redacted excerpt, then queue one normal AI edit. */
final class PLA_Self_Fix {
    const MAX_DEPTH=3;
    static function register():void {
        PLA_Core::route('/github-build/(?P<id>\d+)/diagnostics','GET',[self::class,'diagnostics']);
        PLA_Core::route('/github-build/(?P<id>\d+)/repair','POST',[self::class,'start']);
    }
    static function scope(int $id,int $project) {
        $build=PLA_Core::get($id);
        if(!$build||$build['kind']!=='github_build'||$build['state']!=='active')return PLA_Core::err('Build không khả dụng.',404);
        $snap=PLA_GitHub_Studio::target($build['parent'],$project);$b=$build['data'];
        $candidate=$snap?PLA_Source_Control::target((int)($snap['data']['source_candidate']??0),$project):null;
        if(!$candidate||$candidate['state']!=='published'||$candidate['data']['published_snapshot']!==$snap['id']||
            $b['status']!=='completed'||$b['conclusion']!=='failure'||$b['commit']!==$snap['data']['commit']||
            $b['repo_id']!==$snap['data']['repo_id']||$b['repo']!==$snap['data']['repo']||$candidate['data']['commit']!==$b['commit']||
            !PLA_Source_Control::permitted_repo($candidate['data'])||!isset($candidate['data']['task_origin'])||!PLA_Source_Control::task_valid($candidate['data']))
            return PLA_Core::err('Cần build thất bại đã xác minh của ứng viên AI đã nghiệm thu.',409);
        $depth=($candidate['data']['task_origin']['repair_depth']??0)+1;
        if($depth>self::MAX_DEPTH)return PLA_Core::err('Đã đạt giới hạn 3 lượt sửa; cần chủ sở hữu xử lý thủ công.',409);
        $task=PLA_Core::get($candidate['data']['task_origin']['task']);
        return [$build,$snap,$candidate,$task,$depth];
    }
    static function report(array $scope) {
        [$build,$snap,$candidate,$task,$depth]=$scope;$b=$build['data'];$d=$candidate['data'];
        $jobs=PLA_GitHub_Studio::failure_jobs($snap,$b);if(is_wp_error($jobs))return $jobs;
        $report=['build'=>$build['id'],'snapshot'=>$snap['id'],'candidate'=>$candidate['id'],'run'=>$b['run_id'],'attempt'=>$b['run_attempt'],
            'commit'=>$b['commit'],'workflow'=>$b['workflow'],'bundle'=>$d['bundle'],'version'=>$d['version'],'sha256'=>$d['bundle_sha'],
            'depth'=>$depth,'jobs'=>$jobs['jobs'],'listing'=>$jobs['listing']];
        if(!empty($d['lifecycle_revision']))$report['lifecycle_revision']=$d['lifecycle_revision'];
        return ['report'=>$report,'digest'=>hash('sha256',wp_json_encode($report))];
    }
    static function diagnostics($r) {
        $scope=self::scope((int)$r['id'],(int)$r->get_param('project'));if(is_wp_error($scope))return $scope;
        return self::report($scope);
    }
    // Recheck the precise locally observed failure and source; never automatically rerun Actions.
    static function valid(array $data):bool {
        $repair=$data['repair']??null;if(!$repair)return true;
        $p=$repair['report']??[];$scope=self::scope((int)($p['build']??0),(int)$data['project']);
        if(is_wp_error($scope))return false;
        [$build,$snap,$candidate,$task,$depth]=$scope;$b=$build['data'];$d=$candidate['data'];
        return $p['snapshot']===$snap['id']&&$p['candidate']===$candidate['id']&&$p['attempt']===$b['run_attempt']&&$p['run']===$b['run_id']&&
            $p['commit']===$b['commit']&&$p['workflow']===$b['workflow']&&$p['bundle']===$d['bundle']&&$p['version']===$d['version']&&$p['sha256']===$d['bundle_sha']&&$p['depth']===$depth&&
            ($data['code_pin']['bundle']??null)===$p['bundle']&&($data['code_pin']['version']??null)===$p['version']&&($data['code_pin']['sha256']??null)===$p['sha256']&&
            ($data['code_pin']['lifecycle_revision']??0)===($p['lifecycle_revision']??0)&&($p['lifecycle_revision']??0)===($d['lifecycle_revision']??0)&&
            hash_equals(hash('sha256',wp_json_encode($p)),$repair['digest']??'');
    }
    static function current(array $data):bool {
        if(empty($data['repair']))return true;
        if(!self::valid($data))return false;
        $scope=self::scope($data['repair']['report']['build'],$data['project']);
        if(is_wp_error($scope))return false;
        $report=self::report($scope);
        return !is_wp_error($report)&&hash_equals($data['repair']['digest'],$report['digest'])&&self::valid($data);
    }
    static function start($r) {
        $x=$r->get_json_params()??[];$project=$x['project']??0;
        if(!is_int($project)||($x['share_diagnostics']??null)!==true||($x['share_code']??null)!==true||!is_string($x['digest']??null))
            return PLA_Core::err('Cần duyệt gửi chính xác mã và metadata lỗi tới AI.',403);
        $excerpt=$x['excerpt']??'';
        if(!is_string($excerpt)||strlen($excerpt)>3000||!mb_check_encoding($excerpt,'UTF-8')||str_contains($excerpt,"\0"))
            return PLA_Core::err('Đoạn log đã lọc tối đa 3.000 byte UTF-8.',422);
        $scope=self::scope((int)$r['id'],$project);if(is_wp_error($scope))return $scope;
        [$build,$snap,$candidate,$parent,$depth]=$scope;
        return PLA_Workspace::locked('repair:'.$candidate['id'],function()use($scope,$project,$x,$excerpt,$candidate,$parent){
            global $wpdb;$table=PLA_Core::table();$key='self-fix-'.$candidate['id'];
            $existing=PLA_Core::row($wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE parent=%d AND request_key=%s",$parent['parent'],$key),ARRAY_A));
            if($wpdb->last_error)return PLA_Workspace::write_error();
            if($existing){
                if($existing['kind']!=='task'||($existing['data']['repair']['digest']??'')!==$x['digest']||($existing['data']['repair']['excerpt']??null)!==$excerpt)
                    return PLA_Core::err('Ứng viên đã có một lượt sửa; không tạo thêm.',409);
                return $existing;
            }
            $fresh=self::scope($scope[0]['id'],$project);if(is_wp_error($fresh))return $fresh;
            $report=self::report($fresh);if(is_wp_error($report))return $report;
            if(!hash_equals($report['digest'],$x['digest']))return PLA_Core::err('Báo cáo lỗi đã thay đổi; mở lại để duyệt.',409);
            $report['excerpt']=$excerpt;
            $p=$report['report'];$pin=PLA_Objective_Tools::pin($project,$p['bundle'],$p['version']);
            if(is_wp_error($pin)||$pin['sha256']!==$p['sha256']||($pin['lifecycle_revision']??0)!==($p['lifecycle_revision']??0))return PLA_Core::err('Gói mã đã thay đổi; không sửa nhầm phiên bản.',409);
            $req=new WP_REST_Request('POST');$req->set_header('Content-Type','application/json');
            $req->set_body(wp_json_encode(['conversation'=>$parent['parent'],'title'=>'Self-Fix · Actions #'.$p['run'].' · lượt '.$p['depth'],
                'raci'=>$parent['data']['raci'],'depends_on'=>[$parent['id']],'critical'=>!empty($parent['data']['critical']),
                'auto_execute'=>true,'share_execution'=>true,'share_code'=>true,'code_target'=>['bundle'=>$p['bundle'],'version'=>$p['version'],'base_lifecycle'=>$p['lifecycle_revision']??0],
                'instructions'=>'Phân tích báo cáo lỗi đã cấp quyền. Nếu có đủ bằng chứng, đề xuất sửa nội dung các tệp được chọn; nếu thiếu dữ liệu, nêu rõ. Không suy diễn đã build thành công.',
                'criteria'=>[['field'=>'reviewed_patch','op'=>'equals','value'=>true]],'require_signoff'=>true]));
            return PLA_Objective_Tasks::create($req,$report,$key);
        });
    }
}
add_action('rest_api_init',[PLA_Self_Fix::class,'register']);
