<?php
if (!defined('ABSPATH')) exit;

final class PLA_Setup_Sources {
    static function register(): void {
        PLA_Core::route('/setup-source', 'POST', [self::class, 'source']);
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
        return ['url'=>esc_url_raw($url,['https']),'title'=>PLA_Core::text($title,180),'excerpt'=>$text,'fetched_at'=>gmdate('c'),'verified'=>false];
    }
}
add_action('rest_api_init',[PLA_Setup_Sources::class,'register']);
