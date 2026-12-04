<?php
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true')exit(2);
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/wp-content/plugins/projifylab-core/parallel-review.php';
$port=(int)($argv[1]??0);$cert=$argv[2]??'';
if($port<1024||$port>65535||!is_readable($cert))exit(3);
$method=new ReflectionMethod(PLA_Parallel_Review::class,'transport_at');
$models=['test/parallel-one','test/parallel-two'];$payloads=[];
foreach($models as $m)$payloads[$m]=json_encode(['model'=>$m]);
$results=$method->invoke(null,$payloads,'fixture-only','https://127.0.0.1:'.$port.'/review',$cert);
foreach($models as $m){
    $result=json_decode($results[$m]['body']??'',true);
    if(($result['model']??'')!==$m)throw new RuntimeException('Concurrent TLS fixture did not return both models: '.json_encode($results));
}
echo "PASS PLA-005 two actual simultaneous cURL HTTPS requests reached the fixture barrier\n";
