<?php
$root = realpath(getenv('PLA_TEST_WP_PATH') ?: '');
if (!$root || !is_file($root . '/wp-load.php')) {
    http_response_code(500);
    exit;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (is_string($path) && $path !== '/' && (is_file($root . $path) || is_dir($root . $path))) return false;
require $root . '/index.php';
