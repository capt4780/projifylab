<?php
if (!defined('ABSPATH')) exit;

/** Owner-controlled, project-specific RACI-VS eligibility. Relations never grant authority. */
final class PLA_Workforce_Policy {
    const ROLES=['R','A','C','I','V','S'];
    const LIMIT=100;
    static function register():void {
        PLA_Core::route('/workforce-policy/(?P<project>\d+)','GET,POST',[self::class,'endpoint']);
    }
    static function policy(array $p):array {
        return $p['data']['workforce_policy']??['version'=>0,'enabled'=>false,'members'=>[]];
    }
    static function roles(array $p,int $id):array {
        $policy=self::policy($p);
        return empty($policy['enabled'])?self::ROLES:($policy['members'][$id]['roles']??[]);
    }
    static function permits(array $p,array $raci):bool {
        foreach(self::ROLES as $role)foreach($raci[$role]??[] as $id)
            if(!in_array($role,self::roles($p,$id),true))return false;
        return true;
    }
    // Once configured, pin the revision even when disabled, so enable/disable cannot revive stale work.
    static function task_digest(array $p,array $e):?string {
        $policy=self::policy($p);
        return empty($policy['enabled'])&&empty($policy['version'])?null:self::snapshot($p,PLA_Advanced::roster($p,$e));
    }
    static function task_current(array $chain,array $d):bool {
        [$c,$p,$e]=$chain;
        if(($d['workforce_digest']??null)!==self::task_digest($p,$e))return false;
        if(empty(self::policy($p)['enabled']))return true;
        $ids=array_column(PLA_Advanced::roster($p,$e),'id');
        $raci=$d['raci']??[];
        if(!empty($d['requested_agent']))$raci['R']=array_merge((array)($raci['R']??[]),[(int)$d['requested_agent']]);
        foreach(self::ROLES as $role){
            if($role==='S'&&is_string($raci[$role]??null))continue; // owner approval, never an AI grant
            foreach((array)($raci[$role]??[]) as $id){
                if(!is_int($id)||!in_array($id,$ids,true)||!in_array($role,self::roles($p,$id),true))return false;
            }
        }
        return true;
    }
    // A project can narrow, never expand, a global staff tool grant.
    static function tool_permitted(array $p,int $id,string $tool):bool {
        if(!isset(PLA_Objective_Tools::GRANTS[$tool]))return false;
        $policy=self::policy($p);
        if(empty($policy['enabled']))return true;
        $member=$policy['members'][$id]??[];
        return in_array('R',$member['roles']??[],true)&&in_array($tool,$member['tools']??[],true);
    }
    static function candidates(array $p,array $ids,string $role):array {
        return array_values(array_filter($ids,fn($id)=>in_array($role,self::roles($p,$id),true)));
    }
    static function suggestions(array $a):array {
        $code=$a['data']['code']??'';
        // Conservative suggestions, never implicit grants or proof of expertise.
        if(preg_match('/^PLA-(EXE|PM|MGT)\d+$/D',$code))return ['R','A','C','I','S'];
        if(preg_match('/^PLA-(QA|LEG|AUD)\d+$/D',$code))return ['R','C','I','V'];
        return ['R','C','I'];
    }
    static function scope(int $p,int $e) {
        $project=PLA_Core::get($p);$enterprise=PLA_Core::get($e);
        if(!$project||$project['kind']!=='project'||$project['state']!=='active'||$project['parent']!==$e||
            !$enterprise||$enterprise['kind']!=='enterprise'||$enterprise['state']!=='active'||$enterprise['parent']!==0)
            return PLA_Core::err('Dự án không thuộc doanh nghiệp đang hoạt động.',404);
        return [$project,$enterprise,PLA_Advanced::roster($project,$enterprise)];
    }
    static function snapshot(array $project,array $roster):string {
        $ids=array_column($roster,'id');sort($ids,SORT_NUMERIC);
        return hash('sha256',wp_json_encode([$project['id'],$ids,self::policy($project)]));
    }
    static function view(array $p,array $roster):array {
        $policy=self::policy($p);
        return ['project'=>$p['id'],'enterprise'=>$p['parent'],'revision'=>$policy['version'],'enabled'=>$policy['enabled'],
            'digest'=>self::snapshot($p,$roster),'limit'=>self::LIMIT,'roster'=>array_map(function($a)use($policy,$p){
                $m=$policy['members'][$a['id']]??[];
                return ['id'=>$a['id'],'code'=>$a['data']['code']??'','title'=>$a['title'],'department'=>$a['data']['department']??'',
                    'roles'=>self::roles($p,$a['id']),'configured_roles'=>$m['roles']??null,'manager'=>$m['manager']??0,'collaborators'=>$m['collaborators']??[],
                    'suggested_roles'=>self::suggestions($a),'configured_tools'=>$m['tools']??[],
                    'global_tools'=>array_keys(array_filter(PLA_Objective_Tools::GRANTS,fn($field)=>($a['data'][$field]??null)===true)),
                    'effective_tools'=>array_keys(array_filter(PLA_Objective_Tools::GRANTS,fn($field,$name)=>($a['data'][$field]??null)===true&&self::tool_permitted($p,$a['id'],$name),ARRAY_FILTER_USE_BOTH))];
            },$roster)];
    }
    static function normalize($rows,array $roster) {
        $ids=array_column($roster,'id');sort($ids,SORT_NUMERIC);
        if(!is_array($rows)||!array_is_list($rows)||count($rows)!==count($ids)||count($rows)>self::LIMIT)
            return PLA_Core::err('Cần cấu hình toàn bộ đội dự án (tối đa 100 nhân sự).',422);
        $members=[];
        foreach($rows as $row){
            $id=$row['id']??null;$roles=$row['roles']??null;$manager=$row['manager']??null;$peers=$row['collaborators']??null;$tools=$row['tools']??[];
            if(!is_int($id)||!in_array($id,$ids,true)||isset($members[$id])||!is_array($roles)||!array_is_list($roles)||count($roles)>6||
                !is_int($manager)||$manager===$id||($manager!==0&&!in_array($manager,$ids,true))||!is_array($peers)||!array_is_list($peers)||count($peers)>20)
                return PLA_Core::err('Nhân sự hoặc quan hệ không hợp lệ.',422);
            foreach($roles as $r)if(!is_string($r)||!in_array($r,self::ROLES,true))return PLA_Core::err('Vai trò không hợp lệ.',422);
            foreach($peers as $peer)if(!is_int($peer)||$peer===$id||!in_array($peer,$ids,true))return PLA_Core::err('Phối hợp phải cùng đội dự án.',422);
            if(count(array_unique($roles))!==count($roles)||count(array_unique($peers))!==count($peers))return PLA_Core::err('Vai trò hoặc cộng tác bị trùng.',422);
            if(!is_array($tools)||!array_is_list($tools)||count($tools)>count(PLA_Objective_Tools::GRANTS)||($tools&&!in_array('R',$roles,true)))
                return PLA_Core::err('Quyền công cụ chỉ được cấp cho R.',422);
            foreach($tools as $tool)if(!is_string($tool)||!isset(PLA_Objective_Tools::GRANTS[$tool]))return PLA_Core::err('Công cụ không hợp lệ.',422);
            if(count(array_unique($tools))!==count($tools))return PLA_Core::err('Công cụ trùng.',422);
            sort($peers,SORT_NUMERIC);
            $members[$id]=['roles'=>array_values(array_intersect(self::ROLES,$roles)),'manager'=>$manager,'collaborators'=>$peers,'tools'=>array_values(array_intersect(array_keys(PLA_Objective_Tools::GRANTS),$tools))];
        }
        foreach($members as $id=>$m){
            $seen=[$id=>true];$parent=$m['manager'];
            while($parent){if(isset($seen[$parent]))return PLA_Core::err('Cơ cấu cấp trên có vòng lặp.',422);$seen[$parent]=true;$parent=$members[$parent]['manager'];}
        }
        ksort($members,SORT_NUMERIC);
        return $members;
    }
    static function endpoint($r) {
        $get=$r->get_method()==='GET';$x=$get?$r->get_query_params():($r->get_json_params()??[]);
        $p=(int)$r['project'];$e=(int)($x['enterprise']??0);
        $scope=self::scope($p,$e);if(is_wp_error($scope))return $scope;
        if($get)return self::view($scope[0],$scope[2]);
        if(($x['confirm']??null)!==true||!is_string($x['digest']??null)||!is_bool($x['enabled']??null))return PLA_Core::err('Cần xác nhận thay đổi quyền.',422);
        return PLA_Workspace::locked('node:'.$p,fn()=>PLA_Workspace::transaction(function()use($p,$e,$x){
            $scope=self::scope($p,$e);if(is_wp_error($scope))return $scope;
            [$project,,$roster]=$scope;
            if(!hash_equals(self::snapshot($project,$roster),$x['digest']))return PLA_Core::err('Đội ngũ hoặc ma trận đã đổi. Tải lại.',409);
            $members=self::normalize($x['members']??null,$roster);if(is_wp_error($members))return $members;
            $d=$project['data'];$version=self::policy($project)['version']+1;
            $d['workforce_policy']=['version'=>$version,'enabled'=>$x['enabled'],'members'=>$members];
            if(!PLA_Core::update($p,$d)||!PLA_Workspace::audit('workforce.policy_updated',$p,['version'=>$version,'enabled'=>$x['enabled'],'members'=>count($members)]))return PLA_Workspace::write_error();
            return self::view(PLA_Core::get($p),$roster);
        }));
    }
}
add_action('rest_api_init',[PLA_Workforce_Policy::class,'register']);
