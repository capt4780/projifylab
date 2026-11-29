<?php
/**
 * Chuyển ảnh sang WebP nhiều kích thước (dùng chung cho mọi tính năng).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PLS_WebP {

	const QUALITY = 82;

	/**
	 * Máy chủ có ghi được WebP không (GD hoặc Imagick).
	 */
	public static function supported() {
		return function_exists( 'wp_image_editor_supports' )
			&& wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	}

	/**
	 * Tạo các bản WebP từ một ảnh trong Thư viện.
	 *
	 * @param int    $attachment_id ID ảnh.
	 * @param string $folder        Thư mục con trong uploads/projifylab/.
	 * @param string $basename      Tên file gốc (không đuôi).
	 * @param int[]  $widths        Các chiều rộng cần tạo.
	 * @return array|WP_Error { width, height, sources: [w => url], fallback: url }
	 */
	public static function convert( $attachment_id, $folder, $basename, $widths = array( 640, 960, 1280, 1920, 2560 ) ) {
		$file = get_attached_file( $attachment_id );
		if ( ! $file || ! file_exists( $file ) ) {
			return new WP_Error( 'pls_no_file', 'Không tìm thấy file ảnh.' );
		}

		$size = wp_getimagesize( $file );
		if ( ! $size ) {
			return new WP_Error( 'pls_not_image', 'File không phải ảnh hợp lệ.' );
		}
		list( $orig_w, $orig_h ) = $size;

		$result = array(
			'id'       => (int) $attachment_id,
			'width'    => (int) $orig_w,
			'height'   => (int) $orig_h,
			'sources'  => array(),
			'fallback' => wp_get_attachment_url( $attachment_id ),
			'webp'     => false,
		);

		if ( ! self::supported() ) {
			return $result;
		}

		$uploads = wp_upload_dir();
		$dir     = trailingslashit( $uploads['basedir'] ) . 'projifylab/' . $folder;
		$url     = trailingslashit( $uploads['baseurl'] ) . 'projifylab/' . $folder;
		wp_mkdir_p( $dir );

		// Xoá bản cũ cùng tên.
		foreach ( (array) glob( $dir . '/' . $basename . '-*.webp' ) as $old ) {
			if ( is_file( $old ) ) {
				wp_delete_file( $old );
			}
		}

		$stamp  = substr( md5( $file . filemtime( $file ) ), 0, 8 );
		$widths = array_unique( array_map( 'intval', $widths ) );
		sort( $widths );
		$targets = array_filter( $widths, function ( $w ) use ( $orig_w ) {
			return $w < $orig_w;
		} );
		$targets[] = (int) $orig_w; // Luôn có bản đúng kích thước gốc.

		foreach ( $targets as $w ) {
			$editor = wp_get_image_editor( $file );
			if ( is_wp_error( $editor ) ) {
				return $result;
			}
			if ( $w < $orig_w ) {
				$editor->resize( $w, null, false );
			}
			$editor->set_quality( self::QUALITY );
			$name  = sprintf( '%s-%d-%s.webp', $basename, $w, $stamp );
			$saved = $editor->save( $dir . '/' . $name, 'image/webp' );
			if ( ! is_wp_error( $saved ) && ! empty( $saved['path'] ) ) {
				$result['sources'][ $w ] = $url . '/' . $name;
			}
		}

		$result['webp'] = ! empty( $result['sources'] );
		return $result;
	}
}
