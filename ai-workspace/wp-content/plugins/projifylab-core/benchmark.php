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

    // Only the current, independently graded structured suite is evidence for JSON routing.
    // Never treat a small benchmark as proof of domain expertise.
    static function rank(array $models, array $runs, int $now): array {
        $stats=[];
        foreach ($models as $model) {
            $samples=[];
            foreach ($runs as $run) {
                $d=$run['data']??[];
                $when=strtotime(($run['updated']??'').' UTC');
                if (($run['state']??'')!=='done' || ($d['type']??'')!=='benchmark' ||
                    ($d['suite']??'')!==self::SUITE || ($d['model']??'')!==$model ||
                    ($d['exact_model']??'')!==$model || !$when || $when>$now || $now-$when>30*86400 ||
                    ($d['total']??null)!==count(self::checks()) || !is_int($d['passed']??null) ||
                    $d['passed']<0 || $d['passed']>$d['total'] || empty($d['generation'])) continue;
                if (isset($samples[$d['generation']])) continue;
                $samples[$d['generation']]=$d;
                if(count($samples)>=5) break;
            }
            if(count($samples)<2) continue;
            $n=count($samples);$passed=0;$total=0;$costs=[];$latencies=[];
            foreach($samples as $d) {
                $passed+=$d['passed'];$total+=$d['total'];
                if(is_numeric($d['usage']['cost']??null) && (float)$d['usage']['cost']>=0) $costs[]=(float)$d['usage']['cost'];
                if(is_numeric($d['latency_ms']??null) && (float)$d['latency_ms']>=0) $latencies[]=(float)$d['latency_ms'];
            }
            $stats[]=['model'=>$model,'samples'=>$n,'score'=>$passed/$total,
                'mean_cost'=>count($costs)===$n?array_sum($costs)/$n:null,
                'mean_latency_ms'=>count($latencies)===$n?array_sum($latencies)/$n:null];
        }
        // Optional metrics are tie-breakers only if comparable for the whole candidate set.
        $compare_cost=!in_array(null,array_column($stats,'mean_cost'),true);
        $compare_latency=!in_array(null,array_column($stats,'mean_latency_ms'),true);
        usort($stats,function($a,$b) use($compare_cost,$compare_latency,$models) {
            return ($b['score']<=>$a['score']) ?:
                ($compare_cost?($a['mean_cost']<=>$b['mean_cost']):0) ?:
                ($compare_latency?($a['mean_latency_ms']<=>$b['mean_latency_ms']):0) ?:
                (array_search($a['model'],$models,true)<=>array_search($b['model'],$models,true));
        });
        return $stats;
    }

    static function evidence(array $models): array {
        if (!$models) return [];
        return self::rank($models,PLA_Core::rows('task',0,100),time());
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
