<?php
if (!defined('ABSPATH')) exit;
if (!is_user_logged_in()) { auth_redirect(); exit; }
if (!current_user_can('manage_options') || (class_exists('PLA_Core') && !PLA_Core::owner())) { wp_die('ProjifyLab chỉ dành cho chủ sở hữu.', '', ['response'=>403]); }
nocache_headers();
?><!doctype html><html <?php language_attributes(); ?>><head><meta charset="<?php bloginfo('charset'); ?>"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="theme-color" content="#000000"><?php wp_head(); ?></head><body <?php body_class(); ?>><?php wp_body_open(); ?><div id="pla-root"><div class="boot">ProjifyLab · Đang khởi động…</div></div><?php wp_footer(); ?></body></html>
