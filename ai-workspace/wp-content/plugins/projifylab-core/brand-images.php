<?php
if (!defined('ABSPATH')) exit;

final class PLA_Brand_Images {
    const MAX_BYTES = 1048576;
    private const TYPES = ['image/png', 'image/jpeg', 'image/webp'];

    static function register(): void {
        PLA_Core::route('/brand-image/(?P<id>\d+)', 'GET', [self::class, 'read']);
        PLA_Core::route('/brand-catalog', 'GET,POST', [self::class, 'catalog']);
        PLA_Core::route('/brand-catalog/(?P<id>\\d+)/version/(?P<version>\\d+)', 'GET', [self::class, 'read_version']);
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
        return self::verified((int)$request->get_param('project'), (int)$request['id']);
    }

    private static function verified(int $project, int $id) {
        $file = PLA_Core::get($id);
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
        $current = PLA_Core::get($id);
        if (!PLA_Advanced::project($project) || !$current || $current['parent'] !== $project || $current['state'] !== 'active' || $current['data'] !== $file['data']) {
            return PLA_Core::err('Nguồn ảnh đã thay đổi trong khi kiểm tra.', 409);
        }
        return [
            'title'=>$file['title'], 'mime'=>$mime, 'width'=>$metadata['width'], 'height'=>$metadata['height'],
            'base64'=>base64_encode($bytes), 'sha256'=>$metadata['sha256'],
        ];
    }
    // A version is usable only when the catalog and the original file are still active
    // in this project and the exact pinned metadata matches the verified Drive bytes.
    static function read_version($request) {
        $project = (int)$request->get_param('project');
        $id = (int)$request['id'];
        $version = (int)$request['version'];
        $item = PLA_Core::get($id);
        if (!PLA_Advanced::project($project) || !$item || $item['kind'] !== 'brand_asset' ||
            $item['parent'] !== $project || $item['state'] !== 'active') {
            return PLA_Core::err('Không tìm thấy mục thương hiệu trong dự án này.', 404);
        }
        $pin = $item['data']['versions'][$version-1] ?? null;
        if ($version < 1 || !is_array($pin) || ($pin['version'] ?? null) !== $version ||
            empty($pin['file']) || !is_string($pin['sha256'] ?? null)) {
            return PLA_Core::err('Không tìm thấy phiên bản thương hiệu.', 404);
        }
        $image = self::verified($project, (int)$pin['file']);
        if (is_wp_error($image)) return $image;
        if (!hash_equals($pin['sha256'], $image['sha256']) ||
            ($pin['mime'] ?? null) !== $image['mime'] ||
            ($pin['width'] ?? null) !== $image['width'] || ($pin['height'] ?? null) !== $image['height']) {
            return PLA_Core::err('Ảnh gốc không còn khớp phiên bản đã ghim.', 409);
        }
        $current = PLA_Core::get($id);
        if (!PLA_Advanced::project($project) || !$current || $current['kind'] !== 'brand_asset' ||
            $current['parent'] !== $project || $current['state'] !== 'active' ||
            $current['data'] !== $item['data']) {
            return PLA_Core::err('Mục thương hiệu đã thay đổi trong khi xác minh.', 409);
        }
        return $image + ['catalog'=>$id,'catalog_title'=>$item['title'],'version'=>$version,'file'=>(int)$pin['file'],
            'reason'=>$pin['reason'] ?? '', 'restored_from'=>$pin['restored_from'] ?? null];
    }

    // A catalog version is an immutable pointer to a verified original, not a copy of its bytes.
    static function catalog($request) {
        $project = (int)$request->get_param('project');
        if (!PLA_Advanced::project($project)) return PLA_Core::err('Dự án không khả dụng.', 404);
        if ($request->get_method() === 'GET') {
            $items = array_values(array_filter(PLA_Core::rows('brand_asset', $project, 101),fn($x)=>$x['state']==='active'));
            return ['items'=>array_slice($items,0,100),'complete'=>count($items)<=100];
        }
        $input = $request->get_json_params();
        $id = (int)($input['id'] ?? 0);
        $base = $input['version'] ?? null;
        $source = (int)($input['file'] ?? 0);
        $restore = $input['restore'] ?? null;
        if (($input['confirm'] ?? null) !== true || !is_int($base) || $base < 0) {
            return PLA_Core::err('Cần xác nhận phiên bản thương hiệu.', 422);
        }
        $old = $id ? PLA_Core::get($id) : null;
        if ($id && (!$old || $old['kind'] !== 'brand_asset' || $old['parent'] !== $project || $old['state'] !== 'active')) {
            return PLA_Core::err('Không tìm thấy mục thương hiệu.', 404);
        }
        $lifecycle=(int)($input['base_lifecycle']??0);
        if ($base !== (int)($old['data']['version'] ?? 0)||$lifecycle!==(int)($old['data']['lifecycle_revision']??0)) return PLA_Core::err('Phiên bản đã thay đổi.', 409);
        $title = $old['title'] ?? PLA_Core::text($input['title'] ?? '', 160);
        $reason = PLA_Core::text($input['reason'] ?? '', 400);
        if (!$title || !$reason) return PLA_Core::err('Cần tên và lý do thay đổi.', 422);
        $versions = $old['data']['versions'] ?? [];
        if (count($versions) >= 20) return PLA_Core::err('Mục này đã đạt giới hạn 20 phiên bản; giữ nguyên lịch sử.', 409);
        $restored = null;
        if ($restore !== null) {
            if (!is_int($restore) || $restore < 1 || $source || !isset($versions[$restore-1])) return PLA_Core::err('Phiên bản khôi phục không hợp lệ.', 422);
            $restored = $versions[$restore-1];
            $source = $restored['file'];
        }
        $image = self::verified($project, $source);
        if (is_wp_error($image)) return $image;
        if ($restored && !hash_equals($restored['sha256'], $image['sha256'])) return PLA_Core::err('Bản gốc không còn khớp phiên bản.', 409);
        return PLA_Workspace::locked('brand-catalog:'.$project, fn() => PLA_Workspace::transaction(function () use ($project,$id,$base,$title,$reason,$source,$restore,$image,$versions,$lifecycle) {
            if (!PLA_Advanced::project($project)) return PLA_Core::err('Dự án không khả dụng.', 404);
            $current = $id ? PLA_Core::get_for_update($id) : null;
            if ($id && (!$current || $current['kind'] !== 'brand_asset' || $current['parent'] !== $project || $current['state'] !== 'active' || ((int)$current['data']['version'] !== $base||(int)($current['data']['lifecycle_revision']??0)!==$lifecycle))) {
                return PLA_Core::err('Phiên bản đã thay đổi.', 409);
            }
            $file = PLA_Core::get_for_update($source);
            if (!$file || $file['kind'] !== 'file' || $file['parent'] !== $project || $file['state'] !== 'active' || ($file['data']['category'] ?? '') !== 'brand' ||
                ($file['data']['sha256'] ?? '') !== $image['sha256'] || ($file['data']['mime'] ?? '') !== $image['mime']) return PLA_Core::err('Nguồn ảnh đã thay đổi.', 409);
            if (!$id && count(PLA_Core::rows('brand_asset',$project,100)) >= 100) return PLA_Core::err('Đã đạt giới hạn 100 mục thương hiệu.', 409);
            $versions[] = ['version'=>$base+1,'file'=>$source,'sha256'=>$image['sha256'],'mime'=>$image['mime'],'width'=>$image['width'],'height'=>$image['height'],
                'reason'=>$reason,'restored_from'=>$restore,'actor'=>get_current_user_id(),'created'=>current_time('mysql',true)];
            $data = ['version'=>$base+1,'versions'=>$versions,'lifecycle_revision'=>$lifecycle];
            $saved = $id ? (PLA_Core::update($id,$data) ? $id : 0) : PLA_Core::create('brand_asset',$project,$title,$data);
            if (!$saved || !PLA_Workspace::audit('brand.version',$saved,['project'=>$project,'version'=>$base+1,'sha256'=>$image['sha256'],'file'=>$source,'restored_from'=>$restore])) return PLA_Workspace::write_error();
            return PLA_Core::get($saved);
        }));
    }

}
add_action('rest_api_init', [PLA_Brand_Images::class, 'register']);
