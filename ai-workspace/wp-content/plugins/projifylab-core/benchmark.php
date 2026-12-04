<?php
if (!defined('ABSPATH')) exit;

final class PLA_Benchmark {
    private const SUITE = 'structured-v1';

    static function register(): void {
        PLA_Core::route('/benchmark', 'GET,POST', [self::class, 'endpoint']);
    }

    static function endpoint($request) {
        if ($request->get_method() === 'GET') {
            return array_values(array_filter(PLA_Core::rows('task', 0, 50), fn($task) => ($task['data']['type'] ?? '') === 'benchmark'));
        }
        $input = $request->get_json_params();
        $model = $input['model'] ?? null;
        if (!is_string($model) || !preg_match('#^[a-z0-9_.-]+/[a-z0-9_:.\-]+$#iD', $model) || $model === 'openrouter/auto' || ($input['approved'] ?? null) !== true) {
            return PLA_Core::err('Cần ID model cụ thể và xác nhận chi phí test.');
        }
        if (PLA_Advanced::cfg()['paused'] || !PLA_Core::secret('openrouter_key')) return PLA_Core::err('Cần kết nối OpenRouter và bật thực thi.', 409);
        $catalog = PLA_Core::models();
        if (is_wp_error($catalog)) return $catalog;
        foreach ($catalog['data'] ?? [] as $candidate) {
            if (($candidate['id'] ?? '') === $model && in_array('response_format', $candidate['supported_parameters'] ?? [], true)) {
                $id = PLA_Core::create('task', 0, 'Benchmark ' . $model, ['type'=>'benchmark','model'=>$model,'suite'=>self::SUITE], 'queued');
                if (!$id) return PLA_Workspace::write_error();
                PLA_Workspace::wake();
                return PLA_Core::get($id);
            }
        }
        return PLA_Core::err('Danh mục OpenRouter chưa xác nhận model hỗ trợ JSON.', 422);
    }

    static function checks(): array {
        return [
            'total'=>array_sum([1207,395,664]) - 481,
            'lowest'=>min([39,31,42,17,24,53]),
            'category'=>'third',
            'ordered'=>['B','D','A','C'],
        ];
    }

    static function grade(array $answer): array {
        $results = [];
        foreach (self::checks() as $key=>$expected) {
            $results[$key] = ['actual'=>$answer[$key] ?? null,'expected'=>$expected,'passed'=>($answer[$key] ?? null)===$expected];
        }
        return $results;
    }

    static function run(int $id, array $data): void {
        $prompt = 'Trả đúng một JSON object với bốn khóa. total: cộng 1207, 395, 664 rồi trừ 481. lowest: số nhỏ nhất trong 39,31,42,17,24,53. category: nếu một ngày là thứ Tư, chọn đúng giá trị "first" cho thứ Hai, "second" cho thứ Ba, "third" cho thứ Tư. ordered: mảng nhãn theo điểm tăng dần cho A=7, B=1, C=9, D=4.';
        $result = PLA_Core::ai([['role'=>'user','content'=>$prompt]], true, $data['model']);
        if (is_wp_error($result)) {
            PLA_Advanced::fail($id, $data, $result);
            return;
        }
        $answer = json_decode($result['content'], true);
        $data['exact_model'] = $result['model'];
        $data['generation'] = $result['generation'];
        $data['usage'] = $result['usage'];
        $data['latency_ms'] = $result['latency_ms'];
        $data['case_results'] = self::grade(is_array($answer) ? $answer : []);
        $data['passed'] = count(array_filter($data['case_results'], fn($case) => $case['passed']));
        $data['total'] = count($data['case_results']);
        $data['stage'] = 'complete';
        PLA_Workspace::checkpoint($id, $data, 'done');
    }
}
add_action('rest_api_init', [PLA_Benchmark::class, 'register']);
