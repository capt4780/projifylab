<?php
/**
 * Đường dẫn ảo /apps/utilities (và đường dẫn cũ /projifylab-utilities-app) trả dữ liệu JSON cho app.
 * Không có thư mục thật trên hosting.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PLU_Endpoint {

	const QUERY_VAR = 'plu_app';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rule' ) );
		add_action( 'init', array( __CLASS__, 'maybe_flush' ), 99 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'parse_request', array( __CLASS__, 'parse_request' ), 0 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'no_canonical' ), 10, 2 );
	}

	public static function add_rule() {
		add_rewrite_rule( '^' . PLU_ENDPOINT . '/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );
		add_rewrite_rule( '^' . PLU_ENDPOINT_LEGACY . '/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );
	}

	/** Tự làm mới đường dẫn khi plugin cập nhật, không cần vào Cài đặt › Đường dẫn tĩnh. */
	public static function maybe_flush() {
		if ( get_option( 'plu_rewrite_version' ) !== PLU_VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'plu_rewrite_version', PLU_VERSION );
		}
	}

	public static function query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	public static function no_canonical( $redirect, $requested ) {
		if ( false !== strpos( (string) $requested, '/' . PLU_ENDPOINT ) || false !== strpos( (string) $requested, '/' . PLU_ENDPOINT_LEGACY ) ) {
			return false;
		}
		return $redirect;
	}

	public static function parse_request( $wp ) {
		$hit = ! empty( $wp->query_vars[ self::QUERY_VAR ] );
		if ( ! $hit ) {
			// Dự phòng khi luật rewrite chưa được làm mới.
			$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' );
			$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
			if ( '' !== $home && 0 === strpos( $path, $home ) ) {
				$path = trim( substr( $path, strlen( $home ) ), '/' );
			}
			$hit = ( PLU_ENDPOINT === $path || PLU_ENDPOINT_LEGACY === $path );
		}
		if ( $hit ) {
			self::output();
		}
	}

	public static function output() {
		$data = PLU_Data::manifest();
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Access-Control-Allow-Origin: *' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		status_header( 200 );
		echo wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		exit;
	}

	public static function url() {
		return home_url( '/' . PLU_ENDPOINT );
	}
}
