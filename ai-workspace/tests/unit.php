<?php
if (PHP_SAPI !== 'cli') exit;

define('ABSPATH', __DIR__);
function add_action(...$arguments): void {}

$plugin = dirname(__DIR__) . '/wp-content/plugins/projifylab-core';
require $plugin . '/advanced.php';
require $plugin . '/objective-tasks.php';
require $plugin . '/benchmark.php';

function same($expected, $actual, string $label): void {
    if ($expected !== $actual) throw new RuntimeException($label . ' ' . json_encode($actual,JSON_UNESCAPED_UNICODE));
    echo 'PASS ' . $label . PHP_EOL;
}

same(['ngân','sách','2026'], PLA_Advanced::terms('NGÂN sách, ngân sách 2026. và'), 'PLA-006 Unicode tokenization and term deduplication');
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
