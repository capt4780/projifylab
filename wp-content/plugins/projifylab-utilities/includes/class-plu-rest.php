<?php
/**
 * REST: GitHub Actions gởi APK mới sau mỗi lần build.
 * POST /wp-json/projifylab/v1/utilities/release (multipart, trường "apk"), xác thực bằng Application Password.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PLU_Rest {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route( 'projifylab/v1', '/utilities/release', array(
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'upload' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			),
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'status' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			),
		) );
	}

	public static function status() {
		$r = PLU_Releases::current();
		return rest_ensure_response( array(
			'current' => $r ? array( 'versionCode' => (int) $r['version_code'], 'versionName' => $r['version_name'], 'source' => $r['source'] ) : null,
			'github'  => PLU_Releases::github_last(),
		) );
	}

	public static function upload( WP_REST_Request $req ) {
		$files = $req->get_file_params();
		$f     = $files['apk'] ?? null;
		if ( ! $f || ! empty( $f['error'] ) || empty( $f['tmp_name'] ) || ! is_uploaded_file( $f['tmp_name'] ) ) {
			return new WP_Error( 'plu_file', 'Thiếu file APK.', array( 'status' => 400 ) );
		}
		$tmp = wp_tempnam( 'plu-github.apk' );
		if ( ! @move_uploaded_file( $f['tmp_name'], $tmp ) ) { // phpcs:ignore
			return new WP_Error( 'plu_file', 'Không nhận được file.', array( 'status' => 500 ) );
		}
		$r = PLU_Releases::add( $tmp, 'github' );
		if ( file_exists( $tmp ) ) {
			@unlink( $tmp ); // phpcs:ignore
		}
		if ( is_wp_error( $r ) ) {
			$r->add_data( array( 'status' => 409 ) );
			return $r;
		}
		if ( ! empty( $r['existed'] ) ) {
			update_option( PLU_Releases::OPT_GITHUB, time(), false );
		}
		return rest_ensure_response( array(
			'ok'          => true,
			'existed'     => ! empty( $r['existed'] ),
			'versionCode' => (int) $r['version_code'],
			'versionName' => $r['version_name'],
			'url'         => PLU_Releases::url( $r ),
		) );
	}
}
