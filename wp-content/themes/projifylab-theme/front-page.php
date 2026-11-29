<?php
/**
 * Trang chủ: chỉ có ảnh nền phủ kín màn hình (ngang/dọc).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pl_land = projifylab_theme_background( 'landscape' );
$pl_port = projifylab_theme_background( 'portrait' );
$pl_name = get_bloginfo( 'name' );
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<main class="pl-hero">
	<h1 class="screen-reader-text"><?php echo esc_html( $pl_name ); ?></h1>
	<picture>
		<?php if ( ! empty( $pl_port['sources'] ) ) : ?>
			<source media="(orientation: portrait)" type="image/webp" srcset="<?php echo esc_attr( projifylab_theme_srcset( $pl_port['sources'] ) ); ?>" sizes="100vw">
		<?php endif; ?>
		<?php if ( ! empty( $pl_port['fallback'] ) ) : ?>
			<source media="(orientation: portrait)" srcset="<?php echo esc_url( $pl_port['fallback'] ); ?>">
		<?php endif; ?>
		<?php if ( ! empty( $pl_land['sources'] ) ) : ?>
			<source type="image/webp" srcset="<?php echo esc_attr( projifylab_theme_srcset( $pl_land['sources'] ) ); ?>" sizes="100vw">
		<?php endif; ?>
		<img src="<?php echo esc_url( $pl_land['fallback'] ); ?>"
			<?php if ( ! empty( $pl_land['width'] ) && ! empty( $pl_land['height'] ) ) : ?>
			width="<?php echo (int) $pl_land['width']; ?>" height="<?php echo (int) $pl_land['height']; ?>"
			<?php endif; ?>
			alt="<?php echo esc_attr( $pl_name ); ?>" fetchpriority="high" decoding="async">
	</picture>
</main>
<?php wp_footer(); ?>
</body>
</html>
