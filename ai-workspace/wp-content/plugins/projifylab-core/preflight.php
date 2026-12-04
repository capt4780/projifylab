<?php
if (!defined('ABSPATH')) exit;

/** Owner-only, read-only readiness evidence; never a release authorization. */
final class PLA_Preflight {
    const OPTION='pla_preflight_evidence';
    const TTL=3600;
    const SERVICES=['openrouter','google','github'];
    static function register():void {
        PLA_Core::route('/preflight','GET,POST',[self::class,'endpoint']);
    }
    private static function fingerprint():string {
        $cfg=PLA_Core::config();
        $adv=PLA_Advanced::cfg();
        // Only keyed digest is retained. Never expose secrets, provider payloads or tokens.
        return hash_hmac('sha256',wp_json_encode([$cfg,$adv['key_budget'],$adv['paused'],PLA_CORE_VERSION]),wp_salt('auth'));
    }
    static function local():array {
        global $wpdb;
        $memory=(string)ini_get('memory_limit');
        $bytes=$memory==='-1'?-1:wp_convert_hr_to_bytes($memory);
        $last=(int)get_option('pla_last_tick',0);
        $age=$last>0?max(0,time()-$last):null;
        $missing=[];
        foreach(['mbstring','mysqli','openssl','curl','dom','zip','fileinfo'] as $extension)if(!extension_loaded($extension))$missing[]=$extension;
        $names=[PLA_Core::table(),PLA_Core::messages(),$wpdb->prefix.'pla_audit'];
        $engines=$wpdb->get_results($wpdb->prepare("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (%s,%s,%s)",...$names),ARRAY_A);
        $db_ok=!$wpdb->last_error&&is_array($engines)&&count($engines)===3&&!array_filter($engines,fn($row)=>strtolower((string)$row['ENGINE'])!=='innodb');
        $runtime=[
            'php'=>['status'=>version_compare(PHP_VERSION,'8.1','>=')?'ok':'blocked','value'=>PHP_VERSION],
            'extensions'=>['status'=>$missing?'blocked':'ok','value'=>$missing?implode(', ',$missing):'required_extensions_loaded'],
            'memory'=>['status'=>$bytes===-1||$bytes>=128*1024*1024?'ok':'warning','value'=>$memory],
            'database'=>['status'=>$db_ok?'ok':'blocked','value'=>$db_ok?'three_innodb_tables':'table_engine_not_verified'],
            'https'=>['status'=>wp_parse_url(home_url(),PHP_URL_SCHEME)==='https'?'ok':'warning','value'=>wp_parse_url(home_url(),PHP_URL_SCHEME)==='https'?'https':'http'],
            'cron'=>['status'=>wp_next_scheduled('pla_tick')&&$age!==null&&$age<=300?'ok':'warning','value'=>$age===null?'no_tick_observed':'last_tick_seconds_'.$age],
            'parallel'=>['status'=>PLA_Parallel_Review::available()?'ok':'warning','value'=>PLA_Parallel_Review::available()?'transport_available':'sequential_only'],
            'worker'=>['status'=>PLA_Advanced::cfg()['paused']?'warning':'ok','value'=>PLA_Advanced::cfg()['paused']?'paused':'enabled'],
        ];
        return $runtime;
    }
    static function report():array {
        $stored=(array)get_option(self::OPTION,[]);
        $fingerprint=self::fingerprint();$out=[];
        foreach(self::SERVICES as $service){
            $record=$stored[$service]??null;
            if(!is_array($record)){$out[$service]=['status'=>'not_checked'];continue;}
            $stale=($record['fingerprint']??'')!==$fingerprint||($record['checked_at']??0)<time()-self::TTL;
            unset($record['fingerprint']);
            if($stale)$record['status']='stale';
            $out[$service]=$record;
        }
        return ['runtime'=>self::local(),'services'=>$out,'release'=>'blocked','scope'=>'read_only_preflight_not_live_acceptance','ttl_seconds'=>self::TTL];
    }
    private static function result(string $status,string $check,array $facts=[]):array {
        return ['status'=>$status,'check'=>$check,'facts'=>$facts,'checked_at'=>time()];
    }
    private static function failed(string $check,$error):array {
        $data=is_wp_error($error)?$error->get_error_data():null;
        $status=is_array($data)&&is_int($data['remote_status']??null)?$data['remote_status']:null;
        return self::result('blocked',$check,$status?['http_status'=>$status]:[]);
    }
    static function probe(string $service):array {
        if($service==='openrouter'){
            $key=PLA_Core::secret('openrouter_key');
            if(!$key)return self::result('not_configured','key_metadata');
            $r=PLA_Core::request('https://openrouter.ai/api/v1/key','GET',['Authorization'=>'Bearer '.$key],null,10,true,65536);
            if(is_wp_error($r))return self::failed('key_metadata',$r);
            $data=is_array($r)?($r['data']??null):null;
            if(!is_array($data)||!array_key_exists('limit',$data)||!array_key_exists('limit_remaining',$data))
                return self::result('blocked','key_metadata');
            $ceiling=(float)PLA_Advanced::cfg()['key_budget'];
            $limit=is_numeric($data['limit'])?(float)$data['limit']:null;
            $remaining=is_numeric($data['limit_remaining'])?(float)$data['limit_remaining']:null;
            $budget_ok=$ceiling<=0||($limit!==null&&$limit<=$ceiling&&$remaining!==null&&$remaining>0);
            return self::result($budget_ok?'ok':'warning','key_metadata',['limit_usd'=>$limit,'remaining_usd'=>$remaining,'budget_policy_ok'=>$budget_ok]);
        }
        if($service==='google'){
            if(!PLA_Core::secret('google_refresh'))return self::result('not_configured','drive_about');
            $token=PLA_Core::google_token();if(is_wp_error($token))return self::failed('drive_about',$token);
            $r=PLA_Core::request('https://www.googleapis.com/drive/v3/about?fields=storageQuota','GET',['Authorization'=>'Bearer '.$token],null,10,true,65536);
            if(is_wp_error($r))return self::failed('drive_about',$r);
            $q=is_array($r)?($r['storageQuota']??null):null;
            if(!is_array($q)||!isset($q['usage'])||!is_numeric($q['usage']))return self::result('blocked','drive_about');
            $facts=['usage_bytes'=>(string)$q['usage'],'limit_bytes'=>isset($q['limit'])&&is_numeric($q['limit'])?(string)$q['limit']:null];
            return self::result($facts['limit_bytes']!==null&&(float)$facts['usage_bytes']>=(float)$facts['limit_bytes']?'warning':'ok','drive_about',$facts);
        }
        if($service==='github'){
            if(!PLA_Core::secret('github_key'))return self::result('not_configured','workspace_branch_read');
            $token=PLA_Core::github_token(['repositories'=>['projifylab'],'permissions'=>['contents'=>'read']]);
            if(is_wp_error($token))return self::failed('workspace_branch_read',$token);
            $r=PLA_Core::request('https://api.github.com/repos/'.PLA_Self_Development::REPO.'/branches/'.PLA_Self_Development::BRANCH,'GET',
                ['Authorization'=>'Bearer '.$token,'Accept'=>'application/vnd.github+json','User-Agent'=>'ProjifyLab'],null,10,true,131072);
            if(is_wp_error($r))return self::failed('workspace_branch_read',$r);
            if(!is_array($r)||($r['name']??'')!==PLA_Self_Development::BRANCH||!PLA_RD_Drafts::sha($r['commit']['sha']??null))
                return self::result('blocked','workspace_branch_read');
            return self::result('ok','workspace_branch_read',['branch'=>PLA_Self_Development::BRANCH,'sha'=>$r['commit']['sha']]);
        }
        return self::result('blocked','invalid_service');
    }
    static function endpoint($request) {
        if($request->get_method()==='GET')return self::report();
        $x=$request->get_json_params()??[];$service=$x['service']??null;
        if(!is_string($service)||!in_array($service,self::SERVICES,true)||($x['confirm']??null)!==true)
            return PLA_Core::err('Chọn dịch vụ và xác nhận kiểm tra chỉ đọc.',422);
        return PLA_Workspace::locked('preflight',function()use($service){
            $before=self::fingerprint();
            $record=self::probe($service);
            if(!hash_equals($before,self::fingerprint()))return PLA_Core::err('Cấu hình đã thay đổi trong lúc kiểm tra.',409);
            $stored=(array)get_option(self::OPTION,[]);
            $stored[$service]=$record+['fingerprint'=>$before];
            update_option(self::OPTION,$stored,false);
            if(!PLA_Workspace::audit('preflight.checked',0,['service'=>$service,'status'=>$record['status'],'check'=>$record['check']]))return PLA_Workspace::write_error();
            return self::report();
        });
    }
}
add_action('rest_api_init',[PLA_Preflight::class,'register']);
