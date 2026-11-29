<?php
/**
 * Dữ liệu của app ProjifyLab Utilities.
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
			return array(
				array( 'title' => 'Projifylab', 'url' => home_url( '/' ) ),
			);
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
	 * Dữ liệu trả về cho app.
	 */
	public static function manifest() {
		$u      = self::get_update();
		$update = null;
		if ( (int) $u['version_code'] > 0 && ( $u['drive_url'] || $u['mirror_url'] ) ) {
			$update = array(
				'versionCode' => (int) $u['version_code'],
				'versionName' => (string) $u['version_name'],
				'url'         => self::direct_url( $u['drive_url'] ? $u['drive_url'] : $u['mirror_url'] ),
				'mirror'      => $u['drive_url'] ? self::direct_url( $u['mirror_url'] ) : '',
				'size'        => self::size_bytes( $u['size_mb'] ),
				'sha256'      => strtolower( preg_replace( '/[^a-fA-F0-9]/', '', (string) $u['sha256'] ) ),
				'changelog'   => (string) $u['changelog'],
				'force'       => (bool) $u['force'],
			);
		}

		$apps = array();
		foreach ( self::get_apps() as $a ) {
			if ( empty( $a['enabled'] ) || empty( $a['name'] ) || ( empty( $a['drive_url'] ) && empty( $a['mirror_url'] ) ) ) {
				continue;
			}
			$primary = ! empty( $a['drive_url'] ) ? $a['drive_url'] : $a['mirror_url'];
			$apps[]  = array(
				'id'          => (string) $a['id'],
				'name'        => (string) $a['name'],
				'package'     => (string) ( $a['package'] ?? '' ),
				'icon'        => self::icon_url( $a['icon_id'] ?? 0 ),
				'versionCode' => (int) ( $a['version_code'] ?? 0 ),
				'versionName' => (string) ( $a['version_name'] ?? '' ),
				'size'        => self::size_bytes( $a['size_mb'] ?? '' ),
				'url'         => self::direct_url( $primary ),
				'mirror'      => ! empty( $a['drive_url'] ) ? self::direct_url( $a['mirror_url'] ?? '' ) : '',
				'sha256'      => strtolower( preg_replace( '/[^a-fA-F0-9]/', '', (string) ( $a['sha256'] ?? '' ) ) ),
				'changelog'   => (string) ( $a['changelog'] ?? '' ),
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

		$bookmarks = array();
		foreach ( self::get_bookmarks() as $b ) {
			if ( ! empty( $b['url'] ) ) {
				$bookmarks[] = array(
					'title' => (string) ( $b['title'] ?? '' ),
					'url'   => esc_url_raw( $b['url'] ),
				);
			}
		}

		return array(
			'app'       => 'ProjifyLab Utilities',
			'api'       => 1,
			'site'      => home_url( '/' ),
			'generated' => time(),
			'update'    => $update,
			'utilities' => $utilities,
			'apps'      => $apps,
			'bookmarks' => $bookmarks,
		);
	}
}
