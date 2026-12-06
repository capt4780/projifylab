<?php
if (!defined('ABSPATH')) exit;

/** Small, owner-authored reference notes. Never indexed in shared context. */
final class PLA_Agent_Knowledge {
    const LIMIT=50;
    static function register():void {
        PLA_Core::route('/agent-knowledge/(?P<agent>\d+)','GET,POST',[self::class,'endpoint']);
    }
    static function scope(int $agent,int $project,int $enterprise):bool {
        $p=PLA_Core::get($project);$e=PLA_Core::get($enterprise);
        return $p&&$e&&$p['kind']==='project'&&$p['state']==='active'&&$p['parent']===$enterprise&&
            $e['kind']==='enterprise'&&$e['state']==='active'&&$e['parent']===0&&
            in_array($agent,array_column(PLA_Advanced::roster($p,$e),'id'),true);
    }
    static function belongs(array $n,int $agent,int $project,int $enterprise):bool {
        return $n['kind']==='agent_knowledge'&&$n['parent']===$agent&&
            ($n['data']['project']??null)===$project&&($n['data']['enterprise']??null)===$enterprise;
    }
    static function pin(array $n):array {
        $d=$n['data'];
        return ['id'=>$n['id'],'version'=>$d['version'],'digest'=>hash('sha256',wp_json_encode([
            $n['id'],$n['parent'],$n['state'],$n['title'],$d['project'],$d['enterprise'],$d['version'],$d['content'],$d['source'],$d['share_ai']
        ],JSON_UNESCAPED_UNICODE))];
    }
    static function view(array $n):array {
        return ['pin'=>self::pin($n),'title'=>$n['title'],'state'=>$n['state'],'data'=>$n['data']];
    }
    static function endpoint($r) {
        $get=$r->get_method()==='GET';$x=$get?$r->get_query_params():($r->get_json_params()??[]);
        $a=(int)$r['agent'];$p=(int)($x['project']??0);$e=(int)($x['enterprise']??0);
        if(!self::scope($a,$p,$e))return PLA_Core::err('Nhân sự không thuộc dự án đang hoạt động.',404);
        if($get)return ['agent'=>$a,'project'=>$p,'enterprise'=>$e,'notes'=>array_map([self::class,'view'],
            array_values(array_filter(PLA_Core::rows('agent_knowledge',$a,self::LIMIT),fn($n)=>self::belongs($n,$a,$p,$e))))];
        return PLA_Workspace::locked('agent-knowledge:'.$a,fn()=>PLA_Workspace::transaction(function()use($a,$p,$e,$x){
            if(!self::scope($a,$p,$e))return PLA_Core::err('Phạm vi đã thay đổi.',409);
            $id=(int)($x['id']??0);$old=$id?PLA_Core::get($id):null;
            if($id&&(!$old||!self::belongs($old,$a,$p,$e)))return PLA_Core::err('Không tìm thấy kiến thức.',404);
            if($id&&($x['expected']??null)!==self::pin($old))return PLA_Core::err('Phiên bản đã thay đổi, tải lại.',409);
            $title=PLA_Core::text($x['title']??'',180);$content=PLA_Core::text($x['content']??'',4000);$source=PLA_Core::text($x['source']??'',500);
            if(!$title||!$content||!$source)return PLA_Core::err('Cần tiêu đề, nội dung và nguồn tham chiếu.',422);
            $archive=($x['archive']??false)===true;
            $share=!$archive&&($x['share_ai']??false)===true;
            if(!$id&&count(PLA_Core::rows('agent_knowledge',$a,self::LIMIT))>=self::LIMIT)return PLA_Core::err('Giới hạn 50 ghi chú cho mỗi nhân sự.',409);
            $d=['project'=>$p,'enterprise'=>$e,'version'=>($old['data']['version']??0)+1,'content'=>$content,'source'=>$source,'share_ai'=>$share];
            $state=$archive?'archived':'active';
            if($old){
                // Retain only the last ten versions as owner-readable reference history, never dispatch them.
                $d['history']=array_slice(array_merge([['pin'=>self::pin($old),'title'=>$old['title'],'state'=>$old['state'],'content'=>$old['data']['content'],'source'=>$old['data']['source'],'share_ai'=>$old['data']['share_ai']]],$old['data']['history']??[]),0,10);
                if(!PLA_Core::update($id,$d,$state,$title))return PLA_Workspace::write_error();
            }else $id=PLA_Core::create('agent_knowledge',$a,$title,$d,$state);
            if(!$id||!PLA_Workspace::audit('agent_knowledge.saved',$id,['agent'=>$a,'project'=>$p,'version'=>$d['version'],'share_ai'=>$share,'state'=>$state]))return PLA_Workspace::write_error();
            return self::view(PLA_Core::get($id));
        }));
    }
    /** Only exact, currently shareable pins belonging to the single R and scope. */
    static function resolve($pins,int $agent,int $project,int $enterprise) {
        if(!is_array($pins)||!array_is_list($pins)||count($pins)>3)return PLA_Core::err('Chọn tối đa ba nguồn kiến thức.',422);
        if(!$pins)return [];
        if(!self::scope($agent,$project,$enterprise))return PLA_Core::err('Phạm vi kiến thức không còn hiệu lực.',409);
        $out=[];$seen=[];
        foreach($pins as $pin){
            if(!is_array($pin)||!is_int($pin['id']??null)||!is_int($pin['version']??null)||!is_string($pin['digest']??null)||isset($seen[$pin['id']]))
                return PLA_Core::err('Tham chiếu kiến thức không hợp lệ.',422);
            $n=PLA_Core::get($pin['id']);
            if(!$n||!self::belongs($n,$agent,$project,$enterprise)||$n['state']!=='active'||empty($n['data']['share_ai'])||self::pin($n)!==$pin)
                return PLA_Core::err('Nguồn kiến thức không còn được cấp quyền hoặc phiên bản đã thay đổi.',409);
            $seen[$pin['id']]=true;
            $out[]=['ref'=>'knowledge:'.$pin['id'].'@'.$pin['version'].'#'.$pin['digest'],'title'=>$n['title'],'source'=>$n['data']['source'],'content'=>$n['data']['content']];
        }
        return $out;
    }
}
add_action('rest_api_init',[PLA_Agent_Knowledge::class,'register']);
