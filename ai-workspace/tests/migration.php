<?php
$path = getenv('PLA_TEST_WP_PATH');
$phase = $argv[1] ?? '';
if (PHP_SAPI!=='cli' || !$path || !in_array($phase,['before','after'],true)) {
    throw new RuntimeException('Use before/after against a disposable WordPress installation.');
}
require rtrim($path,'/') . '/wp-load.php';
if (wp_get_environment_type()!=='local') throw new RuntimeException('Use a disposable local installation.');

if ($phase==='before') {
    if (get_option('pla_schema')) throw new RuntimeException('Run this phase using the v0.2.0 baseline.');
    $enterprise = PLA_Core::create('enterprise',0,'Migration enterprise');
    $project = PLA_Core::create('project',$enterprise,'Migration project');
    $conversation = PLA_Core::create('conversation',$project,'Migration conversation');
    $agent = PLA_Core::create('agent',$enterprise,'Migration agent',['code'=>'PLA-DEV01']);
    if (!$agent || !$conversation || !PLA_Core::message($conversation,'user','Preserve this baseline message')) {
        throw new RuntimeException('Legacy fixture failed.');
    }
    update_option('pla_migration_fixture',[$conversation,$agent],false);
    exit;
}

[$conversation,$agent] = get_option('pla_migration_fixture');
global $wpdb;
$table = PLA_Core::table();
$indexes = $wpdb->get_results("SHOW INDEX FROM $table",ARRAY_A);
if ((int)get_option('pla_schema')!==3 ||
    !wp_is_uuid(PLA_Core::get($agent)['data']['uuid']) ||
    PLA_Core::get($agent)['data']['code']!=='PLA-DEV01' ||
    PLA_Core::hist($conversation)[0]['content']!=='Preserve this baseline message' ||
    !in_array('parent_request',array_column($indexes,'Key_name'),true)) {
    throw new RuntimeException('Migration did not preserve legacy data or create the queue index.');
}
echo "PASS PLA-001/003/008 v0.2.0 database upgrades with original message, agent code and idempotency index.\n";
