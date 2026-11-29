<?php
/**
 * ProjifyLab Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PLT_VERSION', '1.0.0' );

add_action( 'after_setup_theme', function () {
	add_theme_support( 'title-tag' );
	add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script' ) );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'responsive-embeds' );
} );

add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'projifylab-theme', get_stylesheet_uri(), array(), PLT_VERSION );
} );

add_filter( 'body_class', function ( $classes ) {
	if ( is_front_page() ) {
		$classes[] = 'pl-front';
	}
	return $classes;
} );

/**
 * Ảnh nền mặc định đi kèm theme.
 *
 * @param string $key landscape|portrait
 */
function projifylab_theme_default_background( $key ) {
	$key  = 'portrait' === $key ? 'portrait' : 'landscape';
	$dir  = get_template_directory() . '/assets/images/';
	$url  = get_template_directory_uri() . '/assets/images/';
	$srcs = array();
	foreach ( (array) glob( $dir . 'bg-' . $key . '-*.webp' ) as $file ) {
		if ( preg_match( '/-(\d+)\.webp$/', $file, $m ) ) {
			$srcs[ (int) $m[1] ] = $url . basename( $file );
		}
	}
	ksort( $srcs );
	$w = $srcs ? max( array_keys( $srcs ) ) : 0;
	$h = 0;
	$fallback = $url . 'bg-' . $key . '.jpg';
	$size = @getimagesize( $dir . 'bg-' . $key . '.jpg' ); // phpcs:ignore
	if ( $size ) {
		$w = $size[0];
		$h = $size[1];
	}
	return array(
		'width'    => $w,
		'height'   => $h,
		'sources'  => $srcs,
		'fallback' => $fallback,
		'webp'     => ! empty( $srcs ),
	);
}

/**
 * Ảnh nền đang dùng: lấy từ Projifylab System › Website, nếu trống thì dùng ảnh mặc định.
 */
function projifylab_theme_background( $key ) {
	if ( function_exists( 'projifylab_website_background' ) ) {
		$all = projifylab_website_background();
		if ( ! empty( $all[ $key ]['id'] ) ) {
			return $all[ $key ];
		}
	}
	return projifylab_theme_default_background( $key );
}

function projifylab_theme_srcset( $sources ) {
	$parts = array();
	foreach ( (array) $sources as $w => $u ) {
		$parts[] = esc_url( $u ) . ' ' . (int) $w . 'w';
	}
	return implode( ', ', $parts );
}

/** Tải trước ảnh nền để hiện nhanh. */
add_action( 'wp_head', function () {
	if ( ! is_front_page() ) {
		return;
	}
	foreach ( array( 'landscape' => '(orientation: landscape)', 'portrait' => '(orientation: portrait)' ) as $key => $media ) {
		$bg = projifylab_theme_background( $key );
		if ( ! empty( $bg['sources'] ) ) {
			printf(
				'<link rel="preload" as="image" type="image/webp" media="%s" imagesrcset="%s" imagesizes="100vw">' . "\n",
				esc_attr( $media ),
				esc_attr( projifylab_theme_srcset( $bg['sources'] ) )
			);
		}
	}
}, 2 );
