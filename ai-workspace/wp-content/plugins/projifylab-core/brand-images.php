<?php
if (!defined('ABSPATH')) exit;

final class PLA_Brand_Images {
    const MAX_BYTES = 1048576;
    private const TYPES = ['image/png', 'image/jpeg', 'image/webp'];

    static function register(): void {
        PLA_Core::route('/brand-image/(?P<id>\d+)', 'GET', [self::class, 'read']);
    }

    static function inspect(string $bytes, string $mime) {
        if (!in_array($mime, self::TYPES, true) || strlen($bytes) > self::MAX_BYTES) {
            return PLA_Core::err('Ảnh thương hiệu cần là PNG, JPEG hoặc WebP, tối đa 1 MB.', 422);
        }
        $image = @getimagesizefromstring($bytes);
        if (!$image || ($image['mime'] ?? '') !== $mime || $image[0] <= 0 || $image[1] <= 0 ||
            (float)$image[0] * $image[1] > 36000000) {
            return PLA_Core::err('Không đọc được ảnh hoặc ảnh vượt 36 megapixel.', 422);
        }
        return ['width'=>$image[0], 'height'=>$image[1], 'sha256'=>hash('sha256', $bytes)];
    }

    static function read($request) {
        $file = PLA_Core::get((int)$request['id']);
        $project = (int)$request->get_param('project');
        if (!$project || !$file || $file['kind'] !== 'file' || $file['parent'] !== $project || $file['state'] !== 'active' ||
            ($file['data']['category'] ?? '') !== 'brand' || !PLA_Advanced::project($project)) {
            return PLA_Core::err('Không tìm thấy ảnh thương hiệu trong dự án này.', 404);
        }
        $drive_id = $file['data']['drive_id'] ?? '';
        $digest = $file['data']['sha256'] ?? '';
        if (!$drive_id || !$digest) return PLA_Core::err('Ảnh thương hiệu thiếu thông tin đối soát.', 409);
        $token = PLA_Core::google_token();
        if (is_wp_error($token)) return $token;
        $bytes = PLA_Core::request('https://www.googleapis.com/drive/v3/files/' . rawurlencode($drive_id) . '?alt=media', 'GET',
            ['Authorization'=>'Bearer '.$token], null, 15, false, self::MAX_BYTES + 1);
        if (is_wp_error($bytes)) return $bytes;
        if (!hash_equals($digest, hash('sha256', $bytes))) return PLA_Core::err('Ảnh Drive không khớp checksum bản gốc.', 502);
        $mime = $file['data']['mime'] ?? '';
        $metadata = self::inspect($bytes, $mime);
        if (is_wp_error($metadata)) return $metadata;
        return [
            'title'=>$file['title'], 'mime'=>$mime, 'width'=>$metadata['width'], 'height'=>$metadata['height'],
            'base64'=>base64_encode($bytes), 'sha256'=>$metadata['sha256'],
        ];
    }
}
add_action('rest_api_init', [PLA_Brand_Images::class, 'register']);
