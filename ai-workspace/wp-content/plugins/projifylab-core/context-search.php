<?php
if (!defined('ABSPATH')) exit;

final class PLA_Context_Search {
    public const KINDS = ['decision', 'requirement', 'skill', 'memory'];
    private const DOCUMENT_LIMIT = 12;
    private const DIMENSION_LIMIT = 4096;
    private const MIN_SIMILARITY = 0.45;

    static function valid_model(string $model): bool {
        return strlen($model) <= 160 && preg_match('#^[a-z0-9_.-]+/[a-z0-9_.:-]+$#iD', $model) === 1
            && strtolower($model) !== 'openrouter/auto';
    }

    static function candidates(int $project_id,string $query=''): array {
        $records = [];
        $scope = PLA_Advanced::project($project_id);
        if (!$scope || !PLA_Workspace::allows_ai($scope[1])) return $records;
        $terms=PLA_Advanced::terms(mb_substr($query,0,1500));
        usort($terms,fn($a,$b)=>mb_strlen($b)<=>mb_strlen($a));
        $terms=array_slice($terms,0,12);
        foreach (self::KINDS as $kind) {
            $records[$kind] = self::shared($kind, $project_id,$terms);
        }
        // Keep company-wide memory explicitly separate from project records.
        $company = self::shared('memory', $scope[1]['id'],$terms);
        $project = $records['memory'];
        $records['memory'] = [];
        for ($i=0;$i<max(count($project),count($company));$i++) {
            if (isset($project[$i])) $records['memory'][] = $project[$i];
            if (isset($company[$i])) $records['memory'][] = $company[$i];
        }
        return $records;
    }

    // Search across the scoped, consented metadata store before applying the bounded candidate limit.
    // SQL only selects a shortlist; PHP still checks permission, exact tokens and versions.
    private static function shared(string $kind,int $parent,array $terms):array {
        global $wpdb;
        $table=PLA_Core::table();$json="IF(JSON_VALID(payload),payload,'{}')";
        $body="LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT($json,'$.content')),''))";
        $priority=$kind==='requirement'?"CASE WHEN JSON_UNQUOTE(JSON_EXTRACT($json,'$.locked')) IN ('true','1') THEN 1 ELSE 0 END DESC, ":"";
        $scores=[];$args=[$kind,$parent];
        foreach($terms as $term){
            $scores[]="(CASE WHEN LOCATE(%s,LOWER(title))>0 THEN 3 ELSE 0 END + CASE WHEN LOCATE(%s,$body)>0 THEN 1 ELSE 0 END)";
            $args[]=$term;$args[]=$term;
        }
        $order=$scores?'('.implode('+',$scores).') DESC, ':'';
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE kind=%s AND parent=%d AND state='active' AND JSON_UNQUOTE(JSON_EXTRACT($json,'$.share_ai')) IN ('true','1') ORDER BY $priority$order id DESC LIMIT 40",
            ...$args),ARRAY_A);
        return array_values(array_filter(array_map([PLA_Core::class,'row'],$rows?:[]),
            fn($n)=>$n&&$n['kind']===$kind&&$n['parent']===$parent&&$n['state']==='active'&&!empty($n['data']['share_ai'])));
    }

    static function version(array $record): int {
        return (int)($record['data']['version'] ?? 1);
    }

    private static function documents(array $records): array {
        $selected = [];
        for ($offset = 0; $offset < self::DOCUMENT_LIMIT; $offset++) {
            foreach ($records as $group) {
                if (!isset($group[$offset])) continue;
                $record = $group[$offset];
                $selected[] = [
                    'record' => $record,
                    'input' => $record['title'] . "\n" . mb_substr($record['data']['content'] ?? '', 0, 1600),
                ];
                if (count($selected) === self::DOCUMENT_LIMIT) return $selected;
            }
        }
        return $selected;
    }

    private static function cache_key(int $project, int $record): string {
        return 'pla_embedding_' . $project . '_' . $record;
    }

    static function invalidate(int $project, int $record): void {
        delete_transient(self::cache_key($project, $record));
    }

    static function prepare(int $project_id, string $query, string $model): array {
        $scope = PLA_Advanced::project($project_id);
        if (!$scope || !PLA_Workspace::allows_ai($scope[1])) return self::keyword('permission', $model);
        $query = trim(mb_substr($query, 0, 1500));
        $documents = self::documents(self::candidates($project_id,$query));
        if ($query === '' || !$documents) return self::keyword('no_sources', $model);
        if (!self::valid_model($model)) return self::keyword('invalid_model', $model);
        $key = PLA_Core::secret('openrouter_key');
        if (!$key) return self::keyword('connection', $model);
        $budget = PLA_Core::ai_budget($key);
        if (is_wp_error($budget)) return self::keyword('budget', $model, $budget);
        $budget = PLA_Advanced::reserve();
        if (is_wp_error($budget)) return self::keyword('budget', $model, $budget);

        $inputs = [$query];
        foreach ($documents as &$document) {
            $record = $document['record'];
            $document['cache_key'] = self::cache_key($record['parent'], $record['id']);
            $document['digest'] = hash('sha256', self::version($record) . "\0" . $document['input']);
            $cached = get_transient($document['cache_key']);
            if (is_array($cached) && ($cached['requested_model'] ?? null) === $model && ($cached['digest'] ?? null) === $document['digest']) {
                $document['cached'] = $cached;
                continue;
            }
            $document['input_index'] = count($inputs);
            $inputs[] = $document['input'];
        }
        unset($document);

        $start = hrtime(true);
        $response = PLA_Core::request('https://openrouter.ai/api/v1/embeddings', 'POST', [
            'Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json', 'X-Title' => 'ProjifyLab',
        ], wp_json_encode(['model'=>$model, 'input'=>$inputs, 'encoding_format'=>'float']), 12, true, 2 * 1024 * 1024);
        $latency = (int)round((hrtime(true) - $start) / 1e6);
        if (is_wp_error($response)) return self::keyword('provider', $model, $response);
        $resolved = $response['model'] ?? null;
        $vectors = self::decode_vectors($response['data'] ?? [], count($inputs));
        if (!is_string($resolved) || trim($resolved) === '' || !$vectors) return self::keyword('invalid_response', $model);

        $matches = [];
        $compared = 0;
        $scope = PLA_Advanced::project($project_id);
        if (!$scope || !PLA_Workspace::allows_ai($scope[1])) return self::keyword('permission', $model);
        foreach ($documents as $document) {
            $record = $document['record'];
            $current = PLA_Core::get($record['id']);
            if (!$current || $current['parent'] !== $record['parent'] || $current['kind'] !== $record['kind'] ||
                ($current['parent'] !== $project_id && !($current['kind']==='memory' && $current['parent']===$scope[1]['id'])) || $current['state'] !== 'active' ||
                empty($current['data']['share_ai']) || self::version($current) !== self::version($record)) continue;
            if (isset($document['cached'])) {
                $cache = $document['cached'];
                $bytes = base64_decode($cache['vector'] ?? '', true);
                $vector = ($cache['model'] ?? null) === $resolved && is_string($bytes) && strlen($bytes) === count($vectors[0]) * 4
                    ? array_values(unpack('g*', $bytes) ?: []) : [];
                if (!$vector) {
                    delete_transient($document['cache_key']);
                    continue;
                }
            } else {
                $vector = $vectors[$document['input_index']];
                set_transient($document['cache_key'], [
                    'requested_model'=>$model, 'model'=>$resolved, 'digest'=>$document['digest'],
                    'vector'=>base64_encode(pack('g*', ...$vector)),
                ], 6 * HOUR_IN_SECONDS);
            }
            $compared++;
            $similarity = self::dot($vectors[0], $vector);
            if ($similarity >= self::MIN_SIMILARITY) {
                $matches[$record['id']] = ['version'=>self::version($record), 'score'=>round($similarity, 4)];
            }
        }
        $result = [
            'mode'=>$compared > 0 ? 'hybrid' : 'keyword', 'requested_model'=>$model, 'model'=>$resolved,
            'compared'=>$compared, 'reason'=>$compared > 0 ? null : 'vector_mismatch', 'matches'=>$matches,
            'usage'=>is_array($response['usage'] ?? null) ? $response['usage'] : [],
            'generation'=>is_string($response['id'] ?? null) ? $response['id'] : null, 'latency_ms'=>$latency,
        ];
        PLA_Workspace::audit('context.embedding', $project_id, [
            'model'=>$resolved, 'compared'=>$compared, 'inputs'=>count($inputs), 'latency_ms'=>$latency,
        ]);
        return $result;
    }

    // One small, explicitly consented batch of verified archive windows.
    // No persistent vectors, no fallback to a different model or missing data.
    static function archive_batch(string $query,array $windows,string $model,?string $expected_model,?int $expected_dimension,callable $current) {
        if(!self::valid_model($model)||!$windows||count($windows)>8||trim($query)==='')
            return PLA_Core::err('Cấu hình hoặc nhóm embedding không hợp lệ.',422);
        $key=PLA_Core::secret('openrouter_key');if(!$key)return PLA_Core::err('Chưa kết nối OpenRouter.',409);
        $budget=PLA_Core::ai_budget($key);if(is_wp_error($budget))return $budget;
        $budget=PLA_Advanced::reserve();if(is_wp_error($budget))return $budget;
        if(!$current())return PLA_Core::err('Quyền hoặc model đã đổi trước khi gửi embedding.',409);
        $inputs=[mb_substr($query,0,1500)];
        foreach($windows as $window)$inputs[]=mb_substr($window,0,2300);
        $start=hrtime(true);
        $response=PLA_Core::request('https://openrouter.ai/api/v1/embeddings','POST',
            ['Authorization'=>'Bearer '.$key,'Content-Type'=>'application/json','X-Title'=>'ProjifyLab'],
            wp_json_encode(['model'=>$model,'input'=>$inputs,'encoding_format'=>'float']),12,true,2*1024*1024);
        $latency=(int)round((hrtime(true)-$start)/1e6);
        if(is_wp_error($response))return $response;
        $resolved=$response['model']??null;$vectors=self::decode_vectors($response['data']??[],count($inputs));
        if(!is_string($resolved)||trim($resolved)===''||($expected_model!==null&&$resolved!==$expected_model)||!$vectors||($expected_dimension!==null&&count($vectors[0])!==$expected_dimension))
            return PLA_Core::err('Phản hồi embedding hoặc model không nhất quán.',502);
        $scores=[];
        for($i=1;$i<count($vectors);$i++)$scores[]=round(self::dot($vectors[0],$vectors[$i]),4);
        return ['model'=>$resolved,'dimension'=>count($vectors[0]),'scores'=>$scores,'usage'=>is_array($response['usage']??null)?$response['usage']:[],
            'generation'=>is_string($response['id']??null)?$response['id']:null,'latency_ms'=>$latency];
    }

    private static function keyword(string $reason, string $model, ?WP_Error $error = null): array {
        return [
            'mode'=>'keyword', 'requested_model'=>$model, 'reason'=>$reason, 'matches'=>[],
            'remote_status'=>$error ? ($error->get_error_data()['remote_status'] ?? null) : null,
        ];
    }

    static function decode_vectors($items, int $count): array {
        if (!is_array($items) || $count < 1 || count($items) !== $count) return [];
        $vectors = [];
        $width = null;
        foreach ($items as $item) {
            if (!is_array($item)) return [];
            $index = $item['index'] ?? ($count === 1 ? 0 : null);
            $input = $item['embedding'] ?? null;
            if (!is_int($index) || $index < 0 || $index >= $count || isset($vectors[$index]) ||
                !is_array($input) || !array_is_list($input) || !$input || count($input) > self::DIMENSION_LIMIT ||
                ($width !== null && count($input) !== $width)) return [];
            $magnitude = 0.0;
            foreach ($input as $component) {
                if ((!is_int($component) && !is_float($component)) || !is_finite($component)) return [];
                $magnitude += (float)$component * (float)$component;
            }
            if (!is_finite($magnitude) || $magnitude <= 0) return [];
            $factor = 1 / sqrt($magnitude);
            $vectors[$index] = array_map(fn($component) => $component * $factor, $input);
            $width = count($input);
        }
        return $vectors;
    }

    static function dot(array $left, array $right): float {
        $score = 0.0;
        foreach ($left as $index => $component) $score += $component * $right[$index];
        return is_finite($score) ? max(-1.0, min(1.0, $score)) : 0.0;
    }
}
