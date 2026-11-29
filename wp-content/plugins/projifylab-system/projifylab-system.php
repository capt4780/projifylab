<?php
/**
 * Plugin Name:       ProjifyLab System
 * Plugin URI:        https://projifylab.com
 * Description:       Trung tâm quản lý Projifylab System: các hệ thống dùng chung (System) và thiết lập website (Website). Là nền tảng cho plugin ProjifyLab Utilities và các tính năng sau này.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            ProjifyLab
 * Author URI:        https://projifylab.com
 * License:           GPL-2.0-or-later
 * Text Domain:       projifylab-system
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PLS_VERSION', '1.0.0' );
define( 'PLS_FILE', __FILE__ );
define( 'PLS_PATH', plugin_dir_path( __FILE__ ) );
define( 'PLS_URL', plugin_dir_url( __FILE__ ) );
define( 'PLS_MENU_SLUG', 'projifylab-system' );

require_once PLS_PATH . 'includes/class-pls-webp.php';
require_once PLS_PATH . 'includes/class-pls-admin.php';
require_once PLS_PATH . 'includes/class-pls-website.php';

add_action( 'plugins_loaded', function () {
	PLS_Admin::init();
	PLS_Website::init();
	/**
	 * Báo cho các plugin con (ProjifyLab Utilities, tính năng sau này) rằng hệ thống đã sẵn sàng.
	 */
	do_action( 'projifylab_system_loaded' );
} );

/**
 * Dữ liệu ảnh nền trang chủ cho theme.
 *
 * @return array{landscape: array, portrait: array}
 */
function projifylab_website_background() {
	return PLS_Website::get_background();
}

register_uninstall_hook( __FILE__, 'pls_uninstall' );
function pls_uninstall() {
	delete_option( PLS_Website::OPTION );
}
