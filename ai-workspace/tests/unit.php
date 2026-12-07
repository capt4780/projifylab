<?php
if (PHP_SAPI !== 'cli') exit;

define('ABSPATH', __DIR__);
function add_action(...$arguments): void {}

$plugin = dirname(__DIR__) . '/wp-content/plugins/projifylab-core';
require $plugin . '/advanced.php';
require $plugin . '/context-search.php';
require $plugin . '/memory-store.php';
require $plugin . '/objective-tasks.php';
require $plugin . '/benchmark.php';
require $plugin . '/self-development.php';

function same($expected, $actual, string $label): void {
    if ($expected !== $actual) throw new RuntimeException($label . ' ' . json_encode($actual,JSON_UNESCAPED_UNICODE));
    echo 'PASS ' . $label . PHP_EOL;
}

same(['ngân','sách','2026'], PLA_Advanced::terms('NGÂN sách, ngân sách 2026. và'), 'PLA-006 Unicode tokenization and term deduplication');
$long_history=str_repeat('dữ liệu cũ ',400).'Mã nghiệm thu bí mật fixture '.str_repeat('đuôi ',1000);
$excerpt=PLA_Memory_Store::excerpt($long_history,'MÃ NGHIỆM THU',['mã','nghiệm','thu']);
same(true,$excerpt['truncated'],'PLA-006 long archive extraction marks truncation');
same(true,$excerpt['excerpt_start']>2000&&mb_strlen($excerpt['content'])<=2000&&str_contains($excerpt['content'],'Mã nghiệm thu'),'PLA-006 late matching source preserved without full history in prompt');
same($excerpt['content'],mb_substr($long_history,$excerpt['excerpt_start'],2000),'PLA-006 compressed window is verbatim source text');
same(0,PLA_Memory_Store::excerpt($long_history,'unmatched',['unmatched'])['excerpt_start'],'PLA-006 unmatched source falls back to bounded head');

$checks = [
    ['field'=>'income','op'=>'min','value'=>50],
    ['field'=>'expense','op'=>'max','value'=>25],
    ['field'=>'test','op'=>'equals','value'=>true],
    ['field'=>'auditor','op'=>'exists'],
];
same([true,false,false,true],array_column(PLA_Objective_Tasks::evaluate($checks,['income'=>50,'expense'=>26,'test'=>1,'auditor'=>null]),'pass'),'PLA-008 deterministic gate and strict equality');
same([false,false,false,false],array_column(PLA_Objective_Tasks::evaluate($checks,[]),'pass'),'PLA-008 incomplete evidence fails the gate');
same([true,true,true,true],array_column(PLA_Benchmark::grade(['total'=>1785,'lowest'=>17,'category'=>'third','ordered'=>['B','D','A','C']]),'passed'),'PLA-005 benchmark grades independently computed results');
same([false,true,false,false],array_column(PLA_Benchmark::grade(['total'=>'1785','lowest'=>17,'category'=>'second','ordered'=>['D','B','A','C']]),'passed'),'PLA-005 benchmark rejects schema mismatches and wrong answers');

$vectors = PLA_Context_Search::decode_vectors([
    ['index'=>2, 'embedding'=>[0,-1]], ['index'=>0, 'embedding'=>[0,5]], ['index'=>1, 'embedding'=>[0,2]],
], 3);
same([1.0,-1.0], [PLA_Context_Search::dot($vectors[0],$vectors[1]), PLA_Context_Search::dot($vectors[0],$vectors[2])], 'PLA-006 cosine scoring respects provider batch indexes');
same([], PLA_Context_Search::decode_vectors([['index'=>0,'embedding'=>[1]],['index'=>0,'embedding'=>[3]]], 2), 'PLA-006 duplicated batch indexes rejected');
same([], PLA_Context_Search::decode_vectors([['embedding'=>[0,0]]], 1), 'PLA-006 zero-length embedding normalization rejected');
same([], PLA_Context_Search::decode_vectors([['index'=>0,'embedding'=>[1]],['index'=>1,'embedding'=>[1,2]]], 2), 'PLA-006 mixed embedding dimensions rejected');

$now=time();
$sample=fn($model,$generation,$passed,$cost,$age=60,$exact=null)=>[
    'state'=>'done','updated'=>gmdate('Y-m-d H:i:s',$now-$age),
    'data'=>['type'=>'benchmark','suite'=>'structured-v1','model'=>$model,'exact_model'=>$exact??$model,'generation'=>$generation,
        'passed'=>$passed,'total'=>4,'usage'=>['cost'=>$cost],'latency_ms'=>100],
];
$evidence=[$sample('test/weak','a',2,0.001),$sample('test/weak','b',2,0.001),
    $sample('test/strong','c',4,0.002),$sample('test/strong','d',4,0.002),
    $sample('test/stale','e',4,0.001,31*86400),$sample('test/stale','f',4,0.001,31*86400),
    $sample('test/alias','g',4,0.001,60,'test/other'),$sample('test/alias','h',4,0.001,60,'test/other'),
    $sample('test/duplicate','i',4,0.001),$sample('test/duplicate','i',4,0.001)];
same(['test/strong','test/weak'],array_column(PLA_Benchmark::rank(['test/weak','test/strong','test/stale','test/alias','test/duplicate'],$evidence,$now),'model'),'PLA-005 rank uses fresh exact-model evidence and excludes duplicate generations');
same(2,PLA_Benchmark::rank(['test/strong'],$evidence,$now)[0]['samples'],'PLA-005 requires at least two distinct measured runs');
