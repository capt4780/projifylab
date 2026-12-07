<?php
if (!defined('ABSPATH')) exit;

final class PLA_Setup_Sources {
    static function register(): void {
        PLA_Core::route('/setup-source', 'POST', [self::class, 'source']);
        PLA_Core::route('/setup-document', 'POST', [self::class, 'document']);
    }

    static function document($request) {
        $input=$request->get_json_params()??[];$name=$input['name']??null;$encoded=$input['base64']??null;
        if(($input['authorized']??null)!==true)return PLA_Core::err('Cần xác nhận quyền đọc tài liệu.',403);
        if(!is_string($name)||strlen($name)>240||!is_string($encoded)||strlen($encoded)>1398104)return PLA_Core::err('Tài liệu vượt giới hạn hoặc không hợp lệ.',422);
        $name=sanitize_file_name($name);$format=strtolower(pathinfo($name,PATHINFO_EXTENSION));
        if(!in_array($format,['txt','csv','md','docx','xlsx','pptx'],true))return PLA_Core::err('Chỉ hỗ trợ TXT, CSV, Markdown, DOCX, XLSX, PPTX.',422);
        $bytes=base64_decode($encoded,true);$office=in_array($format,['docx','xlsx','pptx'],true);
        if(!is_string($bytes)||!strlen($bytes)||strlen($bytes)>($office?1048576:128000))return PLA_Core::err('Tài liệu vượt giới hạn hoặc không hợp lệ.',422);
        if($office){
            $content=PLA_Chat_Office::extract($bytes,$format);
            if(is_wp_error($content))return $content;
        }else{
            if(!mb_check_encoding($bytes,'UTF-8')||str_contains($bytes,"\0"))return PLA_Core::err('Cần văn bản UTF-8 hợp lệ.',422);
            $content=$bytes;
        }
        $length=mb_strlen($content,'UTF-8');
        $excerpt=PLA_Core::text($content,15000);
        if(!trim($excerpt))return PLA_Core::err('Không có văn bản đọc được.',422);
        return ['title'=>PLA_Core::text($name,180),'url'=>'','excerpt'=>$excerpt,'format'=>$format,
            'source_sha256'=>hash('sha256',$bytes),'characters'=>$length,'excerpt_truncated'=>$length>15000,'verified'=>false];
    }

    // Represent every selected source within a shared bounded excerpt budget. Never truncate serialized JSON.
    static function ai_context(array $input):array {
        $result=[];
        foreach(['name'=>200,'industry'=>300,'website'=>500,'description'=>1800,'goals'=>1500,'answers'=>2000,'assumptions'=>1500] as $field=>$limit)
            $result[$field]=PLA_Core::text($input[$field]??'',$limit);
        $sources=array_values(array_filter(array_slice((array)($input['sources']??[]),0,10),fn($s)=>is_array($s)&&is_string($s['excerpt']??null)&&trim($s['excerpt'])!==''));
        $budget=min(2000,intdiv(6500,max(1,count($sources))));
        $result['source_excerpts']=[];
        foreach($sources as $index=>$source){
            $excerpt=PLA_Core::text($source['excerpt'],$budget);
            $result['source_excerpts'][]=['ref'=>'S'.($index+1),'title'=>PLA_Core::text($source['title']??'',100),
                'url'=>mb_substr(esc_url_raw(is_string($source['url']??null)?$source['url']:'',['https']),0,200),'untrusted_excerpt'=>$excerpt,
                'partial'=>!empty($source['excerpt_truncated'])||mb_strlen($source['excerpt'])>mb_strlen($excerpt),'verified'=>false];
        }
        return $result;
    }

    static function source($request) {
        $input = $request->get_json_params();
        $url = $input['url'] ?? null;
        if (!is_string($url) || strlen($url)>1500 || ($input['authorized'] ?? null)!==true) return PLA_Core::err('Cần URL và xác nhận có quyền đọc.');
        $parts = wp_parse_url($url);
        if (!$parts || ($parts['scheme']??'')!=='https' || empty($parts['host']) ||
            isset($parts['user']) || isset($parts['pass']) ||
            (isset($parts['port']) && $parts['port']!==443) || !wp_http_validate_url($url)) return PLA_Core::err('Cần URL HTTPS công khai, không kèm thông tin đăng nhập.');
        $host = strtolower(rtrim($parts['host'],'.'));
        if (!str_contains($host,'.') || !filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME) ||
            filter_var($host,FILTER_VALIDATE_IP) || preg_match('/(?:^|\.)(localhost|local|internal|test)$/D',$host)) {
            return PLA_Core::err('Nguồn phải có tên miền công khai.');
        }
        $addresses = dns_get_record($host,DNS_A | DNS_AAAA) ?: [];
        $public = array_values(array_filter(array_map(fn($record)=>$record['ip']??$record['ipv6']??null,$addresses)));
        if (!$public) return PLA_Core::err('Không phân giải được tên miền công khai.',422);
        foreach ($public as $address) {
            if (!filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ||
                preg_match('/^100\.(?:6[4-9]|[7-9]\d|1[01]\d|12[0-7])\./D',$address)) {
                return PLA_Core::err('Tên miền trỏ đến địa chỉ không công khai.');
            }
        }
        if (!class_exists('DOMDocument')) return PLA_Core::err('Hosting thiếu trình đọc HTML.',503);
        $response = wp_safe_remote_get($url,[
            'timeout'=>10, 'redirection'=>0, 'limit_response_size'=>300000,
            'headers'=>['Accept'=>'text/html,text/plain;q=0.8'],
        ]);
        if (is_wp_error($response)) return PLA_Core::err('Không đọc được nguồn đã chọn.',502);
        $status = wp_remote_retrieve_response_code($response);
        if ($status!==200) return PLA_Core::err('Nguồn trả HTTP '.$status.'. Hãy nhập URL cuối nếu có chuyển hướng.',502);
        $mime = strtolower(trim(explode(';',(string)wp_remote_retrieve_header($response,'content-type'))[0]));
        if (!in_array($mime,['text/html','text/plain'],true)) return PLA_Core::err('Nguồn phải là HTML hoặc văn bản.',422);
        $body = wp_remote_retrieve_body($response);
        $title = $parts['host'];
        if ($mime==='text/html') {
            $document = new DOMDocument();
            if (!@$document->loadHTML('<?xml encoding="UTF-8">' . $body,LIBXML_NONET)) return PLA_Core::err('Không đọc được cấu trúc HTML.',422);
            $xpath = new DOMXPath($document);
            $label = $xpath->evaluate('string(//title[1])');
            if (trim($label)) $title = $label;
            foreach ($xpath->query('//script|//style|//form|//noscript|//iframe|//nav|//footer') as $node) $node->parentNode->removeChild($node);
            $body = $xpath->evaluate('string((//main|//article|//body)[last()])');
        }
        $text = PLA_Core::text(preg_replace('/\s+/u',' ',$body)??'',15000);
        if (!$text) return PLA_Core::err('Nguồn không có văn bản đọc được.',422);
        return ['url'=>esc_url_raw($url,['https']),'title'=>PLA_Core::text($title,180),'excerpt'=>$text,'fetched_at'=>gmdate('c'),'format'=>$mime==='text/html'?'html':'txt','excerpt_truncated'=>mb_strlen($body)>15000,'verified'=>false];
    }
}
add_action('rest_api_init',[PLA_Setup_Sources::class,'register']);
