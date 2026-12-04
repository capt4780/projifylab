<?php
$path = getenv('PLA_TEST_WP_PATH');
$user = getenv('PLA_TEST_USER');
$password = getenv('PLA_TEST_PASSWORD');
if (PHP_SAPI !== 'cli' || !$path || !$user || !$password) {
    throw new RuntimeException('Set the disposable WordPress path, owner login, and test password.');
}

define('WP_INSTALLING', true);
require rtrim($path, '/') . '/wp-load.php';
if (wp_get_environment_type() !== 'local') throw new RuntimeException('Use a disposable local installation.');
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
add_filter('pre_wp_mail', '__return_true');
if (!is_blog_installed()) wp_install('ProjifyLab QA', $user, 'owner@example.test', false, '', $password);
$owner = get_user_by('login', $user);
if (!$owner) throw new RuntimeException('Test owner was not created.');
wp_set_current_user($owner->ID);
update_option('permalink_structure', '/%postname%/');
$result = activate_plugin('projifylab-core/projifylab-core.php');
if (is_wp_error($result)) throw new RuntimeException($result->get_error_message());
switch_theme('projifylab');
echo 'WordPress ' . get_bloginfo('version') . PHP_EOL;
