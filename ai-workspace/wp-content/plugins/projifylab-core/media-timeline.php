<?php
if (!defined('ABSPATH')) exit;
/** A timeline is only a versioned manifest of project-scoped immutable brand references.
 * Local media is never uploaded or embedded by this endpoint. */
final class PLA_Media_Timeline {
    static function validate(string $content, int $project) {
        if (strlen($content)>16384) return PLA_Core::err('Timeline vượt 16 KiB.',422);
        $m=json_decode($content,true);
        if (!is_array($m)||count($m)!==3||($m['schema']??null)!==1||
            !in_array($m['ratio']??null,['16:9','9:16','1:1'],true)||
            !is_array($m['clips']??null)||!array_is_list($m['clips'])||
            count($m['clips'])<1||count($m['clips'])>6) return PLA_Core::err('Timeline không hợp lệ.',422);
        foreach ($m['clips'] as $clip) {
            if (!is_array($clip)||count($clip)!==5||!is_int($clip['file']??null)||$clip['file']<1||
                !is_string($clip['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$clip['sha256'])||
                !is_int($clip['seconds']??null)||$clip['seconds']<1||$clip['seconds']>5||
                !in_array($clip['transition']??null,['cut','fade'],true)||
                !is_string($clip['caption']??null)||mb_strlen($clip['caption'])>80||
                preg_match('/[\x00-\x1f\x7f]/',$clip['caption'])) return PLA_Core::err('Cảnh timeline không hợp lệ.',422);
            $file=PLA_Core::get($clip['file']);
            if (!$file||$file['kind']!=='file'||$file['parent']!==$project||$file['state']!=='active'||
                ($file['data']['category']??'')!=='brand'||empty($file['data']['drive_id']))
                return PLA_Core::err('Ảnh timeline không thuộc dự án hoặc không còn hoạt động.',404);
            $d=$file['data'];
            if (!hash_equals((string)($d['sha256']??''),$clip['sha256'])||
                !in_array($d['mime']??null,['image/png','image/jpeg','image/webp'],true)||
                (int)($d['width']??0)<1||(int)($d['height']??0)<1||
                (float)$d['width']*$d['height']>4000000)
                return PLA_Core::err('Ảnh không khớp bản ghi gốc hoặc vượt giới hạn Media Studio.',409);
        }
        return true;
    }
}
