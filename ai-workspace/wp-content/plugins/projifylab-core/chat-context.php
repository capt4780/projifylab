<?php
if (!defined('ABSPATH')) exit;

/** Explicit, conversation-scoped, exact-byte text attachments and advisory chat decisions. */
final class PLA_Chat_Context {
    const MAX_BYTES=16000;
    const MAX_FILES=2;
    const MIME=['text/plain'=>'txt','text/csv'=>'csv'];
    const FORMATS=['txt','md','csv','json'];
    static function register():void {
        PLA_Core::route('/chat-attachment/(?P<id>\d+)','GET',[self::class,'preview']);
        PLA_Core::route('/chat-review/(?P<id>\d+)','POST',[self::class,'review']);
    }
    // Metadata is deliberately resolved again at every AI checkpoint, not trusted from the client.
    static function metadata(int $conversation,int $id) {
        $chain=PLA_Core::chain($conversation);$node=PLA_Core::get($id);
        if(!$chain||!$node||$node['state']!=='active'||$node['parent']!==$chain[1]['id']||!in_array($node['kind'],['file','artifact'],true))
            return PLA_Core::err('Tệp không thuộc dự án của hội thoại đang hoạt động.',404);
        $d=$node['data'];$format=$node['kind']==='file'?(($d['category']??'')==='knowledge'?(self::MIME[$d['mime']??'']??null):null):($d['format']??null);
        if(!in_array($format,self::FORMATS,true)||!is_string($d['drive_id']??null)||!$d['drive_id']||!is_int($d['size']??null)||$d['size']<1||$d['size']>self::MAX_BYTES)
            return PLA_Core::err('Chỉ hỗ trợ tệp văn bản UTF-8 (TXT/CSV hoặc sản phẩm MD/TXT/CSV/JSON), tối đa 16 KB/tệp.',422);
        $version=$node['kind']==='artifact'?(int)($d['version']??0):0;
        $sha=$d['sha256']??null;
        if(($node['kind']==='artifact'&&(!$version||!$sha))||($sha!==null&&(!is_string($sha)||!preg_match('/^[a-f0-9]{64}$/D',$sha))))return PLA_Core::err('Thiếu phiên bản hoặc checksum hợp lệ.',409);
        return ['id'=>$id,'version'=>$version,'sha256'=>$sha,'format'=>$format,'title'=>$node['title'],'size'=>$d['size'],'drive_id'=>$d['drive_id']];
    }
    static function read(array $meta,string $token) {
        $body=PLA_Core::request('https://www.googleapis.com/drive/v3/files/'.rawurlencode($meta['drive_id']).'?alt=media','GET',['Authorization'=>'Bearer '.$token],null,10,false,self::MAX_BYTES+1);
        if(is_wp_error($body))return $body;
        if(!is_string($body)||strlen($body)!==$meta['size']||strlen($body)>self::MAX_BYTES||!mb_check_encoding($body,'UTF-8')||trim($body)===''||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$body))
            return PLA_Core::err('Tệp thay đổi kích thước, không phải văn bản UTF-8 hoặc vượt giới hạn.',422);
        $sha=hash('sha256',$body);
        if($meta['sha256']!==null&&!hash_equals($meta['sha256'],$sha))return PLA_Core::err('Nội dung Drive không khớp checksum.',409);
        return ['content'=>$body,'sha256'=>$sha];
    }
    static function preview($r) {
        $c=(int)$r->get_param('conversation');$m=self::metadata($c,(int)$r['id']);
        if(is_wp_error($m))return $m;
        $token=PLA_Core::google_token();if(is_wp_error($token))return $token;
        $b=self::read($m,$token);if(is_wp_error($b))return $b;
        if(self::metadata($c,$m['id'])!==$m)return PLA_Core::err('Tệp thay đổi trong lúc đọc.',409);
        return ['conversation'=>$c,'reference'=>['id'=>$m['id'],'version'=>$m['version'],'sha256'=>$b['sha256']],'title'=>$m['title'],'format'=>$m['format'],'size'=>$m['size'],'content'=>$b['content']];
    }
    static function references(int $conversation,$input) {
        if($input===null)return [];
        if(!is_array($input)||!array_is_list($input)||count($input)>self::MAX_FILES)return PLA_Core::err('Tối đa hai tệp cho mỗi yêu cầu.',422);
        $refs=[];$seen=[];
        foreach($input as $x){
            if(!is_array($x)||($x['confirm']??null)!==true||!is_int($x['id']??null)||!is_int($x['version']??null)||!is_string($x['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$x['sha256'])||isset($seen[$x['id']]))
                return PLA_Core::err('Cần xác nhận từng tệp và phiên bản chính xác.',422);
            $m=self::metadata($conversation,$x['id']);if(is_wp_error($m))return $m;
            if($m['version']!==$x['version']||($m['sha256']!==null&&!hash_equals($m['sha256'],$x['sha256'])))return PLA_Core::err('Phiên bản tệp đã thay đổi; xem lại.',409);
            $seen[$x['id']]=true;$refs[]=['id'=>$x['id'],'version'=>$x['version'],'sha256'=>$x['sha256'],'confirm'=>true];
        }
        return $refs;
    }
    static function hydrate(int $conversation,array $refs) {
        $valid=self::references($conversation,$refs);if(is_wp_error($valid))return $valid;
        if(!$refs)return [];
        $chain=PLA_Core::chain($conversation);if(!$chain||!PLA_Workspace::allows_ai($chain[2]))return PLA_Core::err('Quyền gửi dữ liệu không còn hiệu lực.',403);
        $token=PLA_Core::google_token();if(is_wp_error($token))return $token;
        $out=[];
        foreach($refs as $ref){
            $m=self::metadata($conversation,$ref['id']);if(is_wp_error($m))return $m;
            if($m['version']!==$ref['version'])return PLA_Core::err('Phiên bản đã đổi.',409);
            $b=self::read($m,$token);if(is_wp_error($b))return $b;
            if(!hash_equals($ref['sha256'],$b['sha256'])||self::metadata($conversation,$ref['id'])!==$m)return PLA_Core::err('Tệp thay đổi; không gửi AI.',409);
            $out[]=['ref'=>'chat-file:'.$m['id'].'@'.$m['version'].'#'.$b['sha256'],'title'=>$m['title'],'format'=>$m['format'],'content'=>$b['content'],'basis'=>'owner_selected_untrusted_exact_bytes'];
        }
        $chain=PLA_Core::chain($conversation);$valid=self::references($conversation,$refs);
        if(is_wp_error($valid)||!$chain||!PLA_Workspace::allows_ai($chain[2]))return PLA_Core::err('Phạm vi hoặc quyền đã thay đổi.',409);
        return $out;
    }
    static function digest(int $id,int $conversation,array $d):string {
        return PLA_Evolution::hash([$id,$conversation,$d['answer_message'],$d['answer_sha256'],$d['gate'],$d['review']??null,$d['cross_review']??null,$d['attachment_refs']??[]]);
    }
    static function review($r) {
        $id=(int)$r['id'];$x=$r->get_json_params()??[];$reason=PLA_Customer_Simulation::input_text($x['reason']??null,1000);$decision=$x['decision']??null;
        if(!in_array($decision,['acknowledge','reject'],true)||$reason===null||($x['confirm']??null)!==true||!is_string($x['digest']??null))return PLA_Core::err('Cần quyết định, lý do và xác nhận.',422);
        return PLA_Workspace::locked('task:'.$id,fn()=>PLA_Workspace::transaction(function()use($id,$x,$decision,$reason){
            global $wpdb;
            $t=PLA_Core::get_for_update($id);
            if(!$t||$t['kind']!=='task'||($t['data']['type']??'')!=='chat'||$t['parent']!==(int)($x['conversation']??0)||!PLA_Core::chain($t['parent']))return PLA_Core::err('Không tìm thấy tác vụ chat.',404);
            $d=$t['data'];
            if($t['state']!=='needs_review'||empty($d['chat_review_digest'])||!hash_equals($d['chat_review_digest'],$x['digest'])||!hash_equals(self::digest($id,$t['parent'],$d),$x['digest']))return PLA_Core::err('Bản trả lời đã thay đổi hoặc đã xử lý.',409);
            $msg=$wpdb->get_row($wpdb->prepare('SELECT content FROM '.PLA_Core::messages()." WHERE id=%d AND conversation=%d AND role='assistant'",$d['answer_message'],$t['parent']),ARRAY_A);
            if(!$msg||!hash_equals($d['answer_sha256'],hash('sha256',$msg['content'])))return PLA_Core::err('Không xác minh được đúng nội dung trả lời; không ghi nhận.',409);
            $d['chat_decision']=['decision'=>$decision,'reason'=>$reason,'actor'=>get_current_user_id(),'at'=>gmdate('c'),'basis'=>'advisory_only','digest'=>$x['digest']];
            if(!PLA_Core::update($id,$d,'done')||!PLA_Workspace::audit('chat.'.$decision,$id,['digest'=>$x['digest'],'effect'=>'record_only']))return PLA_Workspace::write_error();
            return PLA_Core::get($id);
        }));
    }
}
add_action('rest_api_init',[PLA_Chat_Context::class,'register']);
