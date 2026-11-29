<?php
/**
 * Plugin Name:       Utilities
 * Plugin URI:        https://projifylab.com
 * Description:       Quản lý app Android Utilities: cập nhật app, Kho APK, tiện ích.
 * Version:           1.2.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Requires Plugins:  projifylab-system
 * Author:            ProjifyLab
 * Author URI:        https://projifylab.com
 * License:           GPL-2.0-or-later
 * Text Domain:       projifylab-utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PLU_VERSION', '1.2.0' );
define( 'PLU_FILE', __FILE__ );
define( 'PLU_PATH', plugin_dir_path( __FILE__ ) );
define( 'PLU_URL', plugin_dir_url( __FILE__ ) );
define( 'PLU_ENDPOINT', 'apps/utilities' );
define( 'PLU_ENDPOINT_LEGACY', 'projifylab-utilities-app' );

require_once PLU_PATH . 'includes/class-plu-apk.php';
require_once PLU_PATH . 'includes/class-plu-releases.php';
require_once PLU_PATH . 'includes/class-plu-rest.php';
require_once PLU_PATH . 'includes/class-plu-data.php';
require_once PLU_PATH . 'includes/class-plu-endpoint.php';
require_once PLU_PATH . 'includes/class-plu-admin.php';

PLU_Endpoint::init();
PLU_Rest::init();

add_action( 'projifylab_system_loaded', array( 'PLU_Admin', 'init' ) );

add_action( 'admin_notices', function () {
	if ( defined( 'PLS_VERSION' ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p><strong>Utilities</strong> cần <strong>ProjifyLab System</strong>.</p></div>';
} );

register_activation_hook( __FILE__, function () {
	PLU_Endpoint::add_rule();
	flush_rewrite_rules();
	update_option( 'plu_rewrite_version', PLU_VERSION );
} );

register_deactivation_hook( __FILE__, function () {
	flush_rewrite_rules();
} );
