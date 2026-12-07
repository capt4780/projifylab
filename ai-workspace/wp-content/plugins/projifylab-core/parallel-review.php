<?php
if (!defined('ABSPATH')) exit;

/** Two concurrent independent review requests; no arbitrary URL, tools or shell execution. */
final class PLA_Parallel_Review {
    const ENDPOINT='https://openrouter.ai/api/v1/chat/completions';
    const RESPONSE_LIMIT=512*1024;
    static function available():bool {
        return function_exists('curl_multi_init')&&function_exists('curl_multi_exec')&&
            (!defined('WP_PROXY_HOST')||!WP_PROXY_HOST)&&is_readable(ABSPATH.WPINC.'/certificates/ca-bundle.crt');
    }
    static function models(array $data):array {
        $draft=$data['draft_model']??'';
        if(!is_string($draft)||!PLA_Context_Search::valid_model($draft))return [];
        $review=PLA_Advanced::route_model('review',$data)['model'];
        $eligible=array_values(array_filter(PLA_Advanced::model_pool(),fn($m)=>PLA_Context_Search::valid_model($m)&&$m!==$draft));
        if(PLA_Context_Search::valid_model($review)&&$review!==$draft&&
           (in_array($review,$eligible,true)||$review===PLA_Advanced::cfg()['critic'])){
            $eligible=array_values(array_unique(array_merge([$review],$eligible)));
        }
        return count($eligible)>=2?array_slice($eligible,0,2):[];
    }
    static function payloads(array $models,string $system,array $input) {
        if(count($models)!==2||count(array_unique($models))!==2)return PLA_Core::err('Cần hai model kiểm định khác nhau.',422);
        $content=wp_json_encode($input,JSON_UNESCAPED_UNICODE);
        if(!is_string($content)||mb_strlen($content)>90000)return PLA_Core::err('Ngữ cảnh kiểm định vượt giới hạn, không tự cắt yêu cầu.',422);
        $out=[];
        foreach($models as $model){
            if(!is_string($model)||!PLA_Context_Search::valid_model($model))return PLA_Core::err('Model kiểm định không hợp lệ.',422);
            $out[$model]=wp_json_encode(['model'=>$model,'messages'=>[['role'=>'system','content'=>$system],['role'=>'user','content'=>$content]],
                'max_tokens'=>3500,'response_format'=>['type'=>'json_object']]);
        }
        return $out;
    }
    static function transport(array $payloads,string $key):array {
        // WordPress HTTP filters are not applied to direct cURL. Respect the external-request
        // policy and use its CA bundle; never accept a URL from the model or user.
        if(defined('WP_HTTP_BLOCK_EXTERNAL')&&WP_HTTP_BLOCK_EXTERNAL){
            $http=_wp_http_get_object();
            if($http->block_request(self::ENDPOINT))return array_fill_keys(array_keys($payloads),['error'=>'Hosting chặn kết nối OpenRouter.','uncertain'=>false]);
        }
        return self::transport_at($payloads,$key,self::ENDPOINT,ABSPATH.WPINC.'/certificates/ca-bundle.crt');
    }
    // Private transport implementation. Only transport() supplies the production endpoint.
    private static function transport_at(array $payloads,string $key,string $url,string $ca):array {
        $multi=curl_multi_init();$handles=[];$buffers=[];$results=[];$started=hrtime(true);
        try{
            foreach($payloads as $model=>$body){
                $buffers[$model]='';
                $h=curl_init($url);
                if($h===false){$results[$model]=['error'=>'Không khởi tạo được cURL.','uncertain'=>false];continue;}
                $handles[$model]=$h;
                $ok=curl_setopt_array($h,[
                    CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,
                    CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key,'Content-Type: application/json','X-Title: ProjifyLab'],
                    CURLOPT_CONNECTTIMEOUT_MS=>6000,CURLOPT_TIMEOUT_MS=>22000,
                    CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                    CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CAINFO=>$ca,
                    CURLOPT_NOSIGNAL=>true,CURLOPT_PROXY=>'',
                    CURLOPT_WRITEFUNCTION=>function($handle,string $chunk)use(&$buffers,$model){
                        if(strlen($buffers[$model])+strlen($chunk)>self::RESPONSE_LIMIT)return 0;
                        $buffers[$model].=$chunk;return strlen($chunk);
                    }
                ]);
                if(!$ok||curl_multi_add_handle($multi,$h)!==CURLM_OK){
                    $results[$model]=['error'=>'Không thiết lập được kết nối song song.','uncertain'=>false];
                    curl_close($h);unset($handles[$model]);
                }
            }
            if(!$handles)return $results;
            do{
                $code=curl_multi_exec($multi,$running);
                while($info=curl_multi_info_read($multi)){
                    foreach($handles as $model=>$h){
                        if($h!==$info['handle'])continue;
                        $status=(int)curl_getinfo($h,CURLINFO_RESPONSE_CODE);
                        $latency=(int)round((float)curl_getinfo($h,CURLINFO_TOTAL_TIME)*1000);
                        if($info['result']!==CURLE_OK)$results[$model]=['error'=>'Không xác nhận được phản hồi song song.','uncertain'=>true,'status'=>$status,'latency_ms'=>$latency];
                        elseif($status<200||$status>=300)$results[$model]=['error'=>'OpenRouter HTTP '.$status,'status'=>$status,'uncertain'=>$status>=500,'latency_ms'=>$latency];
                        else $results[$model]=['body'=>$buffers[$model],'latency_ms'=>$latency];
                        break;
                    }
                }
                if($code!==CURLM_OK||(hrtime(true)-$started)>24000000000)break;
                if($running&&curl_multi_select($multi,0.2)===-1)usleep(10000);
            }while($running);
        }finally{
            foreach($handles as $model=>$h){
                if(!isset($results[$model]))$results[$model]=['error'=>'Kết nối chưa xác nhận.','uncertain'=>true];
                curl_multi_remove_handle($multi,$h);curl_close($h);
            }
            curl_multi_close($multi);
        }
        return $results;
    }
    static function decode(array $raw):array {
        if(isset($raw['error']))return ['error'=>PLA_Core::text($raw['error'],300),'uncertain'=>!empty($raw['uncertain']),'status'=>$raw['status']??null];
        $body=$raw['body']??null;
        $data=is_string($body)&&strlen($body)<=self::RESPONSE_LIMIT?json_decode($body,true):null;
        $model=$data['model']??null;$generation=$data['id']??null;$usage=is_array($data['usage']??null)?$data['usage']:[];
        $choice=$data['choices'][0]??[];$text=$choice['message']['content']??null;
        $value=is_string($text)?json_decode($text,true):null;
        if(!is_string($model)||!PLA_Context_Search::valid_model($model)||!is_string($generation)||!trim($generation)||
            ($choice['finish_reason']??'stop')!=='stop'||!is_array($value)||!is_bool($value['pass']??null))
            return ['error'=>'Phản hồi kiểm định không đầy đủ hoặc không hợp lệ.','uncertain'=>false,'model'=>is_string($model)?PLA_Core::text($model,200):null,'usage'=>$usage,'generation'=>$generation];
        return ['model'=>$model,'generation'=>$generation,'usage'=>$usage,'latency_ms'=>(int)($raw['latency_ms']??0),
            'review'=>['pass'=>$value['pass'],'summary'=>PLA_Core::text($value['summary']??'',2000),
                'findings'=>array_map(fn($v)=>PLA_Core::text($v,500),array_slice((array)($value['findings']??[]),0,15))]];
    }
    static function run(int $id,array $data,array $conversation,array $models,string $system,array $input,int $verifier,int $executor):void {
        $payloads=self::payloads($models,$system,$input);
        if(is_wp_error($payloads)){PLA_Advanced::fail($id,$data,$payloads);return;}
        $key=PLA_Core::secret('openrouter_key');
        if(!$key){PLA_Advanced::fail($id,$data,'Chưa kết nối OpenRouter.');return;}
        $budget=PLA_Core::ai_budget($key);
        if(is_wp_error($budget)){PLA_Advanced::fail($id,$data,$budget);return;}
        $budget=PLA_Advanced::reserve(2);
        if(is_wp_error($budget)){PLA_Advanced::fail($id,$data,$budget);return;}
        // Record the attempt before sending requests. A killed worker cannot silently replay it.
        $data['parallel_attempted']=true;$data['parallel_status']='dispatching';$data['parallel_models']=$models;
        $saved=PLA_Workspace::checkpoint($id,$data,'running');
        if(is_wp_error($saved))return;
        $current=PLA_Core::get($id);$chain=PLA_Core::chain($conversation['id']);
        if(!$current||$current['state']!=='running')return;
        if(!$chain||!PLA_Workspace::allows_ai($chain[2])||!PLA_Workforce_Policy::task_current($chain,$data)||PLA_Advanced::cfg()['paused']||empty(PLA_Advanced::cfg()['parallel_review'])){
            PLA_Advanced::fail($id,$data,'Quyền hoặc cấu hình thực thi đã thay đổi.');return;
        }
        $roster=array_column(PLA_Advanced::roster($chain[1],$chain[2]),'id');
        if(!in_array($verifier,$roster,true)||!in_array($executor,$roster,true)||!in_array((int)$data['raci']['A'],$roster,true)){
            PLA_Advanced::fail($id,$data,'Nhân sự được phân công đã thay đổi.');return;
        }
        // Trusted local PHP extension hook, intended for controlled transport fixtures in tests.
        // No API credentials are exposed to this hook; it cannot be set via REST or model output.
        $raw=PHP_SAPI==='cli'&&wp_get_environment_type()==='local'?apply_filters('pla_parallel_review_fixture',null,$payloads):null;
        try{if(!is_array($raw))$raw=self::transport($payloads,$key);}
        catch(Throwable $e){$raw=array_fill_keys($models,['error'=>'Lỗi kết nối song song; cần đối soát.','uncertain'=>true]);}
        $reviews=[];$uncertain=false;
        foreach($models as $model){
            $result=self::decode(is_array($raw[$model]??null)?$raw[$model]:['error'=>'Thiếu phản hồi','uncertain'=>true]);
            $result['requested_model']=$model;
            if(isset($result['review'])){
                $data['routing']=['model'=>$model,'reason'=>'parallel_independent_review'];
                PLA_Advanced::log($data,$result,'parallel_review',$verifier);
            }else{
                $uncertain=$uncertain||!empty($result['uncertain']);
                $data['logs'][]=['step'=>'parallel_review','model_requested'=>$model,'error'=>$result['error'],'remote_status'=>$result['status']??null,'at'=>gmdate('c')];
                foreach(['prompt_tokens','completion_tokens','total_tokens','cost'] as $metric)if(is_numeric($result['usage'][$metric]??null))$data['usage'][$metric]=($data['usage'][$metric]??0)+$result['usage'][$metric];
            }
            $reviews[]=$result;
        }
        $fresh=PLA_Core::chain($conversation['id']);
        $eligible=$fresh?array_column(PLA_Advanced::roster($fresh[1],$fresh[2]),'id'):[];
        $data['independent_agent']=$verifier!==$executor&&in_array($verifier,$eligible,true)&&in_array($executor,$eligible,true)&&in_array((int)$data['raci']['A'],$eligible,true);
        $data['parallel_reviews']=$reviews;$data['parallel_status']='returned';$data['uncertain']=$uncertain;
        $distinct=isset($reviews[0]['review'],$reviews[1]['review'])&&
            count(array_unique([$data['draft_model']??'',$reviews[0]['model'],$reviews[1]['model']]))===3&&
            $reviews[0]['generation']!==$reviews[1]['generation'];
        $pass=$distinct&&$data['independent_agent']&&!empty($reviews[0]['review']['pass'])&&!empty($reviews[1]['review']['pass']);
        $data['review']=['pass'=>$pass,'summary'=>$pass?'Hai model kiểm định độc lập đồng thuận; chưa thay thế kiểm thử thực tế.':'Kiểm định song song chưa đồng thuận, thiếu phản hồi hoặc trùng model. Cần kiểm tra và đối soát chi phí.',
            'findings'=>array_merge($reviews[0]['review']['findings']??[],$reviews[1]['review']['findings']??[])];
        $data['parallel_distinct']=$distinct;
        // No automatic replay of either call after a partial failure or disagreement.
        PLA_Advanced::finish($id,$data,$conversation,$data['draft']??'',$pass?'ai_review_pass':'needs_review');
    }
}
