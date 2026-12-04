<?php
if (!defined('ABSPATH')) exit;

function projifylab_pwa_url(string $type): string {
    return add_query_arg('projifylab_pwa', $type, home_url('/'));
}

add_action('wp_head', function () {
    echo '<link rel="manifest" href="' . esc_url(projifylab_pwa_url('manifest')) . '">' . "\n";
});

add_action('template_redirect', function () {
    $type = sanitize_key(wp_unslash($_GET['projifylab_pwa'] ?? ''));
    if (!in_array($type, ['manifest','worker'], true)) return;
    $url = get_template_directory_uri() . '/assets/';
    $scope = wp_parse_url(home_url('/'), PHP_URL_PATH) ?: '/';
    nocache_headers();
    header('X-Content-Type-Options: nosniff');
    if ($type === 'manifest') {
        header('Content-Type: application/manifest+json; charset=UTF-8');
        echo wp_json_encode([
            'id' => $scope,
            'name' => 'ProjifyLab',
            'short_name' => 'ProjifyLab',
            'lang' => 'vi',
            'start_url' => home_url('/'),
            'scope' => $scope,
            'display' => 'standalone',
            'background_color' => '#000000',
            'theme_color' => '#000000',
            'icons' => [
                ['src' => $url . 'icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => $url . 'icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
            ],
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }
    header('Content-Type: application/javascript; charset=UTF-8');
    header('Service-Worker-Allowed: ' . $scope);
    $assets = ['brain.png', 'icon-192.png', 'icon-512.png'];
    echo 'const policy = ' . wp_json_encode([
        'cache' => 'projifylab-' . substr(hash('sha256', $scope . ':' . projifylab_theme_version('worker.js')), 0, 18),
        'prefix' => 'projifylab-' . substr(hash('sha256', $scope), 0, 10) . '-',
        'paths' => array_map(fn($asset) => $url . $asset, $assets),
    ], JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) . ";\n";
    readfile(__DIR__ . '/assets/worker.js');
    exit;
}, 0);
