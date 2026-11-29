<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="pl-site">
	<header class="pl-header">
		<div class="pl-header__inner">
			<a class="pl-header__logo" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home">
				<img src="<?php echo esc_url( get_template_directory_uri() . '/assets/images/logo-light.jpg' ); ?>" alt="" width="52" height="52">
				<span><?php bloginfo( 'name' ); ?></span>
			</a>
		</div>
	</header>
