<?php
if (!defined('ABSPATH')) exit;

/** Native Google Workspace products, with explicit bounded input and read-back verification. */
final class PLA_Office {
    const MIME=['docs'=>'application/vnd.google-apps.document','sheets'=>'application/vnd.google-apps.spreadsheet','slides'=>'application/vnd.google-apps.presentation'];

    static function normalize(string $kind,string $content) {
        if(!isset(self::MIME[$kind])||!trim($content)||strlen($content)>150000||!mb_check_encoding($content,'UTF-8'))
            return PLA_Core::err('Nội dung không hợp lệ hoặc vượt 150 KB.',422);
        if($kind==='docs'){
            // Google strips certain control characters; reject them rather than silently changing text.
            if(preg_match('/[\x00-\x08\x0B-\x1F\x7F]|[\x{E000}-\x{F8FF}]/u',$content))
                return PLA_Core::err('Tài liệu chứa ký tự điều khiển không được hỗ trợ.',422);
            return $content;
        }
        $data=json_decode($content,true);
        $max=$kind==='sheets'?100:30;
        if(!is_array($data)||!array_is_list($data)||!$data||count($data)>$max)
            return PLA_Core::err('Cần mảng JSON có tối đa '.$max.' dòng/slide.',422);
        if($kind==='sheets'){
            foreach($data as $row){
                if(!is_array($row)||!array_is_list($row)||count($row)>30)return PLA_Core::err('Mỗi dòng tối đa 30 cột.',422);
                foreach($row as $value){
                    if($value!==null&&!is_scalar($value))return PLA_Core::err('Ô chỉ nhận văn bản, số, boolean hoặc null.',422);
                    if(is_int($value)&&abs($value)>9007199254740991)return PLA_Core::err('Số nguyên quá lớn; nhập dạng văn bản để bảo toàn chữ số.',422);
                    if(is_float($value)&&!is_finite($value))return PLA_Core::err('Số phải hữu hạn.',422);
                }
            }
            $data=self::cells($data);
            if(!$data)return PLA_Core::err('Bảng tính phải có ít nhất một ô có dữ liệu.',422);
            return $data;
        }
        $slides=[];
        foreach($data as $slide){
            if(!is_array($slide)||!is_string($slide['title']??null)||!is_string($slide['body']??null)||
               !trim($slide['title'])||mb_strlen($slide['title'])>160||mb_strlen($slide['body'])>1500||
               preg_match('/[\x00-\x08\x0B-\x1F\x7F]|[\x{E000}-\x{F8FF}]/u',$slide['title'].$slide['body']))
                return PLA_Core::err('Mỗi slide cần tiêu đề (1–160 ký tự), nội dung tối đa 1500 ký tự, không có ký tự điều khiển.',422);
            $slides[]=['title'=>$slide['title'],'body'=>$slide['body']];
        }
        return $slides;
    }
    // Sheets omits empty trailing cells/rows. Treat only blanks as equivalent; preserve 0 and false.
    static function cells(array $rows): array {
        $out=[];
        foreach($rows as $row){
            $row=array_map(fn($v)=>$v===null?'':(is_int($v)||is_float($v)?(float)$v:$v),$row);
            while($row&&end($row)==='')array_pop($row);
            $out[]=$row;
        }
        while($out&&end($out)===[])array_pop($out);
        return $out;
    }
    static function digest($value):string {
        return hash('sha256',wp_json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }
    static function plan(string $kind,string $id,$data):array {
        $id=rawurlencode($id);
        if($kind==='docs')return ['url'=>'https://docs.googleapis.com/v1/documents/'.$id.':batchUpdate','method'=>'POST',
            'body'=>['requests'=>[['insertText'=>['location'=>['index'=>1],'text'=>$data]]]],
            'read'=>'https://docs.googleapis.com/v1/documents/'.$id];
        if($kind==='sheets')return ['url'=>'https://sheets.googleapis.com/v4/spreadsheets/'.$id.'/values/A1?valueInputOption=RAW','method'=>'PUT',
            'body'=>['majorDimension'=>'ROWS','values'=>$data],
            'read'=>'https://sheets.googleapis.com/v4/spreadsheets/'.$id.'/values/A1:AD100?valueRenderOption=UNFORMATTED_VALUE&majorDimension=ROWS'];
        $requests=[];
        foreach($data as $i=>$slide){
            $sid='pla_slide_'.($i+1);
            $tid=$sid.'_title';$bid=$sid.'_body';
            $requests[]=['createSlide'=>['objectId'=>$sid,'slideLayoutReference'=>['predefinedLayout'=>'TITLE_AND_BODY'],
                'placeholderIdMappings'=>[['layoutPlaceholder'=>['type'=>'TITLE','index'=>0],'objectId'=>$tid],
                ['layoutPlaceholder'=>['type'=>'BODY','index'=>0],'objectId'=>$bid]]]];
            $requests[]=['insertText'=>['objectId'=>$tid,'text'=>$slide['title']]];
            if($slide['body']!=='')$requests[]=['insertText'=>['objectId'=>$bid,'text'=>$slide['body']]];
        }
        return ['url'=>'https://slides.googleapis.com/v1/presentations/'.$id.':batchUpdate','method'=>'POST',
            'body'=>['requests'=>$requests],'read'=>'https://slides.googleapis.com/v1/presentations/'.$id];
    }
    static function read_content(string $kind,array $remote) {
        if($kind==='docs'){
            $text='';
            if(!is_array($remote['body']['content']??null))return null;
            foreach($remote['body']['content'] as $block){
                if(isset($block['sectionBreak']))continue;
                if(!is_array($block['paragraph']['elements']??null))return null;
                foreach($block['paragraph']['elements'] as $el){
                    if(!is_string($el['textRun']['content']??null))return null;
                    $text.=$el['textRun']['content'];
                }
            }
            return str_ends_with($text,"\n")?substr($text,0,-1):null;
        }
        if($kind==='sheets'){
            $rows=$remote['values']??[];
            if(!is_array($rows)||!array_is_list($rows))return null;
            foreach($rows as $row)if(!is_array($row)||!array_is_list($row))return null;
            return self::cells($rows);
        }
        if(!is_array($remote['slides']??null))return null;
        $result=[];
        foreach($remote['slides'] as $i=>$slide){
            $sid='pla_slide_'.($i+1);
            if(($slide['objectId']??'')!==$sid)return null;
            $values=[];
            foreach($slide['pageElements']??[] as $element){
                $object=$element['objectId']??'';
                if(!in_array($object,[$sid.'_title',$sid.'_body'],true))return null;
                $text='';
                foreach($element['shape']['text']['textElements']??[] as $part){
                    if(isset($part['textRun']['content']))$text.=$part['textRun']['content'];
                }
                // Slides shapes terminate text with a structural newline.
                $values[$object]=str_ends_with($text,"\n")?substr($text,0,-1):$text;
            }
            if(!array_key_exists($sid.'_title',$values)||!array_key_exists($sid.'_body',$values))return null;
            $result[]=['title'=>$values[$sid.'_title'],'body'=>$values[$sid.'_body']];
        }
        return $result;
    }
    static function sheet_grid(string $fid,array $headers,bool $expand=false,?callable $authorize=null) {
        $url='https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($fid);
        $response=PLA_Core::request($url.'?fields=sheets(properties(sheetId,index,sheetType,gridProperties))','GET',$headers,null,15);
        if(is_wp_error($response))return $response;
        $sheet=null;
        foreach($response['sheets']??[] as $item)if(($item['properties']['index']??0)===0){$sheet=$item['properties'];break;}
        if(!$sheet||!is_int($sheet['sheetId']??null)||($sheet['sheetType']??'')!=='GRID'||
            !is_int($sheet['gridProperties']['rowCount']??null)||!is_int($sheet['gridProperties']['columnCount']??null))
            return PLA_Core::err('Không xác nhận được lưới trang tính đầu tiên.',502);
        $rows=$sheet['gridProperties']['rowCount'];$cols=$sheet['gridProperties']['columnCount'];
        if($rows<100||$cols<30){
            if(!$expand)return PLA_Core::err('Kích thước trang tính đã thay đổi.',409);
            if($authorize&&!$authorize())return PLA_Core::err('Quyền ghi công cụ đã thay đổi.',403);
            $resize=PLA_Core::request($url.':batchUpdate','POST',$headers,wp_json_encode(['requests'=>[['updateSheetProperties'=>[
                'properties'=>['sheetId'=>$sheet['sheetId'],'gridProperties'=>['rowCount'=>max(100,$rows),'columnCount'=>max(30,$cols)]],
                'fields'=>'gridProperties(rowCount,columnCount)'
            ]]]]),15);
            if(is_wp_error($resize))return $resize;
        }
        return $sheet['sheetId'];
    }
    static function recheck($request) {
        $id=(int)$request['id'];$project=(int)($request->get_json_params()['project']??0);
        return PLA_Workspace::locked('office:'.$project,function()use($id,$project){
            $node=PLA_Core::get($id);
            if(!$node||$node['kind']!=='file'||$node['parent']!==$project||$node['state']!=='active'||!PLA_Advanced::project($project))
                return PLA_Core::err('Không tìm thấy tài liệu trong dự án.',404);
            $meta=$node['data'];$kind=$meta['office_kind']??'';$fid=$meta['drive_id']??'';
            if(!isset(self::MIME[$kind])||!$fid||empty($meta['content_sha256']))return PLA_Core::err('Chưa có ID hoặc checksum để đối chiếu.',409);
            $token=PLA_Core::google_token();if(is_wp_error($token))return $token;
            if($kind==='sheets'){
                $grid=self::sheet_grid($fid,['Authorization'=>'Bearer '.$token]);
                if(is_wp_error($grid))return $grid;
                if(!isset($meta['sheet_id'])||$grid!==$meta['sheet_id'])return PLA_Core::err('Trang tính đầu tiên đã thay đổi hoặc chưa có định danh kiểm chứng.',409);
            }
            $plan=self::plan($kind,$fid,$kind==='docs'?'':[]);
            $remote=PLA_Core::request($plan['read'],'GET',['Authorization'=>'Bearer '.$token],null,20,true,2*1024*1024);
            if(is_wp_error($remote))return $remote;
            $actual=is_array($remote)?self::read_content($kind,$remote):null;
            $verified=$actual!==null&&hash_equals($meta['content_sha256'],self::digest($actual));
            $meta['office_status']=$verified?'verified':'needs_review';
            $meta['verified_at']=$verified?gmdate('c'):null;
            if($verified)unset($meta['error']);else $meta['error']='Nội dung hiện tại không khớp dữ liệu ban đầu.';
            if(!PLA_Core::update($id,$meta)||!PLA_Workspace::audit('office.rechecked',$id,['verified'=>$verified]))return PLA_Workspace::write_error();
            return ['file'=>$id,'status'=>$meta['office_status']];
        });
    }
    static function create($request,?callable $authorize=null){
        $x=$request->get_json_params()??[];
        $project=(int)($x['project']??0);
        $scope=PLA_Advanced::project($project);
        $kind=$x['kind']??'';$title=PLA_Core::text($x['title']??'',180);
        if(!$scope||!$title||!is_string($kind)||!is_string($x['content']??null))return PLA_Core::err('Cần dự án, tên và nội dung.',422);
        $data=self::normalize($kind,$x['content']);if(is_wp_error($data))return $data;
        $key=$x['request_key']??wp_generate_uuid4();
        if(!is_string($key)||!wp_is_uuid($key,4))return PLA_Core::err('Mã yêu cầu không hợp lệ.',422);
        $hash=self::digest($data);
        return PLA_Workspace::locked('office:'.$project, function()use($project,$scope,$kind,$title,$data,$key,$hash,$authorize){
            global $wpdb;
            $table=PLA_Core::table();
            $existing=PLA_Core::row($wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE parent=%d AND request_key=%s",$project,$key),ARRAY_A));
            if($existing){
                if($existing['state']!=='active')return PLA_Core::err('Tài liệu đã lưu trữ.',409);
                if($existing['kind']!=='file'||($existing['data']['office_kind']??'')!==$kind||$existing['title']!==$title||
                    ($existing['data']['content_sha256']??'')!==$hash)return PLA_Core::err('Mã yêu cầu đã dùng cho nội dung khác.',409);
                return ['file'=>$existing['id'],'drive_id'=>$existing['data']['drive_id']??'','status'=>$existing['data']['office_status']];
            }
            if($authorize&&!$authorize())return PLA_Core::err('Quyền ghi công cụ đã thay đổi.',403);
            $token=PLA_Core::google_token();if(is_wp_error($token))return $token;
            if($authorize&&!$authorize())return PLA_Core::err('Quyền ghi công cụ đã thay đổi.',403);
            $folder=PLA_Core::drive_folder($token,$scope[1],$scope[0]);if(is_wp_error($folder))return $folder;
            if($authorize&&!$authorize())return PLA_Core::err('Quyền ghi công cụ đã thay đổi.',403);
            $meta=['category'=>'artifact','mime'=>self::MIME[$kind],'office_kind'=>$kind,'office_status'=>'creating',
                'content_sha256'=>$hash,'request_key'=>$key];
            $idx=PLA_Core::create('file',$project,$title,$meta,'active',$key);
            if(!$idx)return PLA_Workspace::write_error();
            if($authorize&&!$authorize()){
                $meta['office_status']='creation_unconfirmed';$meta['error']='Quyền đã thu hồi trước khi tạo.';
                if(!PLA_Core::update($idx,$meta))return PLA_Workspace::write_error();
                return ['file'=>$idx,'drive_id'=>'','status'=>$meta['office_status']];
            }
            $file=PLA_Core::drive($token,'drive/v3/files?fields=id,webViewLink','POST',
                wp_json_encode(['name'=>$title,'mimeType'=>self::MIME[$kind],'parents'=>[$folder]]));
            if(is_wp_error($file)||!is_string($file['id']??null)||$file['id']===''){
                $meta['office_status']='creation_unconfirmed';
                PLA_Core::update($idx,$meta);
                return ['file'=>$idx,'drive_id'=>'','status'=>$meta['office_status']];
            }
            $fid=$file['id'];$meta['drive_id']=$fid;$meta['office_status']='writing';
            if(!PLA_Core::update($idx,$meta))return PLA_Workspace::write_error();
            $plan=self::plan($kind,$fid,$data);
            $headers=['Authorization'=>'Bearer '.$token,'Content-Type'=>'application/json'];
            if($authorize&&!$authorize()){
                $meta['office_status']='needs_review';$meta['error']='Quyền ghi đã thu hồi; không điền nội dung.';
                if(!PLA_Core::update($idx,$meta))return PLA_Workspace::write_error();
                return ['file'=>$idx,'drive_id'=>$fid,'status'=>$meta['office_status']];
            }
            if($kind==='sheets'){
                $grid=self::sheet_grid($fid,$headers,true,$authorize);
                if(is_wp_error($grid)){
                    $meta['office_status']='needs_review';$meta['error']='Chưa xác nhận được kích thước trang tính. Không tự ghi lại.';
                    if(!PLA_Core::update($idx,$meta))return PLA_Workspace::write_error();
                    return ['file'=>$idx,'drive_id'=>$fid,'status'=>$meta['office_status']];
                }
                $meta['sheet_id']=$grid;
                if(!PLA_Core::update($idx,$meta))return PLA_Workspace::write_error();
            }
            if($authorize&&!$authorize()){
                $meta['office_status']='needs_review';$meta['error']='Quyền ghi đã thu hồi; không điền nội dung.';
                if(!PLA_Core::update($idx,$meta))return PLA_Workspace::write_error();
                return ['file'=>$idx,'drive_id'=>$fid,'status'=>$meta['office_status']];
            }
            $write=PLA_Core::request($plan['url'],$plan['method'],$headers,wp_json_encode($plan['body']),20);
            // Reconcile even a timeout: never retry insertText blindly.
            $remote=PLA_Core::request($plan['read'],'GET',$headers,null,20,true,2*1024*1024);
            $actual=is_array($remote)?self::read_content($kind,$remote):null;
            $verified=$actual!==null&&hash_equals($hash,self::digest($actual));
            $meta['office_status']=$verified?'verified':'needs_review';
            $meta['verified_at']=$verified?gmdate('c'):null;
            $meta['write_confirmed']=!is_wp_error($write);
            if(!$verified)$meta['error']='Nội dung chưa được xác minh; mở file để đối chiếu. Không tự ghi lại.';
            if(!PLA_Core::update($idx,$meta)||!PLA_Workspace::audit('office.'.$meta['office_status'],$idx,['sha256'=>$hash]))return PLA_Workspace::write_error();
            return ['file'=>$idx,'drive_id'=>$fid,'status'=>$meta['office_status']];
        });
    }
}
