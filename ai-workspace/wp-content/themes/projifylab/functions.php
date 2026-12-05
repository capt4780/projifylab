<?php
if (!defined('ABSPATH')) exit;
function projifylab_theme_version(string $asset): string {
    return substr(hash_file('sha256', get_template_directory() . '/assets/' . $asset), 0, 12);
}
require_once __DIR__ . '/pwa.php';
add_action('after_setup_theme', function(){add_theme_support('title-tag');add_theme_support('html5', ['search-form','style','script']);});
add_filter('pre_get_document_title', function(){return 'ProjifyLab';});
add_action('wp_enqueue_scripts', function(){
    $u=get_template_directory_uri();
    wp_enqueue_style('projifylab-ui',$u.'/assets/app.css',[], projifylab_theme_version('app.css'));
    wp_enqueue_script('projifylab-svg-layers',$u.'/assets/svg-layers.js',[],projifylab_theme_version('svg-layers.js'),true);
    wp_enqueue_script('projifylab-media-studio',$u.'/assets/media-studio.js',[],projifylab_theme_version('media-studio.js'),true);
    wp_enqueue_script('projifylab-ui',$u.'/assets/app.js',['projifylab-svg-layers','projifylab-media-studio'], projifylab_theme_version('app.js'),true);
    wp_localize_script('projifylab-ui','PLA_CONFIG', ['api'=>esc_url_raw(rest_url('pla/v1/')),'nonce'=>wp_create_nonce('wp_rest'),'logo'=>$u.'/assets/brain.png','logout'=>wp_logout_url(home_url('/')),'admin'=>admin_url(),'oauth'=>admin_url('admin-post.php?action=pla_google_start'),'ready'=>defined('PLA_CORE_VERSION'),'worker'=>projifylab_pwa_url('worker'),'scope'=>wp_parse_url(home_url('/'), PHP_URL_PATH) ?: '/']);
});
add_filter('show_admin_bar','__return_false');
add_action('login_enqueue_scripts', function(){
    $logo=esc_url(get_template_directory_uri().'/assets/brain.png');
    echo '<style>body.login{background:#f5f5f5;color:#171717}#login{width:min(100% - 32px,360px);padding:9vh 0 28px} .login h1 a{background:#111;mask:url('.$logo.') center/contain no-repeat;-webkit-mask:url('.$logo.') center/contain no-repeat;width:88px;height:88px;margin:0 auto 16px} .login h1:after{content:"ProjifyLab";display:block;font:700 26px system-ui,sans-serif;margin-bottom:24px} .login form{border-radius:20px;padding:24px;border:1px solid #dedede;box-shadow:none} .login .button-primary{background:#0064cc;border:0;border-radius:20px;padding:2px 18px} .login input[type=text],.login input[type=password]{border-radius:10px} @media(prefers-color-scheme:dark){body.login{background:#000;color:#eee}.login h1 a{background:#fff}.login form{background:#171717;border-color:#333}.login label,.login #nav a,.login #backtoblog a{color:#ddd}}</style>';
});
add_filter('login_headerurl',function(){return home_url('/');});
add_filter('login_headertext',function(){return 'ProjifyLab';});
