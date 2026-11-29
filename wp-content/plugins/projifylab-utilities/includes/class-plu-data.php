<?php
/**
 * Dữ liệu của app Utilities.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PLU_Data {

	const OPT_UPDATE    = 'plu_update';
	const OPT_APPS      = 'plu_apps';
	const OPT_UTILITIES = 'plu_utilities';
	const OPT_BOOKMARKS = 'plu_bookmarks';

	/** Tiện ích có sẵn trong app (native). */
	public static function native_utilities() {
		return array(
			'store'   => 'Kho APK',
			'files'   => 'Quản lý file',
			'browser' => 'Trình duyệt',
			'transfer' => 'Gởi & nhận file',
			'cleanup' => 'Dọn dẹp',
			'qr'      => 'Tạo mã QR',
		);
	}

	public static function get_update() {
		$v = get_option( self::OPT_UPDATE, array() );
		return wp_parse_args( is_array( $v ) ? $v : array(), array(
			'version_code' => '',
			'version_name' => '',
			'drive_url'    => '',
			'mirror_url'   => '',
			'size_mb'      => '',
			'sha256'       => '',
			'changelog'    => '',
			'force'        => 0,
		) );
	}

	public static function get_apps() {
		$v = get_option( self::OPT_APPS, array() );
		return is_array( $v ) ? array_values( $v ) : array();
	}

	public static function get_bookmarks() {
		$v = get_option( self::OPT_BOOKMARKS, null );
		if ( null === $v ) {
			return array();
		}
		return is_array( $v ) ? array_values( $v ) : array();
	}

	/**
	 * Danh sách tiện ích theo thứ tự, gồm native (luôn đủ 5) và web.
	 */
	public static function get_utilities() {
		$saved  = get_option( self::OPT_UTILITIES, array() );
		$saved  = is_array( $saved ) ? array_values( $saved ) : array();
		$native = self::native_utilities();
		$out    = array();
		$seen   = array();

		foreach ( $saved as $u ) {
			if ( empty( $u['key'] ) ) {
				continue;
			}
			// Tiện ích cũ "Gửi file Wi-Fi" đã đổi thành "Gởi & nhận file".
			if ( 'wifi' === $u['key'] ) {
				$u['key'] = 'transfer';
				if ( empty( $u['name'] ) || false !== stripos( (string) $u['name'], 'wi-fi' ) ) {
					$u['name'] = $native['transfer'];
				}
			}
			if ( isset( $seen[ $u['key'] ] ) ) {
				continue;
			}
			if ( isset( $native[ $u['key'] ] ) ) {
				$u['type'] = 'native';
			} elseif ( empty( $u['url'] ) ) {
				continue;
			} else {
				$u['type'] = 'web';
			}
			$seen[ $u['key'] ] = true;
			$out[]             = wp_parse_args( $u, array( 'name' => '', 'enabled' => 1, 'url' => '', 'icon_id' => 0 ) );
		}
		foreach ( $native as $key => $name ) {
			if ( empty( $seen[ $key ] ) ) {
				$out[] = array( 'key' => $key, 'type' => 'native', 'name' => $name, 'enabled' => 1, 'url' => '', 'icon_id' => 0 );
			}
		}
		foreach ( $out as &$u ) {
			if ( '' === trim( (string) $u['name'] ) && isset( $native[ $u['key'] ] ) ) {
				$u['name'] = $native[ $u['key'] ];
			}
		}
		return $out;
	}

	/**
	 * Đổi link chia sẻ Google Drive thành link tải trực tiếp. Link khác giữ nguyên.
	 */
	public static function direct_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		$id = self::drive_id( $url );
		if ( $id ) {
			return 'https://drive.usercontent.google.com/download?id=' . rawurlencode( $id ) . '&export=download&confirm=t';
		}
		return esc_url_raw( $url );
	}

	public static function drive_id( $url ) {
		if ( ! preg_match( '~(drive|docs)\.google\.com|drive\.usercontent\.google\.com~i', $url ) ) {
			return '';
		}
		if ( preg_match( '~/file/d/([a-zA-Z0-9_-]{10,})~', $url, $m ) ) {
			return $m[1];
		}
		if ( preg_match( '~[?&]id=([a-zA-Z0-9_-]{10,})~', $url, $m ) ) {
			return $m[1];
		}
		return '';
	}

	public static function is_drive( $url ) {
		return '' !== self::drive_id( (string) $url );
	}

	private static function size_bytes( $mb ) {
		$mb = (float) str_replace( ',', '.', (string) $mb );
		return $mb > 0 ? (int) round( $mb * 1048576 ) : 0;
	}

	private static function icon_url( $id ) {
		$id = (int) $id;
		if ( ! $id ) {
			return '';
		}
		$src = wp_get_attachment_image_src( $id, 'thumbnail' );
		return $src ? $src[0] : '';
	}

	/**
	 * Đọc thông tin APK từ link Google Drive (tải về tạm trên máy chủ).
	 *
	 * @return array|WP_Error
	 */
	public static function fetch_apk_info( $url ) {
		$direct = self::direct_url( $url );
		if ( '' === $direct ) {
			return new WP_Error( 'plu_url', 'Link không hợp lệ.' );
		}
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); // phpcs:ignore
		}
		$tmp = download_url( $direct, 600 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}
		$info = PLU_Apk::read( $tmp );
		@unlink( $tmp ); // phpcs:ignore
		return $info;
	}

	/**
	 * Dữ liệu trả về cho app.
	 */
	public static function manifest() {
		$update = PLU_Releases::manifest_update();
		if ( null === $update ) {
			$update = self::legacy_update();
		}

		$apps = array();
		foreach ( self::get_apps() as $a ) {
			if ( empty( $a['enabled'] ) || empty( $a['name'] ) || empty( $a['drive_url'] ) ) {
				continue;
			}
			$apps[] = array(
				'id'          => (string) $a['id'],
				'name'        => (string) $a['name'],
				'package'     => (string) ( $a['package'] ?? '' ),
				'icon'        => '',
				'versionCode' => (int) ( $a['version_code'] ?? 0 ),
				'versionName' => (string) ( $a['version_name'] ?? '' ),
				'size'        => (int) ( $a['size'] ?? self::size_bytes( $a['size_mb'] ?? '' ) ),
				'url'         => self::direct_url( $a['drive_url'] ),
				'mirror'      => '',
				'sha256'      => strtolower( preg_replace( '/[^a-fA-F0-9]/', '', (string) ( $a['sha256'] ?? '' ) ) ),
				'changelog'   => '',
			);
		}

		$utilities = array();
		foreach ( self::get_utilities() as $t ) {
			if ( empty( $t['enabled'] ) ) {
				continue;
			}
			$utilities[] = array(
				'key'  => (string) $t['key'],
				'type' => (string) $t['type'],
				'name' => (string) $t['name'],
				'url'  => 'web' === $t['type'] ? esc_url_raw( $t['url'] ) : '',
				'icon' => self::icon_url( $t['icon_id'] ?? 0 ),
			);
		}

		return array(
			'app'       => 'Utilities',
			'api'       => 1,
			'schema'    => 2,
			'site'      => home_url( '/' ),
			'generated' => time(),
			'update'    => $update,
			'utilities' => $utilities,
			'apps'      => $apps,
			'bookmarks' => array(),
		);
	}

	/** Bản cập nhật kiểu cũ (link Drive) khi chưa có bản nào trên hosting. */
	private static function legacy_update() {
		$u = self::get_update();
		if ( (int) $u['version_code'] <= 0 || ( ! $u['drive_url'] && ! $u['mirror_url'] ) ) {
			return null;
		}
		return array(
			'versionCode' => (int) $u['version_code'],
			'versionName' => (string) $u['version_name'],
			'url'         => self::direct_url( $u['drive_url'] ? $u['drive_url'] : $u['mirror_url'] ),
			'mirror'      => $u['drive_url'] ? self::direct_url( $u['mirror_url'] ) : '',
			'size'        => self::size_bytes( $u['size_mb'] ),
			'sha256'      => strtolower( preg_replace( '/[^a-fA-F0-9]/', '', (string) $u['sha256'] ) ),
			'changelog'   => '',
			'force'       => (bool) $u['force'],
		);
	}
}
