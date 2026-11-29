<?php
/**
 * Các bản APK của app Utilities lưu trên hosting.
 * Nguồn: GitHub (tự đăng sau mỗi lần build) hoặc Thủ công (chọn file trong wp-admin).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PLU_Releases {

	const PACKAGE     = 'com.projifylab.apps.utilities';
	const OPT_LIST    = 'plu_releases';
	const OPT_CURRENT = 'plu_release_current';
	const OPT_FORCE   = 'plu_release_force';
	const OPT_GITHUB  = 'plu_github_last';
	const KEEP        = 10;

	public static function dir() {
		$up = wp_upload_dir( null, false );
		return array(
			'path' => trailingslashit( $up['basedir'] ) . 'projifylab/utilities',
			'url'  => trailingslashit( $up['baseurl'] ) . 'projifylab/utilities',
		);
	}

	public static function all() {
		$v = get_option( self::OPT_LIST, array() );
		$v = is_array( $v ) ? array_values( $v ) : array();
		usort( $v, function ( $a, $b ) {
			return (int) $b['version_code'] - (int) $a['version_code'];
		} );
		return $v;
	}

	public static function current() {
		$code = (int) get_option( self::OPT_CURRENT, 0 );
		foreach ( self::all() as $r ) {
			if ( (int) $r['version_code'] === $code ) {
				return $r;
			}
		}
		return null;
	}

	public static function force() {
		return (bool) get_option( self::OPT_FORCE, 0 );
	}

	public static function set_force( $on ) {
		update_option( self::OPT_FORCE, $on ? 1 : 0, false );
	}

	public static function github_last() {
		return (int) get_option( self::OPT_GITHUB, 0 );
	}

	public static function url( $r ) {
		$d = self::dir();
		return $d['url'] . '/' . rawurlencode( $r['file'] );
	}

	public static function use_version( $code ) {
		foreach ( self::all() as $r ) {
			if ( (int) $r['version_code'] === (int) $code ) {
				update_option( self::OPT_CURRENT, (int) $code, false );
				return true;
			}
		}
		return false;
	}

	/**
	 * Thêm một bản từ file tạm.
	 *
	 * @param string $tmp    Đường dẫn file tạm (sẽ được chuyển đi).
	 * @param string $source github | manual
	 * @return array|WP_Error Bản vừa thêm, có thêm khoá 'existed' khi bản đã có sẵn.
	 */
	public static function add( $tmp, $source ) {
		$info = PLU_Apk::read( $tmp );
		if ( is_wp_error( $info ) ) {
			return $info;
		}
		if ( self::PACKAGE !== $info['package'] ) {
			return new WP_Error( 'plu_pkg', 'Sai ứng dụng: ' . $info['package'] );
		}
		$cur = self::current();
		foreach ( self::all() as $r ) {
			if ( (int) $r['version_code'] === (int) $info['version_code'] ) {
				if ( $r['sha256'] === $info['sha256'] ) {
					$r['existed'] = true;
					return $r;
				}
				return new WP_Error( 'plu_dup', 'Đã có bản ' . $r['version_name'] . ' (' . $r['version_code'] . ').' );
			}
		}
		if ( $cur && (int) $info['version_code'] <= (int) $cur['version_code'] ) {
			return new WP_Error( 'plu_old', 'Bản ' . $info['version_name'] . ' (' . $info['version_code'] . ') không mới hơn bản đang phát hành ' . $cur['version_name'] . ' (' . $cur['version_code'] . ').' );
		}

		$d = self::dir();
		if ( ! wp_mkdir_p( $d['path'] ) ) {
			return new WP_Error( 'plu_dir', 'Không tạo được thư mục lưu trên hosting.' );
		}
		if ( ! file_exists( $d['path'] . '/index.php' ) ) {
			@file_put_contents( $d['path'] . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore
		}
		$file = 'utilities-' . $info['version_name'] . '-' . $info['version_code'] . '-' . substr( $info['sha256'], 0, 8 ) . '.apk';
		$file = sanitize_file_name( $file );
		$dest = $d['path'] . '/' . $file;
		if ( ! @rename( $tmp, $dest ) && ! @copy( $tmp, $dest ) ) { // phpcs:ignore
			return new WP_Error( 'plu_move', 'Không lưu được file trên hosting.' );
		}
		@chmod( $dest, 0644 ); // phpcs:ignore

		$r = array(
			'version_code' => (int) $info['version_code'],
			'version_name' => (string) $info['version_name'],
			'size'         => (int) $info['size'],
			'sha256'       => (string) $info['sha256'],
			'file'         => $file,
			'source'       => 'github' === $source ? 'github' : 'manual',
			'time'         => time(),
		);
		$list   = self::all();
		$list[] = $r;
		update_option( self::OPT_LIST, $list, false );
		update_option( self::OPT_CURRENT, $r['version_code'], false );
		if ( 'github' === $r['source'] ) {
			update_option( self::OPT_GITHUB, time(), false );
		}
		self::prune();
		return $r;
	}

	/** Giữ lại các bản mới nhất, xoá file cũ. */
	private static function prune() {
		$list = self::all();
		if ( count( $list ) <= self::KEEP ) {
			return;
		}
		$cur  = (int) get_option( self::OPT_CURRENT, 0 );
		$keep = array();
		$drop = array();
		foreach ( $list as $i => $r ) {
			if ( $i < self::KEEP || (int) $r['version_code'] === $cur ) {
				$keep[] = $r;
			} else {
				$drop[] = $r;
			}
		}
		$d = self::dir();
		foreach ( $drop as $r ) {
			$f = $d['path'] . '/' . basename( $r['file'] );
			if ( is_file( $f ) ) {
				@unlink( $f ); // phpcs:ignore
			}
		}
		update_option( self::OPT_LIST, $keep, false );
	}

	/** Dữ liệu "update" cho app. */
	public static function manifest_update() {
		$r = self::current();
		if ( ! $r ) {
			return null;
		}
		return array(
			'versionCode' => (int) $r['version_code'],
			'versionName' => (string) $r['version_name'],
			'url'         => self::url( $r ),
			'mirror'      => '',
			'size'        => (int) $r['size'],
			'sha256'      => (string) $r['sha256'],
			'changelog'   => '',
			'force'       => self::force(),
		);
	}
}
