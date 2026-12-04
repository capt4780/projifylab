<?php
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true'||!getenv('PLA_TEST_WP_PATH'))exit(2);
require rtrim(getenv('PLA_TEST_WP_PATH'),'/').'/wp-load.php';
global $wpdb;
if(wp_get_environment_type()!=='local'||$wpdb->prefix!=='pla_recovery_'||!class_exists('PLA_Core')||get_template()!=='projifylab')exit(3);
$owner=(int)get_option('pla_owner');wp_set_current_user($owner);
if(!PLA_Core::owner())exit(4);
if(($argv[1]??'')==='seed'){
    $id=PLA_Core::create('enterprise',0,'Recovery fixture original',['description'=>'Recovery marker','ai_allowed'=>false]);
    if(!$id||!update_option('pla_recovery_marker',$id,false))exit(5);
}
$id=(int)get_option('pla_recovery_marker');
$node=PLA_Core::get($id);
if(!$node||$node['title']!=='Recovery fixture original'||($node['data']['description']??'')!=='Recovery marker')exit(6);
$r=new WP_REST_Request('GET','/pla/v1/state');
$r->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));
$r->set_query_params(['enterprise'=>$id]);
$response=rest_do_request($r);
if($response->is_error()||!in_array($id,array_column($response->get_data()['enterprise'],'id'),true))exit(7);
echo "PASS PLA-012 recovery smoke: code, database, owner authorization and REST\n";
