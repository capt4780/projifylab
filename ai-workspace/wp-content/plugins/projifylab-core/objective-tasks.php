<?php
if (!defined('ABSPATH')) exit;

final class PLA_Objective_Tasks {
    static function register(): void {
        PLA_Core::route('/task-plan', 'POST', [self::class, 'create']);
        PLA_Core::route('/task-plan/(?P<id>\d+)/verify', 'POST', [self::class, 'verify']);
    }

    static function create($request) {
        $data = $request->get_json_params();
        $chain = PLA_Core::chain((int)($data['conversation'] ?? 0));
        $title = PLA_Core::text($data['title'] ?? '', 180);
        if (!$chain || !$title) return PLA_Core::err('Cần hội thoại và tiêu đề tác vụ.');
        [$conversation, $project, $enterprise] = $chain;
        $dependency_ids = array_values(array_unique(array_map('intval', (array)($data['depends_on'] ?? []))));
        if (count($dependency_ids) > 30) return PLA_Core::err('Tối đa 30 tác vụ phụ thuộc.');
        foreach ($dependency_ids as $id) {
            $other = PLA_Core::get($id);
            if (!$other || $other['kind'] !== 'task' || (PLA_Workspace::scope($other)['project'] ?? null) !== $project['id']) {
                return PLA_Core::err('Tác vụ phụ thuộc phải thuộc cùng dự án.', 422);
            }
        }
        $racivs = [];
        $roster = array_column(PLA_Advanced::roster($project, $enterprise), 'id');
        foreach (['R','A','C','I','V','S'] as $role) {
            $racivs[$role] = array_values(array_unique(array_map('intval', (array)($data['raci'][$role] ?? []))));
            if (array_diff($racivs[$role], $roster)) return PLA_Core::err('Nhân sự phải đang hoạt động và thuộc đội dự án.', 422);
        }
        $critical = ($data['critical'] ?? null) === true;
        if (!$racivs['R'] || count($racivs['A']) !== 1 || ($critical && (count($racivs['V']) !== 1 || array_intersect($racivs['V'], $racivs['R'])))) {
            return PLA_Core::err('Cần ít nhất một R, đúng một A và V độc lập cho tác vụ quan trọng.', 422);
        }
        $criteria = self::criteria($data['criteria'] ?? null);
        if (is_wp_error($criteria)) return $criteria;
        return PLA_Workspace::transaction(function () use ($conversation, $project, $enterprise, $title, $dependency_ids, $racivs, $criteria, $critical) {
            $id = PLA_Core::create('task', $conversation['id'], $title, [
                'type'=>'objective', 'project'=>$project['id'], 'enterprise'=>$enterprise['id'],
                'depends_on'=>$dependency_ids, 'raci'=>$racivs, 'critical'=>$critical,
                'checks'=>$criteria, 'attempts'=>[],
            ], 'planned');
            if (!$id || !PLA_Workspace::audit('task.planned', $id)) return PLA_Workspace::write_error();
            return PLA_Core::get($id);
        });
    }

    static function criteria($checks) {
        if (!is_array($checks) || !array_is_list($checks) || count($checks) < 1 || count($checks) > 20) return PLA_Core::err('Cần từ 1 đến 20 tiêu chí.');
        foreach ($checks as $check) {
            if (!is_array($check) || !is_string($check['field'] ?? null) || !preg_match('/^[A-Za-z][A-Za-z0-9_]{0,79}$/D', $check['field'])) return PLA_Core::err('Tên trường kiểm định không hợp lệ.');
            if (!in_array($check['op'] ?? '', ['exists','equals','min','max'], true)) return PLA_Core::err('Phép kiểm định không hợp lệ.');
            if (in_array($check['op'], ['min','max'], true) && (!is_numeric($check['value'] ?? null) || !is_finite((float)$check['value']))) return PLA_Core::err('Ngưỡng phải là số hữu hạn.');
            if ($check['op'] === 'equals' && (!array_key_exists('value', $check) || !is_scalar($check['value']))) return PLA_Core::err('Tiêu chí equals cần giá trị vô hướng.');
        }
        return $checks;
    }

    static function evaluate(array $checks, array $evidence): array {
        return array_map(function ($check) use ($evidence) {
            $key = $check['field'];
            $actual = $evidence[$key] ?? null;
            $passed = match ($check['op']) {
                'exists' => array_key_exists($key, $evidence),
                'equals' => $actual === $check['value'],
                'min' => (is_int($actual) || is_float($actual)) && $actual >= $check['value'],
                'max' => (is_int($actual) || is_float($actual)) && $actual <= $check['value'],
            };
            return ['check'=>$check, 'pass'=>$passed];
        }, $checks);
    }

    static function verify($request) {
        $id = (int)$request['id'];
        $input = $request->get_json_params();
        $source = PLA_Core::text($input['source'] ?? '', 400);
        $evidence = $input['evidence'] ?? null;
        if (!$source || !is_array($evidence) || array_is_list($evidence) || strlen(wp_json_encode($evidence)) > 32000) return PLA_Core::err('Cần nguồn và bằng chứng JSON dạng đối tượng.');
        return PLA_Workspace::locked('task:' . $id, fn() => PLA_Workspace::transaction(function () use ($id, $source, $evidence) {
            $task = PLA_Core::get($id);
            if (!$task || $task['kind'] !== 'task' || ($task['data']['type'] ?? '') !== 'objective' || !PLA_Core::chain($task['parent'])) return PLA_Core::err('Không tìm thấy tác vụ.', 404);
            $data = $task['data'];
            if (!in_array($task['state'], ['planned','needs_review'], true) || count($data['attempts']) >= 3) return PLA_Core::err('Đã kết thúc hoặc hết số lượt kiểm định.', 409);
            foreach ($data['depends_on'] as $dependency) {
                $parent = PLA_Core::get($dependency);
                if (!$parent || $parent['state'] !== 'done' || !PLA_Workspace::scope($parent)) return PLA_Core::err('Tác vụ phụ thuộc chưa hoàn tất.', 409);
            }
            $results = self::evaluate($data['checks'], $evidence);
            $gate = array_filter($results, fn($result) => !$result['pass']) ? 'failed_objective_checks' : 'passed_objective_checks';
            $data['gate'] = $gate;
            $data['attempts'][] = [
                'actor'=>get_current_user_id(), 'validation'=>'server_evaluated_owner_evidence',
                'source'=>$source, 'evidence'=>$evidence, 'results'=>$results, 'at'=>gmdate('c'),
            ];
            // A numeric check cannot replace the independent review of a critical task.
            $state = $gate === 'passed_objective_checks' && !$data['critical'] ? 'done' : 'needs_review';
            if (!PLA_Core::update($id, $data, $state) || !PLA_Workspace::audit('task.verified', $id, ['gate'=>$gate,'state'=>$state])) return PLA_Workspace::write_error();
            return PLA_Core::get($id);
        }));
    }
}
add_action('rest_api_init', [PLA_Objective_Tasks::class, 'register']);
