<?php
if (!defined('ABSPATH')) exit;

/** Explicit, one-request carryover of exact local messages within an active project. */
final class PLA_Conversation_Context {
    const MAX_MESSAGES=3;
    const MAX_MESSAGE_BYTES=4000;
    const MAX_BYTES=9000;
    static function register():void {
        PLA_Core::route('/conversation-context/(?P<id>\d+)','GET',[self::class,'preview']);
    }
    static function scope(int $target,int $source):bool {
        if($target===$source)return false;
        $t=PLA_Core::chain($target);$s=PLA_Core::chain($source);
        return $t&&$s&&$t[1]['id']===$s[1]['id']&&$t[2]['id']===$s[2]['id'];
    }
    static function record(int $source,array $m):?array {
        if(!in_array($m['role']??'', ['user','assistant'],true)||!is_string($m['content']??null)||trim($m['content'])===''||strlen($m['content'])>self::MAX_MESSAGE_BYTES)return null;
        $id=(int)$m['id'];
        $pin=['source'=>$source,'message'=>$id,'sha256'=>hash('sha256',wp_json_encode([$source,$id,$m['role'],$m['content'],$m['created'],$m['model']],JSON_UNESCAPED_UNICODE))];
        return ['reference'=>$pin,'role'=>$m['role'],'content'=>$m['content'],'created'=>$m['created'],'model'=>$m['model']];
    }
    static function preview($r) {
        $target=(int)$r['id'];$source=(int)$r->get_param('source');
        if(!self::scope($target,$source))return PLA_Core::err('Hội thoại nguồn không thuộc cùng dự án đang hoạt động.',404);
        $records=[];
        foreach(PLA_Core::hist($source,20) as $m){$record=self::record($source,$m);if($record)$records[]=$record;}
        if(!self::scope($target,$source))return PLA_Core::err('Phạm vi đã đổi.',409);
        return ['target'=>$target,'source'=>$source,'messages'=>$records,'max_messages'=>self::MAX_MESSAGES,'max_bytes'=>self::MAX_BYTES];
    }
    /** Validate exact complete messages; no persistent copy of source content in task metadata. */
    static function hydrate(int $target,$refs) {
        if($refs===null||$refs===[])return [];
        if(!is_array($refs)||!array_is_list($refs)||count($refs)>self::MAX_MESSAGES)return PLA_Core::err('Chọn tối đa ba tin nhắn.',422);
        global $wpdb;$seen=[];$out=[];$total=0;
        foreach($refs as $ref){
            if(!is_array($ref)||!is_int($ref['source']??null)||!is_int($ref['message']??null)||!is_string($ref['sha256']??null)||
                !preg_match('/^[a-f0-9]{64}$/D',$ref['sha256'])||($ref['confirm']??null)!==true||isset($seen[$ref['message']]))
                return PLA_Core::err('Cần xác nhận đúng từng tin nhắn và phiên bản.',422);
            $source=$ref['source'];
            if(!self::scope($target,$source))return PLA_Core::err('Hội thoại nguồn không thuộc cùng dự án đang hoạt động.',404);
            $m=$wpdb->get_row($wpdb->prepare('SELECT id,role,content,model,created FROM '.PLA_Core::messages().' WHERE conversation=%d AND id=%d',$source,$ref['message']),ARRAY_A);
            $record=$m?self::record($source,$m):null;
            if(!$record||!hash_equals($record['reference']['sha256'],$ref['sha256']))return PLA_Core::err('Tin nhắn nguồn đã đổi hoặc không còn lưu cục bộ.',409);
            $total+=strlen($record['content']);if($total>self::MAX_BYTES)return PLA_Core::err('Tổng ngữ cảnh kế thừa vượt 9 KB.',422);
            $seen[$ref['message']]=true;
            $out[]=['ref'=>'conversation:'.$source.'/message:'.$ref['message'].'#'.$ref['sha256'],'role'=>$record['role'],'content'=>$record['content'],'created'=>$record['created']];
        }
        return $out;
    }
    static function references(int $target,$input) {
        $valid=self::hydrate($target,$input);if(is_wp_error($valid))return $valid;
        if(!$valid)return [];
        return array_map(fn($ref)=>['source'=>$ref['source'],'message'=>$ref['message'],'sha256'=>$ref['sha256'],'confirm'=>true],$input);
    }
}
add_action('rest_api_init',[PLA_Conversation_Context::class,'register']);
