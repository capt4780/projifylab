<?php
if (PHP_SAPI !== 'cli' || !getenv('PLA_TEST_WP_PATH')) {
    exit("Run against a disposable WordPress install using PLA_TEST_WP_PATH.\n");
}
require rtrim(getenv('PLA_TEST_WP_PATH'), '/') . '/wp-load.php';
if (wp_get_environment_type() !== 'local' || !class_exists('PLA_Objective_Tasks')) {
    throw new RuntimeException('An active ProjifyLab plugin on a local WordPress installation is required.');
}

function verify($condition, string $label): void {
    if (!$condition) throw new RuntimeException($label);
    echo 'PASS ' . $label . PHP_EOL;
}

function request(string $method, string $route, array $body = [], array $query = [], bool $nonce = true, array $headers = []) {
    $request = new WP_REST_Request($method, '/pla/v1' . $route);
    if ($nonce) $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
    foreach ($headers as $name => $value) $request->set_header($name, $value);
    $request->set_header('Content-Type', 'application/json');
    $request->set_body(wp_json_encode($body));
    $request->set_query_params($query);
    return rest_do_request($request);
}

function ok($response) {
    if ($response->is_error()) throw new RuntimeException(wp_json_encode($response->get_data(), JSON_UNESCAPED_UNICODE));
    return $response->get_data();
}

$owner = (int)get_option('pla_owner');
$unique = substr(wp_generate_uuid4(), 0, 8);
$other = wp_insert_user(['user_login'=>'pla_admin_' . $unique, 'user_pass'=>wp_generate_password(32), 'role'=>'administrator']);
wp_set_current_user(0);
verify(request('GET','/state')->get_status() === 403, 'PLA-014 anonymous REST denied');
wp_set_current_user($other);
verify(request('GET','/state')->get_status() === 403, 'PLA-014 non-owner administrator denied');
wp_set_current_user($owner);
verify(request('POST','/workflow',['repo'=>'capt4780/projifylab','workflow'=>'build.yml','ref'=>'main','confirm'=>true])->get_status() === 403, 'PLA-012 Utilities workflow blocked before credentials are read');
verify(request('GET','/state', [], [], false)->get_status() === 403, 'PLA-014 explicit REST nonce checked');
$catalog_calls=0;$catalog_intercept=function($pre,$args,$url)use(&$catalog_calls){$catalog_calls++;return new WP_Error('catalog_http','Catalog must be local');};
add_filter('pre_http_request',$catalog_intercept,99,3);
$industry_list=ok(request('GET','/setup-role-catalog'));
verify(count($industry_list['industries'])===10&&$industry_list['version']==='1.1','PLA-002 curated role catalog includes ten industries');
foreach($industry_list['industries'] as $industry){
    $entry=ok(request('GET','/setup-role-catalog',[],['industry'=>$industry['id']]));
    $template=$entry['template'];$titles=array_column($template['roles'],'role');
    verify(count($titles)===count(array_unique($titles))&&$entry['basis']==='curated_starting_hypothesis'&&count($template['assumptions'])>0,
        'PLA-002 unique roles and explicit assumptions '.$industry['id']);
    foreach($template['roles'] as $role)verify(preg_match('/^[A-Z]{1,5}$/D',$role['group'])&&$role['jd']&&$role['sop']&&$role['skills']&&$role['duties']&&$role['exercise_track']===$role['group']&&$role['exercise_cases']===2,
        'PLA-002 valid role template '.$role['group']);
    foreach($template['projects'] as $proposal)verify(count($proposal['team_roles'])>=2&&!array_diff($proposal['team_roles'],$titles),
        'PLA-002 project team refers to actual template roles');
}
verify(request('GET','/setup-role-catalog',[],['industry'=>'unknown'])->get_status()===404&&$catalog_calls===0,
    'PLA-002 template selection does not call remote AI');
remove_filter('pre_http_request',$catalog_intercept,99);

verify(request('POST','/setup-source',['url'=>'https://127.0.0.1/file','authorized'=>true])->get_status() === 400, 'PLA-014 setup source rejects loopback fetching');
$setup_text="Setup document UTF-8: dữ liệu giả lập.";
$doc_args=['name'=>'test.txt','base64'=>base64_encode($setup_text),'authorized'=>true];
$doc_source=ok(request('POST','/setup-document',$doc_args));
verify($doc_source['excerpt']===$setup_text&&$doc_source['source_sha256']===hash('sha256',$setup_text)&&$doc_source['verified']===false,
    'PLA-002 setup local document provenance without certifying facts');
verify(request('POST','/setup-document',array_replace($doc_args,['authorized'=>false]))->get_status()===403 &&
    request('POST','/setup-document',array_replace($doc_args,['base64'=>'!invalid']))->get_status()===422 &&
    request('POST','/setup-document',array_replace($doc_args,['name'=>'scan.pdf']))->get_status()===422 &&
    request('POST','/setup-document',array_replace($doc_args,['base64'=>base64_encode("a\0b")]))->get_status()===422,
    'PLA-002 setup document rejects unapproved, unsupported or invalid content');
$long_text=ok(request('POST','/setup-document',array_replace($doc_args,['base64'=>base64_encode(str_repeat('x',15001))])));
verify($long_text['excerpt_truncated']&&strlen($long_text['excerpt'])===15000,'PLA-002 document excerpt limit explicitly reported');
$offset_source=ok(request('POST','/setup-document',array_replace($doc_args,['base64'=>base64_encode(str_repeat('x',16000).' LATE_SOURCE_MARKER'),'offset'=>16000])));
verify($offset_source['excerpt']===' LATE_SOURCE_MARKER'&&$offset_source['excerpt_offset']===16000&&$offset_source['excerpt_end']===16000+mb_strlen(' LATE_SOURCE_MARKER')&&$offset_source['excerpt_sha256']===hash('sha256',$offset_source['excerpt'])&&$offset_source['excerpt_truncated'],
    'PLA-002 exact later excerpt offset and digest');
$utf16="\xFF\xFE".mb_convert_encoding('Dữ liệu UTF-16','UTF-16LE','UTF-8');
$utf_source=ok(request('POST','/setup-document',array_replace($doc_args,['base64'=>base64_encode($utf16)])));
verify($utf_source['excerpt']==='Dữ liệu UTF-16'&&$utf_source['source_sha256']===hash('sha256',$utf16),'PLA-002 UTF-16 BOM converted without losing original provenance');
$local_html=ok(request('POST','/setup-document',['name'=>'page.html','base64'=>base64_encode('<html><body><p>VISIBLE_MARKER</p><script>HIDDEN_SCRIPT</script><iframe src="https://example.com">HIDDEN_IFRAME</iframe></body></html>'),'authorized'=>true]));
verify(str_contains($local_html['excerpt'],'VISIBLE_MARKER')&&!str_contains($local_html['excerpt'],'HIDDEN_'),'PLA-002 local HTML excludes active content');
$local_json=ok(request('POST','/setup-document',['name'=>'source.json','base64'=>base64_encode('{"marker":"fixture"}'),'authorized'=>true]));
$local_tsv=ok(request('POST','/setup-document',['name'=>'source.tsv','base64'=>base64_encode("a\tb\n1\t2"),'authorized'=>true]));
verify(str_contains($local_json['excerpt'],'fixture')&&str_contains($local_tsv['excerpt'],'1')&&
    request('POST','/setup-document',['name'=>'source.json','base64'=>base64_encode('{invalid'),'authorized'=>true])->get_status()===422&&
    request('POST','/setup-document',array_replace($doc_args,['offset'=>99999]))->get_status()===422,'PLA-002 validates JSON, TSV and excerpt bounds');
$all_sources=[];for($i=1;$i<=10;$i++)$all_sources[]=['title'=>'Source '.$i,'excerpt'=>'MARKER_'.$i.' '.str_repeat('x',2000)];
$source_context=PLA_Setup_Sources::ai_context(['name'=>'Fixture','sources'=>$all_sources]);
verify(count($source_context['source_excerpts'])===10&&$source_context['source_excerpts'][9]['ref']==='S10'&&
    str_contains($source_context['source_excerpts'][9]['untrusted_excerpt'],'MARKER_10')&&$source_context['source_excerpts'][9]['partial']===true&&
    strlen(wp_json_encode($source_context))<20000,'PLA-002 every selected source gets bounded, explicit unverified excerpt');
verify(request('POST','/setup',['name'=>'Need approval'])->get_status() === 400, 'PLA-002 activation requires approval');
$draft = ['name'=>'Draft ' . $unique, 'step'=>2, 'assumptions'=>'Unverified'];
ok(request('POST','/setup-draft',$draft));
verify(ok(request('GET','/setup-draft'))['draft'] === $draft, 'PLA-002 persisted setup draft');
$draft_saved=array_replace($draft,['ai_allowed'=>true]);
ok(request('POST','/setup-draft',$draft_saved));
ok(request('DELETE','/setup-draft'));
$discarded=ok(request('GET','/setup-draft-history'))['items'][0];
verify($discarded['state']==='archived'&&PLA_Core::get($discarded['id'])['data']===$draft_saved&&ok(request('GET','/setup-draft'))['draft']===null,'PLA-001 discarded draft retains content without activation');
$restored_draft=ok(request('POST','/setup-draft-history',['id'=>$discarded['id'],'digest'=>$discarded['digest'],'confirm'=>true]));
verify($restored_draft['id']!==$discarded['id']&&$restored_draft['draft']['ai_allowed']===false&&PLA_Core::get($discarded['id'])['state']==='archived','PLA-001 draft restore creates a new draft and resets AI consent');
verify(request('POST','/setup-draft-history',['id'=>$discarded['id'],'digest'=>$discarded['digest'],'confirm'=>true])->get_status()===409,'PLA-001 draft restore cannot overwrite active draft');
$setup = fn($name, $consent) => ok(request('POST','/setup', [
    'name'=>$name . ' ' . $unique, 'approved'=>true, 'ai_allowed'=>$consent,
    'roles'=>[['role'=>'Developer','group'=>'DEV'],['role'=>'Verifier','group'=>'QA']],
    'projects'=>[['name'=>'Project','on'=>true,'team_roles'=>['Developer','Verifier']]],
]));
$first = $setup('Tenant Alpha', true);
$second = $setup('Tenant Beta', false);
verify(ok(request('GET','/setup-draft'))['draft'] === null, 'PLA-002 activation clears consumed draft');
$consumed=ok(request('GET','/setup-draft-history'))['items'][0];
verify($consumed['state']==='consumed'&&request('POST','/setup-draft-history',['id'=>$consumed['id'],'digest'=>$consumed['digest'],'confirm'=>true])->get_status()===409,'PLA-001 consumed draft cannot reinitialize enterprise');
$project = $first['projects'][0];
$foreign_project = $second['projects'][0];
$enterprise = $first['enterprise'];
$foreign = $second['enterprise'];
$people = PLA_Core::rows('agent', $enterprise);
$agent = $people[0];
$other_agent = $people[1];
$foreign_agent = PLA_Core::rows('agent', $foreign)[0];
$conversation = ok(request('POST','/conversation',['project'=>$project]))['id'];
$foreign_conversation = ok(request('POST','/conversation',['project'=>$foreign_project]))['id'];

$state = ok(request('GET','/state',[],['enterprise'=>$enterprise,'project'=>$foreign_project]));
verify(array_column($state['project'],'id') === [$project] && array_column($state['conversation'],'id') === [$conversation], 'PLA-001 mismatched project cannot load a foreign branch');
verify(array_unique(array_column($state['agent'],'parent')) === [$enterprise], 'PLA-013 initial workforce is scoped');
verify(request('GET','/items',[],['kind'=>'agent','parent'=>$project])->get_status() === 404, 'PLA-001 list endpoint checks parent kind');
verify(request('PATCH','/node/'.$project,['team'=>[$foreign_agent['id']]])->get_status() === 422, 'PLA-001 cross-enterprise personnel assignment denied');
$dental_template=ok(request('GET','/setup-role-catalog',[],['industry'=>'dental']));
$dental_setup=['name'=>'Dental template fixture '.$unique,'industry'=>$dental_template['template']['label'],'roles'=>$dental_template['template']['roles'],
    'projects'=>$dental_template['template']['projects'],'template'=>['id'=>'dental','version'=>$dental_template['version']],'ai_allowed'=>false];
verify(request('POST','/setup',$dental_setup)->get_status()===400,'PLA-002 catalog cannot activate enterprise without owner approval');
$dental_started=ok(request('POST','/setup',$dental_setup+['approved'=>true]));
$dental_company=PLA_Core::get($dental_started['enterprise']);
verify($dental_company['data']['setup_template']['id']==='dental'&&$dental_company['data']['ai_allowed']===false&&count($dental_started['projects'])===3,
    'PLA-002 approved template applies offline and records editable provenance');
foreach($dental_started['projects'] as $dental_project){
    $dental_p=PLA_Core::get($dental_project);
    verify(count($dental_p['data']['team'])>=2&&!array_filter($dental_p['data']['team'],fn($id)=>PLA_Core::get($id)['parent']!==$dental_started['enterprise']),
        'PLA-002 template team resolves only within new enterprise');
}
ok(request('PATCH','/node/'.$dental_started['enterprise'],['state'=>'archived']));
// Schedule pinning and missed-interval coalescing. A disabled schedule must never dispatch its queued task to AI.
$schedule_conv=ok(request('POST','/conversation',['project'=>$project]))['id'];
$schedule=ok(request('POST','/records',['kind'=>'automation','project'=>$project,'title'=>'Schedule fixture','content'=>'Scheduled report','conversation'=>$schedule_conv,'interval'=>3600]));
$old_due=time()-5*3600;
$schedule_data=array_replace($schedule['data'],['next'=>$old_due]);
PLA_Core::update($schedule['id'],$schedule_data);
$future_ids=[];
for($i=0;$i<101;$i++)$future_ids[]=PLA_Core::create('automation',$project,'Future fixture',['conversation'=>$schedule_conv,'next'=>time()+86400,'interval'=>3600,'version'=>1,'content'=>'Future']);
verify(PLA_Advanced::schedule_due()===true,'PLA-008 older due schedule not starved by newer future schedules');
$scheduled_task=PLA_Core::rows('task',$schedule_conv,1)[0];
$next_due=PLA_Core::get($schedule['id'])['data']['next'];
verify($scheduled_task['data']['automation_version']===1 && $scheduled_task['data']['automation_due']===$old_due && $next_due>time() && $next_due<=time()+3600 &&
    PLA_Advanced::schedule_due()===false,'PLA-008 missed intervals coalesce to one pinned task, not a burst');
$stop_args=['id'=>$schedule['id'],'kind'=>'automation','project'=>$project,'title'=>'Schedule fixture','content'=>'Scheduled report','conversation'=>$schedule_conv,'interval'=>3600,'version'=>1,'state'=>'archived'];
ok(request('POST','/records',$stop_args));
verify(request('POST','/records',$stop_args)->get_status()===409,'PLA-008 old schedule revision cannot overwrite stop');
$automation_calls=0;$automation_http=function($pre,$args,$url)use(&$automation_calls){$automation_calls++;return new WP_Error('unexpected_http','Revoked schedule should not dispatch');};
add_filter('pre_http_request',$automation_http,99,3);
PLA_Core::run($scheduled_task['id']);
remove_filter('pre_http_request',$automation_http,99);
verify($automation_calls===0 && PLA_Core::get($scheduled_task['id'])['state']==='failed','PLA-008 revoked scheduled task fails before any remote call');
foreach($future_ids as $future_id)PLA_Core::update($future_id,PLA_Core::get($future_id)['data'],'archived');
ok(request('PATCH','/node/'.$schedule_conv,['state'=>'archived']));
// Version-pinned executable skill, deterministic test coverage, no external tool or input persistence.
$skill=ok(request('POST','/records',['project'=>$project,'kind'=>'skill','title'=>'Runtime quality fixture','content'=>'Validate quality']));
$rule=[['field'=>'quality','op'=>'min','value'=>80],['field'=>'approved','op'=>'equals','value'=>true]];
$cases=[['input'=>['quality'=>90,'approved'=>true],'expected'=>[true,true]],['input'=>['quality'=>70,'approved'=>false],'expected'=>[false,false]]];
$skill_setup=['project'=>$project,'version'=>1,'action'=>'configure','checks'=>$rule,'tests'=>$cases,'confirm'=>true];
$runtime_path='/skill-runtime/'.$skill['id'];
verify(request('POST',$runtime_path,array_replace($skill_setup,['project'=>$foreign_project]))->get_status()===404,'PLA-007 executable skill is project scoped');
verify(request('POST',$runtime_path,array_replace($skill_setup,['confirm'=>false]))->get_status()===422,'PLA-007 owner confirmation required for executable skill');
$wrong_cases=$cases;$wrong_cases[1]['expected']=[true,false];
verify(request('POST',$runtime_path,array_replace($skill_setup,['tests'=>$wrong_cases]))->get_status()===422,'PLA-007 activation rejects failed tests');
verify(request('POST',$runtime_path,array_replace($skill_setup,['tests'=>[$cases[0],$cases[0]]]))->get_status()===422,'PLA-007 activation requires positive and negative coverage for each rule');
$skill=ok(request('POST',$runtime_path,$skill_setup));$runtime=$skill['data']['runtime'];
verify($skill['data']['version']===2&&$runtime['test_count']===2,'PLA-007 verified contract is stored as a new skill version');
$skill_run=['project'=>$project,'version'=>2,'action'=>'run','sha256'=>$runtime['sha256'],'input'=>['quality'=>95,'approved'=>true,'private'=>'Unstored runtime fixture']];
verify(ok(request('POST',$runtime_path,$skill_run))['pass']===true,'PLA-007 executable skill runs deterministic rules');
$failed_skill=ok(request('POST',$runtime_path,array_replace($skill_run,['input'=>['quality'=>90,'approved'=>'true']])));
verify($failed_skill['pass']===false&&array_column($failed_skill['results'],'pass')===[true,false],'PLA-007 skill distinguishes strict JSON types');
verify(!str_contains(wp_json_encode(PLA_Core::get($skill['id'])),'Unstored runtime fixture'),'PLA-007 skill execution does not persist raw evidence in record');
verify(request('POST',$runtime_path,array_replace($skill_run,['sha256'=>str_repeat('0',64)]))->get_status()===409,'PLA-007 incorrect contract digest rejected');
verify(request('POST',$runtime_path,$skill_setup)->get_status()===409,'PLA-007 stale configuration cannot overwrite current contract');
$skill_pin=['id'=>$skill['id'],'version'=>2,'sha256'=>$runtime['sha256']];
$skill_plan=['conversation'=>$conversation,'title'=>'Skill-backed task fixture','raci'=>['R'=>[$agent['id']],'A'=>[$other_agent['id']]],'skill_ref'=>$skill_pin];
verify(request('POST','/task-plan',array_replace($skill_plan,['criteria'=>[['field'=>'quality','op'=>'min','value'=>0]]]))->get_status()===422,
    'PLA-007 skill-pinned tasks reject overridden criteria');
verify(request('POST','/task-plan',array_replace($skill_plan,['auto_execute'=>true]))->get_status()===403,
    'PLA-014 nonshared executable skill cannot send check criteria to AI');
$skill_task=ok(request('POST','/task-plan',$skill_plan));
verify($skill_task['data']['skill_ref']===$skill_pin&&$skill_task['data']['checks']===$rule,'PLA-007 task pins exact tested skill contract');
$skill_verified=ok(request('POST','/task-plan/'.$skill_task['id'].'/verify',['source'=>'Synthetic fixture','evidence'=>['quality'=>90,'approved'=>true]]));
verify($skill_verified['data']['gate']==='passed_objective_checks','PLA-007 skill criteria operate in task Quality Gate');
$stale_skill_task=ok(request('POST','/task-plan',array_replace($skill_plan,['title'=>'Stale skill task fixture'])));
$skill_edit=ok(request('POST','/records',['id'=>$skill['id'],'project'=>$project,'version'=>2,'kind'=>'skill','title'=>'Revised quality fixture','content'=>'Revised SOP']));
verify($skill_edit['data']['version']===3&&!isset($skill_edit['data']['runtime'])&&request('POST',$runtime_path,$skill_run)->get_status()===409,
    'PLA-007 revised SOP invalidates old executable contract and requires retest');
verify(request('POST','/task-plan/'.$stale_skill_task['id'].'/verify',['source'=>'Synthetic fixture','evidence'=>['quality'=>90,'approved'=>true]])->get_status()===409,
    'PLA-007 obsolete skill pin cannot certify new evidence');
$skill_history=ok(request('GET','/record-history/'.$skill['id'],[],['project'=>$project]));
$previous_skill=$skill_history['versions'][0];
verify($skill_history['current']['version']===3&&$previous_skill['version']===2&&$previous_skill['runtime']===true&&
    !isset($previous_skill['tests']), 'PLA-001 record history reveals prior content but not runtime fixtures');
$skill_restore=['project'=>$project,'source'=>$previous_skill['id'],'base_version'=>3,'head_digest'=>$skill_history['current']['digest'],
    'digest'=>$previous_skill['digest'],'reason'=>'Restore original procedure only','confirm'=>true];
verify(request('POST','/record-history/'.$skill['id'],array_replace($skill_restore,['project'=>$foreign_project]))->get_status()===404 &&
    request('POST','/record-history/'.$skill['id'],array_replace($skill_restore,['digest'=>str_repeat('0',64)]))->get_status()===409,
    'PLA-001 record restoration checks scope and exact source digest');
$restored_skill=ok(request('POST','/record-history/'.$skill['id'],$skill_restore));
verify($restored_skill['data']['version']===4&&$restored_skill['data']['content']===$previous_skill['content']&&
    !$restored_skill['data']['share_ai']&&!isset($restored_skill['data']['runtime'])&&request('POST','/record-history/'.$skill['id'],$skill_restore)->get_status()===409,
    'PLA-001 restored SOP retains history without reactivating old runtime or permissions');
$lock_hist=ok(request('POST','/records',['project'=>$foreign_project,'kind'=>'requirement','title'=>'History lock fixture','content'=>'Old requirement','locked'=>true,'share_ai'=>true]));
$lock_edit=ok(request('POST','/records',['project'=>$foreign_project,'kind'=>'requirement','id'=>$lock_hist['id'],'version'=>1,'title'=>'History lock fixture','content'=>'New requirement','locked'=>true,'share_ai'=>true,'approve_replacement'=>true,'reason'=>'New version','state'=>'archived']));
$locked_history=ok(request('GET','/record-history/'.$lock_hist['id'],[],['project'=>$foreign_project]));
$locked_source=$locked_history['versions'][0];
$locked_restore=['project'=>$foreign_project,'source'=>$locked_source['id'],'base_version'=>2,'head_digest'=>$locked_history['current']['digest'],'digest'=>$locked_source['digest'],'reason'=>'Historical content','confirm'=>true];
verify(request('POST','/record-history/'.$lock_hist['id'],$locked_restore)->get_status()===409,'PLA-001 archived locked requirement cannot restore without extra approval');
$locked_restored=ok(request('POST','/record-history/'.$lock_hist['id'],$locked_restore+['approve_locked'=>true]));
verify($locked_restored['state']==='archived'&&$locked_restored['data']['locked']&&!$locked_restored['data']['share_ai']&&$locked_restored['data']['content']==='Old requirement',
    'PLA-001 restored locked content keeps archived state, lock and disabled AI consent');



$edited = ok(request('PATCH','/node/'.$agent['id'],['title'=>'Quality engineer','skills'=>"Review\nTests",'uuid'=>wp_generate_uuid4(),'code'=>'forged']));
verify($edited['data']['uuid'] === $agent['data']['uuid'] && $edited['data']['code'] === $agent['data']['code'], 'PLA-003 immutable code and UUID');
$next_agent = ok(request('POST','/agent',['enterprise'=>$enterprise,'role'=>'Second developer','group'=>'DEV']));
verify($next_agent['data']['code']==='PLA-DEV02' && wp_is_uuid($next_agent['data']['uuid'],4), 'PLA-003 adds workforce without duplicating existing identity');
$legacy = PLA_Core::create('agent',$enterprise,'Legacy',['code'=>'PLA-LEG01']);
$legacy_uuid = PLA_Core::get($legacy)['data']['uuid'];
verify(wp_is_uuid($legacy_uuid) && PLA_Core::get($legacy)['data']['uuid'] === $legacy_uuid, 'PLA-003 legacy agents receive a deterministic UUID');
ok(request('PATCH','/node/'.$enterprise,['state'=>'trash']));
verify(request('GET','/messages/'.$conversation)->get_status() === 404, 'PLA-001 inactive ancestor disables conversation access');
ok(request('PATCH','/node/'.$enterprise,['state'=>'active']));
verify(ok(request('GET','/messages/'.$conversation)) === [], 'PLA-001 parent restore preserves descendants');

$record = ok(request('POST','/records',['project'=>$project,'kind'=>'requirement','title'=>'Delivery date','content'=>'Tuesday','locked'=>true,'share_ai'=>true]));
$edit = ['id'=>$record['id'],'project'=>$project,'kind'=>'requirement','version'=>1,'title'=>'Delivery date','content'=>'Wednesday','locked'=>true,'share_ai'=>true];
verify(request('POST','/records',$edit)->get_status() === 409, 'PLA-007 locked requirement rejects silent modification');
$latest = ok(request('POST','/records',$edit + ['approve_replacement'=>true,'reason'=>'Revised calendar']));
verify($latest['data']['version'] === 2 && count(PLA_Core::rows('record_version',$record['id'])) === 1, 'PLA-007 approved replacement preserves history');
verify(request('POST','/records',$edit + ['approve_replacement'=>true,'reason'=>'Stale'])->get_status() === 409, 'PLA-007 stale revision rejected');
ok(request('POST','/records',['project'=>$foreign_project,'kind'=>'decision','title'=>'Private decision','content'=>'FOREIGN_SENTINEL']));
$chain = PLA_Core::chain($conversation);
ok(request('POST','/records',['project'=>$project,'kind'=>'decision','title'=>'Local-only decision','content'=>'PRIVATE_LOCAL_SENTINEL']));
$context = json_encode(PLA_Advanced::context($chain[1],$chain[2],$chain[0],'Delivery'));
verify(str_contains($context,'requirement:'.$record['id'].'@2') && !str_contains($context,'FOREIGN_SENTINEL') && !str_contains($context,'PRIVATE_LOCAL_SENTINEL'), 'PLA-006 current citation without foreign text');

$previous = PLA_Core::config();
$previous_advanced = get_option('pla_advanced', []);
$http_mode = 'success';
$calls = 0;
$embedding_requests = [];
$completion = [];
$network = function ($pre, $args, $url) use (&$http_mode, &$calls, &$embedding_requests, &$completion, $agent, $other_agent) {
    if ($url === 'https://openrouter.ai/api/v1/models') return ['response'=>['code'=>200],'headers'=>[],'body'=>'{"data":[{"id":"test/benchmark","supported_parameters":["response_format"]}]}'];
    if ($url === 'https://openrouter.ai/api/v1/key') return ['response'=>['code'=>200],'headers'=>[],'body'=>'{"data":{"limit":10,"limit_remaining":5}}'];
    if ($url === 'https://openrouter.ai/api/v1/embeddings') {
        $input = json_decode($args['body'],true)['input'];
        $embedding_requests[] = $input;
        if ($http_mode==='embedding_rate') return ['response'=>['code'=>429],'headers'=>['retry-after'=>60],'body'=>'{}'];
        $vectors = [];
        foreach ($input as $index=>$text) {
            $vectors[] = ['index'=>$index,'embedding'=>$index===0 || str_contains($text,'SEMANTIC_AUTHORIZED') ? [1,0,0] : [-1,0,0]];
        }
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode([
            'id'=>'embedding-fixture-id','model'=>'test/embedding','data'=>array_reverse($vectors),
            'usage'=>['total_tokens'=>12,'prompt_tokens'=>12,'cost'=>0.0001],
        ])];
    }
    if ($url !== 'https://openrouter.ai/api/v1/chat/completions') return new WP_Error('unexpected_test_network', $url);
    $calls++;
    $request_payload = json_decode($args['body'],true);
    $request_content=$request_payload['messages'][1]['content']??'{}';
    $completion = is_string($request_content)?(json_decode($request_content,true)?:[]):[]; // Native multipart fixtures are handled by their own filter.
    if ($http_mode==='fallback' && $request_payload['model']==='test/primary') return ['response'=>['code'=>404],'headers'=>[],'body'=>'{}'];
    if ($http_mode==='team') {
        $system = $request_payload['messages'][0]['content'];
        $answer = 'Team draft from a deterministic test fixture.';
        if (str_contains($system,'Chọn R')) $answer = wp_json_encode(['R'=>$agent['id'],'A'=>$agent['id'],'V'=>$other_agent['id'],'plan'=>'Test plan','criteria'=>['One concrete check']]);
        if (str_contains($system,'Bạn là người kiểm định')) $answer = '{"pass":true,"findings":[],"summary":"AI review sample"}';
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode([
            'id'=>'test-team-generation','model'=>'test/team','usage'=>[],
            'choices'=>[['message'=>['content'=>$answer]]],
        ])];
    }
    if ($http_mode === 'timeout') return new WP_Error('http_request_failed','Synthetic timeout');
    if ($http_mode === 'rate') return ['response'=>['code'=>429],'headers'=>['retry-after'=>60],'body'=>'{}'];
    if ($http_mode === 'benchmark') {
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode([
            'id'=>'test-benchmark-generation','model'=>'test/benchmark','usage'=>['cost'=>0.0025],
            'choices'=>[['message'=>['content'=>'{"total":1785,"lowest":17,"category":"third","ordered":["B","D","A","C"]}']]]
        ])];
    }
    return ['response'=>['code'=>200],'headers'=>[],'body'=>'{"id":"test-generation","model":"test/provider-exact","usage":{"total_tokens":10,"cost":0.001},"choices":[{"message":{"content":"Verified response from the test fixture."}}]}'];
};
add_filter('pre_http_request', $network, 10, 3);
try {
    PLA_Core::put_secret('openrouter_key','fixture-only');
    ok(request('POST','/advanced-settings',['mode'=>'quick','daily_calls'=>1000]));
    verify(request('POST','/chat',['conversation'=>$foreign_conversation,'text'=>'No consent'])->get_status() === 403, 'PLA-014 consent checked before provider call');
    verify(request('POST','/chat',['conversation'=>$conversation,'text'=>'Cross tenant','agent'=>$foreign_agent['id']])->get_status() === 404, 'PLA-004 cross-tenant mention rejected');
    $input = ['conversation'=>$conversation,'text'=>'A single action','request_key'=>wp_generate_uuid4()];
    $task = ok(request('POST','/chat',$input))['task'];
    verify(ok(request('POST','/chat',$input))['task'] === $task && count(PLA_Core::hist($conversation)) === 1, 'PLA-008 idempotent task and message');
    verify(request('POST','/chat',array_replace($input,['text'=>'Different']))->get_status() === 409, 'PLA-008 idempotency key cannot change content');
    verify(request('POST','/run/'.$task)->get_status() === 202 && $calls === 0, 'PLA-008 REST wakes worker without provider execution');
    do_action('pla_tick');
    $finished = ok(request('GET','/task/'.$task));
    verify($finished['state'] === 'done' && count(PLA_Core::hist($conversation)) === 2 && $calls === 1, 'PLA-004 cron completes with exactly one published reply');
    verify($finished['data']['logs'][0]['model'] === 'test/provider-exact' && is_int($finished['data']['logs'][0]['latency_ms']), 'PLA-005 exact model, latency and usage logged');

    $http_mode = 'rate';
    $rate = ok(request('POST','/chat',['conversation'=>$conversation,'text'=>'Rate limited']))['task'];
    do_action('pla_tick');
    $rate_task = PLA_Core::get($rate);
    verify($rate_task['state'] === 'queued' && $rate_task['data']['not_before'] >= time()+55, 'PLA-008 provider Retry-After schedules backoff');
    do_action('pla_tick');
    verify($calls === 2, 'PLA-008 worker does not call provider during backoff');
    verify(ok(request('PATCH','/task/'.$rate,['action'=>'cancel']))['state'] === 'cancelled', 'PLA-008 cancels queued work');

    $http_mode = 'timeout';
    $timeout = ok(request('POST','/chat',['conversation'=>$conversation,'text'=>'Ambiguous provider result']))['task'];
    do_action('pla_tick');
    verify(PLA_Core::get($timeout)['state'] === 'interrupted', 'PLA-008 timeout retained as uncertain');
    verify(request('POST','/retry/'.$timeout)->get_status() === 409, 'PLA-008 uncertain provider request needs explicit reconciliation');
    ok(request('POST','/retry/'.$timeout,['acknowledge_uncertain'=>true]));
    ok(request('PATCH','/task/'.$timeout,['action'=>'cancel']));
    $race = ok(request('POST','/chat',['conversation'=>$conversation,'text'=>'Cancel while running']))['task'];
    $simulate_cancel = function ($pre, $args, $url) use ($race) {
        if ($url === 'https://openrouter.ai/api/v1/chat/completions') ok(request('PATCH','/task/'.$race,['action'=>'cancel']));
        return $pre;
    };
    $http_mode = 'success';
    add_filter('pre_http_request',$simulate_cancel,9,3);
    do_action('pla_tick');
    remove_filter('pre_http_request',$simulate_cancel,9);
    verify(PLA_Core::get($race)['state'] === 'cancelled' && array_slice(PLA_Core::hist($conversation), -1)[0]['role'] === 'user', 'PLA-008 cancellation during provider call suppresses late output');

    verify(request('POST','/benchmark',['model'=>'test/benchmark'])->get_status()===400,'PLA-005 benchmark requires approval before provider work');
    $http_mode = 'benchmark';
    $benchmark = ok(request('POST','/benchmark',['model'=>'test/benchmark','approved'=>true]))['id'];
    do_action('pla_tick');
    $benchmark_data = PLA_Core::get($benchmark)['data'];
    verify($benchmark_data['passed']===4 && $benchmark_data['exact_model']==='test/benchmark', 'PLA-005 benchmark grades independent expected JSON results');
    ok(request('POST','/advanced-settings',['mode'=>'quick','daily_calls'=>1000,'key_budget'=>5]));
    $before_budget = $calls;
    $capped = ok(request('POST','/chat',['conversation'=>$conversation,'text'=>'Budget check']))['task'];
    do_action('pla_tick');
    verify(PLA_Core::get($capped)['state']==='failed' && $before_budget===$calls, 'PLA-014 budget ceiling checked before billed completion');
    ok(request('POST','/advanced-settings',['mode'=>'quick','daily_calls'=>1000,'key_budget'=>0]));
    ok(request('POST','/advanced-settings',['mode'=>'quick','daily_calls'=>1000,'models'=>"test/primary\ntest/fallback"]));
    $http_mode='fallback';
    $fallback = ok(request('POST','/chat',['conversation'=>$conversation,'text'=>'Select alternate model']))['task'];
    do_action('pla_tick');
    verify(PLA_Core::get($fallback)['data']['model_override']==='test/fallback', 'PLA-005 known model failure queues configured fallback');
    do_action('pla_tick');
    verify(PLA_Core::get($fallback)['state']==='done' && count(PLA_Core::get($fallback)['data']['logs'])===2, 'PLA-005 fallback preserves primary failure and exact result logs');
    ok(request('POST','/advanced-settings',['mode'=>'team','daily_calls'=>1000]));
    $http_mode='team';
    $team = ok(request('POST','/chat',['conversation'=>$conversation,'text'=>'Write a team draft']))['task'];
    do_action('pla_tick');
    do_action('pla_tick');
    do_action('pla_tick');
    $team_result = PLA_Core::get($team);
    verify($team_result['state']==='needs_review' && $team_result['data']['gate']==='ai_review_pass' &&
        $team_result['data']['raci']['R']!==$team_result['data']['raci']['V'], 'PLA-008 AI review keeps team draft pending evidence from independent testing');
    ok(request('POST','/advanced-settings',['mode'=>'quick','daily_calls'=>1000]));
    $sibling = ok(request('POST','/project',['enterprise'=>$enterprise,'name'=>'Separate project']))['id'];
    ok(request('POST','/records',['project'=>$sibling,'kind'=>'memory','title'=>'Other project','content'=>'SIBLING_SENTINEL','share_ai'=>true]));
    ok(request('POST','/records',['project'=>$foreign_project,'kind'=>'memory','title'=>'Foreign project','content'=>'OTHER_TENANT_SENTINEL','share_ai'=>true]));
    $knowledge = ['project'=>$project,'kind'=>'memory','title'=>'Pager duty','content'=>'Escalation rota SEMANTIC_AUTHORIZED','share_ai'=>true];
    $memory = ok(request('POST','/records',$knowledge));
    verify(request('POST','/advanced-settings',['embedding_model'=>'openrouter/auto'])->get_status()===422,
        'PLA-006 embedding settings require a concrete model ID');
    ok(request('POST','/advanced-settings',['mode'=>'quick','daily_calls'=>1000,'embedding_model'=>'test/embedding']));
    $http_mode = 'success';
    $query = 'Who can we contact after midnight?';
    $semantic = ok(request('POST','/chat',['conversation'=>$conversation,'text'=>$query]))['task'];
    $before_context = $calls;
    do_action('pla_tick');
    $checkpoint = PLA_Core::get($semantic);
    $sent = implode(' ', $embedding_requests[0]);
    verify($checkpoint['state']==='queued' && $calls===$before_context && $checkpoint['data']['retrieval']['mode']==='hybrid',
        'PLA-006 embeddings complete in a separate durable cron checkpoint');
    verify(str_contains($sent,'SEMANTIC_AUTHORIZED') && !str_contains($sent,'PRIVATE_LOCAL_SENTINEL') &&
        !str_contains($sent,'SIBLING_SENTINEL') && !str_contains($sent,'OTHER_TENANT_SENTINEL'),
        'PLA-006 embedding inputs include only opted-in records in the selected project');
    do_action('pla_tick');
    $semantic_record_refs = array_column($completion['context']['records'], 'ref');
    $result = PLA_Core::get($semantic);
    verify(in_array('memory:'.$memory['id'].'@1',$semantic_record_refs,true) &&
        $semantic_record_refs[0]==='requirement:'.$latest['id'].'@2',
        'PLA-006 semantic-only match reaches completion while locked requirement keeps precedence');
    verify($result['state']==='done' && $result['data']['usage']['total_tokens'] === 22 &&
        $result['data']['logs'][0]['model']==='test/embedding', 'PLA-006 embedding and completion usage reported together');

    $revoked = ok(request('POST','/chat',['conversation'=>$conversation,'text'=>$query]))['task'];
    do_action('pla_tick');
    verify(count($embedding_requests[1])===1, 'PLA-006 valid source vectors are reused across queries');
    ok(request('POST','/records',array_replace($knowledge,['id'=>$memory['id'],'version'=>1,'share_ai'=>false])));
    do_action('pla_tick');
    verify(!in_array('memory:'.$memory['id'].'@1',array_column($completion['context']['records'],'ref'),true) &&
        PLA_Core::get($revoked)['state']==='done', 'PLA-006 rechecks record consent when a prepared result is used');

    ok(request('POST','/records',array_replace($knowledge,['id'=>$memory['id'],'version'=>2,'content'=>'Updated rota SEMANTIC_AUTHORIZED'])));
    $updated = ok(request('POST','/chat',['conversation'=>$conversation,'text'=>$query]))['task'];
    do_action('pla_tick');
    verify(count($embedding_requests[2])===2 && str_contains($embedding_requests[2][1],'Updated rota'), 'PLA-006 changing a record revision invalidates only its cached vector');
    do_action('pla_tick');
    verify(PLA_Core::get($updated)['state']==='done' &&
        in_array('memory:'.$memory['id'].'@3',array_column($completion['context']['records'],'ref'),true), 'PLA-006 completion cites the updated record revision');

    $http_mode = 'embedding_rate';
    $backup = ok(request('POST','/chat',['conversation'=>$conversation,'text'=>$query]))['task'];
    do_action('pla_tick');
    verify(PLA_Core::get($backup)['data']['retrieval']['remote_status']===429, 'PLA-006 embedding quota response is reported in retrieval metadata');
    do_action('pla_tick');
    verify(PLA_Core::get($backup)['state']==='done' && count($embedding_requests)===4 &&
        !in_array('memory:'.$memory['id'].'@3',array_column($completion['context']['records'],'ref'),true),
        'PLA-006 worker falls back to keyword retrieval without a second embedding charge');

    $disallowed = ok(request('POST','/chat',['conversation'=>$conversation,'text'=>$query]))['task'];
    ok(request('PATCH','/node/'.$enterprise,['ai_allowed'=>false]));
    do_action('pla_tick');
    verify(PLA_Core::get($disallowed)['state']==='failed' && count($embedding_requests)===4,
        'PLA-014 enterprise consent is checked again before embedding');
    ok(request('PATCH','/node/'.$enterprise,['ai_allowed'=>true]));
    $http_mode='success';
    ok(request('POST','/advanced-settings',['mode'=>'quick','daily_calls'=>1000,'embedding_model'=>'']));
    $plan = ['conversation'=>$conversation,'title'=>'Check measurable result',
        'raci'=>['R'=>[$agent['id']],'A'=>[$agent['id']]],'depends_on'=>[$task],
        'criteria'=>[['field'=>'failures','op'=>'equals','value'=>0]]];
    $planned = ok(request('POST','/task-plan',$plan))['id'];
    $failed = ok(request('POST','/task-plan/'.$planned.'/verify',['source'=>'Fixture run','evidence'=>['failures'=>1]]));
    $passed = ok(request('POST','/task-plan/'.$planned.'/verify',['source'=>'Fixture run','evidence'=>['failures'=>0]]));
    verify($failed['state']==='needs_review' && $passed['state']==='done' && count($passed['data']['attempts'])===2, 'PLA-008 objective gate evaluates and records actual evidence');
    verify(request('POST','/task-plan',$plan + ['critical'=>true])->get_status() === 422, 'PLA-008 critical objective task requires independent verifier');
    verify(request('POST','/task-plan',array_replace($plan,['depends_on'=>[$foreign_conversation]]))->get_status() === 422, 'PLA-008 DAG edges validate object kind and scope');
    verify(!PLA_Objective_Tasks::evaluate([['field'=>'n','op'=>'equals','value'=>0]],['n'=>'0'])[0]['pass'], 'PLA-008 strict evidence comparison');

    PLA_Core::put_secret('github_webhook_secret','fixture-signature');
    $workflow = PLA_Core::create('task',0,'Fixture build',['type'=>'workflow','repo'=>'tests/disposable','run_id'=>12345],'dispatched');
    $payload = ['repository'=>['full_name'=>'tests/disposable'],'workflow_run'=>['id'=>12345,'status'=>'completed','conclusion'=>'success','head_sha'=>str_repeat('a',40)]];
    $headers = ['X-GitHub-Event'=>'workflow_run','X-GitHub-Delivery'=>wp_generate_uuid4(),'X-Hub-Signature-256'=>'invalid'];
    wp_set_current_user(0);
    verify(request('POST','/webhook/github',$payload,[],false,$headers)->get_status() === 403, 'PLA-014 invalid webhook signature rejected');
    $headers['X-Hub-Signature-256'] = 'sha256=' . hash_hmac('sha256',wp_json_encode($payload),'fixture-signature');
    $delivered = ok(request('POST','/webhook/github',$payload,[],false,$headers));
    verify($delivered['id'] === $workflow && $delivered['state'] === 'done', 'PLA-008 authenticated workflow event updates exact task');
    verify(ok(request('POST','/webhook/github',$payload,[],false,$headers)) === $delivered, 'PLA-008 replayed webhook is idempotent');

    wp_set_current_user($owner);
    $drive_files = [];
    $upload_attempts = 0;
    $drive_mode = 'offline';
    $drive = function ($pre, $args, $url) use (&$drive_files, &$upload_attempts, &$drive_mode) {
        if (!str_starts_with($url, 'https://www.googleapis.com/')) return $pre;
        if ($drive_mode === 'offline') return new WP_Error('http_request_failed','Synthetic Drive outage');
        $path = parse_url($url, PHP_URL_PATH);
        $reply = fn($code,$body) => ['response'=>['code'=>$code],'headers'=>[],'body'=>$body];
        if ($path === '/drive/v3/files/generateIds') return $reply(200, '{"ids":["segment-fixture"]}');
        if ($path === '/drive/v3/files' && $args['method']==='POST') return $reply(200, wp_json_encode(['id'=>wp_generate_uuid4()]));
        if ($path === '/upload/drive/v3/files') {
            $upload_attempts++;
            $boundary = substr($args['headers']['Content-Type'], strrpos($args['headers']['Content-Type'], '=') + 1);
            $parts = explode('--'.$boundary, $args['body']);
            $meta = json_decode(trim(explode("\r\n\r\n", $parts[1], 2)[1]), true);
            $file = $meta['id'] ?? wp_generate_uuid4();
            $drive_files[$file] = substr(explode("\r\n\r\n", $parts[2], 2)[1], 0, -2);
            if (isset($meta['id'])) return new WP_Error('http_request_failed','Synthetic timeout after upload committed');
            return $reply(200,wp_json_encode(['id'=>$file]));
        }
        if (preg_match('~^/drive/v3/files/([^/]+)$~', $path, $match)) {
            return isset($drive_files[$match[1]]) ? $reply(200,$drive_files[$match[1]]) : $reply(404,'{}');
        }
        return new WP_Error('unexpected_test_network', $url);
    };
    set_transient('pla_google_access','fixture-drive-token',60);
    add_filter('pre_http_request',$drive,20,3);
    $before = PLA_Core::hist($conversation);
    verify(request('POST','/sync/'.$conversation)->is_error() && PLA_Core::hist($conversation) === $before, 'PLA-006 Drive outage preserves original MySQL messages');
    $drive_mode = 'online';
    $sync = ok(request('POST','/sync/'.$conversation));
    verify($sync['synced'] && $upload_attempts === 1, 'PLA-006 ambiguous upload reconciled using Drive ID and content hash');
    $segments = ok(request('GET','/memory-segments/'.$conversation));
    $segment = $segments[0]['id'];
    verify(request('POST','/memory-segments/'.$foreign_conversation,['segment'=>$segment])->get_status() === 404, 'PLA-006 cross-enterprise memory restore rejected');
    global $wpdb;
    $wpdb->delete(PLA_Core::messages(), ['conversation'=>$conversation,'id'=>(int)$before[0]['id']]);
    $restore = ok(request('POST','/memory-segments/'.$conversation,['segment'=>$segment]));
    verify($restore['restored'] === 1 && PLA_Core::hist($conversation) === $before, 'PLA-006 restore verifies checksum and rehydrates exact MariaDB rows');
    verify(ok(request('POST','/memory-segments/'.$conversation,['segment'=>$segment]))['restored'] === 0, 'PLA-006 repeated restore is idempotent');
    $forged=json_decode($drive_files['segment-fixture'],true);
    $forged['enterprise']=$foreign;
    $drive_files['wrong-scope-fixture']=wp_json_encode($forged,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $wrong_meta=PLA_Core::get($segment)['data'];
    $wrong_meta['drive_id']='wrong-scope-fixture';
    $wrong_meta['sha256']=hash('sha256',$drive_files['wrong-scope-fixture']);
    $wrong_segment=PLA_Core::create('memory_segment',$conversation,'Wrong enterprise fixture',$wrong_meta);
    verify(request('POST','/memory-segments/'.$conversation,['segment'=>$wrong_segment])->get_status()===422,'PLA-006 matching checksum cannot override archive enterprise scope');
    $drive_files['segment-fixture'] .= 'changed';
    verify(request('POST','/memory-segments/'.$conversation,['segment'=>$segment])->get_status() === 422, 'PLA-006 altered Drive content cannot be restored');
    // PLA-006 knowledge snapshots are immutable, scoped, verified after upload and reversible.
    $know_seq=0;
    $know_fixture=function($pre,$args,$url)use(&$know_seq){
        if($url!=='https://www.googleapis.com/drive/v3/files/generateIds?count=1&space=drive')return $pre;
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['ids'=>['know-fixture-'.(++$know_seq)]])];
    };
    add_filter('pre_http_request',$know_fixture,21,3);
    $know=PLA_Core::create('requirement',$project,'Knowledge backup fixture',['version'=>1,'content'=>'Original locked policy','source'=>'Fixture','locked'=>true,'share_ai'=>true]);
    $know_route='/knowledge-snapshots/'.$know;$know_scope=['project'=>$project,'enterprise'=>0];
    $know_head=ok(request('GET',$know_route,[],$know_scope))['current'];
    $know_save=$know_scope+['action'=>'save','head_digest'=>$know_head['digest'],'confirm'=>true];
    $know_uploads=$upload_attempts;
    verify(request('POST',$know_route,array_replace($know_save,['confirm'=>false]))->get_status()===403&&
        request('POST',$know_route,array_replace($know_save,['head_digest'=>str_repeat('0',64)]))->get_status()===409&&
        request('GET',$know_route,[],['project'=>$foreign_project])->get_status()===404&&$upload_attempts===$know_uploads,
        'PLA-006 knowledge backup confirms scope and version before remote write');
    $drive_mode='offline';
    verify(request('POST',$know_route,$know_save)->is_error()&&PLA_Core::get($know)['data']['content']==='Original locked policy','PLA-006 knowledge outage preserves active local record');
    $drive_mode='online';
    $know_snapshot=ok(request('POST',$know_route,$know_save));$know_id=$know_snapshot['id'];$know_meta=$know_snapshot['data'];
    verify($know_snapshot['state']==='active'&&$upload_attempts===$know_uploads+1&&hash('sha256',$drive_files[$know_meta['drive_id']])===$know_meta['sha256']&&
        ok(request('POST',$know_route,$know_save))['id']===$know_id&&$upload_attempts===$know_uploads+1,
        'PLA-006 knowledge snapshot reconciles ambiguous upload; repeat uses same verified immutable file');
    $know_read=$know_scope+['action'=>'read','snapshot'=>$know_id,'sha256'=>$know_meta['sha256']];
    $know_value=ok(request('POST',$know_route,$know_read));
    verify($know_value['verified']&&$know_value['record']['content']==='Original locked policy'&&$know_value['record']['locked']&&
        !isset($know_value['record']['share_ai']),'PLA-006 verified content excludes operational sharing permissions');
    $know_remote=$drive_files[$know_meta['drive_id']];
    $drive_files[$know_meta['drive_id']].='tamper';
    verify(request('POST',$know_route,$know_read)->get_status()===422,'PLA-006 rejects modified knowledge bytes');
    $drive_files[$know_meta['drive_id']]=$know_remote;
    $know_v2=ok(request('POST','/records',['kind'=>'requirement','id'=>$know,'project'=>$project,'version'=>1,'title'=>'Knowledge backup fixture','content'=>'New locked policy','locked'=>true,'share_ai'=>true,'approve_replacement'=>true,'reason'=>'Fixture change']));
    $know_head2=ok(request('GET',$know_route,[],$know_scope))['current'];
    $know_restore=array_replace($know_read,['action'=>'restore','head_digest'=>$know_head2['digest'],'confirm'=>true,'reason'=>'Recover verified content']);
    verify(request('POST',$know_route,$know_restore)->get_status()===409&&PLA_Core::get($know)['data']['version']===2,'PLA-006 Drive restore may not bypass requirement lock');
    $know_restored=ok(request('POST',$know_route,$know_restore+['approve_locked'=>true]));
    verify($know_restored['data']['version']===3&&$know_restored['data']['content']==='Original locked policy'&&$know_restored['data']['locked']&&!$know_restored['data']['share_ai']&&
        request('POST',$know_route,$know_restore+['approve_locked'=>true])->get_status()===409&&$drive_files[$know_meta['drive_id']]===$know_remote,
        'PLA-006 restore creates new version, keeps snapshot immutable, rejects stale replay and disables AI sharing');
    $know_company=PLA_Core::create('memory',$enterprise,'Company backup fixture',['version'=>1,'content'=>'Enterprise source','share_ai'=>false]);
    $company_route='/knowledge-snapshots/'.$know_company;$company_scope=['project'=>0,'enterprise'=>$enterprise];
    $company_head=ok(request('GET',$company_route,[],$company_scope))['current'];
    $company_snapshot=ok(request('POST',$company_route,$company_scope+['action'=>'save','head_digest'=>$company_head['digest'],'confirm'=>true]));
    verify($company_snapshot['data']['project']===0&&$company_snapshot['data']['enterprise']===$enterprise&&
        $company_snapshot['data']['folder']===PLA_Core::get($enterprise)['data']['drive_folder']&&
        request('GET',$company_route,[],['project'=>$project])->get_status()===404,'PLA-006 enterprise backup stored in enterprise folder, not sibling project');
    wp_set_current_user($other);verify(request('GET',$know_route,[],$know_scope)->get_status()===403,'PLA-014 knowledge snapshot owner boundary');wp_set_current_user($owner);
    PLA_Core::update($know,PLA_Core::get($know)['data'],'archived');
    PLA_Core::update($know_company,PLA_Core::get($know_company)['data'],'archived');
    // Automatic knowledge sync is opt-in, preserves intermediate versions, and rotates after failure.
    $prior_refresh=PLA_Core::config()['google_refresh']??null;
    PLA_Core::put_secret('google_refresh','knowledge-fixture-refresh');
    $auto=PLA_Core::create('memory',$project,'Knowledge automatic fixture',['version'=>1,'content'=>'First revision','share_ai'=>false]);
    $auto_route='/knowledge-snapshots/'.$auto;$auto_scope=['project'=>$project,'enterprise'=>0];
    $auto_head=ok(request('GET',$auto_route,[],$auto_scope));
    $auto_start=$upload_attempts;
    verify(!$auto_head['auto_sync']['enabled']&&!PLA_Advanced::knowledge_sync_tick()&&$upload_attempts===$auto_start,'PLA-006 auto sync off by default');
    $auto_enable=$auto_scope+['action'=>'policy','head_digest'=>$auto_head['current']['digest'],'revision'=>0,'enabled'=>true,'confirm'=>true];
    verify(request('POST',$auto_route,array_replace($auto_enable,['confirm'=>false]))->get_status()===403&&
        request('POST',$auto_route,array_replace($auto_enable,['project'=>$foreign_project]))->get_status()===404,
        'PLA-006 auto sync requires explicit scoped owner confirmation');
    $auto_policy=ok(request('POST',$auto_route,$auto_enable));
    verify($auto_policy['enabled']&&$auto_policy['next_version']===1&&!isset($auto_policy['connection'])&&$upload_attempts===$auto_start&&
        request('POST',$auto_route,$auto_enable)->get_status()===409,'PLA-006 durable auto grant, no token disclosure, rejects stale policy revision');
    for($v=1;$v<=2;$v++)ok(request('POST','/records',['kind'=>'memory','id'=>$auto,'project'=>$project,'version'=>$v,'title'=>'Knowledge automatic fixture','content'=>'Revision '.($v+1),'share_ai'=>false]));
    $auto_other=PLA_Core::create('memory',$enterprise,'Other automatic fixture',['version'=>1,'content'=>'Independent company source','share_ai'=>false]);
    $auto_other_route='/knowledge-snapshots/'.$auto_other;$auto_other_scope=['project'=>0,'enterprise'=>$enterprise];
    $auto_other_head=ok(request('GET',$auto_other_route,[],$auto_other_scope))['current'];
    ok(request('POST',$auto_other_route,$auto_other_scope+['action'=>'policy','head_digest'=>$auto_other_head['digest'],'revision'=>0,'enabled'=>true,'confirm'=>true]));
    update_option('pla_knowledge_sync_cursor',0,false);$drive_mode='offline';
    verify(PLA_Advanced::knowledge_sync_tick()&&ok(request('GET',$auto_route,[],$auto_scope))['auto_sync']['next_version']===1&&
        ok(request('GET',$auto_route,[],$auto_scope))['auto_sync']['last_status']==='retry'&&$upload_attempts===$auto_start,
        'PLA-006 outage keeps exact earliest unsynced version queued');
    $drive_mode='online';
    verify(PLA_Advanced::knowledge_sync_tick()&&ok(request('GET',$auto_other_route,[],$auto_other_scope))['auto_sync']['next_version']===2,
        'PLA-006 failing record does not starve another enterprise-scoped backup');
    for($v=1;$v<=3;$v++){update_option('pla_knowledge_sync_cursor',0,false);verify(PLA_Advanced::knowledge_sync_tick(),'PLA-006 automatic worker archives revision '.$v);}
    $auto_list=ok(request('GET',$auto_route,[],$auto_scope));
    verify($auto_list['auto_sync']['next_version']===4&&array_column(array_column($auto_list['items'],'data'),'version')===[3,2,1]&&
        $upload_attempts===$auto_start+4,'PLA-006 automatic sync verifies every intervening revision exactly once');
    $auto_contents=[];foreach($auto_list['items'] as $n)$auto_contents[]=json_decode($drive_files[$n['data']['drive_id']],true)['content'];
    verify($auto_contents===['Revision 3','Revision 2','First revision']&&!PLA_Core::get($auto)['data']['share_ai'],
        'PLA-006 immutable original versions without silently granting AI access');
    update_option('pla_knowledge_sync_cursor',0,false);verify(!PLA_Advanced::knowledge_sync_tick()&&$upload_attempts===$auto_start+4,'PLA-006 caught-up policies make no remote upload');
    ok(request('POST','/records',['kind'=>'memory','id'=>$auto,'project'=>$project,'version'=>3,'title'=>'Knowledge automatic fixture','content'=>'Never exported revision','share_ai'=>false]));
    PLA_Core::put_secret('google_refresh','different-drive-fixture');
    update_option('pla_knowledge_sync_cursor',0,false);
    verify(!PLA_Advanced::knowledge_sync_tick()&&!ok(request('GET',$auto_route,[],$auto_scope))['auto_sync']['connection_valid']&&$upload_attempts===$auto_start+4,
        'PLA-014 changed Drive connection invalidates automatic grant');
    PLA_Core::put_secret('google_refresh','knowledge-fixture-refresh');
    $auto_now=ok(request('GET',$auto_route,[],$auto_scope));
    $auto_disable=$auto_scope+['action'=>'policy','head_digest'=>$auto_now['current']['digest'],'revision'=>$auto_now['auto_sync']['revision'],'enabled'=>false,'confirm'=>true];
    ok(request('POST',$auto_route,$auto_disable));update_option('pla_knowledge_sync_cursor',0,false);
    verify(!PLA_Advanced::knowledge_sync_tick()&&$upload_attempts===$auto_start+4&&count(ok(request('GET',$auto_route,[],$auto_scope))['items'])===3,
        'PLA-014 revocation stops new writes and retains existing backups');
    wp_set_current_user($other);verify(request('POST',$auto_route,$auto_disable)->get_status()===403,'PLA-014 auto sync grant owner only');wp_set_current_user($owner);
    PLA_Core::update($auto,PLA_Core::get($auto)['data'],'archived');
    PLA_Core::update($auto_other,PLA_Core::get($auto_other)['data'],'archived');
    $cfg_restore=PLA_Core::config();if($prior_refresh===null)unset($cfg_restore['google_refresh']);else $cfg_restore['google_refresh']=$prior_refresh;
    update_option('pla_config',$cfg_restore,false);delete_option('pla_knowledge_sync_cursor');
    remove_filter('pre_http_request',$know_fixture,21);
    $content = "{ \"unit\": \"verified\" }\n";
    $artifact = ok(request('POST','/artifact',['project'=>$project,'title'=>'Verified data','format'=>'json','content'=>$content]));
    $artifact_id = $artifact['id'];
    $read = ok(request('GET','/artifact/'.$artifact_id));
    verify($read['content'] === $content && $read['verified'], 'PLA-009 download preserves exact Drive bytes and checks checksum');
    $edit_artifact = ['project'=>$project,'id'=>$artifact_id,'title'=>'Verified data','format'=>'json','content'=>'{"unit":"updated"}','base_version'=>1];
    verify(ok(request('POST','/artifact',$edit_artifact))['data']['version'] === 2, 'PLA-009 creates a verified next artifact version');
    verify(request('POST','/artifact',$edit_artifact)->get_status() === 409, 'PLA-009 stale artifact writes are rejected');
    verify(ok(request('GET','/artifact/'.$artifact_id,[],['version'=>1]))['content'] === $content, 'PLA-009 old immutable version remains readable');
    $branched = ok(request('POST','/artifact',array_replace($edit_artifact,['action'=>'branch','base_version'=>2,'source_version'=>1,'content'=>$content])));
    verify($branched['id'] !== $artifact_id && $branched['data']['branched_from'] === ['artifact'=>$artifact_id,'version'=>1], 'PLA-009 branch keeps original version and provenance');
    verify(request('POST','/artifact',['project'=>$project,'title'=>'Invalid','format'=>'json','content'=>'broken'])->get_status() === 422, 'PLA-009 invalid JSON is not written to Drive');
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><g id="layout" data-pla-layer-name="Layout">'
        . '<image href="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO9B0AsAAAAASUVORK5CYII="/></g></svg>';
    $design = ok(request('POST','/artifact',['project'=>$project,'title'=>'SVG design','format'=>'svg','content'=>$svg]));
    verify(ok(request('GET','/artifact/'.$design['id']))['content']===$svg,
        'PLA-009 editable SVG round-trips with the original embedded raster bytes');
    verify(request('POST','/artifact',['project'=>$project,'title'=>'Invalid SVG','format'=>'svg','content'=>'<!DOCTYPE svg>'.$svg])->get_status()===422,
        'PLA-009 SVG declarations cannot reach the artifact store');
    $raster = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO9B0AsAAAAASUVORK5CYII=', true);
    $metadata = PLA_Brand_Images::inspect($raster, 'image/png');
    $drive_files['brand-image-fixture'] = $raster;
    $brand_image = PLA_Core::create('file',$project,'Brand photo',$metadata + [
        'drive_id'=>'brand-image-fixture','mime'=>'image/png','category'=>'brand',
    ]);
    $brand_data = ok(request('GET','/brand-image/'.$brand_image,[],['project'=>$project]));
    verify(base64_decode($brand_data['base64'], true)===$raster && $brand_data['width']===1 && $brand_data['height']===1,
        'PLA-009 scoped brand asset returns checksum-verified original raster bytes and dimensions');
    verify(request('GET','/brand-image/'.$brand_image,[],['project'=>$sibling])->get_status()===404 &&
        request('GET','/brand-image/'.$brand_image,[],['project'=>$foreign_project])->get_status()===404,
        'PLA-007 brand image endpoint rejects sibling and foreign projects');
    verify(is_wp_error(PLA_Brand_Images::inspect($raster,'image/webp')), 'PLA-014 branded image MIME mismatch rejected');
    $catalog_args=['project'=>$project,'title'=>'Canonical logo','file'=>$brand_image,'version'=>0,'reason'=>'Initial original','confirm'=>true];
    $catalog=ok(request('POST','/brand-catalog',$catalog_args));
    verify($catalog['data']['version']===1 && $catalog['data']['versions'][0]['sha256']===$metadata['sha256'] &&
        !isset($catalog['data']['versions'][0]['base64']), 'PLA-007 brand catalog pins verified original without storing bytes');
    $restore_args=['project'=>$project,'id'=>$catalog['id'],'version'=>1,'restore'=>1,'reason'=>'Restore original','confirm'=>true];
    $restored_brand=ok(request('POST','/brand-catalog',$restore_args));
    verify($restored_brand['data']['version']===2 && $restored_brand['data']['versions'][0]===$catalog['data']['versions'][0] &&
        $restored_brand['data']['versions'][1]['restored_from']===1 && request('POST','/brand-catalog',$restore_args)->get_status()===409,
        'PLA-007 brand restoration appends immutable history and rejects stale writes');
    verify(request('POST','/brand-catalog',array_replace($catalog_args,['project'=>$sibling]))->get_status()===404 &&
        request('POST','/brand-catalog',array_replace($catalog_args,['confirm'=>false]))->get_status()===422 &&
        ok(request('GET','/brand-catalog',[],['project'=>$sibling]))['items']===[],
        'PLA-007 brand catalog enforces scope and explicit confirmation');
    $version_route='/brand-catalog/'.$catalog['id'].'/version/';
    $first_brand=ok(request('GET',$version_route.'1',[],['project'=>$project]));
    $second_brand=ok(request('GET',$version_route.'2',[],['project'=>$project]));
    verify($first_brand['version']===1 && $first_brand['catalog']===$catalog['id'] &&
        $first_brand['file']===$brand_image && base64_decode($first_brand['base64'],true)===$raster &&
        $first_brand['sha256']===$metadata['sha256'] && $second_brand['restored_from']===1,
        'PLA-007 catalog version read verifies immutable original and preserves provenance');
    verify(request('GET',$version_route.'3',[],['project'=>$project])->get_status()===404 &&
        request('GET',$version_route.'0',[],['project'=>$project])->get_status()===404 &&
        request('GET',$version_route.'1',[],['project'=>$sibling])->get_status()===404 &&
        request('GET',$version_route.'1',[],['project'=>$foreign_project])->get_status()===404,
        'PLA-007 version reads reject nonexistent versions and cross-project access');
    // Even a valid current source cannot substitute a different historical checksum.
    $catalog_data=$restored_brand['data'];
    $mismatching=$catalog_data;
    $mismatching['versions'][0]['sha256']=str_repeat('0',64);
    PLA_Core::update($catalog['id'],$mismatching);
    verify(request('GET',$version_route.'1',[],['project'=>$project])->get_status()===409,
        'PLA-007 current valid original cannot replace an immutable historical checksum');
    PLA_Core::update($catalog['id'],$catalog_data);
    wp_set_current_user($other);
    verify(request('GET',$version_route.'1',[],['project'=>$project])->get_status()===403,
        'PLA-014 brand version read owner boundary');
    verify(request('GET','/brand-catalog',[],['project'=>$project])->get_status()===403, 'PLA-014 catalog owner boundary');
    wp_set_current_user($owner);
    $conflict_title='Review conflict '.$unique;
    $conflict_one=PLA_Core::create('decision',$project,$conflict_title,['content'=>'Keep original A','version'=>1]);
    $conflict_two=PLA_Core::create('requirement',$project,strtoupper($conflict_title),['content'=>'Use alternate B','version'=>2,'locked'=>true]);
    PLA_Core::create('memory',$sibling,$conflict_title,['content'=>'Unrelated private project','version'=>1]);
    PLA_Core::create('skill',$project,$conflict_title,['content'=>'Archived choice','version'=>1],'archived');
    $signals=ok(request('GET','/knowledge-conflicts',[],['project'=>$project]));
    $matched=array_values(array_filter($signals['groups'],fn($g)=>strtolower($g['title'])===strtolower($conflict_title)));
    verify(count($matched)===1 && count($matched[0]['records'])===2 && array_column($matched[0]['records'],'id')===[$conflict_one,$conflict_two],
        'PLA-007 conflicting text signals exclude sibling and archived records, include locked requirement');
    PLA_Core::update($conflict_two,['content'=>'Keep original A','version'=>3,'locked'=>true]);
    $resolved_signals=ok(request('GET','/knowledge-conflicts',[],['project'=>$project]));
    verify(!array_filter($resolved_signals['groups'],fn($g)=>strtolower($g['title'])===strtolower($conflict_title)), 'PLA-007 identical normalized content clears signal');
    PLA_Core::update($conflict_one,['content'=>'Keep original A','version'=>1],'archived');
    PLA_Core::update($conflict_two,['content'=>'Keep original A','version'=>3,'locked'=>true],'archived');
    $field_name='Brand code '.$unique;
    $field_one=PLA_Core::create('requirement',$project,'Locked policy A',['content'=>"Policy note\n".$field_name.': ABC','version'=>7,'locked'=>true]);
    $field_two=PLA_Core::create('memory',$enterprise,'Company record B',['content'=>strtoupper($field_name).' = abc','version'=>2]);
    PLA_Core::create('decision',$sibling,'Sibling data',['content'=>$field_name.': unrelated','version'=>1]);
    PLA_Core::create('skill',$project,'Archived data',['content'=>$field_name.': obsolete','version'=>1],'archived');
    $field_result=ok(request('GET','/knowledge-conflicts',[],['project'=>$project]));
    $field_matches=array_values(array_filter($field_result['field_groups'],fn($g)=>$g['field']===strtolower($field_name)));
    verify($field_result['authority']==='advisory_only' && count($field_matches)===1 &&
        array_column($field_matches[0]['records'],'id')===[$field_one,$field_two] &&
        $field_matches[0]['records'][0]['line']===2 && $field_matches[0]['records'][0]['locked'] &&
        $field_matches[0]['records'][1]['scope']==='enterprise' &&
        $field_matches[0]['records'][1]['excerpt']===strtoupper($field_name).' = abc',
        'PLA-007 cross-title field conflicts retain case-sensitive exact evidence and scope');
    PLA_Core::update($field_two,['content'=>$field_name.' = ABC','version'=>3]);
    $field_clear=ok(request('GET','/knowledge-conflicts',[],['project'=>$project]));
    verify(!array_filter($field_clear['field_groups'],fn($g)=>$g['field']===strtolower($field_name)),
        'PLA-007 matching field values clear signal without mutation');
    PLA_Core::update($field_one,['content'=>$field_name.': ABC','version'=>7,'locked'=>true],'archived');
    PLA_Core::update($field_two,['content'=>$field_name.' = ABC','version'=>3],'archived');
    // Media manifests reference strictly scoped, verified brand metadata; never store media bytes.
    $manifest=['schema'=>1,'ratio'=>'16:9','clips'=>[['file'=>$brand_image,'sha256'=>$metadata['sha256'],'seconds'=>2,'caption'=>'Ảnh gốc','transition'=>'fade']]];
    $media_args=['project'=>$project,'title'=>'Media timeline','format'=>'media','content'=>wp_json_encode($manifest)];
    $media=ok(request('POST','/artifact',$media_args));
    $media_read=ok(request('GET','/artifact/'.$media['id']));
    verify($media_read['verified'] && $media_read['format']==='media' && json_decode($media_read['content'],true)===$manifest,
        'PLA-009 Media timeline verified Drive manifest round-trip');
    $wrong=$manifest;$wrong['clips'][0]['sha256']=str_repeat('a',64);
    verify(request('POST','/artifact',array_replace($media_args,['content'=>wp_json_encode($wrong)]))->get_status()===409,
        'PLA-009 timeline rejects a different source checksum');
    verify(request('POST','/artifact',array_replace($media_args,['project'=>$sibling]))->get_status()===404,
        'PLA-009 timeline rejects brand references outside its project');
    $wrong=$manifest;$wrong['clips'][0]['seconds']=100;
    verify(request('POST','/artifact',array_replace($media_args,['content'=>wp_json_encode($wrong)]))->get_status()===422,
        'PLA-009 timeline rejects unsafe duration');
    $wrong=$manifest;$wrong['clips'][0]['base64']='not allowed';
    verify(request('POST','/artifact',array_replace($media_args,['content'=>wp_json_encode($wrong)]))->get_status()===422,
        'PLA-009 timeline rejects embedded media payloads');
    $manifest['clips'][0]['seconds']=3;
    $update_media=array_replace($media_args,['id'=>$media['id'],'base_version'=>1,'content'=>wp_json_encode($manifest)]);
    verify(ok(request('POST','/artifact',$update_media))['data']['version']===2 &&
        request('POST','/artifact',$update_media)->get_status()===409,
        'PLA-009 timeline version writes reject stale base version');
    verify(json_decode(ok(request('GET','/artifact/'.$media['id'],[],['version'=>1]))['content'],true)['clips'][0]['seconds']===2,
        'PLA-009 media history remains immutable');
    verify(request('POST','/artifact',array_replace($update_media,['format'=>'json','base_version'=>2]))->get_status()===422,
        'PLA-009 dedicated timeline type cannot be downgraded to generic JSON');
    $drive_files['brand-image-fixture'] .= 'changed';
    verify(request('GET','/brand-image/'.$brand_image,[],['project'=>$project])->get_status()===502,
        'PLA-009 changed raster bytes rejected before SVG insertion');
    verify(request('GET',$version_route.'1',[],['project'=>$project])->get_status()===502,
        'PLA-007 catalog history refuses altered Drive bytes before download');
    verify(request('POST','/brand-catalog',array_replace($restore_args,['version'=>2]))->get_status()===502 &&
        ok(request('GET','/brand-catalog',[],['project'=>$project]))['items'][0]['data']['version']===2,
        'PLA-007 altered original cannot activate or replace a catalog version');
    // Native Google office content is verified by reading it back, not by HTTP write success alone.
    $office_kind='docs';$office_expected='Tài liệu tiếng Việt';
    $office_writes=0;$office_mode='normal';$office_payload=[];$sheet_resize=null;
    $office_mock=function($pre,$args,$url)use(&$office_kind,&$office_expected,&$office_writes,&$office_mode,&$office_payload,&$sheet_resize){
        if(!preg_match('~^https://(docs|sheets|slides)\.googleapis\.com/~',$url))return $pre;
        $reply=fn($data)=>['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode($data)];
        if($office_kind==='sheets'&&str_contains($url,'?fields=sheets('))
            return $reply(['sheets'=>[['properties'=>['sheetId'=>123,'index'=>0,'sheetType'=>'GRID','gridProperties'=>['rowCount'=>1000,'columnCount'=>26]]]]]);
        if($office_kind==='sheets'&&str_ends_with($url,':batchUpdate')){
            $sheet_resize=json_decode($args['body'],true);
            return $reply(['replies'=>[]]);
        }
        if($args['method']!=='GET'){
            $office_writes++;$office_payload=json_decode($args['body'],true);
            if($office_mode==='timeout')return new WP_Error('http_request_failed','Write committed before timeout');
            return $reply(['replies'=>[]]);
        }
        if($office_kind==='docs')return $reply(['body'=>['content'=>[['paragraph'=>['elements'=>[['textRun'=>['content'=>($office_mode==='mismatch'?'Wrong text':$office_expected)."\n"]]]]]]]]);
        if($office_kind==='sheets')return $reply(['values'=>$office_expected]);
        $slides=[];
        foreach($office_expected as $i=>$slide){
            $sid='pla_slide_'.($i+1);$elements=[];
            foreach(['title','body'] as $k)$elements[]=['objectId'=>$sid.'_'.$k,'shape'=>['text'=>['textElements'=>[['textRun'=>['content'=>$slide[$k]."\n"]]]]]];
            $slides[]=['objectId'=>$sid,'pageElements'=>$elements];
        }
        return $reply(['slides'=>$slides]);
    };
    add_filter('pre_http_request',$office_mock,11,3);
    $office_input=['project'=>$project,'title'=>'Office fixture','kind'=>'docs','content'=>$office_expected,'request_key'=>wp_generate_uuid4()];
    $native=ok(request('POST','/office',$office_input));
    verify($native['status']==='verified'&&$office_writes===1,'PLA-009 Docs text verified by readback');
    verify(ok(request('POST','/office',$office_input))['file']===$native['file']&&$office_writes===1,'PLA-009 native office request replay does not duplicate file');
    verify(request('POST','/office',array_replace($office_input,['content'=>'Changed']))->get_status()===409,'PLA-009 native office idempotency rejects different content');
    $office_mode='timeout';
    verify(ok(request('POST','/office',array_replace($office_input,['request_key'=>wp_generate_uuid4()])))['status']==='verified','PLA-009 ambiguous Docs write reconciled without repeating insertText');
    $office_mode='mismatch';
    verify(ok(request('POST','/office',array_replace($office_input,['request_key'=>wp_generate_uuid4()])))['status']==='needs_review','PLA-009 successful HTTP write with wrong content remains unverified');
    $office_mode='normal';$office_kind='sheets';$office_expected=[['Tên',0,false,'=1+1'],['Dữ liệu',12.5]];
    $sheet=ok(request('POST','/office',['project'=>$project,'kind'=>'sheets','title'=>'Sheet fixture','content'=>wp_json_encode($office_expected),'request_key'=>wp_generate_uuid4()]));
    verify($sheet['status']==='verified'&&$office_payload['values'][0][3]==='=1+1','PLA-009 Sheets verifies RAW text and numeric/boolean cells');
    verify($sheet_resize['requests'][0]['updateSheetProperties']['properties']['gridProperties']['columnCount']===30&&PLA_Core::get($sheet['file'])['data']['sheet_id']===123,'PLA-009 expands default sheet grid and records verified tab ID');
    $office_kind='slides';$office_expected=[['title'=>'Tiêu đề','body'=>'Nội dung'],['title'=>'Slide 2','body'=>'']];
    $slide=ok(request('POST','/office',['project'=>$project,'kind'=>'slides','title'=>'Slides fixture','content'=>wp_json_encode($office_expected),'request_key'=>wp_generate_uuid4()]));
    verify($slide['status']==='verified'&&count($office_payload['requests'])===5,'PLA-009 Slides verifies slide count and exact placeholder text');
    $before_office=$office_writes;
    verify(request('POST','/office',['project'=>$project,'kind'=>'slides','title'=>'Oversized','content'=>wp_json_encode(array_fill(0,31,$office_expected[0]))])->get_status()===422&&$office_writes===$before_office,'PLA-009 rejects oversized slide count before remote writes');
    $office_kind='docs';$office_expected='Tài liệu tiếng Việt';$office_mode='mismatch';
    verify(ok(request('POST','/office/'.$native['file'].'/recheck',['project'=>$project]))['status']==='needs_review','PLA-009 external Docs change detected on recheck');
    verify(request('POST','/office/'.$native['file'].'/recheck',['project'=>$foreign_project])->get_status()===404,'PLA-009 native office recheck cannot cross project scope');
    $office_mode='normal';
    verify(ok(request('POST','/office/'.$native['file'].'/recheck',['project'=>$project]))['status']==='verified','PLA-009 native office recheck does not rewrite document');
    remove_filter('pre_http_request',$office_mock,11);
    $restore_input=['project'=>$project,'version'=>1,'base_version'=>2,'confirm'=>true];
    verify(request('POST','/artifact/'.$artifact_id.'/restore',array_replace($restore_input,['project'=>$foreign_project]))->get_status()===404,'PLA-009 restore rejects wrong project');
    $restored=ok(request('POST','/artifact/'.$artifact_id.'/restore',$restore_input));
    verify($restored['data']['version']===3&&$restored['data']['restored_from']===1&&ok(request('GET','/artifact/'.$artifact_id))['content']===$content,'PLA-009 restore creates checksum-verified new revision');
    verify(ok(request('GET','/artifact/'.$artifact_id,[],['version'=>2]))['content']==='{"unit":"updated"}','PLA-009 restoration keeps prior head intact');
    verify(request('POST','/artifact/'.$artifact_id.'/restore',$restore_input)->get_status()===409,'PLA-009 stale restore cannot overwrite newer revision');
    $previous_uploads=$upload_attempts;
    verify(request('POST','/artifact',array_replace($edit_artifact,['base_version'=>3,'action'=>'branch','source_version'=>999]))->get_status()===404&&$upload_attempts===$previous_uploads,'PLA-009 invalid branch source rejected before Drive upload');
    // Resource lifecycle: metadata transitions preserve Drive bytes and invalidate stale edit forms.
    $lifecycle_lookup=function($kind,$id,$state='active')use($project){
        $result=ok(request('GET','/resource-lifecycle',[],['project'=>$project,'kind'=>$kind,'state'=>$state]));
        return current(array_filter($result['items'],fn($item)=>$item['id']===$id));
    };
    $artifact_life=$lifecycle_lookup('artifact',$branched['id']);
    $arch_args=['project'=>$project,'state'=>'archived','reason'=>'Preserve old product','digest'=>$artifact_life['digest'],'confirm'=>true];
    verify(request('POST','/resource-lifecycle/'.$branched['id'],array_replace($arch_args,['project'=>$sibling]))->get_status()===404 &&
        request('POST','/resource-lifecycle/'.$branched['id'],array_replace($arch_args,['confirm'=>false]))->get_status()===422,
        'PLA-001 resource archive is scoped and explicitly confirmed');
    $uploads_before_archive=$upload_attempts;
    $archived_art=ok(request('POST','/resource-lifecycle/'.$branched['id'],$arch_args));
    verify($archived_art['state']==='archived' && $archived_art['lifecycle_revision']===1 && !$lifecycle_lookup('artifact',$branched['id']) &&
        request('GET','/artifact/'.$branched['id'])->get_status()===404 &&
        is_wp_error(PLA_Objective_Artifacts::pin($project,['artifact'=>$branched['id'],'version'=>1,'sha256'=>$branched['data']['sha256']])),
        'PLA-001 archived artifact not readable or available to handoff');
    $stale_edit=['project'=>$project,'id'=>$branched['id'],'title'=>'Stale edit','format'=>'json','content'=>'{"stale":true}','base_version'=>1];
    verify(request('POST','/artifact',$stale_edit)->get_status()===404 && $upload_attempts===$uploads_before_archive,
        'PLA-001 archived artifact cannot save or upload new data');
    $restore_life=array_replace($arch_args,['state'=>'active','digest'=>$archived_art['digest'],'reason'=>'Restore product']);
    $live_art=ok(request('POST','/resource-lifecycle/'.$branched['id'],$restore_life));
    verify($live_art['lifecycle_revision']===2 && request('POST','/artifact',$stale_edit)->get_status()===409 &&
        request('POST','/resource-lifecycle/'.$branched['id'],$arch_args)->get_status()===409 &&
        ok(request('GET','/artifact/'.$branched['id']))['verified'] && $upload_attempts===$uploads_before_archive,
        'PLA-001 restore preserves exact bytes and stale pre-archive forms cannot overwrite');
    $brand_asset_life=$lifecycle_lookup('brand_asset',$catalog['id']);
    $archive_brand=ok(request('POST','/resource-lifecycle/'.$catalog['id'],array_replace($arch_args,['digest'=>$brand_asset_life['digest']])));
    verify(!array_filter(ok(request('GET','/brand-catalog',[],['project'=>$project]))['items'],fn($a)=>$a['id']===$catalog['id']),
        'PLA-001 archived brand item excluded from active catalog');
    verify(request('GET',$version_route.'1',[],['project'=>$project])->get_status()===404,
        'PLA-001 archived catalog version cannot be read');
    ok(request('POST','/resource-lifecycle/'.$catalog['id'],array_replace($restore_life,['digest'=>$archive_brand['digest']])));
    verify(PLA_Core::get($catalog['id'])['data']['versions']===$restored_brand['data']['versions'],
        'PLA-001 restored brand catalog preserves version history');
    $brand_file_life=$lifecycle_lookup('file',$brand_image);
    $archive_file=ok(request('POST','/resource-lifecycle/'.$brand_image,array_replace($arch_args,['digest'=>$brand_file_life['digest']])));
    verify(request('GET','/brand-image/'.$brand_image,[],['project'=>$project])->get_status()===404,
        'PLA-001 archived image cannot be inserted');
    verify(request('GET',$version_route.'1',[],['project'=>$project])->get_status()===404,
        'PLA-001 archived original blocks historical brand download');
    ok(request('POST','/resource-lifecycle/'.$brand_image,array_replace($restore_life,['digest'=>$archive_file['digest']])));
    verify(request('GET','/brand-image/'.$brand_image,[],['project'=>$project])->get_status()===502,
        'PLA-001 restoring metadata does not certify altered Drive bytes');
    wp_set_current_user($other);
    verify(request('GET','/resource-lifecycle',[],['project'=>$project,'kind'=>'file'])->get_status()===403,'PLA-014 resource inventory owner only');
    wp_set_current_user($owner);
    // Drive-primary old conversation segments: verify remote and local bytes before explicit eviction.
    $archive_conv=ok(request('POST','/conversation',['project'=>$project]))['id'];
    for($i=0;$i<142;$i++) PLA_Core::message($archive_conv,$i%2===0?'user':'assistant','Archive fixture '.$i,'test/archive');
    $archive_rows=PLA_Core::hist($archive_conv,200);
    $older=array_slice($archive_rows,0,40);
    $archive_last=(int)end($older)['id'];
    $archive_payload=wp_json_encode(['format'=>'projifylab.conversation.v1','conversation'=>$archive_conv,'project'=>$project,'enterprise'=>$enterprise,
        'previous'=>0,'last'=>$archive_last,'messages'=>$older],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $drive_files['old-archive-fixture']=$archive_payload;
    $archive_hash=hash('sha256',$archive_payload);
    $archive_segment=PLA_Core::create('memory_segment',$archive_conv,'Archive retention fixture',['previous'=>0,'last'=>$archive_last,'drive_id'=>'old-archive-fixture',
        'sha256'=>$archive_hash,'verified_at'=>gmdate('c')],'active');
    $archive_node=PLA_Core::get($archive_conv);$archive_meta=$archive_node['data'];$archive_meta['drive_cursor']=$archive_last;$archive_meta['sync_pending']=true;
    PLA_Core::update($archive_conv,$archive_meta);
    $archive_input=['segment'=>$archive_segment,'sha256'=>$archive_hash,'confirm'=>true];
    $read_archive=ok(request('GET','/memory-archive/'.$archive_conv,[],['segment'=>$archive_segment]));
    verify($read_archive['messages']===$older&&count(PLA_Core::hist($archive_conv,200))===142,'PLA-006 remote archive read does not rehydrate or change local rows');
    verify(request('GET','/memory-archive/'.$foreign_conversation,[],['segment'=>$archive_segment])->get_status()===404,'PLA-006 archived read is scoped');
    verify(request('POST','/memory-compact/'.$archive_conv,array_replace($archive_input,['confirm'=>false]))->get_status()===422,'PLA-006 eviction needs explicit owner confirmation');
    $drive_mode='offline';
    verify(request('POST','/memory-compact/'.$archive_conv,$archive_input)->is_error()&&count(PLA_Core::hist($archive_conv,200))===142,'PLA-006 Drive outage prevents deletion');
    $drive_mode='online';
    $drive_files['old-archive-fixture'].='corruption';
    verify(request('POST','/memory-compact/'.$archive_conv,$archive_input)->is_error()&&count(PLA_Core::hist($archive_conv,200))===142,'PLA-006 remote corruption prevents deletion');
    $drive_files['old-archive-fixture']=$archive_payload;
    $wpdb->update(PLA_Core::messages(),['content'=>'Local modification'],['id'=>(int)$older[0]['id']]);
    verify(request('POST','/memory-compact/'.$archive_conv,$archive_input)->get_status()===409&&count(PLA_Core::hist($archive_conv,200))===142,'PLA-006 local mismatch prevents deletion');
    $wpdb->update(PLA_Core::messages(),['content'=>$older[0]['content']],['id'=>(int)$older[0]['id']]);
    $compacted=ok(request('POST','/memory-compact/'.$archive_conv,$archive_input));
    verify($compacted['removed']===40&&PLA_Core::hist($archive_conv,200)===array_slice($archive_rows,40),'PLA-006 compaction preserves all 102 recent messages');
    verify(ok(request('POST','/memory-compact/'.$archive_conv,$archive_input))['removed']===0,'PLA-006 repeated compaction is idempotent');
    verify(ok(request('GET','/memory-archive/'.$archive_conv,[],['segment'=>$archive_segment]))['messages']===$older,'PLA-006 archived content stays readable without MySQL copy');
    verify(ok(request('POST','/memory-segments/'.$archive_conv,['segment'=>$archive_segment]))['restored']===40&&PLA_Core::hist($archive_conv,200)===$archive_rows,'PLA-006 restore after compaction preserves all exact rows');
    // Explicit Drive context: no rehydration, no cross-conversation selection, no silent fallback.
    ok(request('POST','/advanced-settings',['mode'=>'quick','daily_calls'=>1000,'embedding_model'=>'']));
    $http_mode='success';
    $ref=['segment'=>$archive_segment,'sha256'=>$archive_hash,'confirm'=>true];
    $archive_chat=['conversation'=>$archive_conv,'text'=>'Archive fixture 39','request_key'=>wp_generate_uuid4(),'archive_reference'=>$ref];
    verify(request('POST','/chat',array_replace($archive_chat,['archive_reference'=>array_replace($ref,['confirm'=>false])]))->get_status()===422,'PLA-006 archived AI context requires explicit consent');
    verify(request('POST','/chat',array_replace($archive_chat,['conversation'=>$conversation]))->get_status()===404,'PLA-014 archived AI context cannot cross conversation');
    ok(request('POST','/memory-compact/'.$archive_conv,$archive_input));
    $archive_task=ok(request('POST','/chat',$archive_chat))['task'];$before_calls=$calls;
    verify(request('POST','/chat',array_replace($archive_chat,['archive_reference'=>null]))->get_status()===409,'PLA-008 archive reference is part of request identity');
    PLA_Core::run($archive_task);
    verify(PLA_Core::get($archive_task)['state']==='queued'&&$calls===$before_calls,'PLA-006 archive read is separate checkpoint before AI call');
    PLA_Core::run($archive_task);
    $archive_result=PLA_Core::get($archive_task);
    verify($calls===$before_calls+1&&count($completion['context']['archive_history']??[])===6&&$archive_result['data']['archive_context']['count']===6,'PLA-006 bounded archived context reaches AI with source references');
    verify(!str_contains(wp_json_encode($archive_result['data']),'Archive fixture 38')&&get_transient(PLA_Memory_Store::cache_key($archive_task))===false,'PLA-006 excerpts not persisted in task payload after completion');
    verify(ok(request('POST','/memory-segments/'.$archive_conv,['segment'=>$archive_segment]))['restored']===40,'PLA-006 archive retrieval never restores original local rows');
    $cancel_archive=ok(request('POST','/chat',array_replace($archive_chat,['text'=>'Cancel prepared archive','request_key'=>wp_generate_uuid4()])))['task'];
    PLA_Core::run($cancel_archive);
    verify(is_array(get_transient(PLA_Memory_Store::cache_key($cancel_archive))),'PLA-006 prepared archive cache exists before cancellation');
    ok(request('PATCH','/task/'.$cancel_archive,['action'=>'cancel']));
    verify(get_transient(PLA_Memory_Store::cache_key($cancel_archive))===false,'PLA-006 queued cancellation clears archive cache');
    $revoke_archive=ok(request('POST','/chat',array_replace($archive_chat,['text'=>'Revoke prepared archive','request_key'=>wp_generate_uuid4()])))['task'];
    PLA_Core::run($revoke_archive);$before_calls=$calls;
    ok(request('PATCH','/node/'.$enterprise,['ai_allowed'=>false]));
    PLA_Core::run($revoke_archive);
    verify(PLA_Core::get($revoke_archive)['state']==='failed'&&$calls===$before_calls&&get_transient(PLA_Memory_Store::cache_key($revoke_archive))===false,'PLA-014 revoked consent blocks prepared archive and clears cache');
    ok(request('PATCH','/node/'.$enterprise,['ai_allowed'=>true]));
    $drive_mode='offline';$bad_task=ok(request('POST','/chat',array_replace($archive_chat,['text'=>'Offline archive','request_key'=>wp_generate_uuid4()])))['task'];$before_calls=$calls;
    PLA_Core::run($bad_task);
    verify(PLA_Core::get($bad_task)['state']==='failed'&&$calls===$before_calls,'PLA-006 failed archive verification blocks AI call');
    $drive_mode='online';
    // Remove just the extra test messages to keep subsequent retention fixture unchanged.
    $wpdb->query($wpdb->prepare("DELETE FROM ".PLA_Core::messages()." WHERE conversation=%d AND id>%d",$archive_conv,(int)end($archive_rows)['id']));
    // Too-recent segments cannot be evicted, even if their content is valid.
    $tail=array_slice($archive_rows,40,40);$tail_last=(int)end($tail)['id'];
    $tail_payload=wp_json_encode(['format'=>'projifylab.conversation.v1','conversation'=>$archive_conv,'project'=>$project,'enterprise'=>$enterprise,
        'previous'=>$archive_last,'last'=>$tail_last,'messages'=>$tail],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $drive_files['recent-archive-fixture']=$tail_payload;$tail_hash=hash('sha256',$tail_payload);
    $tail_segment=PLA_Core::create('memory_segment',$archive_conv,'Recent retention fixture',['previous'=>$archive_last,'last'=>$tail_last,'drive_id'=>'recent-archive-fixture',
        'sha256'=>$tail_hash,'verified_at'=>gmdate('c')],'active');
    $archive_meta['drive_cursor']=$tail_last;PLA_Core::update($archive_conv,$archive_meta);
    verify(request('POST','/memory-compact/'.$archive_conv,['segment'=>$tail_segment,'sha256'=>$tail_hash,'confirm'=>true])->get_status()===409&&count(PLA_Core::hist($archive_conv,200))===142,'PLA-006 local retention cannot fall below 100 newer messages');
    // Search a same-project archive from another conversation, bounded to a single remote segment.
    $search_query=['query'=>'ARCHIVE FIXTURE 65','before'=>0];
    $search=ok(request('POST','/memory-search/'.$conversation,$search_query));
    verify($search['status']==='verified'&&$search['segment']===$tail_segment&&$search['conversation']===$archive_conv&&
        $search['match_count']===1&&$search['matches'][0]['excerpt']==='Archive fixture 65'&&$search['next_before']===$tail_segment,
        'PLA-006 project archive search returns exact verified source and case-insensitive excerpt');
    $search_old=ok(request('POST','/memory-search/'.$conversation,['query'=>'Archive fixture 15','before'=>$tail_segment]));
    verify($search_old['segment']===$archive_segment&&$search_old['match_count']===1&&$search_old['sha256']===$archive_hash,
        'PLA-006 archive search cursor advances to older segments without reloading newer ones');
    $foreign_search=ok(request('POST','/memory-search/'.$foreign_conversation,$search_query));
    verify(($foreign_search['conversation']??null)!==$archive_conv&&$foreign_search['segment']!==$tail_segment,'PLA-014 archive search cannot cross enterprises');
    verify(request('POST','/memory-search/'.$conversation,['query'=>'x','before'=>0])->get_status()===422&&
        request('POST','/memory-search/'.$conversation,['query'=>'valid','before'=>-1])->get_status()===422,'PLA-006 archive search validates query and cursor');
    $drive_files['recent-archive-fixture'].='corrupted';
    $unreadable=ok(request('POST','/memory-search/'.$conversation,$search_query));
    verify($unreadable['status']==='unreadable'&&$unreadable['matches']===[]&&$unreadable['next_before']===$tail_segment,'PLA-006 corrupt segment is reported without hiding older results');
    $drive_files['recent-archive-fixture']=$tail_payload;
    $drive_mode='offline';
    $unreadable=ok(request('POST','/memory-search/'.$conversation,$search_query));
    verify($unreadable['status']==='unreadable'&&$unreadable['matches']===[],'PLA-006 archive search exposes provider outage without fabricated matches');
    $drive_mode='online';
    $before_calls=$calls;
    $all_matches=ok(request('POST','/memory-search/'.$conversation,['query'=>'archive fixture','before'=>0]));
    verify($all_matches['match_count']===40&&count($all_matches['matches'])===12&&$calls===$before_calls&&
        count(PLA_Core::hist($archive_conv,200))===142,'PLA-006 search is read-only, bounded and does not invoke AI');
    // Cross-conversation archive attachment requires exact source and same-project consent.
    $archive_target=ok(request('POST','/conversation',['project'=>$project]))['id'];
    $cross_ref=['segment'=>$tail_segment,'source'=>$archive_conv,'sha256'=>$tail_hash,'confirm'=>true];
    $cross_chat=['conversation'=>$archive_target,'text'=>'Archive fixture 65','request_key'=>wp_generate_uuid4(),'archive_reference'=>$cross_ref];
    verify(request('POST','/chat',array_replace($cross_chat,['conversation'=>$foreign_conversation]))->get_status()===404,
        'PLA-014 cross-conversation archived context rejects another enterprise');
    verify(request('POST','/chat',array_replace($cross_chat,['archive_reference'=>array_replace($cross_ref,['source'=>$conversation])]))->get_status()===404,
        'PLA-006 archived context rejects falsely identified source');
    $cross_task=ok(request('POST','/chat',$cross_chat))['task'];$before_calls=$calls;
    PLA_Core::run($cross_task);
    verify(PLA_Core::get($cross_task)['state']==='queued'&&$calls===$before_calls,'PLA-006 cross-conversation archive prepares separate verified checkpoint');
    PLA_Core::run($cross_task);
    $cross_result=PLA_Core::get($cross_task);
    verify($calls===$before_calls+1&&$cross_result['data']['archive_context']['source_conversation']===$archive_conv&&
        $completion['context']['archive_history'][0]['source_conversation']===$archive_conv,
        'PLA-006 cross-conversation archived context preserves exact source provenance');
    $revoked_cross=ok(request('POST','/chat',array_replace($cross_chat,['text'=>'Revoked source','request_key'=>wp_generate_uuid4()])))['task'];
    PLA_Core::run($revoked_cross);$before_calls=$calls;
    $source_meta=PLA_Core::get($archive_conv)['data'];PLA_Core::update($archive_conv,$source_meta,'archived');
    PLA_Core::run($revoked_cross);
    verify(PLA_Core::get($revoked_cross)['state']==='failed'&&$calls===$before_calls&&get_transient(PLA_Memory_Store::cache_key($revoked_cross))===false,
        'PLA-014 source archive revocation invalidates cached cross-conversation context before AI call');
    PLA_Core::update($archive_conv,$source_meta,'active');
    // Automatic project retrieval is opt-in, bounded and never falls back to unrelated messages.
    $auto_ref=['mode'=>'auto','confirm'=>true];
    $auto_chat=['conversation'=>$archive_target,'text'=>'Archive fixture 65','request_key'=>wp_generate_uuid4(),'archive_reference'=>$auto_ref];
    verify(request('POST','/chat',array_replace($auto_chat,['archive_reference'=>['mode'=>'auto','confirm'=>false]]))->get_status()===422,
        'PLA-006 automatic archive context requires explicit consent');
    // Older fixtures intentionally contain invalid Drive bytes and scope. Fail closed
    // rather than silently sharing only the successful subset.
    $corrupt_auto=ok(request('POST','/chat',array_replace($auto_chat,['request_key'=>wp_generate_uuid4()])))['task'];$before_calls=$calls;
    for($step=0;$step<6&&PLA_Core::get($corrupt_auto)['state']==='queued';$step++) PLA_Core::run($corrupt_auto);
    verify(PLA_Core::get($corrupt_auto)['state']==='failed'&&$calls===$before_calls&&
        get_transient(PLA_Memory_Store::cache_key($corrupt_auto))===false,'PLA-006 corrupt or cross-scope archive blocks automatic retrieval');
    foreach([$segment,$wrong_segment] as $bad_segment)PLA_Core::update($bad_segment,PLA_Core::get($bad_segment)['data'],'archived');
    // More than four newer segments: the best exact match lives in the old archive.
    $scan_segments=[];$scan_previous=0;
    $append_scan_segment=function($number)use(&$drive_files,&$scan_previous,&$scan_segments,$archive_target,$project,$enterprise){
        PLA_Core::message($archive_target,'user','Unrelated scan sample '.$number,'test/archive');
        $latest_rows=PLA_Core::hist($archive_target,1);$message=end($latest_rows);
        $last=(int)$message['id'];$file='whole-scan-fixture-'.$number;
        $bytes=wp_json_encode(['format'=>'projifylab.conversation.v1','conversation'=>$archive_target,
            'project'=>$project,'enterprise'=>$enterprise,'previous'=>$scan_previous,'last'=>$last,'messages'=>[$message]],
            JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $drive_files[$file]=$bytes;
        $scan_segments[]=PLA_Core::create('memory_segment',$archive_target,'Whole scan fixture '.$number,
            ['previous'=>$scan_previous,'last'=>$last,'drive_id'=>$file,'sha256'=>hash('sha256',$bytes),'verified_at'=>gmdate('c')],'active');
        $scan_previous=$last;
    };
    for($i=0;$i<5;$i++)$append_scan_segment($i);
    $auto_chat['text']='Archive fixture 15';
    $auto_task=ok(request('POST','/chat',$auto_chat))['task'];$before_calls=$calls;
    verify(request('POST','/chat',array_replace($auto_chat,['archive_reference'=>null]))->get_status()===409,'PLA-008 automatic archive consent is part of request identity');
    PLA_Core::run($auto_task);
    $auto_data=PLA_Core::get($auto_task)['data']['archive_context'];
    verify($calls===$before_calls&&$auto_data['scanned']===1&&$auto_data['pending']===true,'PLA-006 auto retrieval reads one archive per checkpoint');
    verify($auto_data['total']===7&&$auto_data['partial']===true,'PLA-006 full scan reports anchored project coverage');
    $append_scan_segment(5); // New upload must not extend the in-flight scan.
    for($step=0;$step<12&&PLA_Core::get($auto_task)['state']==='queued';$step++) PLA_Core::run($auto_task);
    $auto_result=PLA_Core::get($auto_task);$auto_history=$completion['context']['archive_history']??[];
    verify($calls===$before_calls+1&&$auto_result['data']['archive_context']['scanned']===7&&$auto_result['data']['archive_context']['partial']===false&&count($auto_history)<=6&&
        in_array('archive:'.$archive_segment.':message:'.$older[15]['id'],array_column($auto_history,'ref'),true)&&
        get_transient(PLA_Memory_Store::cache_key($auto_task))===false,'PLA-006 whole scan reaches older exact source beyond four segments and excludes new uploads');
    $no_match=ok(request('POST','/chat',array_replace($auto_chat,['text'=>'zzzxxyyword','request_key'=>wp_generate_uuid4()])))['task'];
    $before_calls=$calls;
    for($step=0;$step<12&&PLA_Core::get($no_match)['state']==='queued';$step++) PLA_Core::run($no_match);
    verify($calls===$before_calls+1&&($completion['context']['archive_history']??null)===[]&&
        PLA_Core::get($no_match)['data']['archive_context']['count']===0,'PLA-006 automatic history never includes unrelated recency fallback');
    $auto_revoked=ok(request('POST','/chat',array_replace($auto_chat,['request_key'=>wp_generate_uuid4()])))['task'];
    PLA_Core::run($auto_revoked);$before_calls=$calls;
    PLA_Core::update($archive_conv,$source_meta,'archived');PLA_Core::run($auto_revoked);
    verify(PLA_Core::get($auto_revoked)['state']==='failed'&&$calls===$before_calls&&
        get_transient(PLA_Memory_Store::cache_key($auto_revoked))===false,'PLA-014 revoked automatic archive source blocks AI');
    PLA_Core::update($archive_conv,$source_meta,'active');
    foreach($scan_segments as $scan_segment)PLA_Core::update($scan_segment,PLA_Core::get($scan_segment)['data'],'archived');
    // Unified archive consent includes current shared knowledge only, not stale
    // versions, private records, or sibling project records.
    $multi_heads=[];
    $multi_fixture=function($parent,$scope,$label,$share,$live_version=1)use(&$multi_heads,&$drive_files,$enterprise){
        $content='quartzbridge directive '.$label.($label==='project'?' SEMANTIC_AUTHORIZED':'');
        $head=PLA_Core::create('memory',$parent,'Multi snapshot '.$label,
            ['version'=>$live_version,'content'=>$content,'source'=>'Fixture','share_ai'=>$share]);
        $current=PLA_Core::get($head);
        $payload=['format'=>'projifylab.knowledge.v1','record'=>$head,'kind'=>'memory','project'=>$scope,'enterprise'=>$enterprise,
            'version'=>1,'title'=>$current['title'],'content'=>$content,'source'=>'Fixture','locked'=>false,'state'=>'active'];
        $raw=wp_json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);$file='multi-fixture-'.$label;
        $drive_files[$file]=$raw;
        $snapshot=PLA_Core::create('knowledge_snapshot',$head,'Knowledge v1',
            ['version'=>1,'project'=>$scope,'enterprise'=>$enterprise,'kind'=>'memory','drive_id'=>$file,
            'sha256'=>hash('sha256',$raw),'verified_at'=>gmdate('c')],'active');
        $multi_heads[]=$head;return [$head,$snapshot,$file];
    };
    [$multi_project,$multi_project_snapshot,$multi_file]=$multi_fixture($project,$project,'project',true);
    [$multi_company,$multi_company_snapshot]=$multi_fixture($enterprise,0,'company',true);
    $multi_fixture($project,$project,'private',false);
    $multi_fixture($project,$project,'stale',true,2);
    $multi_fixture($sibling,$sibling,'sibling',true);
    $multi_input=['conversation'=>$archive_target,'text'=>'quartzbridge directive','request_key'=>wp_generate_uuid4(),
        'archive_reference'=>['mode'=>'auto_all','confirm'=>true]];
    verify(request('POST','/chat',array_replace($multi_input,['archive_reference'=>['mode'=>'auto_all','confirm'=>false]]))->get_status()===422,
        'PLA-006 combined archive requires explicit new consent');
    $multi_task=ok(request('POST','/chat',$multi_input))['task'];$before_calls=$calls;
    PLA_Core::run($multi_task);
    verify(PLA_Core::get($multi_task)['data']['archive_context']['total']===4&&$calls===$before_calls,
        'PLA-006 combined inventory excludes private stale and sibling knowledge plus archived segments');
    for($step=0;$step<8&&PLA_Core::get($multi_task)['state']==='queued';$step++)PLA_Core::run($multi_task);
    $multi_result=PLA_Core::get($multi_task);$multi_context=$completion['context']['archive_history']??[];
    verify($calls===$before_calls+1&&$multi_result['data']['archive_context']['scanned']===4&&count($multi_context)===2&&
        in_array('knowledge:'.$multi_project.'@1:snapshot:'.$multi_project_snapshot,array_column($multi_context,'ref'),true)&&
        in_array('knowledge:'.$multi_company.'@1:snapshot:'.$multi_company_snapshot,array_column($multi_context,'ref'),true)&&
        get_transient(PLA_Memory_Store::cache_key($multi_task))===false,'PLA-006 combined context contains exact verified project and enterprise knowledge refs');
    $multi_revoked=ok(request('POST','/chat',array_replace($multi_input,['request_key'=>wp_generate_uuid4()])))['task'];$before_calls=$calls;
    PLA_Core::run($multi_revoked);$multi_company_data=PLA_Core::get($multi_company)['data'];
    PLA_Core::update($multi_company,array_replace($multi_company_data,['share_ai'=>false]));PLA_Core::run($multi_revoked);
    verify(PLA_Core::get($multi_revoked)['state']==='failed'&&$calls===$before_calls&&
        get_transient(PLA_Memory_Store::cache_key($multi_revoked))===false,'PLA-014 combined context fails on revocation between checkpoints');
    PLA_Core::update($multi_company,$multi_company_data);
    $multi_raw=$drive_files[$multi_file];$drive_files[$multi_file].='tamper';
    $multi_tampered=ok(request('POST','/chat',array_replace($multi_input,['request_key'=>wp_generate_uuid4()])))['task'];$before_calls=$calls;
    for($step=0;$step<8&&PLA_Core::get($multi_tampered)['state']==='queued';$step++)PLA_Core::run($multi_tampered);
    verify(PLA_Core::get($multi_tampered)['state']==='failed'&&$calls===$before_calls,'PLA-006 tampered knowledge blocks combined retrieval before AI dispatch');
    $drive_files[$multi_file]=$multi_raw;
    // Archive semantic search is explicit and uses bounded batches across all
    // verified shared sources, including a source with no matching keyword.
    $semantic_input=['conversation'=>$archive_target,'text'=>'Who handles overnight escalation?','request_key'=>wp_generate_uuid4(),
        'archive_reference'=>['mode'=>'auto_semantic','confirm'=>true]];
    verify(request('POST','/chat',$semantic_input)->get_status()===422,'PLA-006 archive semantic mode requires configured embedding model');
    ok(request('POST','/advanced-settings',['embedding_model'=>'test/embedding']));
    verify(request('POST','/chat',array_replace($semantic_input,['archive_reference'=>['mode'=>'auto_semantic','confirm'=>false]]))->get_status()===422,
        'PLA-006 archive embedding requires distinct consent');
    $semantic_task=ok(request('POST','/chat',$semantic_input))['task'];$before_emb=count($embedding_requests);$before_calls=$calls;
    PLA_Core::run($semantic_task);
    verify($calls===$before_calls&&count($embedding_requests)===$before_emb+1&&
        PLA_Core::get($semantic_task)['data']['archive_context']['semantic_compared']===1,'PLA-006 archive embedding prepares one verified batch per checkpoint');
    for($step=0;$step<18&&PLA_Core::get($semantic_task)['state']==='queued';$step++)PLA_Core::run($semantic_task);
    $semantic_result=PLA_Core::get($semantic_task);$semantic_ctx=$completion['context']['archive_history']??[];
    $archive_batches=array_slice($embedding_requests,$before_emb,12);
    verify($semantic_result['state']==='done'&&$calls===$before_calls+1&&$semantic_result['data']['archive_context']['scanned']===4&&
        $semantic_result['data']['archive_embedding']['batches']===12&&$semantic_result['data']['archive_embedding']['compared']===82&&
        count($semantic_ctx)===1&&$semantic_ctx[0]['ref']==='knowledge:'.$multi_project.'@1:snapshot:'.$multi_project_snapshot&&(float)$semantic_ctx[0]['semantic_score']===1.0&&
        max(array_map('count',$archive_batches))<=9&&!str_contains(wp_json_encode($archive_batches),'quartzbridge directive private')&&
        !str_contains(wp_json_encode($archive_batches),'quartzbridge directive stale')&&!str_contains(wp_json_encode($archive_batches),'quartzbridge directive sibling')&&
        get_transient(PLA_Memory_Store::cache_key($semantic_task))===false,'PLA-006 whole archive semantic ranking finds non-keyword match, bounds batches and excludes unauthorized sources');
    $semantic_revoked=ok(request('POST','/chat',array_replace($semantic_input,['request_key'=>wp_generate_uuid4()])))['task'];
    PLA_Core::run($semantic_revoked);$before_emb=count($embedding_requests);$before_calls=$calls;
    PLA_Core::update($multi_company,array_replace($multi_company_data,['share_ai'=>false]));PLA_Core::run($semantic_revoked);
    verify(PLA_Core::get($semantic_revoked)['state']==='failed'&&$calls===$before_calls&&count($embedding_requests)===$before_emb,
        'PLA-014 revocation between semantic batches blocks further provider requests');
    PLA_Core::update($multi_company,$multi_company_data);
    $semantic_failure=ok(request('POST','/chat',array_replace($semantic_input,['request_key'=>wp_generate_uuid4()])))['task'];
    $http_mode='embedding_rate';$before_calls=$calls;PLA_Core::run($semantic_failure);
    verify(PLA_Core::get($semantic_failure)['state']==='failed'&&$calls===$before_calls,'PLA-006 embedding outage fails closed without pretending full coverage');
    $http_mode='success';ok(request('POST','/advanced-settings',['embedding_model'=>'']));
    foreach($multi_heads as $head)PLA_Core::update($head,PLA_Core::get($head)['data'],'archived');
    foreach([$segment,$wrong_segment] as $bad_segment)PLA_Core::update($bad_segment,PLA_Core::get($bad_segment)['data'],'active');
    for($i=0;$i<23;$i++) PLA_Core::create('memory_segment',$archive_conv,'Pagination fixture '.$i,['verified_at'=>gmdate('c')],'active');
    $archive_page=ok(request('GET','/memory-archive/'.$archive_conv));
    verify(count($archive_page['segments'])===20&&is_int($archive_page['next_before']),'PLA-006 archive index bounded to 20 segments');
    $archive_next=ok(request('GET','/memory-archive/'.$archive_conv,[],['before'=>$archive_page['next_before']]));
    verify(count($archive_next['segments'])===5&&$archive_next['next_before']===null&&
        !array_intersect(array_column($archive_page['segments'],'id'),array_column($archive_next['segments'],'id')),'PLA-006 cursor pagination does not duplicate or omit older segments');
    $special_lookup=function($kind,$parent,$id,$scope=[],$state='active'){
        return current(array_filter(ok(request('GET','/special-history',[],array_replace(['kind'=>$kind,'parent'=>$parent,'state'=>$state],$scope)))['items'],fn($row)=>$row['id']===$id));
    };
    $special_change=function($id,$digest,$state,$scope=[]){
        return request('POST','/special-history/'.$id,array_replace(['digest'=>$digest,'state'=>$state,'reason'=>'Fixture history','confirm'=>true],$scope));
    };
    // Developer Studio: isolated source bundle, durable verified revision, ZIP contents.
    $source_files=[['path'=>'index.html','content'=>'<h1>Fixture</h1>'],['path'=>'assets/style.css','content'=>'body{color:#123}']];
    foreach(['../x.php','/absolute','a/../x','CON.txt','a\\b','.hidden'] as $bad)
        verify(is_wp_error(PLA_Developer_Studio::normalize([['path'=>$bad,'content'=>'x']])),'PLA-009 rejects unsafe source path '.$bad);
    verify(is_wp_error(PLA_Developer_Studio::normalize([['path'=>'Foo.txt','content'=>'a'],['path'=>'foo.txt','content'=>'b']])),'PLA-009 case-insensitive duplicate paths rejected');
    verify(is_wp_error(PLA_Developer_Studio::normalize([['path'=>'a','content'=>'a'],['path'=>'a/b','content'=>'b']])),'PLA-009 file/directory collision rejected');
    // Unique Drive IDs for each immutable source version; simulate timeout after upload.
    $source_id_seq=0;
    $source_id_fixture=function($pre,$args,$url)use(&$source_id_seq){
        if($url!=='https://www.googleapis.com/drive/v3/files/generateIds?count=1&space=drive')return $pre;
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['ids'=>['source-fixture-'.(++$source_id_seq)]])];
    };
    add_filter('pre_http_request',$source_id_fixture,21,3);
    $source_input=['project'=>$project,'title'=>'Source fixture','base_version'=>0,'files'=>$source_files,'request_key'=>wp_generate_uuid4()];
    $bundle=ok(request('POST','/code-bundles',$source_input));
    verify($bundle['data']['version']===1&&$bundle['data']['file_count']===2,'PLA-009 verifies multifile bundle after ambiguous upload');
    verify(ok(request('POST','/code-bundles',$source_input))['id']===$bundle['id']&&$source_id_seq===1,'PLA-009 source creation idempotent');
    $bundle_path='/code-bundles/'.$bundle['id'];
    $source_read=ok(request('GET',$bundle_path,[],['project'=>$project]));
    verify($source_read['files']===PLA_Developer_Studio::normalize($source_files),'PLA-009 exact source read-back');
    verify(request('GET',$bundle_path,[],['project'=>$foreign_project])->get_status()===404,'PLA-014 source bundle cannot cross project');
    $changed_source=$source_files;$changed_source[0]['content']='<h1>Version two</h1>';
    $change=['project'=>$project,'title'=>'Source fixture','base_version'=>1,'files'=>$changed_source,'request_key'=>wp_generate_uuid4()];
    $v2=ok(request('POST',$bundle_path,$change));
    verify($v2['data']['version']===2&&ok(request('POST',$bundle_path,$change))['data']['version']===2,'PLA-009 immutable new revision and idempotent retry');
    verify(request('POST',$bundle_path,array_replace($change,['request_key'=>wp_generate_uuid4()]))->get_status()===409,'PLA-009 stale code save blocked');
    $v1=ok(request('GET',$bundle_path,[],['project'=>$project,'version'=>1]));
    verify($v1['files']===$source_read['files'],'PLA-009 old revision unchanged');
    $v3=ok(request('POST',$bundle_path,['project'=>$project,'title'=>'Source fixture','base_version'=>2,'restore_version'=>1,'confirm'=>true,'request_key'=>wp_generate_uuid4()]));
    verify($v3['data']['version']===3&&$v3['data']['versions'][2]['restored_from']===1,'PLA-009 restore produces new revision');
    $export=ok(request('GET',$bundle_path.'/zip',[],['project'=>$project,'version'=>3]));
    $zip_bytes=base64_decode($export['base64'],true);$zip_tmp=wp_tempnam('test-src.zip');file_put_contents($zip_tmp,$zip_bytes);
    $zip=new ZipArchive();verify($zip->open($zip_tmp)===true&&$zip->numFiles===2&&$zip->getFromName('index.html')===$source_files[0]['content']&&hash('sha256',$zip_bytes)===$export['sha256'],'PLA-009 ZIP exports exact saved files');$zip->close();unlink($zip_tmp);
    // Lifecycle uses the Studio write lock and leaves every verified Drive version intact.
    $code_life=$lifecycle_lookup('code_bundle',$bundle['id']);
    $code_path='/resource-lifecycle/'.$bundle['id'];
    $code_archive=array_replace($arch_args,['digest'=>$code_life['digest']]);
    $revision_intent=['base'=>3,'title'=>'Source pending fixture','request_key'=>wp_generate_uuid4(),'sha256'=>hash('sha256',PLA_Developer_Studio::payload(PLA_Developer_Studio::normalize($source_files))),'restored_from'=>0,'github_origin'=>null];
    $pending_revision=PLA_Core::create('code_revision',$bundle['id'],'Pending fixture',['intent'=>$revision_intent],'pending',$revision_intent['request_key']);
    verify(request('POST',$code_path,$code_archive)->get_status()===409,'PLA-001 source archive blocked while a revision is unconfirmed');
    $rev_lookup=function($bundle_id,$rev_id)use($project){return current(array_filter(ok(request('GET','/code-bundles/'.$bundle_id.'/revisions',[],['project'=>$project]))['items'],fn($r)=>$r['id']===$rev_id));};
    $rev_args=['project'=>$project,'action'=>'abandon','digest'=>$rev_lookup($bundle['id'],$pending_revision)['digest'],'reason'=>'Owner closes unsent intent','confirm'=>true];
    $revision_uploads=$upload_attempts;
    verify(request('POST','/code-revisions/'.$pending_revision.'/resolve',array_replace($rev_args,['project'=>$foreign_project]))->get_status()===404,'PLA-001 pending revision scope');
    $closed_revision=ok(request('POST','/code-revisions/'.$pending_revision.'/resolve',$rev_args));
    verify($closed_revision['state']==='abandoned'&&$closed_revision['intent']===$revision_intent&&$closed_revision['resolution']['remote_status']==='not_dispatched'&&$upload_attempts===$revision_uploads,'PLA-001 closes unsent code revision without upload or deletion');
    verify(request('POST',$bundle_path,['project'=>$project,'title'=>$revision_intent['title'],'base_version'=>3,'files'=>$source_files,'request_key'=>$revision_intent['request_key']])->get_status()===409,'PLA-001 abandoned source request cannot replay');
    // Separate pending fixture points to an already uploaded exact payload.
    $reconcile_bundle=PLA_Core::create('code_bundle',$project,'Reconcile fixture',['version'=>0,'versions'=>[]]);
    $reconcile_intent=array_replace($revision_intent,['base'=>0,'request_key'=>wp_generate_uuid4()]);
    $reconcile_rev=PLA_Core::create('code_revision',$reconcile_bundle,'Pending read fixture',['intent'=>$reconcile_intent,'drive_id'=>$v3['data']['versions'][2]['drive_id']],'pending',$reconcile_intent['request_key']);
    $reconcile_args=array_replace($rev_args,['digest'=>$rev_lookup($reconcile_bundle,$reconcile_rev)['digest']]);
    verify(request('POST','/code-revisions/'.$reconcile_rev.'/resolve',$reconcile_args)->get_status()===409,'PLA-001 exact remote bytes cannot be discarded');
    $reconciled=ok(request('POST','/code-revisions/'.$reconcile_rev.'/resolve',array_replace($reconcile_args,['action'=>'reconcile'])));
    verify($reconciled['state']==='active'&&PLA_Core::get($reconcile_bundle)['data']['version']===1&&$upload_attempts===$revision_uploads,'PLA-001 read-only source reconciliation preserves exact checksum and avoids new upload');
    $wpdb->delete(PLA_Core::table(),['id'=>$reconcile_rev]);$wpdb->delete(PLA_Core::table(),['id'=>$reconcile_bundle]);
    $pending_candidate=PLA_Core::create('source_candidate',$project,'Pending fixture',['bundle'=>$bundle['id']],'awaiting_approval');
    verify(request('POST',$code_path,$code_archive)->get_status()===409,'PLA-001 source archive blocked while a candidate is awaiting approval');
    $wpdb->delete(PLA_Core::table(),['id'=>$pending_candidate]);
    $source_uploads=$upload_attempts;
    $code_archived=ok(request('POST',$code_path,$code_archive));
    verify($code_archived['lifecycle_revision']===1&&!$lifecycle_lookup('code_bundle',$bundle['id'])&&
        request('GET',$bundle_path,[],['project'=>$project])->get_status()===404&&
        request('GET',$bundle_path.'/zip',[],['project'=>$project])->get_status()===404&&
        is_wp_error(PLA_Objective_Tools::pin($project,$bundle['id'],3)),'PLA-001 archived source blocks read, ZIP and AI pin');
    $code_restored=ok(request('POST',$code_path,array_replace($restore_life,['digest'=>$code_archived['digest']])));
    $new_code=['project'=>$project,'title'=>'Source fixture','base_version'=>3,'files'=>$changed_source,'request_key'=>wp_generate_uuid4()];
    verify($code_restored['lifecycle_revision']===2&&request('POST',$bundle_path,$new_code)->get_status()===409&&
        request('POST',$code_path,$code_archive)->get_status()===409&&$upload_attempts===$source_uploads&&
        ok(request('GET',$bundle_path,[],['project'=>$project,'version'=>1]))['files']===$source_read['files']&&
        PLA_Objective_Tools::pin($project,$bundle['id'],3)['lifecycle_revision']===2,
        'PLA-001 source restore retains history and rejects old edit and lifecycle requests');
    $v4=ok(request('POST',$bundle_path,array_replace($new_code,['base_lifecycle'=>2])));
    verify($v4['data']['version']===4&&$v4['data']['lifecycle_revision']===2&&$v4['data']['versions'][2]===$v3['data']['versions'][2],'PLA-009 fresh editor creates a new immutable revision after restore');
    $file_id=$v3['data']['versions'][2]['drive_id'];$drive_files[$file_id].='tampered';
    verify(request('GET',$bundle_path.'/zip',[],['project'=>$project,'version'=>3])->get_status()===409,'PLA-009 corrupt Drive source cannot be exported');
    remove_filter('pre_http_request',$source_id_fixture,21);
    remove_filter('pre_http_request',$drive,20);
    delete_transient('pla_google_access');

    $proposal = PLA_Core::create('proposal',0,'Proposed maintenance',['risk'=>'Fixture scope','before'=>'A','after'=>'B'],'pending');
    verify(request('POST','/proposal-review/'.$proposal,['decision'=>'approved','digest'=>str_repeat('0',64)])->get_status()===409, 'PLA-011 stale evolution consent rejected');
    $approval = ok(request('POST','/proposal-review/'.$proposal,['decision'=>'approved','digest'=>PLA_Core::get($proposal)['approval_digest']]));
    verify($approval['state']==='approved'&&$approval['data']['approval_scope']==='proposal_only', 'PLA-011 evolution approval is bound to proposal content');
    $simulation = ok(request('POST','/simulation',['revenue'=>50000,'rate'=>20,'cost'=>5000]));
    verify(abs($simulation['balance'] - 5000) < 1e-8 && abs($simulation['break_even'] - 25000) < 1e-8, 'PLA-010 independently calculated fund simulation');
    // Older private requirements must still prevent an automatic quality pass.
    $guard_project = PLA_Core::create('project',$enterprise,'Requirement pagination fixture');
    verify(!PLA_Advanced::has_private_locked_requirement($guard_project), 'PLA-007 empty project has no private locked requirement');
    $old_guard = PLA_Core::create('requirement',$guard_project,'Old private lock',['locked'=>true,'share_ai'=>false]);
    for ($i=0;$i<125;$i++) {
        PLA_Core::create('requirement',$guard_project,'Newer shared requirement '.$i,['locked'=>true,'share_ai'=>true]);
    }
    verify(PLA_Advanced::has_private_locked_requirement($guard_project), 'PLA-007 private lock older than 125 records still blocks quality pass');
    PLA_Core::update($old_guard,['locked'=>true,'share_ai'=>false],'archived');
    verify(!PLA_Advanced::has_private_locked_requirement($guard_project), 'PLA-007 archived private lock does not block active project');
    PLA_Core::create('requirement',$guard_project,'New private lock after first page',['locked'=>true,'share_ai'=>false]);
    verify(PLA_Advanced::has_private_locked_requirement($guard_project), 'PLA-007 second-page private lock also blocks quality pass');
    // Enterprise memory is opt-in, shared only by projects belonging to the same enterprise.
    $company_memory=ok(request('POST','/records',['enterprise'=>$enterprise,'kind'=>'memory','title'=>'Company policy','content'=>'COMPANY_MEMORY_SENTINEL','share_ai'=>true]));
    ok(request('POST','/records',['enterprise'=>$enterprise,'kind'=>'memory','title'=>'Private policy','content'=>'COMPANY_PRIVATE_SENTINEL','share_ai'=>false]));
    ok(request('POST','/records',['enterprise'=>$foreign,'kind'=>'memory','title'=>'Other policy','content'=>'COMPANY_FOREIGN_SENTINEL','share_ai'=>true]));
    $company_chain=PLA_Core::chain($conversation);
    $company_context=wp_json_encode(PLA_Advanced::context($company_chain[1],$company_chain[2],$company_chain[0],'Company policy'));
    verify(str_contains($company_context,'COMPANY_MEMORY_SENTINEL') && !str_contains($company_context,'COMPANY_PRIVATE_SENTINEL') && !str_contains($company_context,'COMPANY_FOREIGN_SENTINEL'),'PLA-006 enterprise memory respects company scope and per-record consent');
    $sibling_conversation=ok(request('POST','/conversation',['project'=>$sibling]))['id'];
    $sibling_chain=PLA_Core::chain($sibling_conversation);
    $sibling_context=wp_json_encode(PLA_Advanced::context($sibling_chain[1],$sibling_chain[2],$sibling_chain[0],'Company policy'));
    verify(str_contains($sibling_context,'COMPANY_MEMORY_SENTINEL'),'PLA-006 sibling project inherits authorized enterprise memory');
    $scope_state=ok(request('GET','/state',[],['enterprise'=>$enterprise,'project'=>$project]));
    verify(in_array($company_memory['id'],array_column($scope_state['memory'],'id'),true),'PLA-006 enterprise memory available in Knowledge Center state');
    verify(request('POST','/records',['enterprise'=>$foreign,'kind'=>'memory','id'=>$company_memory['id'],'title'=>'Moved','version'=>1])->get_status()===404,'PLA-006 enterprise memory cannot be moved across companies');
    verify(request('POST','/records',['enterprise'=>$enterprise,'project'=>$project,'kind'=>'memory','title'=>'Ambiguous'])->get_status()===422,'PLA-006 ambiguous memory scope rejected');
    verify(request('POST','/records',['enterprise'=>$enterprise,'kind'=>'memory','id'=>$company_memory['id'],'title'=>'Stale','version'=>0])->get_status()===409,'PLA-006 stale enterprise memory update rejected');
    $revoked=ok(request('POST','/records',['enterprise'=>$enterprise,'kind'=>'memory','id'=>$company_memory['id'],'title'=>'Company policy','content'=>'COMPANY_MEMORY_SENTINEL','version'=>1,'share_ai'=>false]));
    verify($revoked['data']['version']===2 && !str_contains(wp_json_encode(PLA_Advanced::context($company_chain[1],$company_chain[2],$company_chain[0],'Company policy')),'COMPANY_MEMORY_SENTINEL'),'PLA-006 enterprise memory revocation removes it from future context');
    // Bounded scanning must reach older work, even after the first job fails.
    $scan_old=PLA_Core::create('conversation',$project,'Old pending sync',['sync_pending'=>true]);
    for($i=0;$i<65;$i++) PLA_Core::create('conversation',$project,'Newer scan fixture '.$i,['sync_pending'=>false]);
    $scan_new=PLA_Core::create('conversation',$project,'New pending sync',['sync_pending'=>true]);
    $scan_saved=get_option('pla_memory_scan_cursor',0);
    update_option('pla_memory_scan_cursor',$scan_old-1,false);
    verify(PLA_Memory_Store::next_pending()===$scan_old,'PLA-006 older conversation selected despite more than 65 newer conversations');
    $seen_new=false;
    for($i=0;$i<4;$i++) if(PLA_Memory_Store::next_pending()===$scan_new){$seen_new=true;break;}
    verify($seen_new,'PLA-006 scan advances past failed old job and crosses bounded pages');
    update_option('pla_memory_scan_cursor',$scan_saved,false);
    // Structured benchmark routing must not use an unmeasured alias or a single test run.
    foreach (['test/primary'=>2,'test/strong'=>4] as $model=>$pass) for($i=0;$i<2;$i++) {
        PLA_Core::create('task',0,'Routing fixture',['type'=>'benchmark','suite'=>'structured-v1','model'=>$model,'exact_model'=>$model,'generation'=>$model.$i,'passed'=>$pass,'total'=>4,'usage'=>['cost'=>0.001]],'done');
    }
    ok(request('POST','/advanced-settings',['mode'=>'team','models'=>"test/primary\ntest/strong\ntest/third",'daily_calls'=>1000,'cross_review'=>true]));
    verify(PLA_Advanced::route_model('plan')['model']==='test/strong' && PLA_Advanced::route_model('plan')['reason']==='structured_benchmark','PLA-005 routing uses measured structured evidence for plan');
    verify(PLA_Advanced::route_model('draft')['reason']==='configured_order','PLA-005 narrow benchmark is not a general expertise score');
    verify(PLA_Advanced::route_model('cross_review',['draft_model'=>'test/strong','review_model'=>'test/primary'])['model']==='test/third','PLA-005 cross-review chooses a distinct configured model');
    verify(PLA_Advanced::route_model('cross_review',['draft_model'=>'test/strong','review_model'=>'test/primary','model_override'=>'test/third'])['model']==='test/third','PLA-005 retry preserves configured cross-review fallback');
    $http_mode='team';
    $cross_task=ok(request('POST','/chat',['conversation'=>$conversation,'text'=>'Team cross-check fixture']))['task'];
    $custom_models=function($pre,$args,$url) use($agent,$other_agent){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $req=json_decode($args['body'],true);$system=$req['messages'][0]['content'];
        $answer='Draft fixture';
        if(str_contains($system,'Chọn R'))$answer=wp_json_encode(['R'=>$agent['id'],'A'=>$agent['id'],'V'=>$other_agent['id'],'plan'=>'Plan','criteria'=>['Check']]);
        if(str_contains($system,'Bạn là người kiểm định'))$answer='{"pass":true,"findings":[],"summary":"Checked"}';
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>wp_generate_uuid4(),'model'=>$req['model'],'usage'=>[],'choices'=>[['message'=>['content'=>$answer]]]])];
    };
    add_filter('pre_http_request',$custom_models,11,3);
    for($i=0;$i<4;$i++) PLA_Core::run($cross_task);
    remove_filter('pre_http_request',$custom_models,11);
    $cross=PLA_Core::get($cross_task);
    verify($cross['state']==='needs_review' && $cross['data']['gate']==='ai_review_pass' && $cross['data']['cross_review']['distinct_model']===true && count($cross['data']['logs'])===4,'PLA-005 cross-review calls different models in separate checkpoints without claiming objective acceptance');
    ok(request('POST','/advanced-settings',['mode'=>'team','models'=>'test/primary','daily_calls'=>1000,'cross_review'=>true]));
    verify(PLA_Advanced::route_model('cross_review',['draft_model'=>'test/primary','review_model'=>'test/primary'])['model']==='','PLA-005 insufficient model diversity cannot be reported as cross-review');
    ok(request('POST','/advanced-settings',['mode'=>'team','models'=>"test/primary\ntest/strong\ntest/third",'daily_calls'=>1000,'cross_review'=>true]));
    $alias_task=ok(request('POST','/chat',['conversation'=>$conversation,'text'=>'Alias cross-check fixture']))['task'];
    $same_model=function($pre,$args,$url) use($agent,$other_agent){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $req=json_decode($args['body'],true);$sys=$req['messages'][0]['content'];
        $answer='Draft fixture';
        if(str_contains($sys,'Chọn R'))$answer=wp_json_encode(['R'=>$agent['id'],'A'=>$agent['id'],'V'=>$other_agent['id'],'plan'=>'Plan','criteria'=>['Check']]);
        if(str_contains($sys,'Bạn là người kiểm định'))$answer='{"pass":true,"findings":[],"summary":"Checked"}';
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>wp_generate_uuid4(),'model'=>'test/same-model','usage'=>[],'choices'=>[['message'=>['content'=>$answer]]]])];
    };
    add_filter('pre_http_request',$same_model,11,3);
    for($i=0;$i<4;$i++) PLA_Core::run($alias_task);
    remove_filter('pre_http_request',$same_model,11);
    $alias=PLA_Core::get($alias_task);
    verify($alias['state']==='needs_review'&&$alias['data']['gate']==='needs_review'&&$alias['data']['cross_review']['distinct_model']===false,'PLA-005 alias collision cannot be reported as independent cross-model approval');
    $revoked_agent_task=ok(request('POST','/chat',['conversation'=>$conversation,'text'=>'Verifier removed fixture']))['task'];
    add_filter('pre_http_request',$custom_models,11,3);
    PLA_Core::run($revoked_agent_task);
    PLA_Core::run($revoked_agent_task);
    $verify_node=PLA_Core::get($other_agent['id']);
    PLA_Core::update($other_agent['id'],$verify_node['data'],'archived');
    $before_revoked=$calls;
    PLA_Core::run($revoked_agent_task);
    remove_filter('pre_http_request',$custom_models,11);
    PLA_Core::update($other_agent['id'],$verify_node['data'],'active');
    $revoked_task=PLA_Core::get($revoked_agent_task);
    verify($revoked_task['state']==='needs_review'&&$revoked_task['data']['independent_agent']===false&&$calls===$before_revoked,'PLA-008 removed verifier cannot run or approve a pending review');
    // Critical objective evidence requires actual independent AI review plus explicit owner signoff.
    $critical_plan=array_replace($plan,['critical'=>true,'raci'=>['R'=>[$agent['id']],'A'=>[$agent['id']],'V'=>[$other_agent['id']],'C'=>[],'I'=>[],'S'=>[$agent['id']]]]);
    $critical=ok(request('POST','/task-plan',$critical_plan))['id'];
    $critical_checked=ok(request('POST','/task-plan/'.$critical.'/verify',['source'=>'CI fixture evidence','evidence'=>['failures'=>0]]));
    verify($critical_checked['state']==='needs_review'&&!empty($critical_checked['data']['evidence_digest']),'PLA-008 critical objective gate requires independent review');
    $submission=['digest'=>$critical_checked['data']['evidence_digest'],'share_evidence'=>true];
    verify(request('POST','/task-plan/'.$critical.'/review',array_replace($submission,['share_evidence'=>false]))->get_status()===403,'PLA-014 review requires explicit evidence sharing');
    verify(request('POST','/task-plan/'.$critical.'/review',array_replace($submission,['digest'=>str_repeat('0',64)]))->get_status()===409,'PLA-008 stale evidence review rejected');
    $sign=['digest'=>str_repeat('0',64),'verified_evidence'=>true,'reason'=>'Checked fixture'];
    verify(request('POST','/task-plan/'.$critical.'/signoff',$sign)->get_status()===409,'PLA-008 cannot sign off before review');
    $queued=ok(request('POST','/task-plan/'.$critical.'/review',$submission));
    verify($queued['state']==='queued','PLA-008 critical review queues durable worker job');
    $objective_mock=function($pre,$args,$url){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'objective-review-generation','model'=>'test/reviewer','usage'=>[],'choices'=>[['message'=>['content'=>'{"pass":true,"findings":[],"summary":"Fixture evidence coherent"}']]]])];
    };
    add_filter('pre_http_request',$objective_mock,11,3);
    PLA_Core::run($critical);
    remove_filter('pre_http_request',$objective_mock,11);
    $reviewed=PLA_Core::get($critical);
    verify($reviewed['state']==='needs_review'&&$reviewed['data']['review']['agent']===$other_agent['id']&&!empty($reviewed['data']['signoff_digest']),'PLA-008 AI verifier result saved without falsely completing task');
    $signed=ok(request('POST','/task-plan/'.$critical.'/signoff',array_replace($sign,['digest'=>$reviewed['data']['signoff_digest']])));
    verify($signed['state']==='done'&&$signed['data']['signoff']['basis']==='owner_attested_external_evidence','PLA-008 owner signoff bound to exact evidence and review');
    $cancel_objective=ok(request('POST','/task-plan',$plan))['id'];
    verify(ok(request('PATCH','/task/'.$cancel_objective,['action'=>'cancel']))['state']==='cancelled','PLA-008 planned objective task cancellation');
    // Autonomous objective drafting waits for a verified prerequisite and never self-certifies.
    $prerequisite=ok(request('POST','/task-plan',array_replace($plan,['title'=>'Autonomous predecessor'])))['id'];
    $auto_plan=array_replace($plan,['title'=>'Autonomous successor','depends_on'=>[$prerequisite],
        'auto_execute'=>true,'instructions'=>'Draft a fixture report','share_execution'=>true]);
    verify(request('POST','/task-plan',array_replace($auto_plan,['share_execution'=>false]))->get_status()===403,'PLA-008 autonomous draft requires explicit consent');
    $auto=ok(request('POST','/task-plan',$auto_plan));
    $auto_id=$auto['id'];
    update_option('pla_objective_cursor',0,false);
    PLA_Objective_Tasks::dispatch_waiting();
    verify(PLA_Core::get($auto_id)['state']==='waiting'&&$auto['data']['require_signoff'],'PLA-008 autonomous dependency blocks dispatch and always requires owner signoff');
    verify(request('POST','/task-plan/'.$auto_id.'/verify',['source'=>'Premature','evidence'=>['failures'=>0]])->get_status()===409,'PLA-008 waiting task cannot bypass execution');
    ok(request('POST','/task-plan/'.$prerequisite.'/verify',['source'=>'PRIVATE_PREDECESSOR_EVIDENCE','evidence'=>['failures'=>0]]));
    update_option('pla_objective_cursor',0,false);
    PLA_Objective_Tasks::dispatch_waiting();
    verify(PLA_Core::get($auto_id)['state']==='queued','PLA-008 completed prerequisite automatically dispatches successor');
    $auto_calls=0;$auto_body='';
    $auto_mock=function($pre,$args,$url)use(&$auto_calls,&$auto_body){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $auto_calls++;$auto_body=$args['body'];
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'auto-draft','model'=>'test/draft','usage'=>['total_tokens'=>5],'choices'=>[['message'=>['content'=>'Fixture report draft']]]])];
    };
    add_filter('pre_http_request',$auto_mock,11,3);
    PLA_Core::run($auto_id);PLA_Core::run($auto_id);
    remove_filter('pre_http_request',$auto_mock,11);
    $auto_done=PLA_Core::get($auto_id);
    verify($auto_calls===1&&$auto_done['state']==='needs_review'&&$auto_done['data']['draft']==='Fixture report draft'&&empty($auto_done['data']['attempts'])&&$auto_done['data']['gate']==='awaiting_owner_evidence','PLA-008 single draft dispatch, never fabricated evidence or completion');
    verify(str_contains($auto_body,'Autonomous predecessor')&&!str_contains($auto_body,'PRIVATE_PREDECESSOR_EVIDENCE'),'PLA-014 automatic execution only shares approved dependency titles');
    $auto_checked=ok(request('POST','/task-plan/'.$auto_id.'/verify',['source'=>'PRIVATE_HANDOFF_OWNER_EVIDENCE','evidence'=>['failures'=>0]]));
    verify($auto_checked['state']==='needs_review'&&!empty($auto_checked['data']['signoff_digest']),'PLA-008 successful evidence still requires owner signoff');
    $handoff_signoff=['digest'=>$auto_checked['data']['signoff_digest'],'verified_evidence'=>true,'reason'=>'Fixture checked','share_handoff'=>true];
    verify(request('POST','/task-plan/'.$auto_id.'/signoff',$handoff_signoff+['handoff_content'=>str_repeat('x',8001)])->get_status()===422,'PLA-008 oversized handoff cannot silently truncate or sign off');
    $auto_signed=ok(request('POST','/task-plan/'.$auto_id.'/signoff',$handoff_signoff+['handoff_content'=>'APPROVED_HANDOFF_TEXT <tag>']));
    verify($auto_signed['data']['handoff']['content']==='APPROVED_HANDOFF_TEXT <tag>'&&hash_equals(PLA_Objective_Tasks::handoff_digest($auto_id,$auto_signed['data']['handoff']),$auto_signed['data']['handoff']['digest']),'PLA-008 released exact owner-approved output with digest');
    verify($auto_signed['state']==='done','PLA-008 autonomous objective completes only after verified owner signoff');
    // Historical evidence is read-only and distinct from skill scoring.
    $we_route='/workforce-evidence/'.$agent['id'];
    $we_scope=['enterprise'=>$enterprise,'project'=>$project];
    $we=ok(request('GET',$we_route,[],$we_scope));
    $we_records=array_column($we['records'],null,'task');
    verify($we_records[$auto_id]['outcome']==='signed_off'&&$we_records[$auto_id]['model']==='test/draft'&&
        $we_records[$critical]['outcome']==='no_draft'&&$we_records[$critical]['model']===null,
        'PLA-003 actual AI draft plus owner signoff counts, manual objective and reviewer do not count as AI draft');
    verify(!str_contains(wp_json_encode($we),'PRIVATE_HANDOFF_OWNER_EVIDENCE')&&!str_contains(wp_json_encode($we),'Fixture report draft')&&
        !str_contains(wp_json_encode($we),'APPROVED_HANDOFF_TEXT'),'PLA-003 workforce summary exposes no raw evidence, draft or handoff');
    verify(request('GET',$we_route,[],['enterprise'=>$foreign])->get_status()===404&&
        request('GET',$we_route,[],['enterprise'=>$enterprise,'project'=>$foreign_project])->get_status()===404,
        'PLA-003 workforce evidence denies cross-enterprise and mismatched project');
    wp_set_current_user($other);verify(request('GET',$we_route,[],$we_scope)->get_status()===403,'PLA-014 workforce evidence owner-only');wp_set_current_user($owner);
    $wdata=$auto_signed['data'];$wdata['signoff']['digest']=str_repeat('0',64);
    verify(PLA_Workforce_Evidence::record($auto_id,$project,'done',$wdata,$agent['id'],$enterprise)['outcome']==='unverified',
        'PLA-003 invalid signoff digest cannot count as acceptance');
    $wdata=$auto_signed['data'];$wdata['attempts']=[];unset($wdata['signoff']);
    verify(PLA_Workforce_Evidence::record($auto_id,$project,'needs_review',$wdata,$agent['id'],$enterprise)['outcome']==='draft_only'&&
        PLA_Workforce_Evidence::record($auto_id,$project,'interrupted',$wdata,$agent['id'],$enterprise)['outcome']==='stopped',
        'PLA-003 separates unchecked drafts and interrupted tasks from checked results');
    $wdata=$auto_signed['data'];$wdata['attempts'][0]['evidence']['failures']=10;
    $wdata['attempts'][0]['results']=PLA_Objective_Tasks::evaluate($wdata['checks'],$wdata['attempts'][0]['evidence']);
    $wdata['gate']='failed_objective_checks';$wdata['evidence_digest']=PLA_Objective_Tasks::evidence_digest($auto_id,$wdata);
    verify(PLA_Workforce_Evidence::record($auto_id,$project,'needs_review',$wdata,$agent['id'],$enterprise)['outcome']==='checks_failed',
        'PLA-003 failed owner evidence distinguished without claiming professional failure');
    // Evidence-driven evolution reports are bounded and do not mutate profiles.
    $diag_project=PLA_Core::create('project',$enterprise,'Diagnostic fixture',['team'=>[$agent['id']]]);
    $diag_con=PLA_Core::create('conversation',$diag_project,'Diagnostic conversation');
    $diag_note=PLA_Core::create('agent_knowledge',$agent['id'],'Evidence policy',['project'=>$diag_project,'enterprise'=>$enterprise,'content'=>'PRIVATE_SENTINEL_A shared note','share_ai'=>true,'version'=>1]);
    $diag_mem=PLA_Core::create('memory',$diag_project,'Evidence policy',['content'=>'Different approved text','share_ai'=>true,'version'=>2]);
    $diag_private=PLA_Core::create('memory',$diag_project,'Evidence policy',['content'=>'PRIVATE_SENTINEL_B','share_ai'=>false,'version'=>1]);
    $diag_data=['type'=>'objective','enterprise'=>$enterprise,'project'=>$diag_project,'raci'=>['R'=>[$agent['id']]],'auto_execute'=>true,
        'draft'=>'Fixture tool draft','logs'=>[['step'=>'objective_draft','agent'=>$agent['id'],'model'=>'test/draft']],'attempts'=>[],'stage'=>'tool_proposed'];
    $diag_data['tool_proposal']=PLA_Objective_Tools::proposal(['name'=>PLA_Objective_Tools::NAME,'title'=>'Example','format'=>'txt'],$diag_data['draft']);
    $diag_task=PLA_Core::create('task',$diag_con,'Diagnostic tool',$diag_data,'needs_review');
    $diag_route='/evolution-workforce/'.$agent['id'];$diag_scope=['enterprise'=>$enterprise,'project'=>$diag_project];
    $before_diag=PLA_Core::get($agent['id']);
    $diag=ok(request('GET',$diag_route,[],$diag_scope));
    verify($diag['workflow']['sample_size']===1&&$diag['tools'][PLA_Objective_Tools::NAME]['counts']['proposed']===1&&
        count($diag['knowledge']['groups'])===1&&$diag['knowledge']['excluded']['private']>=1&&
        array_diff([$diag_note,$diag_mem],array_column($diag['knowledge']['groups'][0]['records'],'id'))===[]&&
        !in_array($diag_private,array_column($diag['knowledge']['groups'][0]['records'],'id'),true)&&
        !str_contains(wp_json_encode($diag),'PRIVATE_SENTINEL')&&!str_contains(wp_json_encode($diag),'Fixture tool draft')&&
        PLA_Core::get($agent['id'])===$before_diag,'PLA-011 read-only diagnostic excludes raw private knowledge and extracts scoped evidence');
    $diag_data['tool_approval']=['actor'=>$owner,'digest'=>PLA_Objective_Tools::digest($diag_task,$diag_data)];
    $diag_data['tool_intent']=['drive_id'=>'test-fixture','digest'=>$diag_data['tool_approval']['digest']];
    verify(PLA_Workforce_Evidence::tool_record($diag_task,'interrupted',$diag_data,true)['status']==='unconfirmed','PLA-011 uncertain write is not successful execution');
    $diag_data['tool_result']=['artifact'=>1,'version'=>1,'sha256'=>$diag_data['tool_proposal']['sha256'],'verified_at'=>gmdate('c')];
    verify(PLA_Workforce_Evidence::tool_record($diag_task,'needs_review',$diag_data,true)['status']==='recorded_readback','PLA-011 valid historical tool checkpoint');
    $diag_data['tool_result']['sha256']=str_repeat('0',64);
    verify(PLA_Workforce_Evidence::tool_record($diag_task,'needs_review',$diag_data,true)['status']==='invalid_evidence','PLA-011 invalid result digest not accepted');
    verify(request('GET',$diag_route,[],['enterprise'=>$enterprise,'project'=>$foreign_project])->get_status()===404,'PLA-011 refuses cross-project diagnostic');
    wp_set_current_user($other);verify(request('GET',$diag_route,[],$diag_scope)->get_status()===403,'PLA-011 diagnostic owner-only');wp_set_current_user($owner);
    // Semantic comparison explicitly previews exact excerpts before any AI dispatch.
    PLA_Core::message($diag_con,'user','New policy: use 15 days.');
    $diag_msg=(int)PLA_Core::hist($diag_con,1)[0]['id'];
    $compare_route='/evolution-compare/'.$agent['id'];
    $compare_catalog=ok(request('GET',$compare_route,[],$diag_scope));
    verify(!str_contains(wp_json_encode($compare_catalog),'PRIVATE_SENTINEL')&&in_array($diag_mem,array_column(array_column($compare_catalog['sources'],'source'),'id')),
        'PLA-011 comparison catalog contains metadata not content and excludes private records');
    $compare_sources=[['kind'=>'record','id'=>$diag_mem,'offset'=>0],['kind'=>'message','id'=>$diag_msg,'conversation'=>$diag_con,'offset'=>0]];
    $compare_args=$diag_scope+['sources'=>$compare_sources,'action'=>'preview'];
    $compare_preview=ok(request('POST',$compare_route,$compare_args));
    verify($compare_preview['sources'][0]['content']==='Different approved text'&&$compare_preview['sources'][1]['content']==='New policy: use 15 days.',
        'PLA-011 exact project and explicitly selected conversation preview');
    verify(request('POST',$compare_route,array_replace($compare_args,['sources'=>[['kind'=>'record','id'=>$diag_private,'offset'=>0],$compare_sources[1]]]))->get_status()===404&&
        request('POST',$compare_route,array_replace($compare_args,['sources'=>[$compare_sources[0],array_replace($compare_sources[1],['conversation'=>$foreign_conversation])]]))->get_status()===404&&
        request('POST',$compare_route,array_replace($compare_args,['sources'=>[$compare_sources[0],$compare_sources[0]]]))->get_status()===422,'PLA-011 blocks private, foreign and duplicate sources');
    $compare_config=get_option('pla_advanced');update_option('pla_advanced',array_replace(PLA_Advanced::cfg(),['critic'=>'test/reviewer','paused'=>false,'daily_calls'=>10000]),false);
    $compare_calls=0;$compare_sent=[];$compare_mode='valid';$compare_original=PLA_Core::get($diag_mem)['data'];
    $compare_mock=function($pre,$args,$url)use(&$compare_calls,&$compare_sent,&$compare_mode,$diag_mem,$compare_original){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $compare_calls++;$compare_sent=json_decode(json_decode($args['body'],true)['messages'][1]['content'],true);
        if($compare_mode==='revoke')PLA_Core::update($diag_mem,array_replace($compare_original,['share_ai'=>false]));
        $out=['status'=>'potential_conflict','summary'=>'Potential difference, needs owner review','quotes'=>[['source'=>1,'text'=>$compare_mode==='bad'?'fabricated':'Different approved text'],['source'=>2,'text'=>'use 15 days.']]];
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'semantic-fixture','model'=>'test/reviewer','usage'=>['total_tokens'=>8],'choices'=>[['message'=>['content'=>wp_json_encode($out)]]]])];
    };
    add_filter('pre_http_request',$compare_mock,19,3);
    $compare_run=array_replace($compare_args,['action'=>'compare','confirm_share'=>true,'digest'=>$compare_preview['digest']]);
    verify(request('POST',$compare_route,array_replace($compare_run,['confirm_share'=>false]))->get_status()===403&&
        request('POST',$compare_route,array_replace($compare_run,['digest'=>str_repeat('0',64)]))->get_status()===409&&$compare_calls===0,'PLA-011 explicit consent and pinned preview required before model call');
    $compare_result=ok(request('POST',$compare_route,$compare_run));
    verify($compare_result['result']['status']==='potential_conflict'&&$compare_result['result']['authority']==='advisory_only'&&
        $compare_sent===[['source'=>1,'scope'=>'project','text'=>'Different approved text'],['source'=>2,'scope'=>'conversation','text'=>'New policy: use 15 days.']]&&
        PLA_Core::get($diag_mem)['data']===$compare_original&&$compare_calls===1,'PLA-011 exact excerpts only, valid quotes and no record change');
    $compare_mode='bad';verify(request('POST',$compare_route,$compare_run)->get_status()===502,'PLA-011 fabricated quote rejected');
    $compare_mode='revoke';verify(request('POST',$compare_route,$compare_run)->get_status()===409&&$compare_calls===3,'PLA-011 revoked share during review discards output');
    verify(request('POST',$compare_route,$compare_run)->get_status()===404&&$compare_calls===3,'PLA-011 revoked source blocks subsequent dispatch');
    PLA_Core::update($diag_mem,$compare_original);
    // PLA-007: direct project knowledge review, independent of AI employee assignment.
    $knowledge_second=PLA_Core::create('memory',$enterprise,'Company review fixture',['content'=>'New policy: use 15 days.','version'=>3,'share_ai'=>true]);
    $knowledge_args=['project'=>$diag_project,'action'=>'preview','sources'=>[['id'=>$diag_mem,'offset'=>0],['id'=>$knowledge_second,'offset'=>0]]];
    $knowledge_preview=ok(request('POST','/knowledge-compare',$knowledge_args));
    verify($knowledge_preview['sources'][0]['content']==='Different approved text'&&$knowledge_preview['sources'][1]['scope']==='enterprise'&&$knowledge_preview['sources'][1]['version']===3&&$compare_calls===3,'PLA-007 preview pins project and enterprise excerpts without model dispatch');
    $knowledge_run=array_replace($knowledge_args,['action'=>'compare','confirm_share'=>true,'digest'=>$knowledge_preview['digest']]);
    verify(request('POST','/knowledge-compare',array_replace($knowledge_run,['confirm_share'=>false]))->get_status()===403&&
        request('POST','/knowledge-compare',array_replace($knowledge_run,['digest'=>str_repeat('0',64)]))->get_status()===409&&
        request('POST','/knowledge-compare',array_replace($knowledge_args,['sources'=>[['id'=>$diag_private,'offset'=>0],$knowledge_args['sources'][1]]]))->get_status()===404&&
        request('POST','/knowledge-compare',array_replace($knowledge_args,['project'=>$sibling]))->get_status()===404&&
        request('POST','/knowledge-compare',array_replace($knowledge_args,['sources'=>[$knowledge_args['sources'][0],$knowledge_args['sources'][0]]]))->get_status()===422&&
        $compare_calls===3,'PLA-007 direct review refuses unapproved, stale, duplicate and cross-project sources');
    $compare_mode='valid';$knowledge_result=ok(request('POST','/knowledge-compare',$knowledge_run));
    verify($knowledge_result['result']['status']==='potential_conflict'&&$knowledge_result['result']['authority']==='advisory_only'&&$compare_calls===4&&
        $compare_sent===[['source'=>1,'scope'=>'project','text'=>'Different approved text'],['source'=>2,'scope'=>'enterprise','text'=>'New policy: use 15 days.']]&&
        PLA_Core::get($diag_mem)['data']===$compare_original,'PLA-007 direct semantic review sends only pinned excerpts; no mutation');
    $compare_mode='bad';verify(request('POST','/knowledge-compare',$knowledge_run)->get_status()===502,'PLA-007 direct review rejects fabricated quotes');
    $compare_mode='revoke';verify(request('POST','/knowledge-compare',$knowledge_run)->get_status()===409&&$compare_calls===6,'PLA-007 direct review discards result when source permission revoked during model call');
    PLA_Core::update($diag_mem,$compare_original);
    wp_set_current_user($other);verify(request('POST','/knowledge-compare',$knowledge_args)->get_status()===403,'PLA-014 direct knowledge comparison owner only');wp_set_current_user($owner);
    PLA_Core::update($knowledge_second,PLA_Core::get($knowledge_second)['data'],'archived');
    remove_filter('pre_http_request',$compare_mock,19);update_option('pla_advanced',$compare_config,false);
    wp_set_current_user($other);verify(request('GET',$compare_route,[],$diag_scope)->get_status()===403,'PLA-014 comparison owner only');wp_set_current_user($owner);
    PLA_Core::update($diag_project,PLA_Core::get($diag_project)['data'],'archived');
    $we_project=PLA_Core::create('project',$enterprise,'Evidence scope fixture');
    $we_con=PLA_Core::create('conversation',$we_project,'Evidence scope conversation');
    $we_data=['type'=>'objective','enterprise'=>$enterprise,'project'=>$we_project,'raci'=>['R'=>[$agent['id']]],'auto_execute'=>false];
    for($w=0;$w<51;$w++)PLA_Core::create('task',$we_con,'Bounded evidence sample',$we_data,'cancelled');
    PLA_Core::create('task',$we_con,'Multiple R excluded',array_replace($we_data,['raci'=>['R'=>[$agent['id'],$other_agent['id']]]]),'cancelled');
    $we_limit=ok(request('GET',$we_route,[],['enterprise'=>$enterprise,'project'=>$we_project]));
    verify($we_limit['sample_size']===50&&$we_limit['truncated']&&$we_limit['counts']['stopped']===50&&array_sum($we_limit['counts'])===50,
        'PLA-003 evidence sample bounded and single R only');
    PLA_Core::update($we_project,PLA_Core::get($we_project)['data'],'archived');
    verify(request('GET',$we_route,[],['enterprise'=>$enterprise,'project'=>$we_project])->get_status()===404&&
        !in_array($we_project,array_column(ok(request('GET',$we_route,[],['enterprise'=>$enterprise]))['records'],'project'),true),
        'PLA-003 inactive project excluded from enterprise evidence');
    $auto_cancel=ok(request('POST','/task-plan',array_replace($auto_plan,['depends_on'=>[]])))['id'];
    ok(request('PATCH','/task/'.$auto_cancel,['action'=>'cancel']));
    update_option('pla_objective_cursor',0,false);PLA_Objective_Tasks::dispatch_waiting();
    verify(PLA_Core::get($auto_cancel)['state']==='cancelled','PLA-008 cancelled waiting objective cannot be dispatched');
    $auto_revoked=ok(request('POST','/task-plan',array_replace($auto_plan,['depends_on'=>[]])))['id'];
    update_option('pla_objective_cursor',0,false);PLA_Objective_Tasks::dispatch_waiting();
    ok(request('PATCH','/node/'.$enterprise,['ai_allowed'=>false]));
    add_filter('pre_http_request',$auto_mock,11,3);PLA_Core::run($auto_revoked);remove_filter('pre_http_request',$auto_mock,11);
    verify($auto_calls===1&&PLA_Core::get($auto_revoked)['state']==='failed','PLA-014 revoked consent prevents queued autonomous call');
    ok(request('PATCH','/node/'.$enterprise,['ai_allowed'=>true]));
    // Archived objectives remain completed dependencies, not hidden execution evidence.
    $life_task=PLA_Core::get($auto_id);
    $life_list=ok(request('GET','/task-lifecycle',[],['project'=>$project,'state'=>'active']));
    $life_summary=array_column($life_list['items'],null,'id')[$auto_id];
    $life_args=['project'=>$project,'archived'=>true,'digest'=>$life_summary['digest'],'reason'=>'Completed work','confirm'=>true];
    verify($life_summary['can_archive']&&request('POST','/task-lifecycle/'.$auto_id,array_replace($life_args,['project'=>$foreign_project]))->get_status()===404&&
        request('POST','/task-lifecycle/'.$auto_id,array_replace($life_args,['confirm'=>false]))->get_status()===422,'PLA-001 task archive scoped and explicitly confirmed');
    $life_arch=ok(request('POST','/task-lifecycle/'.$auto_id,$life_args));
    $life_saved=PLA_Core::get($auto_id);$life_data=$life_saved['data'];unset($life_data['task_archive']);
    verify($life_arch['archived']&&$life_arch['revision']===1&&$life_saved['state']==='done'&&$life_saved['updated']===$life_task['updated']&&$life_data===$life_task['data']&&
        request('POST','/task-lifecycle/'.$auto_id,$life_args)->get_status()===409&&
        !in_array($auto_id,array_column(ok(request('GET','/task-lifecycle',[],['project'=>$project]))['items'],'id'),true)&&
        in_array($auto_id,array_column(ok(request('GET','/task-lifecycle',[],['project'=>$project,'state'=>'archived']))['items'],'id'),true),
        'PLA-001 archive is revisioned visibility flag only; preserves execution evidence and timestamps');
    verify(ok(request('GET','/task/'.$auto_id))['data']['handoff']===$life_task['data']['handoff'],'PLA-001 archived task detail retains approved handoff');
    // Actual provider payload only contains source-released content on opted-in direct edges.
    $handoff_plan=array_replace($auto_plan,['title'=>'Recipient fixture','depends_on'=>[$auto_id],'receive_handoffs'=>true]);
    $recipient=ok(request('POST','/task-plan',$handoff_plan))['id'];
    update_option('pla_objective_cursor',0,false);PLA_Objective_Tasks::dispatch_waiting();
    add_filter('pre_http_request',$auto_mock,11,3);PLA_Core::run($recipient);remove_filter('pre_http_request',$auto_mock,11);
    $received=PLA_Core::get($recipient);
    verify($received['state']==='needs_review'&&str_contains($auto_body,'APPROVED_HANDOFF_TEXT')&&!str_contains($auto_body,'PRIVATE_HANDOFF_OWNER_EVIDENCE')&&$received['data']['handoff_refs'][0]['source']===$auto_id,'PLA-008 opt-in recipient receives exact approved handoff with provenance, never private evidence');
    $life_restore=ok(request('POST','/task-lifecycle/'.$auto_id,array_replace($life_args,['archived'=>false,'digest'=>$life_arch['digest'],'reason'=>'Show again'])));
    verify(!$life_restore['archived']&&$life_restore['state']==='done'&&$life_restore['revision']===2&&PLA_Core::get($auto_id)['data']['handoff']===$life_task['data']['handoff'],'PLA-001 restore archived objective without replay or changing handoff');
    $no_receipt=ok(request('POST','/task-plan',array_replace($handoff_plan,['receive_handoffs'=>false])))['id'];
    update_option('pla_objective_cursor',0,false);PLA_Objective_Tasks::dispatch_waiting();
    add_filter('pre_http_request',$auto_mock,11,3);PLA_Core::run($no_receipt);remove_filter('pre_http_request',$auto_mock,11);
    verify(!str_contains($auto_body,'APPROVED_HANDOFF_TEXT')&&empty(PLA_Core::get($no_receipt)['data']['handoff_refs']),'PLA-014 no handoff without recipient opt-in');
    verify(is_wp_error(PLA_Objective_Tasks::dependency_context(PLA_Core::get($recipient),$foreign_project)),'PLA-014 cross-project handoff rejected');
    $pending_recipient=ok(request('POST','/task-plan',$handoff_plan))['id'];
    update_option('pla_objective_cursor',0,false);PLA_Objective_Tasks::dispatch_waiting();
    verify(request('POST','/task-plan/'.$auto_id.'/revoke-handoff',['confirm'=>false])->get_status()===422,'PLA-014 handoff revocation requires explicit confirmation');
    $revoked_source=ok(request('POST','/task-plan/'.$auto_id.'/revoke-handoff',['confirm'=>true]));
    verify($revoked_source['state']==='done'&&!empty($revoked_source['data']['handoff']['revoked_at']),'PLA-008 handoff revocation preserves source signoff');
    add_filter('pre_http_request',$auto_mock,11,3);PLA_Core::run($pending_recipient);remove_filter('pre_http_request',$auto_mock,11);
    verify(!str_contains($auto_body,'APPROVED_HANDOFF_TEXT')&&empty(PLA_Core::get($pending_recipient)['data']['handoff_refs']),'PLA-014 revoked handoff omitted even after recipient was queued');
    $inflight_source=ok(request('POST','/task-plan',array_replace($plan,['title'=>'In-flight source','require_signoff'=>true])))['id'];
    $inflight_verified=ok(request('POST','/task-plan/'.$inflight_source.'/verify',['source'=>'Private fixture','evidence'=>['failures'=>0]]));
    ok(request('POST','/task-plan/'.$inflight_source.'/signoff',['digest'=>$inflight_verified['data']['signoff_digest'],'verified_evidence'=>true,'reason'=>'Checked','share_handoff'=>true,'handoff_content'=>'INFLIGHT_APPROVED_OUTPUT']));
    $inflight_recipient=ok(request('POST','/task-plan',array_replace($handoff_plan,['depends_on'=>[$inflight_source]])))['id'];
    update_option('pla_objective_cursor',0,false);PLA_Objective_Tasks::dispatch_waiting();
    $revoke_during_call=function($pre,$args,$url)use($inflight_source){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        ok(request('POST','/task-plan/'.$inflight_source.'/revoke-handoff',['confirm'=>true]));
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'revocation-draft','model'=>'test/draft','usage'=>[],'choices'=>[['message'=>['content'=>'Should not be saved']]]])];
    };
    add_filter('pre_http_request',$revoke_during_call,11,3);PLA_Core::run($inflight_recipient);remove_filter('pre_http_request',$revoke_during_call,11);
    $inflight=PLA_Core::get($inflight_recipient);
    verify($inflight['state']==='failed'&&empty($inflight['data']['draft'])&&!empty($inflight['data']['handoff_refs']),'PLA-014 revocation during provider call rejects result and preserves dispatch provenance');
    // File handoff is independently opted in, exact-version pinned and verified before sending AI.
    $artifact_source=ok(request('POST','/task-plan',array_replace($plan,['title'=>'File handoff source','require_signoff'=>true])))['id'];
    $artifact_verified=ok(request('POST','/task-plan/'.$artifact_source.'/verify',['source'=>'PRIVATE_ARTIFACT_EVIDENCE','evidence'=>['failures'=>0]]));
    $artifact_pin=['artifact'=>$artifact_id,'version'=>2,'sha256'=>hash('sha256','{"unit":"updated"}')];
    $artifact_sign=['digest'=>$artifact_verified['data']['signoff_digest'],'verified_evidence'=>true,'reason'=>'Reviewed exact version','share_artifact'=>true,'artifact_handoff'=>$artifact_pin];
    verify(request('POST','/task-plan/'.$artifact_source.'/signoff',array_replace($artifact_sign,['artifact_handoff'=>array_replace($artifact_pin,['sha256'=>str_repeat('0',64)])]))->get_status()===409,'PLA-009 stale artifact digest blocks source signoff');
    verify(is_wp_error(PLA_Objective_Artifacts::pin($foreign_project,$artifact_pin)),'PLA-014 artifact pin rejects cross-project access');
    $artifact_signed=ok(request('POST','/task-plan/'.$artifact_source.'/signoff',$artifact_sign));
    verify($artifact_signed['state']==='done'&&$artifact_signed['data']['artifact_handoff']['pin']['version']===2&&!isset($artifact_signed['data']['artifact_handoff']['content']),'PLA-009 artifact handoff stores metadata only');
    $file_plan=array_replace($auto_plan,['title'=>'File handoff recipient','depends_on'=>[$artifact_source],'receive_artifacts'=>true]);
    $file_recipient=ok(request('POST','/task-plan',$file_plan))['id'];
    update_option('pla_objective_cursor',0,false);PLA_Objective_Tasks::dispatch_waiting();
    set_transient('pla_google_access','fixture-drive-token',60);$drive_mode='online';
    add_filter('pre_http_request',$drive,20,3);
    add_filter('pre_http_request',$auto_mock,11,3);PLA_Core::run($file_recipient);remove_filter('pre_http_request',$auto_mock,11);
    $file_result=PLA_Core::get($file_recipient);
    $sent=json_decode(json_decode($auto_body,true)['messages'][1]['content'],true);
    verify($file_result['state']==='needs_review'&&$sent['dependencies'][0]['artifact_handoff']['content']==='{"unit":"updated"}'&&!str_contains($auto_body,'PRIVATE_ARTIFACT_EVIDENCE')&&$file_result['data']['artifact_handoff_refs'][0]['version']===2,'PLA-009 receives historical pinned Drive bytes not latest head or private evidence');
    $file_off=ok(request('POST','/task-plan',array_replace($file_plan,['receive_artifacts'=>false])))['id'];
    update_option('pla_objective_cursor',0,false);PLA_Objective_Tasks::dispatch_waiting();
    add_filter('pre_http_request',$auto_mock,11,3);PLA_Core::run($file_off);remove_filter('pre_http_request',$auto_mock,11);
    verify(empty(PLA_Core::get($file_off)['data']['artifact_handoff_refs'])&&!str_contains($auto_body,'artifact_handoff'),'PLA-014 no file transfer without independent recipient consent');
    $file_bad=ok(request('POST','/task-plan',$file_plan))['id'];
    update_option('pla_objective_cursor',0,false);PLA_Objective_Tasks::dispatch_waiting();
    $pinned_id=$artifact_signed['data']['artifact_handoff']['pin']['drive_id'];$original_bytes=$drive_files[$pinned_id];
    $drive_files[$pinned_id]='tampered content';$calls_before=$auto_calls;
    add_filter('pre_http_request',$auto_mock,11,3);PLA_Core::run($file_bad);remove_filter('pre_http_request',$auto_mock,11);
    verify(PLA_Core::get($file_bad)['state']==='failed'&&$auto_calls===$calls_before,'PLA-009 tampered file fails before any AI call');
    $drive_files[$pinned_id]=$original_bytes;
    $file_pending=ok(request('POST','/task-plan',$file_plan))['id'];
    update_option('pla_objective_cursor',0,false);PLA_Objective_Tasks::dispatch_waiting();
    $revoke_file_during_read=function($pre,$args,$url)use($artifact_source,$pinned_id){
        if(str_contains($url,'/drive/v3/files/'.rawurlencode($pinned_id).'?alt=media'))
            ok(request('POST','/task-plan/'.$artifact_source.'/revoke-artifact-handoff',['confirm'=>true]));
        return $pre;
    };
    add_filter('pre_http_request',$revoke_file_during_read,21,3);add_filter('pre_http_request',$auto_mock,11,3);
    PLA_Core::run($file_pending);remove_filter('pre_http_request',$revoke_file_during_read,21);remove_filter('pre_http_request',$auto_mock,11);
    verify(PLA_Core::get($file_pending)['state']==='failed'&&$auto_calls===$calls_before&&!empty(PLA_Core::get($artifact_source)['data']['artifact_handoff']['revoked_at']),'PLA-014 revocation during Drive read prevents AI dispatch');
    remove_filter('pre_http_request',$drive,20);delete_transient('pla_google_access');
    // Tool execution proposes an exact new file; permission alone cannot authorize a write.
    $tool_plan=array_replace($auto_plan,['title'=>'Tool execution fixture','depends_on'=>[],'allow_drive_tool'=>true]);
    verify(request('POST','/task-plan',$tool_plan)->get_status()===403,'PLA-008 tool proposal requires explicit personnel capability');
    ok(request('POST','/agent/'.$agent['id'].'/tool-permission',['enabled'=>true]));
    $tool_draft='{"result":"tool fixture"}';
    $tool_mock=function($pre,$args,$url)use($tool_draft){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'tool-proposal-fixture','model'=>'test/tool','usage'=>[],'choices'=>[['message'=>['content'=>wp_json_encode(['draft'=>$tool_draft,'tool'=>['name'=>'drive.create_text_artifact','title'=>'Tool fixture','format'=>'json']])]]]])];
    };
    $make_tool=function()use($tool_plan,$tool_mock){
        $id=ok(request('POST','/task-plan',$tool_plan))['id'];
        update_option('pla_objective_cursor',0,false);PLA_Objective_Tasks::dispatch_waiting();
        add_filter('pre_http_request',$tool_mock,11,3);PLA_Core::run($id);remove_filter('pre_http_request',$tool_mock,11);
        return PLA_Core::get($id);
    };
    $tool=$make_tool();$tool_id=$tool['id'];
    verify($tool['state']==='needs_review'&&$tool['data']['stage']==='tool_proposed'&&$tool['data']['tool_proposal']['sha256']===hash('sha256',$tool_draft)&&empty($tool['data']['tool_intent']),'PLA-008 AI proposes exact bytes without external write');
    verify(request('POST','/task-plan/'.$tool_id.'/verify',['source'=>'Premature','evidence'=>['failures'=>0]])->get_status()===409,'PLA-008 unresolved tool proposal blocks evidence verification');
    $tool_approval=['digest'=>$tool['data']['tool_digest'],'decision'=>'approve','confirm_write'=>true];
    verify(request('POST','/task-plan/'.$tool_id.'/tool-decision',array_replace($tool_approval,['digest'=>str_repeat('0',64)]))->get_status()===409,'PLA-008 stale tool proposal digest rejected');
    verify(request('POST','/task-plan/'.$tool_id.'/tool-decision',array_replace($tool_approval,['confirm_write'=>false]))->get_status()===403,'PLA-008 separate confirmation required for external write');
    ok(request('POST','/agent/'.$agent['id'].'/tool-permission',['enabled'=>false]));
    verify(request('POST','/task-plan/'.$tool_id.'/tool-decision',$tool_approval)->get_status()===403,'PLA-014 revoked personnel tool grant blocks approval');
    ok(request('POST','/agent/'.$agent['id'].'/tool-permission',['enabled'=>true]));
    ok(request('POST','/task-plan/'.$tool_id.'/tool-decision',$tool_approval));
    verify(request('POST','/task-plan/'.$tool_id.'/tool-decision',$tool_approval)->get_status()===409,'PLA-008 repeated tool approval cannot queue duplicate work');
    $tool_ids=0;$tool_read_fail=false;$tool_remote_id='';
    $tool_drive_fixture=function($pre,$args,$url)use(&$tool_ids,&$tool_remote_id,&$tool_read_fail,&$drive_files){
        if(str_contains($url,'/drive/v3/files/generateIds')){
            $tool_remote_id='tool-fixture-'.(++$tool_ids);
            return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['ids'=>[$tool_remote_id]])];
        }
        if($tool_read_fail&&str_contains($url,'/drive/v3/files/'.$tool_remote_id.'?alt=media')&&isset($drive_files[$tool_remote_id]))
            return new WP_Error('http_request_failed','Synthetic readback outage after upload');
        return $pre;
    };
    set_transient('pla_google_access','fixture-drive-token',60);$drive_mode='online';
    add_filter('pre_http_request',$drive,20,3);add_filter('pre_http_request',$tool_drive_fixture,21,3);
    $writes_before=$upload_attempts;
    PLA_Core::run($tool_id);$prepared_tool=PLA_Core::get($tool_id);
    verify($prepared_tool['state']==='queued'&&$prepared_tool['data']['stage']==='tool_execute'&&$prepared_tool['data']['tool_intent']['drive_id']==='tool-fixture-1'&&$upload_attempts===$writes_before,'PLA-008 tool intent is durable before write');
    PLA_Core::run($tool_id);PLA_Core::run($tool_id);$tool_complete=PLA_Core::get($tool_id);
    $tool_artifact=PLA_Core::get($tool_complete['data']['tool_result']['artifact']??0);
    verify($tool_complete['state']==='needs_review'&&$tool_artifact&&$tool_artifact['data']['origin_task']===$tool_id&&$tool_artifact['data']['sha256']===hash('sha256',$tool_draft)&&$drive_files['tool-fixture-1']===$tool_draft&&$upload_attempts===$writes_before+1,'PLA-009 approved tool creates exactly one verified artifact after ambiguous upload');
    $uncertain_tool=$make_tool();$uncertain_id=$uncertain_tool['id'];
    ok(request('POST','/task-plan/'.$uncertain_id.'/tool-decision',['digest'=>$uncertain_tool['data']['tool_digest'],'decision'=>'approve','confirm_write'=>true]));
    PLA_Core::run($uncertain_id);$tool_read_fail=true;PLA_Core::run($uncertain_id);
    verify(PLA_Core::get($uncertain_id)['state']==='interrupted'&&$upload_attempts===$writes_before+2,'PLA-008 uncertain tool readback blocks further writes');
    $tool_read_fail=false;
    ok(request('POST','/task-plan/'.$uncertain_id.'/tool-reconcile',['confirm_read_only'=>true]));
    PLA_Core::run($uncertain_id);
    verify(PLA_Core::get($uncertain_id)['state']==='needs_review'&&$upload_attempts===$writes_before+2,'PLA-009 read-only reconciliation registers exact file without another upload');
    $denied_tool=$make_tool();$denied_id=$denied_tool['id'];
    ok(request('POST','/task-plan/'.$denied_id.'/tool-decision',['digest'=>$denied_tool['data']['tool_digest'],'decision'=>'approve','confirm_write'=>true]));
    PLA_Core::run($denied_id);
    ok(request('POST','/agent/'.$agent['id'].'/tool-permission',['enabled'=>false]));
    PLA_Core::run($denied_id);
    verify(PLA_Core::get($denied_id)['state']==='interrupted'&&$upload_attempts===$writes_before+2,'PLA-014 revoked capability after allocation blocks external write');
    remove_filter('pre_http_request',$tool_drive_fixture,21);remove_filter('pre_http_request',$drive,20);delete_transient('pla_google_access');
    // Native office tool uses independent capability, semantic readback and durable idempotency key.
    $native_plan=array_replace($auto_plan,['title'=>'Native tool fixture','depends_on'=>[],'allow_office_tool'=>true]);
    verify(request('POST','/task-plan',$native_plan)->get_status()===403,'PLA-008 Workspace capability is independent and default off');
    ok(request('POST','/agent/'.$agent['id'].'/tool-permission',['enabled'=>true,'tool'=>'workspace.create_native']));
    verify(!PLA_Objective_Tools::allowed($agent['id'])&&PLA_Objective_Tools::allowed($agent['id'],PLA_Objective_Tools::OFFICE),'PLA-014 enabling Workspace does not enable Drive text writes');
    verify(is_wp_error(PLA_Objective_Tools::proposal(['name'=>PLA_Objective_Tools::OFFICE,'title'=>'Unsafe','format'=>'sheets'],'[{"not":"a row"}]')),'PLA-009 invalid native tool input rejected');
    $make_native=function($kind,$content)use($native_plan){
        $mock=function($pre,$args,$url)use($kind,$content){
            if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
            return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'native-tool-fixture','model'=>'test/native','usage'=>[],'choices'=>[['message'=>['content'=>wp_json_encode(['draft'=>$content,'tool'=>['name'=>'workspace.create_native','title'=>'Native '.$kind,'format'=>$kind]])]]]])];
        };
        $id=ok(request('POST','/task-plan',$native_plan))['id'];
        update_option('pla_objective_cursor',0,false);PLA_Objective_Tasks::dispatch_waiting();
        add_filter('pre_http_request',$mock,11,3);PLA_Core::run($id);remove_filter('pre_http_request',$mock,11);
        $task=PLA_Core::get($id);
        verify($task['state']==='needs_review'&&$task['data']['stage']==='tool_proposed'&&$task['data']['tool_proposal']['format']===$kind,'PLA-008 native '.$kind.' proposal awaits owner approval');
        return $task;
    };
    $approve_native=function($task){
        return ok(request('POST','/task-plan/'.$task['id'].'/tool-decision',['digest'=>$task['data']['tool_digest'],'decision'=>'approve','confirm_write'=>true]));
    };
    $native_creates=0;$revoke_native=false;
    $native_drive_fixture=function($pre,$args,$url)use(&$native_creates,&$revoke_native,$agent){
        if(parse_url($url,PHP_URL_HOST)==='www.googleapis.com'&&parse_url($url,PHP_URL_PATH)==='/drive/v3/files'&&$args['method']==='POST'&&in_array(json_decode($args['body'],true)['mimeType']??'',PLA_Office::MIME,true)){
            $native_creates++;
            if($revoke_native)ok(request('POST','/agent/'.$agent['id'].'/tool-permission',['enabled'=>false,'tool'=>'workspace.create_native']));
        }
        return $pre;
    };
    set_transient('pla_google_access','fixture-drive-token',60);$drive_mode='online';
    add_filter('pre_http_request',$drive,20,3);add_filter('pre_http_request',$native_drive_fixture,21,3);add_filter('pre_http_request',$office_mock,11,3);
    $native_before=$office_writes;
    foreach(['docs'=>'Native document fixture','sheets'=>[['Name',0,false,'=1+1'],['Data',12.5]],'slides'=>[['title'=>'Native title','body'=>'Slide content']]] as $kind=>$expected){
        $office_kind=$kind;$office_expected=$expected;$office_mode='normal';
        $content=is_string($expected)?$expected:wp_json_encode($expected);
        $native_task=$make_native($kind,$content);
        verify($office_writes===$native_before+$native_creates,'PLA-008 native proposal has not written before approval');
        $native_approved=$approve_native($native_task);
        verify(wp_is_uuid($native_approved['data']['tool_intent']['request_key'],4)&&$native_approved['data']['stage']==='tool_office_create','PLA-008 native request intent is durable before remote creation');
        PLA_Core::run($native_task['id']);PLA_Core::run($native_task['id']);
        $native_done=PLA_Core::get($native_task['id']);$file=PLA_Core::get($native_done['data']['tool_result']['file']??0);
        verify($native_done['state']==='needs_review'&&$file&&$file['data']['office_kind']===$kind&&$file['data']['origin_task']===$native_task['id']&&$file['data']['office_status']==='verified','PLA-009 AI tool creates verified '.$kind.' without bypassing Quality Gate');
        if($kind==='sheets')verify($office_payload['values'][0][3]==='=1+1','PLA-014 AI Sheets text uses RAW, not formula execution');
    }
    verify($native_creates===3&&$office_writes===$native_before+3,'PLA-009 each approved native tool creates and writes once');
    $office_kind='docs';$office_expected='Reconcile native fixture';$office_mode='mismatch';
    $native_uncertain=$make_native('docs',$office_expected);$approve_native($native_uncertain);PLA_Core::run($native_uncertain['id']);
    verify(PLA_Core::get($native_uncertain['id'])['state']==='interrupted'&&$native_creates===4,'PLA-009 native mismatch requires read-only reconciliation');
    $office_mode='normal';
    ok(request('POST','/task-plan/'.$native_uncertain['id'].'/tool-reconcile',['confirm_read_only'=>true]));
    PLA_Core::run($native_uncertain['id']);
    verify(PLA_Core::get($native_uncertain['id'])['state']==='needs_review'&&$native_creates===4&&$office_writes===$native_before+4,'PLA-009 native reconciliation verifies existing file without replay');
    $office_expected='Revoked native fixture';$native_revoked=$make_native('docs',$office_expected);$approve_native($native_revoked);
    $revoke_native=true;PLA_Core::run($native_revoked['id']);$revoke_native=false;
    $revoked_native_task=PLA_Core::get($native_revoked['id']);$revoked_native_file=PLA_Objective_Tools::office_record($revoked_native_task['data']);
    verify($native_creates===5&&$office_writes===$native_before+4&&$revoked_native_task['state']==='interrupted'&&$revoked_native_file['data']['office_status']==='needs_review','PLA-014 revoke during document creation stops native content write');
    remove_filter('pre_http_request',$office_mock,11);remove_filter('pre_http_request',$native_drive_fixture,21);remove_filter('pre_http_request',$drive,20);delete_transient('pla_google_access');
    // AI source bundle is an independently permissioned, approved, immutable Developer Studio revision.
    $code_plan=array_replace($auto_plan,['title'=>'Code tool fixture','depends_on'=>[],'allow_code_tool'=>true]);
    verify(request('POST','/task-plan',$code_plan)->get_status()===403,'PLA-008 source tool defaults to denied');
    ok(request('POST','/agent/'.$agent['id'].'/tool-permission',['enabled'=>true,'tool'=>'developer.create_code_bundle']));
    verify(is_wp_error(PLA_Objective_Tools::proposal(['name'=>PLA_Objective_Tools::CODE,'title'=>'Unsafe','format'=>'bundle'],'[{"path":"../unsafe.php","content":"x"}]')),'PLA-009 source tool rejects traversal');
    $code_draft=wp_json_encode([['path'=>'src/index.js','content'=>'export const answer = 42;'],['path'=>'README.md','content'=>'Fixture']]);
    $make_code=function()use($code_plan,$code_draft){
        $mock=function($pre,$args,$url)use($code_draft){
            if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
            return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'source-tool-fixture','model'=>'test/source','usage'=>[],'choices'=>[['message'=>['content'=>wp_json_encode(['draft'=>$code_draft,'tool'=>['name'=>'developer.create_code_bundle','title'=>'AI source','format'=>'bundle']])]]]])];
        };
        $id=ok(request('POST','/task-plan',$code_plan))['id'];
        update_option('pla_objective_cursor',0,false);PLA_Objective_Tasks::dispatch_waiting();
        add_filter('pre_http_request',$mock,11,3);PLA_Core::run($id);remove_filter('pre_http_request',$mock,11);
        $task=PLA_Core::get($id);
        verify($task['state']==='needs_review'&&$task['data']['stage']==='tool_proposed','PLA-008 source proposal requires approval');
        return $task;
    };
    set_transient('pla_google_access','fixture-drive-token',60);$drive_mode='online';
    add_filter('pre_http_request',$drive,20,3);add_filter('pre_http_request',$tool_drive_fixture,21,3);
    $source_before=$upload_attempts;
    $code_task=$make_code();
    verify($upload_attempts===$source_before,'PLA-008 no code upload before approval');
    $approved_code=$approve_native($code_task);
    verify($approved_code['data']['stage']==='tool_code_create'&&wp_is_uuid($approved_code['data']['tool_intent']['request_key'],4),'PLA-008 durable source intent');
    PLA_Core::run($code_task['id']);PLA_Core::run($code_task['id']);
    $code_done=PLA_Core::get($code_task['id']);$bundle=PLA_Core::get($code_done['data']['tool_result']['bundle']??0);
    verify($code_done['state']==='needs_review'&&$bundle&&$bundle['kind']==='code_bundle'&&$bundle['data']['version']===1&&$bundle['data']['versions'][0]['sha256']===$code_done['data']['tool_proposal']['content_sha256']&&$upload_attempts===$source_before+1,'PLA-009 approved AI source creates one verified Studio revision; Quality Gate remains');
    $code_uncertain=$make_code();$approve_native($code_uncertain);$tool_read_fail=true;PLA_Core::run($code_uncertain['id']);
    verify(PLA_Core::get($code_uncertain['id'])['state']==='interrupted'&&$upload_attempts===$source_before+2,'PLA-008 source readback outage interrupts');
    $tool_read_fail=false;ok(request('POST','/task-plan/'.$code_uncertain['id'].'/tool-reconcile',['confirm_read_only'=>true]));
    PLA_Core::run($code_uncertain['id']);
    verify(PLA_Core::get($code_uncertain['id'])['state']==='needs_review'&&$upload_attempts===$source_before+2,'PLA-009 source reconcile reads exact Drive bytes without replay');
    $code_denied=$make_code();$approve_native($code_denied);
    ok(request('POST','/agent/'.$agent['id'].'/tool-permission',['enabled'=>false,'tool'=>'developer.create_code_bundle']));
    PLA_Core::run($code_denied['id']);
    verify(PLA_Core::get($code_denied['id'])['state']==='interrupted'&&$upload_attempts===$source_before+2,'PLA-014 revoked source grant blocks external write');
    // AI revisions are pinned to the explicitly shared version and restricted to the existing paths.
    $edit_plan=array_replace($auto_plan,['title'=>'AI revise fixture','depends_on'=>[],'share_code'=>true,'code_target'=>['bundle'=>$bundle['id'],'version'=>1]]);
    verify(request('POST','/task-plan',$edit_plan)->get_status()===403,'PLA-008 AI revision permission defaults off');
    ok(request('POST','/agent/'.$agent['id'].'/tool-permission',['enabled'=>true,'tool'=>'developer.revise_code_bundle']));
    verify(request('POST','/task-plan',array_replace($edit_plan,['share_code'=>false]))->get_status()===403,'PLA-014 source sharing requires explicit consent');
    verify(request('POST','/task-plan',array_replace($edit_plan,['code_target'=>['bundle'=>$bundle['id'],'version'=>99]]))->get_status()===409,'PLA-009 unavailable base revision rejected');
    $edit_draft=wp_json_encode([['path'=>'README.md','content'=>'Fixture'],['path'=>'src/index.js','content'=>'export const answer = 43;']]);
    $edit_calls=0;
    $make_edit=function($plan,$draft)use(&$edit_calls){
        $mock=function($pre,$args,$url)use($plan,$draft,&$edit_calls){
            if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
            $edit_calls++;
            $req=json_decode($args['body'],true);$input=json_decode($req['messages'][1]['content'],true);
            verify(($input['selected_source']['pin']['bundle']??0)===$plan['code_target']['bundle']&&($input['selected_source']['pin']['version']??0)===$plan['code_target']['version']&&count($input['selected_source']['files']??[])===2,'PLA-014 exact source pin passed to AI');
            return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'edit-tool-fixture','model'=>'test/source','usage'=>[],'choices'=>[['message'=>['content'=>wp_json_encode(['draft'=>$draft,'tool'=>['name'=>'developer.revise_code_bundle','title'=>'Ignored AI title','format'=>'bundle']])]]]])];
        };
        $id=ok(request('POST','/task-plan',$plan))['id'];
        update_option('pla_objective_cursor',0,false);PLA_Objective_Tasks::dispatch_waiting();
        add_filter('pre_http_request',$mock,11,3);PLA_Core::run($id);remove_filter('pre_http_request',$mock,11);
        return PLA_Core::get($id);
    };
    $edit_start=$upload_attempts;
    $bad_edit=$make_edit($edit_plan,'[{"path":"different.js","content":"bad"}]');
    verify($bad_edit['state']==='failed'&&$upload_attempts===$edit_start,'PLA-009 AI cannot change the granted path set');
    $edit_task=$make_edit($edit_plan,$edit_draft);$stale_edit=$make_edit($edit_plan,$edit_draft);
    verify($edit_task['state']==='needs_review'&&$edit_task['data']['tool_proposal']['target']['version']===1&&array_column($edit_task['data']['tool_proposal']['changes'],'path')===['src/index.js']&&$upload_attempts===$edit_start,'PLA-008 exact changed file reported without writing');
    $approve_native($edit_task);PLA_Core::run($edit_task['id']);PLA_Core::run($edit_task['id']);
    $edit_done=PLA_Core::get($edit_task['id']);$new_bundle=PLA_Core::get($bundle['id']);
    verify($edit_done['state']==='needs_review'&&$edit_done['data']['tool_result']['bundle']===$bundle['id']&&$edit_done['data']['tool_result']['version']===2&&$new_bundle['data']['versions'][0]===$bundle['data']['versions'][0]&&$upload_attempts===$edit_start+1,'PLA-009 AI saves an immutable new revision, preserves the original and awaits Quality Gate');
    $stale_result=request('POST','/task-plan/'.$stale_edit['id'].'/tool-decision',['digest'=>$stale_edit['data']['tool_digest'],'decision'=>'approve','confirm_write'=>true]);
    verify($stale_result->get_status()>=400&&$upload_attempts===$edit_start+1,'PLA-009 stale competing proposal cannot overwrite revision');
    $edit_plan['code_target']['version']=2;
    $edit_draft2=str_replace('43','44',$edit_draft);
    $edit_uncertain=$make_edit($edit_plan,$edit_draft2);$approve_native($edit_uncertain);$tool_remote_id='';$tool_read_fail=true;PLA_Core::run($edit_uncertain['id']);
    verify(PLA_Core::get($edit_uncertain['id'])['state']==='interrupted'&&$upload_attempts===$edit_start+2,'PLA-008 edit upload without readback is interrupted');
    $tool_read_fail=false;ok(request('POST','/task-plan/'.$edit_uncertain['id'].'/tool-reconcile',['confirm_read_only'=>true]));PLA_Core::run($edit_uncertain['id']);
    verify(PLA_Core::get($edit_uncertain['id'])['data']['tool_result']['version']===3&&$upload_attempts===$edit_start+2,'PLA-009 read-only recovery verifies new revision without retransmitting');
    $edit_plan['code_target']['version']=3;
    $edit_revoked=$make_edit($edit_plan,str_replace('44','45',$edit_draft2));$approve_native($edit_revoked);
    ok(request('POST','/agent/'.$agent['id'].'/tool-permission',['enabled'=>false,'tool'=>'developer.revise_code_bundle']));
    PLA_Core::run($edit_revoked['id']);
    verify(PLA_Core::get($edit_revoked['id'])['state']==='interrupted'&&$upload_attempts===$edit_start+2,'PLA-014 revoking AI edit rights blocks write');
    ok(request('POST','/agent/'.$agent['id'].'/tool-permission',['enabled'=>true,'tool'=>'developer.revise_code_bundle']));
    $pre_archive_task=$make_edit($edit_plan,str_replace('44','46',$edit_draft2));$approve_native($pre_archive_task);
    $before_life=$lifecycle_lookup('code_bundle',$bundle['id']);
    $arch_ai=ok(request('POST','/resource-lifecycle/'.$bundle['id'],array_replace($arch_args,['digest'=>$before_life['digest']])));
    ok(request('POST','/resource-lifecycle/'.$bundle['id'],array_replace($restore_life,['digest'=>$arch_ai['digest']])));
    verify(!PLA_Objective_Tools::pin_valid(PLA_Core::get($pre_archive_task['id'])['data'])&&
        request('POST','/task-plan',$edit_plan)->get_status()===409,'PLA-014 restored source invalidates prior AI grants and stale consent form');
    PLA_Core::run($pre_archive_task['id']);
    verify(PLA_Core::get($pre_archive_task['id'])['state']==='interrupted'&&$upload_attempts===$edit_start+2,'PLA-014 old approved AI edit cannot write after archive and restore');
    remove_filter('pre_http_request',$tool_drive_fixture,21);remove_filter('pre_http_request',$drive,20);delete_transient('pla_google_access');
    // AI plan proposals validate graph and live roster, then atomically create children only on approval.
    $plan_request=['conversation'=>$conversation,'goal'=>'Fixture multi-step project','share_planning'=>true];
    verify(request('POST','/objective-plan',array_replace($plan_request,['share_planning'=>false]))->get_status()===403,'PLA-008 AI planner requires explicit sharing consent');
    $plan_job=ok(request('POST','/objective-plan',$plan_request))['id'];
    $step_one=['key'=>'T1','title'=>'Prepare report','instructions'=>'Draft fixture report','critical'=>false,
        'depends_on'=>[],'raci'=>['R'=>[$agent['id']],'A'=>[$agent['id']]],'criteria'=>[['field'=>'report','op'=>'exists']]];
    $step_two=array_replace($step_one,['key'=>'T2','title'=>'Review report','depends_on'=>['T1'],'critical'=>true,
        'raci'=>['R'=>[$agent['id']],'A'=>[$agent['id']],'V'=>[$other_agent['id']]]]);
    $steps=[$step_one,$step_two];
    $live_roster=PLA_Advanced::roster(PLA_Core::get($project),PLA_Core::get($enterprise));
    verify(is_wp_error(PLA_Objective_Planner::validate([array_replace($step_one,['depends_on'=>['T2']]),$step_two],$live_roster)),'PLA-008 planner rejects cycles/forward dependencies');
    verify(is_wp_error(PLA_Objective_Planner::validate([array_replace($step_one,['raci'=>['R'=>[$foreign_agent['id']],'A'=>[$agent['id']]]])],$live_roster)),'PLA-008 planner rejects foreign personnel');
    verify(is_wp_error(PLA_Objective_Planner::validate([$step_one,array_replace($step_two,['raci'=>['R'=>[$agent['id']],'A'=>[$agent['id']],'V'=>[$agent['id']]]])],$live_roster)),'PLA-008 planner rejects dependent critical verifier');
    $planner_mock=function($pre,$args,$url)use($steps){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'planner-fixture','model'=>'test/planner','usage'=>[],'choices'=>[['message'=>['content'=>wp_json_encode(['steps'=>$steps])]]]])];
    };
    add_filter('pre_http_request',$planner_mock,11,3);PLA_Core::run($plan_job);remove_filter('pre_http_request',$planner_mock,11);
    $proposed=PLA_Core::get($plan_job);
    verify($proposed['state']==='needs_review'&&count($proposed['data']['steps'])===2&&empty($proposed['data']['children']),'PLA-008 AI plan remains proposal, no executable children before approval');
    $approve_plan=['digest'=>$proposed['data']['approval_digest'],'share_execution'=>true,'receive_handoffs'=>true,'receive_artifacts'=>true];
    verify(request('POST','/objective-plan/'.$plan_job.'/approve',array_replace($approve_plan,['digest'=>str_repeat('0',64)]))->get_status()===409,'PLA-008 stale AI proposal approval rejected');
    verify(request('POST','/objective-plan/'.$plan_job.'/approve',array_replace($approve_plan,['share_execution'=>false]))->get_status()===403,'PLA-008 planning consent does not authorize child execution');
    ok(request('PATCH','/node/'.$enterprise,['ai_allowed'=>false]));
    verify(request('POST','/objective-plan/'.$plan_job.'/approve',$approve_plan)->get_status()===403,'PLA-014 revoked consent blocks plan activation');
    ok(request('PATCH','/node/'.$enterprise,['ai_allowed'=>true]));
    $approved=ok(request('POST','/objective-plan/'.$plan_job.'/approve',$approve_plan));
    $children=$approved['data']['children'];$first_child=PLA_Core::get($children['T1']);$second_child=PLA_Core::get($children['T2']);
    verify($approved['state']==='done'&&$first_child['state']==='waiting'&&$second_child['data']['depends_on']===[$children['T1']]&&$second_child['data']['require_signoff']&&$second_child['data']['origin_plan']===$plan_job&&$second_child['data']['receive_handoffs']===true&&$second_child['data']['receive_artifacts']===true,'PLA-008 approved DAG atomically creates correctly linked objective tasks');
    verify(request('POST','/objective-plan/'.$plan_job.'/approve',$approve_plan)->get_status()===409,'PLA-008 repeated approval cannot duplicate children');
    // Isolate later existing worker tests from the new fixture queue.
    ok(request('PATCH','/task/'.$children['T1'],['action'=>'cancel']));
    ok(request('PATCH','/task/'.$children['T2'],['action'=>'cancel']));
    // Local assignment uses only scoped profile terms and current bounded R workload.
    $as_ent=PLA_Core::create('enterprise',0,'Assignment fixture',['ai_allowed'=>true]);
    $as_a=PLA_Core::create('agent',$as_ent,'PHP developer',['code'=>'PLA-DEV91','skills'=>['PHP','WordPress'],'duties'=>['PHP']]);
    $as_b=PLA_Core::create('agent',$as_ent,'PHP developer',['code'=>'PLA-DEV92','skills'=>['PHP','WordPress'],'duties'=>['PHP']]);
    $as_c=PLA_Core::create('agent',$as_ent,'Marketing',['code'=>'PLA-MKT91','skills'=>['SEO'],'duties'=>['Marketing']]);
    $as_outside=PLA_Core::create('agent',$as_ent,'PHP WordPress developer',['code'=>'PLA-DEV93','skills'=>['PHP','WordPress'],'duties'=>['PHP']]);
    $as_project=PLA_Core::create('project',$as_ent,'Assignment project',['team'=>[$as_a,$as_b,$as_c]]);
    $as_con=PLA_Core::create('conversation',$as_project,'Assignment chat');
    $as_other=PLA_Core::create('project',$as_ent,'Other workload');
    $as_other_con=PLA_Core::create('conversation',$as_other,'Other chat');
    PLA_Core::create('task',$as_con,'Busy A',['type'=>'objective','raci'=>['R'=>[$as_a]]],'waiting');
    PLA_Core::create('task',$as_other_con,'Off scope',['type'=>'objective','raci'=>['R'=>[$as_b]]],'waiting');
    $as_load=PLA_Workforce_Assignment::workload($as_project);
    verify($as_load['known']&&($as_load['counts'][$as_a]??0)===1&&empty($as_load['counts'][$as_b]),'PLA-003 assignment workload is project-scoped');
    $as_step=['key'=>'T1','title'=>'PHP WordPress','instructions'=>'PHP WordPress','critical'=>true,'depends_on'=>[],'raci'=>['R'=>[$as_c],'A'=>[$as_c],'V'=>[$as_a]],'criteria'=>[['field'=>'output','op'=>'exists']]];
    $as_steps=[$as_step,array_replace($as_step,['key'=>'T2','critical'=>false,'raci'=>['R'=>[$as_c],'A'=>[$as_c]],'depends_on'=>['T1']])];
    $as_mock=function($pre,$args,$url)use($as_steps){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>wp_generate_uuid4(),'model'=>'test/planner','usage'=>[],'choices'=>[['message'=>['content'=>wp_json_encode(['steps'=>$as_steps])]]]])];
    };
    $as_input=['conversation'=>$as_con,'goal'=>'PHP WordPress project','share_planning'=>true,'smart_assignment'=>true];
    add_filter('pre_http_request',$as_mock,11,3);
    $as_plan=ok(request('POST','/objective-plan',$as_input))['id'];PLA_Core::run($as_plan);
    $as_result=PLA_Core::get($as_plan);$as_d=$as_result['data'];
    verify($as_result['state']==='needs_review'&&$as_d['steps'][0]['raci']['R']===[$as_b]&&$as_d['steps'][0]['raci']['V']===[$as_a]&&$as_d['steps'][0]['raci']['A']===[$as_c]&&empty($as_d['children'])&&$as_d['assignment']['steps']['T1']['R']['open']===0,'PLA-003 workload breaks equally qualified tie without changing A or independent V');
    verify($as_d['steps'][1]['raci']['R']===[$as_a]&&!isset($as_d['assignment']['profiles'][$as_outside]),'PLA-003 planned load balances remaining steps and excludes outside team');
    $as_roster=PLA_Advanced::roster(PLA_Core::get($as_project),PLA_Core::get($as_ent));
    $unknown=PLA_Workforce_Assignment::assign([array_replace($as_step,['title'=>'Unmatched','instructions'=>'Unmatched','critical'=>false])],$as_roster,['known'=>false,'counts'=>[]]);
    verify($unknown['steps'][0]['raci']['R']===[$as_c]&&!$unknown['evidence']['load_known'],'PLA-003 weak evidence keeps original AI selection without claiming expertise');
    $as_approve=['digest'=>$as_d['approval_digest'],'share_execution'=>true];
    $as_profile=PLA_Core::get($as_b);
    PLA_Core::update($as_b,array_replace($as_profile['data'],['skills'=>['SEO']]));
    verify(request('POST','/objective-plan/'.$as_plan.'/approve',$as_approve)->get_status()===409,'PLA-003 changed selected profile invalidates assignment approval');
    PLA_Core::update($as_b,$as_profile['data']);
    $as_approved=ok(request('POST','/objective-plan/'.$as_plan.'/approve',$as_approve));
    $as_child=PLA_Core::get($as_approved['data']['children']['T1']);
    verify($as_child['data']['raci']['R']===[$as_b]&&$as_child['data']['assignment_source']['R']['selected']===$as_b&&$as_child['data']['require_signoff'],'PLA-003 exact owner-approved assignment carried to child');
    foreach($as_approved['data']['children'] as $child)ok(request('PATCH','/task/'.$child,['action'=>'cancel']));
    remove_filter('pre_http_request',$as_mock,11);
    // Cancel synthetic workload to avoid affecting subsequent worker tests.
    foreach([[$as_con],[$as_other_con]] as [$conv])foreach(PLA_Core::rows('task',$conv,100) as $node)if($node['state']==='waiting')PLA_Core::update($node['id'],$node['data'],'cancelled');
    // Bounded parallel scheduling: two separate approved text tasks, no tools or shared payloads.
    $parallel_old=PLA_Advanced::cfg();
    update_option('pla_advanced',array_replace($parallel_old,['parallel_objectives'=>true,'paused'=>false,'key_budget'=>0,'models'=>"openai/gpt-4.1-mini\ngoogle/gemini-2.5-flash",'daily_calls'=>1000]),false);
    $pc_project=PLA_Core::create('project',$enterprise,'Parallel objective fixture',['team'=>[$agent['id'],$other_agent['id']]]);
    $pc_conv=PLA_Core::create('conversation',$pc_project,'Parallel objective conversation');
    $pc_base=['conversation'=>$pc_conv,'title'=>'Parallel A','instructions'=>'PRIVATE_TASK_A','depends_on'=>[],'critical'=>false,'auto_execute'=>true,'share_execution'=>true,'raci'=>['R'=>[$agent['id']],'A'=>[$agent['id']]],'criteria'=>[['field'=>'report','op'=>'exists']]];
    $pc_other=array_replace($pc_base,['title'=>'Parallel B','instructions'=>'PRIVATE_TASK_B','raci'=>['R'=>[$other_agent['id']],'A'=>[$other_agent['id']]]]);
    $pc_a=ok(request('POST','/task-plan',$pc_base))['id'];$pc_b=ok(request('POST','/task-plan',$pc_other))['id'];
    $pc_child=ok(request('POST','/task-plan',array_replace($pc_other,['title'=>'Dependent child','depends_on'=>[$pc_a,$pc_b]])))['id'];
    update_option('pla_objective_cursor',$pc_a-1,false);PLA_Objective_Tasks::dispatch_waiting(2);
    verify(PLA_Core::get($pc_a)['state']==='queued'&&PLA_Core::get($pc_b)['state']==='queued'&&PLA_Core::get($pc_child)['state']==='waiting','PLA-008 dispatch two ready jobs while dependent remains blocked');
    verify(!PLA_Objective_Parallel::run_pair($pc_a,$pc_child),'PLA-008 parallel worker rejects unready dependency');
    $pc_mode='ok';$pc_calls=[];
    $pc_fixture=function($unused,$payloads)use(&$pc_mode,&$pc_calls){
        $pc_calls[]=$payloads;$out=[];
        foreach($payloads as $key=>$payload){
            $body=json_decode($payload,true);$in=json_decode($body['messages'][1]['content'],true);
            $out[$key]=['body'=>wp_json_encode(['id'=>'parallel-objective-'.count($pc_calls).'-'.($pc_mode==='duplicate'?'same':$key),'model'=>$body['model'],'usage'=>['total_tokens'=>32],'choices'=>[['finish_reason'=>'stop','message'=>['content'=>'Draft '.$in['title']]]]])];
        }
        if($pc_mode==='partial')$out[array_key_last($out)]=['error'=>'Timeout','uncertain'=>true];
        return $out;
    };
    add_filter('pla_objective_parallel_fixture',$pc_fixture,10,2);
    verify(PLA_Objective_Parallel::run_pair($pc_a,$pc_b),'PLA-008 pair worker atomically claims two distinct objectives');
    $pa=PLA_Core::get($pc_a);$pb=PLA_Core::get($pc_b);
    verify($pa['state']==='needs_review'&&$pb['state']==='needs_review'&&$pa['data']['draft']==='Draft Parallel A'&&$pb['data']['draft']==='Draft Parallel B'&&$pa['data']['gate']==='awaiting_owner_evidence'&&$pa['data']['parallel_dispatch']['batch']===$pb['data']['parallel_dispatch']['batch']&&$pa['data']['usage']['total_tokens']===32,'PLA-008 independently checkpoint drafts, shared batch ID only, owner evidence still required');
    verify(str_contains($pc_calls[0][$pc_a],'PRIVATE_TASK_A')&&!str_contains($pc_calls[0][$pc_a],'PRIVATE_TASK_B')&&str_contains($pc_calls[0][$pc_b],'PRIVATE_TASK_B')&&!str_contains($pc_calls[0][$pc_b],'PRIVATE_TASK_A'),'PLA-014 no cross-task payload sharing in parallel worker');
    update_option('pla_objective_cursor',$pc_child-1,false);PLA_Objective_Tasks::dispatch_waiting(2);
    verify(PLA_Core::get($pc_child)['state']==='waiting','PLA-008 dependent waits for actual completion, not merely draft return');
    foreach(['partial','duplicate'] as $mode){
        $pc_mode=$mode;
        $a=ok(request('POST','/task-plan',$pc_base))['id'];$b=ok(request('POST','/task-plan',$pc_other))['id'];
        update_option('pla_objective_cursor',$a-1,false);PLA_Objective_Tasks::dispatch_waiting(2);
        verify(PLA_Objective_Parallel::run_pair($a,$b),'PLA-008 dispatch parallel fixture '.$mode);
        $aa=PLA_Core::get($a);$bb=PLA_Core::get($b);
        verify($aa['state']===($mode==='partial'?'needs_review':'failed')&&$bb['state']===($mode==='partial'?'interrupted':'failed')&&!isset($bb['data']['draft']),'PLA-008 quarantine invalid result without replay '.$mode);
        $n=count($pc_calls);PLA_Core::run($b);verify(count($pc_calls)===$n,'PLA-008 no automatic replay '.$mode);
    }
    remove_filter('pla_objective_parallel_fixture',$pc_fixture,10);
    ok(request('PATCH','/task/'.$pc_child,['action'=>'cancel']));
    update_option('pla_advanced',$parallel_old,false);
    // Cloud requests are idempotent queue entries, not long synchronous REST calls.
    $cloud_mode='success';$cloud_calls=0;
    $cloud_mock=function($pre,$args,$url)use(&$cloud_mode,&$cloud_calls){
        if($url!=='https://openrouter.ai/api/v1/responses')return $pre;
        $cloud_calls++;
        if($cloud_mode==='rate')return ['response'=>['code'=>429],'headers'=>['retry-after'=>60],'body'=>'{}'];
        if($cloud_mode==='timeout')return new WP_Error('http_request_failed','Fixture timeout');
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'fixture-response','status'=>'completed','model'=>'test/cloud','usage'=>['total_tokens'=>12],'output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>'Provider text only']]]]])];
    };
    add_filter('pre_http_request',$cloud_mock,11,3);
    $cloud_input=['conversation'=>$conversation,'tool'=>'search','prompt'=>'Cloud queue fixture','confirm'=>true,'request_key'=>wp_generate_uuid4()];
    $cloud_response=request('POST','/cloud',$cloud_input);$cloud=ok($cloud_response)['task'];
    verify($cloud_response->get_status()===202&&$cloud_calls===0&&ok(request('POST','/cloud',$cloud_input))['task']===$cloud,'PLA-008 cloud REST enqueues exactly once without provider execution');
    verify(request('POST','/cloud',array_replace($cloud_input,['prompt'=>'Different']))->get_status()===409,'PLA-008 cloud idempotency key cannot change prompt');
    PLA_Core::run($cloud);
    $cloud_result=PLA_Core::get($cloud);
    verify($cloud_calls===1&&$cloud_result['state']==='needs_review'&&$cloud_result['data']['gate']==='provider_output_unverified','PLA-008 provider text does not constitute verified tool completion');
    $cloud_rate=ok(request('POST','/cloud',array_replace($cloud_input,['request_key'=>wp_generate_uuid4()])))['task'];
    $cloud_mode='rate';PLA_Core::run($cloud_rate);PLA_Core::run($cloud_rate);
    verify($cloud_calls===2&&PLA_Core::get($cloud_rate)['state']==='queued','PLA-008 cloud rate-limit checkpoint waits instead of calling twice');
    ok(request('PATCH','/task/'.$cloud_rate,['action'=>'cancel']));
    $cloud_timeout=ok(request('POST','/cloud',array_replace($cloud_input,['request_key'=>wp_generate_uuid4()])))['task'];
    $cloud_mode='timeout';PLA_Core::run($cloud_timeout);
    verify(PLA_Core::get($cloud_timeout)['state']==='interrupted'&&request('POST','/retry/'.$cloud_timeout)->get_status()===409,'PLA-008 uncertain cloud request cannot retry without acknowledgment');
    ok(request('POST','/retry/'.$cloud_timeout,['acknowledge_uncertain'=>true]));
    ok(request('PATCH','/task/'.$cloud_timeout,['action'=>'cancel']));
    remove_filter('pre_http_request',$cloud_mock,11);
    // A valid signoff digest is invalidated by a new evidence revision, and blocked by live dependencies.
    $sign_task=ok(request('POST','/task-plan',array_replace($plan,['require_signoff'=>true])))['id'];
    $sign_v1=ok(request('POST','/task-plan/'.$sign_task.'/verify',['source'=>'Fixture revision one','evidence'=>['failures'=>0]]));
    $sign_v2=ok(request('POST','/task-plan/'.$sign_task.'/verify',['source'=>'Fixture revision two','evidence'=>['failures'=>0]]));
    $attestation=['digest'=>$sign_v1['data']['signoff_digest'],'reason'=>'Fixture evidence verified','verified_evidence'=>true];
    verify(request('POST','/task-plan/'.$sign_task.'/signoff',$attestation)->get_status()===409,'PLA-008 old signoff digest rejected after new evidence');
    $attestation['digest']=$sign_v2['data']['signoff_digest'];
    $dep=PLA_Core::get($task);
    PLA_Core::update($task,$dep['data'],'failed');
    verify(request('POST','/task-plan/'.$sign_task.'/signoff',$attestation)->get_status()===409,'PLA-008 dependency checked again at signoff');
    PLA_Core::update($task,$dep['data'],'done');
    verify(ok(request('POST','/task-plan/'.$sign_task.'/signoff',$attestation))['state']==='done','PLA-008 valid owner signoff resumes when dependency is restored');
    // Evolution never mutates a target until the exact proposal is approved.
    $evo_target=ok(request('POST','/records',['project'=>$project,'kind'=>'skill','title'=>'SOP evolution','content'=>'Original SOP','share_ai'=>true]));
    $evo_id=$evo_target['id'];$evo_path='/evolution/'.$evo_id;
    $scope=['enterprise'=>$enterprise,'project'=>$project];
    $initial=ok(request('GET',$evo_path,[],$scope));
    $proposal_input=$scope+['base_digest'=>$initial['base_digest'],'field'=>'content','value'=>'Improved SOP','source'=>'Owner test note','evidence'=>'Fixture inspection','reason'=>'Clarify sequence'];
    $evo=ok(request('POST',$evo_path,$proposal_input));
    verify($evo['state']==='pending'&&PLA_Core::get($evo_id)['data']['content']==='Original SOP','PLA-011 proposal does not silently mutate source');
    verify(ok(request('POST',$evo_path,$proposal_input))['id']===$evo['id'],'PLA-011 duplicate pending proposal is reused');
    verify(request('POST',$evo_path,array_replace($proposal_input,['field'=>'share_ai','value'=>'false']))->get_status()===422,'PLA-011 cannot propose privilege or consent changes');
    verify(request('GET',$evo_path,[],['enterprise'=>$foreign,'project'=>$foreign_project])->get_status()===404,'PLA-011 evolution source scoped to enterprise and project');
    $review_path='/evolution-review/'.$evo['id'];
    $approve=$scope+['action'=>'apply','reason'=>'Owner checked evidence','confirmed'=>true,'digest'=>$evo['digest']];
    verify(request('POST',$review_path,array_replace($approve,['digest'=>str_repeat('0',64)]))->get_status()===409,'PLA-011 stale approval digest rejected');
    $applied=ok(request('POST',$review_path,$approve));
    $changed=PLA_Core::get($evo_id);
    verify($applied['state']==='applied'&&$changed['data']['content']==='Improved SOP'&&$changed['data']['version']===2&&$changed['data']['share_ai']===true,'PLA-011 owner approval changes only allowed field and creates revision');
    verify(count(PLA_Core::rows('record_version',$evo_id))===1,'PLA-011 original record revision preserved');
    $rolled=ok(request('POST',$review_path,array_replace($approve,['action'=>'rollback','digest'=>$applied['digest']])));
    verify($rolled['state']==='rolled_back'&&PLA_Core::get($evo_id)['data']['version']===3&&PLA_Core::get($evo_id)['data']['content']==='Original SOP','PLA-011 rollback appends revision without destroying history');
    $agent_scope=['enterprise'=>$enterprise,'project'=>0];
    $agent_path='/evolution/'.$agent['id'];
    $agent_initial=ok(request('GET',$agent_path,[],$agent_scope));
    $agent_proposal=$agent_scope+['base_digest'=>$agent_initial['base_digest'],'field'=>'skills','value'=>['Revised QA skill'],'source'=>'Owner fixture','evidence'=>'Fixture result','reason'=>'Skill update'];
    $agent_evo=ok(request('POST',$agent_path,$agent_proposal));
    $agent_approve=$agent_scope+['action'=>'apply','reason'=>'Owner approved','confirmed'=>true,'digest'=>$agent_evo['digest']];
    $agent_applied=ok(request('POST','/evolution-review/'.$agent_evo['id'],$agent_approve));
    verify(PLA_Core::get($agent['id'])['data']['uuid']===$agent['data']['uuid']&&PLA_Core::get($agent['id'])['data']['code']===$agent['data']['code'],'PLA-011 evolution preserves employee identity');
    ok(request('PATCH','/node/'.$agent['id'],['skills'=>'Newer manual skill']));
    verify(request('POST','/evolution-review/'.$agent_evo['id'],array_replace($agent_approve,['action'=>'rollback','digest'=>$agent_applied['digest']]))->get_status()===409,'PLA-011 rollback cannot overwrite newer manual edit');
    $stale=ok(request('GET',$agent_path,[],$agent_scope));
    $stale_proposal=ok(request('POST',$agent_path,array_replace($agent_proposal,['base_digest'=>$stale['base_digest']])));
    ok(request('PATCH','/node/'.$agent['id'],['summary'=>'Newer manual profile']));
    verify(request('POST','/evolution-review/'.$stale_proposal['id'],array_replace($agent_approve,['digest'=>$stale_proposal['digest']]))->get_status()===409,'PLA-011 outdated proposal cannot overwrite changed profile');
    $fresh_agent=ok(request('GET',$agent_path,[],$agent_scope));
    verify(request('POST',$agent_path,array_replace($agent_proposal,['base_digest'=>$fresh_agent['base_digest'],'mode'=>'ai','share_evidence'=>false]))->get_status()===403,'PLA-014 AI evolution requires explicit evidence consent');
    $evo_ai_calls=0;
    $evo_ai_mock=function($pre,$args,$url)use(&$evo_ai_calls){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $evo_ai_calls++;
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'evolution-fixture','model'=>'test/evolution','usage'=>['total_tokens'=>15],
            'choices'=>[['message'=>['content'=>'{"value":"AI proposed SOP","reason":"Based on owner fixture; not independently verified"}']]]])];
    };
    add_filter('pre_http_request',$evo_ai_mock,11,3);
    $evo_fresh=ok(request('GET',$evo_path,[],$scope));
    $ai_proposal=ok(request('POST',$evo_path,array_replace($proposal_input,['base_digest'=>$evo_fresh['base_digest'],'mode'=>'ai','share_evidence'=>true])));
    verify($evo_ai_calls===1&&$ai_proposal['state']==='pending'&&$ai_proposal['data']['model']==='test/evolution'&&PLA_Core::get($evo_id)['data']['content']==='Original SOP','PLA-011 AI generation creates only a pending sourced proposal');
    $denied_memory=ok(request('POST','/records',['project'=>$project,'kind'=>'memory','title'=>'Private evolution','content'=>'Private','share_ai'=>false]));
    $denied_path='/evolution/'.$denied_memory['id'];
    $denied_snapshot=ok(request('GET',$denied_path,[],$scope));
    verify(request('POST',$denied_path,array_replace($proposal_input,['base_digest'=>$denied_snapshot['base_digest'],'mode'=>'ai','share_evidence'=>true]))->get_status()===403&&$evo_ai_calls===1,'PLA-014 private record never reaches AI evolution provider');
    remove_filter('pre_http_request',$evo_ai_mock,11);
    $rejected=ok(request('POST','/evolution-review/'.$ai_proposal['id'],array_replace($approve,['action'=>'reject','digest'=>$ai_proposal['digest']])));
    $evo_history=$special_lookup('evolution',$evo_id,$ai_proposal['id'],$scope);
    $evo_before=PLA_Core::get($ai_proposal['id']);
    verify($special_change($ai_proposal['id'],$evo_history['digest'],'archived',['enterprise'=>$foreign,'project'=>$foreign_project])->get_status()===404,'PLA-001 evolution history scoped');
    $ev_archive=ok($special_change($ai_proposal['id'],$evo_history['digest'],'archived',$scope));
    $ev_record=PLA_Core::get($ai_proposal['id']);$ev_data=$ev_record['data'];unset($ev_data['history_archive']);
    verify($ev_record['updated']===$evo_before['updated']&&$ev_data===$evo_before['data']&&$ev_record['state']==='rejected'&&!in_array($ai_proposal['id'],array_column(ok(request('GET',$evo_path,[],$scope))['proposals'],'id'),true),'PLA-001 archived evolution retains evidence and terminal state');
    verify($special_change($ai_proposal['id'],$evo_history['digest'],'active',$scope)->get_status()===409,'PLA-001 stale lifecycle digest rejected');
    ok($special_change($ai_proposal['id'],$ev_archive['digest'],'active',$scope));
    verify($rejected['state']==='rejected'&&PLA_Core::get($evo_id)['data']['content']==='Original SOP','PLA-011 rejected AI proposal leaves content unchanged');
    $scan_agent=PLA_Core::create('agent',$enterprise,'Missing skills fixture',PLA_Core::agent_profile(['role'=>'Audit'],'PLA-AUD99'));
    $scan_other=PLA_Core::create('agent',$foreign,'Foreign scan sentinel',PLA_Core::agent_profile(['role'=>'Audit'],'PLA-AUD99'));
    $scan_record=PLA_Core::create('memory',$project,'Old record fixture',['content'=>'Unverified old note','version'=>1,'share_ai'=>false]);
    global $wpdb;
    $wpdb->update(PLA_Core::table(),['updated'=>gmdate('Y-m-d H:i:s',time()-91*86400)],['id'=>$scan_record]);
    $scan=ok(request('GET','/evolution-scan',[],['enterprise'=>$enterprise,'project'=>$project,'after'=>$scan_agent-1]));
    $scan_ids=array_column($scan['signals'],'target');
    verify(in_array($scan_agent,$scan_ids,true)&&in_array($scan_record,$scan_ids,true)&&!in_array($scan_other,$scan_ids,true),'PLA-011 scoped discovery returns missing profile and stale record signals only in current enterprise');
    verify(request('GET','/evolution-scan',[],['enterprise'=>$enterprise,'project'=>$foreign_project])->get_status()===404,'PLA-011 discovery rejects foreign project');
    for($i=0;$i<45;$i++) PLA_Core::create('memory',$project,'Scan pagination fixture '.$i,['content'=>'Note','version'=>1]);
    $page_one=ok(request('GET','/evolution-scan',[],['enterprise'=>$enterprise,'project'=>$project,'after'=>$scan_record]));
    verify($page_one['checked']===40&&is_int($page_one['next_after']),'PLA-011 discovery uses bounded pages');
    $page_two=ok(request('GET','/evolution-scan',[],['enterprise'=>$enterprise,'project'=>$project,'after'=>$page_one['next_after']]));
    verify($page_two['checked']===5&&$page_two['next_after']===null,'PLA-011 discovery scans remaining older or newer records without dropping pages');
    // Fixed-repository, exact SHA and immutable archive authorization for staging review only.
    $release_sha=str_repeat('a',40);$release_id=123456;$release_archive=str_repeat('b',64);
    $release_run=['id'=>$release_id,'repository'=>['id'=>42,'full_name'=>'capt4780/projifylab'],'head_repository'=>['full_name'=>'capt4780/projifylab'],
        'path'=>'.github/workflows/ai-workspace-ci.yml','head_branch'=>'projifylab-ai-workspace','head_sha'=>$release_sha,
        'status'=>'completed','conclusion'=>'success','event'=>'push','run_attempt'=>1];
    $release_artifact=['id'=>234567,'name'=>'projifylab-ci-'.$release_sha,'expired'=>false,'digest'=>'sha256:'.$release_archive,
        'expires_at'=>gmdate('c',time()+86400),'size_in_bytes'=>12345,'workflow_run'=>['id'=>$release_id,'repository_id'=>42,'head_repository_id'=>42,
        'head_sha'=>$release_sha,'head_branch'=>'projifylab-ai-workspace']];
    verify(!is_wp_error(PLA_Self_Development::verify_run($release_run,[$release_artifact],$release_id,$release_sha,time())),'PLA-012 exact CI archive metadata accepted');
    foreach(['head_sha'=>str_repeat('f',40),'head_branch'=>'main','conclusion'=>'failure','path'=>'.github/workflows/build.yml'] as $field=>$bad)
        verify(is_wp_error(PLA_Self_Development::verify_run(array_replace($release_run,[$field=>$bad]),[$release_artifact],$release_id,$release_sha,time())),'PLA-012 rejects incorrect CI '.$field);
    verify(is_wp_error(PLA_Self_Development::verify_run($release_run,[$release_artifact,$release_artifact],$release_id,$release_sha,time())),'PLA-012 rejects ambiguous duplicate artifact');
    verify(is_wp_error(PLA_Self_Development::verify_run($release_run,[array_replace($release_artifact,['expired'=>true])],$release_id,$release_sha,time())),'PLA-012 rejects expired artifact');
    $rsa=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($rsa,$release_key);
    $cfg=PLA_Core::config();$cfg['github_app']='123';$cfg['github_installation']='456';update_option('pla_config',$cfg,false);
    PLA_Core::put_secret('github_key',$release_key);
    $gh_calls=[];
    $gh_fixture=function($pre,$args,$url)use(&$release_run,&$release_artifact,&$gh_calls,$release_id){
        if(!str_starts_with($url,'https://api.github.com/'))return $pre;
        $gh_calls[]=[$args['method'],$url];
        $data=match($url){
            'https://api.github.com/app/installations/456/access_tokens'=>['token'=>'fixture-token'],
            'https://api.github.com/repos/capt4780/projifylab/actions/runs/'.$release_id=>$release_run,
            'https://api.github.com/repos/capt4780/projifylab/actions/runs/'.$release_id.'/artifacts?per_page=100'=>['total_count'=>1,'artifacts'=>[$release_artifact]],
            default=>null};
        if($data===null)return new WP_Error('unexpected_request','Unexpected GitHub request');
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode($data)];
    };
    add_filter('pre_http_request',$gh_fixture,11,3);
    $rc=ok(request('POST','/release-candidates',['run_id'=>$release_id,'sha'=>$release_sha,'confirm'=>true]));
    verify($rc['state']==='pending'&&$rc['data']['production']==='blocked','PLA-012 CI candidate not a production release');
    $approval=['decision'=>'approve_staging','digest'=>$rc['digest'],'reason'=>'Review fixture staging','confirm'=>true];
    verify(request('POST','/release-candidates/'.$rc['id'].'/review',array_replace($approval,['decision'=>'deploy']))->get_status()===422,'PLA-012 production deployment endpoint unavailable');
    $release_artifact['digest']='sha256:'.str_repeat('c',64);
    verify(request('POST','/release-candidates/'.$rc['id'].'/review',$approval)->get_status()===409,'PLA-012 changed archive checksum invalidates approval');
    $release_artifact['digest']='sha256:'.$release_archive;
    $signed_release=ok(request('POST','/release-candidates/'.$rc['id'].'/review',$approval));
    verify($signed_release['state']==='staging_approved'&&$signed_release['data']['approval']['scope']==='staging_review_only','PLA-012 owner approves exact candidate for staging review only');
    verify(!array_filter($gh_calls,fn($call)=>$call[0]!=='GET'&&!str_contains($call[1],'/access_tokens')),'PLA-012 candidate never writes to GitHub source or dispatches deployment');
    $release_history=$special_lookup('release_candidate',0,$rc['id']);
    $release_calls=count($gh_calls);
    $arch_release=ok($special_change($rc['id'],$release_history['digest'],'archived'));
    verify(!in_array($rc['id'],array_column(ok(request('GET','/release-candidates')),'id'),true)&&PLA_Core::get($rc['id'])['state']==='staging_approved','PLA-001 archived release keeps approval but hides from active list');
    ok($special_change($rc['id'],$arch_release['digest'],'active'));
    verify(count($gh_calls)===$release_calls,'PLA-001 release archive and restore does not contact GitHub');
    remove_filter('pre_http_request',$gh_fixture,11);
    // Shared requirements must not silently disappear through the bounded context window.
    $coverage_project=PLA_Core::create('project',$enterprise,'Locked coverage audit');
    $coverage_conversation=PLA_Core::create('conversation',$coverage_project,'Coverage chat');
    $coverage_chain=PLA_Core::chain($coverage_conversation);
    $full_lock=PLA_Core::create('requirement',$coverage_project,'Short lock',['locked'=>true,'share_ai'=>true,'content'=>'Exact requirement','version'=>1]);
    $coverage_context=PLA_Advanced::context($coverage_chain[1],$coverage_chain[2],$coverage_chain[0],'Check');
    $complete=PLA_Advanced::locked_coverage($coverage_project,$coverage_context['records']);
    verify($complete['total']===1&&$complete['missing']===0&&!$complete['unreadable'],'PLA-007 full shared locked requirement included');
    $long_lock=PLA_Core::create('requirement',$coverage_project,'Long lock',['locked'=>true,'share_ai'=>true,'content'=>str_repeat('x',2001),'version'=>1]);
    $coverage_context=PLA_Advanced::context($coverage_chain[1],$coverage_chain[2],$coverage_chain[0],'Check');
    $partial=PLA_Advanced::locked_coverage($coverage_project,$coverage_context['records']);
    verify($partial['missing']===1&&$partial['total']===2,'PLA-007 truncated locked requirement detected despite citation');
    for($i=0;$i<45;$i++)PLA_Core::create('requirement',$coverage_project,'Extra lock '.$i,['locked'=>true,'share_ai'=>true,'content'=>'Require '.$i,'version'=>1]);
    $coverage_context=PLA_Advanced::context($coverage_chain[1],$coverage_chain[2],$coverage_chain[0],'Check');
    $partial=PLA_Advanced::locked_coverage($coverage_project,$coverage_context['records']);
    verify($partial['total']===47&&$partial['missing']>=31,'PLA-007 all locked requirements counted beyond candidate and context limits');
    $gate_task=PLA_Core::create('task',$coverage_conversation,'Coverage gate fixture',['type'=>'chat'],'running');
    PLA_Advanced::finish($gate_task,['locked_coverage'=>$partial,'locked_incomplete'=>true],$coverage_chain[0],'Draft fixture','ai_review_pass');
    verify(PLA_Core::get($gate_task)['data']['gate']==='needs_review','PLA-007 omitted shared requirements cannot earn review pass');
    $changed_project=PLA_Core::create('project',$enterprise,'Changed lock audit');
    $changed_conv=PLA_Core::create('conversation',$changed_project,'Changed lock chat');
    $changed_chain=PLA_Core::chain($changed_conv);
    $changed_id=PLA_Core::create('requirement',$changed_project,'Original lock',['locked'=>true,'share_ai'=>true,'content'=>'First','version'=>1]);
    $ctx=PLA_Advanced::context($changed_chain[1],$changed_chain[2],$changed_chain[0],'Check');
    $before_lock=PLA_Advanced::locked_coverage($changed_project,$ctx['records']);
    PLA_Core::update($changed_id,['locked'=>true,'share_ai'=>true,'content'=>'Second','version'=>2]);
    $changed_task=PLA_Core::create('task',$changed_conv,'Changed gate fixture',['type'=>'chat'],'running');
    PLA_Advanced::finish($changed_task,['locked_coverage'=>$before_lock],$changed_chain[0],'Draft fixture','ai_review_pass');
    verify(PLA_Core::get($changed_task)['data']['locked_gate']['changed']===true&&PLA_Core::get($changed_task)['data']['gate']==='needs_review','PLA-007 changed locked revision invalidates final gate');
    // Parallel review uses two reserved calls and cannot auto-pass on partial results or alias collisions.
    ok(request('POST','/advanced-settings',['mode'=>'team','models'=>"test/primary\ntest/strong\ntest/third",'daily_calls'=>1000,'cross_review'=>true,'parallel_review'=>true]));
    verify(PLA_Parallel_Review::available(),'PLA-005 CI has the cURL parallel transport capability');
    $parallel_project=ok(request('POST','/project',['enterprise'=>$enterprise,'name'=>'Parallel fixture','team'=>[$agent['id'],$other_agent['id']]]))['id'];
    $parallel_conv=ok(request('POST','/conversation',['project'=>$parallel_project]))['id'];
    $parallel_batch=0;$parallel_mode='success';$parallel_payloads=[];
    $parallel_fixture=function($pre,$payloads)use(&$parallel_batch,&$parallel_mode,&$parallel_payloads){
        $parallel_batch++;$parallel_payloads=$payloads;$out=[];$i=0;
        foreach($payloads as $model=>$body){
            $i++;
            if($parallel_mode==='partial'&&$i===2){$out[$model]=['error'=>'Fixture timeout','uncertain'=>true];continue;}
            $out[$model]=['body'=>wp_json_encode(['model'=>$parallel_mode==='alias'?'test/same-review':$model,'id'=>'parallel-gen-'.$i,
                'usage'=>['total_tokens'=>10,'cost'=>0.001],'choices'=>[['finish_reason'=>'stop','message'=>['content'=>'{"pass":true,"findings":[],"summary":"Fixture review"}']]]]),'latency_ms'=>100];
        }
        return $out;
    };
    add_filter('pla_parallel_review_fixture',$parallel_fixture,10,2);
    add_filter('pre_http_request',$custom_models,11,3);
    foreach(['success','partial','alias'] as $mode){
        $parallel_mode=$mode;
        $parallel_task=ok(request('POST','/chat',['conversation'=>$parallel_conv,'text'=>'Parallel '.$mode]))['task'];
        PLA_Core::run($parallel_task);PLA_Core::run($parallel_task);
        $call_option='pla_calls_'.gmdate('Ymd');$before=(int)get_option($call_option,0);
        PLA_Core::run($parallel_task);
        $result=PLA_Core::get($parallel_task);
        verify($result['state']==='needs_review'&&count($result['data']['parallel_reviews'])===2&&$result['data']['parallel_status']==='returned','PLA-005 parallel batch records two outcomes '.$mode);
        verify((int)get_option($call_option)===$before+2,'PLA-005 atomically reserves two calls '.$mode);
        verify($result['data']['gate']===($mode==='success'?'ai_review_pass':'needs_review'),'PLA-005 parallel gate '.$mode);
        if($mode==='partial')verify($result['data']['uncertain']===true,'PLA-008 partial timeout retained without replay');
        PLA_Core::run($parallel_task);
    }
    verify($parallel_batch===3&&count($parallel_payloads)===2,'PLA-005 one two-request batch per task, no automatic replay');
    remove_filter('pla_parallel_review_fixture',$parallel_fixture,10);
    remove_filter('pre_http_request',$custom_models,11);
    $call_option='pla_calls_'.gmdate('Ymd');$before=(int)get_option($call_option);
    ok(request('POST','/advanced-settings',['mode'=>'team','daily_calls'=>min(1000,$before+1)]));
    verify(is_wp_error(PLA_Advanced::reserve(2))&&(int)get_option($call_option)===$before,'PLA-005 insufficient two-call budget reserves neither call');
    ok(request('POST','/advanced-settings',['mode'=>'team','daily_calls'=>1000]));
    $abandoned=PLA_Core::create('task',$parallel_conv,'Abandoned parallel fixture',['type'=>'chat','stage'=>'review','parallel_attempted'=>true,'parallel_status'=>'dispatching'],'interrupted');
    verify(request('POST','/retry/'.$abandoned,['acknowledge_uncertain'=>true])->get_status()===409,'PLA-008 uncertain parallel dispatch cannot silently replay as sequential review');
    // Local autonomous monitoring: one durable signal per target, no edits or provider calls.
    $mon_prior=get_option(PLA_Evolution_Monitor::OPTION,[]);
    $mon_agent=PLA_Core::create('agent',$enterprise,'Monitor fixture',['skills'=>[],'duties'=>[],'sop'=>'']);
    $mon_foreign=PLA_Core::create('agent',$foreign,'Foreign monitor fixture',['skills'=>[],'duties'=>[],'sop'=>'']);
    $mon_data=PLA_Core::get($mon_agent)['data'];
    verify(ok(request('GET','/evolution-monitor'))['enabled']===false,'PLA-011 automatic monitoring defaults off');
    ok(request('POST','/evolution-monitor',['enabled'=>true,'scan_now'=>true,'confirm'=>true]));
    $mon_cfg=PLA_Evolution_Monitor::config();$mon_cfg['cursor']=$mon_agent-1;update_option(PLA_Evolution_Monitor::OPTION,$mon_cfg,false);
    $mon_calls=$calls;PLA_Evolution_Monitor::tick();
    $mon_rows=PLA_Core::rows('evolution_signal',$mon_agent);
    verify(count($mon_rows)===1&&$mon_rows[0]['state']==='open'&&$mon_rows[0]['data']['level']==='E1'&&$calls===$mon_calls,'PLA-011 scheduled local scan creates durable metadata signal without AI call');
    verify(PLA_Core::get($mon_agent)['data']===$mon_data,'PLA-011 automatic scan does not change employee profile');
    $mon_sig=$mon_rows[0];$mon_id=$mon_sig['id'];
    $mon_scope=['enterprise'=>$enterprise,'project'=>0,'after'=>$mon_id-1];
    $listed=ok(request('GET','/evolution-signals',[],$mon_scope));
    verify(in_array($mon_id,array_column($listed['signals'],'id'),true)&&!in_array($mon_foreign,array_column($listed['signals'],'target'),true),'PLA-011 monitor listing excludes foreign company');
    $dismiss=['enterprise'=>$enterprise,'project'=>0,'digest'=>$mon_sig['data']['digest'],'confirm'=>true];
    verify(request('POST','/evolution-signals/'.$mon_id.'/dismiss',array_replace($dismiss,['enterprise'=>$foreign]))->get_status()===404,'PLA-011 signal dismissal scoped');
    ok(request('POST','/evolution-signals/'.$mon_id.'/dismiss',$dismiss));
    PLA_Evolution_Monitor::observe($mon_agent);
    verify(count(PLA_Core::rows('evolution_signal',$mon_agent))===1&&PLA_Core::get($mon_id)['state']==='dismissed','PLA-011 unchanged dismissed signal does not reappear');
    PLA_Core::update($mon_agent,array_replace($mon_data,['skills'=>['QA']]));
    PLA_Evolution_Monitor::observe($mon_agent);
    verify(PLA_Core::get($mon_id)['state']==='open','PLA-011 changed condition reopens existing signal');
    verify(request('POST','/evolution-signals/'.$mon_id.'/dismiss',$dismiss)->get_status()===409,'PLA-011 stale signal dismissal rejected');
    PLA_Core::update($mon_agent,array_replace($mon_data,['skills'=>['QA'],'duties'=>['Review'],'sop'=>'Review process']));
    PLA_Evolution_Monitor::observe($mon_agent);
    verify(PLA_Core::get($mon_id)['state']==='resolved'&&PLA_Core::get($mon_id)['data']['level']==='E2','PLA-011 verified metadata condition resolved without modifying content');
    $protected=ok(request('GET','/evolution-monitor'))['policy'];
    verify($protected['E4']==='owner_content_approval'&&$protected['E5']==='protected_system_blocked','PLA-011 owner and system authority remain protected');
    $mon_history=$special_lookup('evolution_signal',$mon_agent,$mon_id,$mon_scope);
    $mon_archive=ok($special_change($mon_id,$mon_history['digest'],'archived',$mon_scope));
    $mon_saved=PLA_Core::get($mon_id);
    PLA_Evolution_Monitor::observe($mon_agent);
    verify(PLA_Core::get($mon_id)===$mon_saved,'PLA-001 unchanged archived signal retains original evidence');
    PLA_Core::update($mon_agent,array_replace($mon_data,['skills'=>['QA'],'duties'=>['Review'],'sop'=>'']));
    PLA_Evolution_Monitor::observe($mon_agent);
    $next_signal=PLA_Core::rows('evolution_signal',$mon_agent)[0];
    verify($next_signal['id']!==$mon_id&&$next_signal['state']==='open'&&PLA_Core::get($mon_id)===$mon_saved,'PLA-001 changed condition creates a new signal without overwriting archived evidence');
    ok($special_change($mon_id,$mon_archive['digest'],'active',$mon_scope));
    ok(request('POST','/evolution-monitor',['enabled'=>false,'confirm'=>true]));
    update_option(PLA_Evolution_Monitor::OPTION,$mon_prior,false);
    // E1 -> explicit AI recommendation -> E4 approval -> E2 re-observation; never infer real skills.
    $sig_agent=PLA_Core::create('agent',$enterprise,'Signal proposal fixture',['skills'=>['QA'],'duties'=>['Review'],'sop'=>'']);
    PLA_Evolution_Monitor::observe($sig_agent);
    $sig=PLA_Core::rows('evolution_signal',$sig_agent)[0];
    $sig_scope=['enterprise'=>$enterprise,'project'=>0];$sig_base=ok(request('GET','/evolution/'.$sig_agent,[],$sig_scope));
    $sig_request=$sig_scope+['digest'=>$sig['data']['digest'],'base_digest'=>$sig_base['base_digest'],'field'=>'sop','evidence'=>'Owner confirmed review checklist: verify output then record results','share_evidence'=>true];
    $sig_path='/evolution-signals/'.$sig['id'].'/propose';
    $signal_calls=0;$signal_mode='ok';
    $signal_mock=function($pre,$args,$url)use(&$signal_calls,&$signal_mode){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $signal_calls++;
        $input=json_decode(json_decode($args['body'],true)['messages'][1]['content'],true);
        verify($input['field']==='sop'&&$input['current']===''&&$input['observed_metadata_flags']===[['field'=>'sop','code'=>'missing_sop']]&&str_contains($input['owner_evidence'],'Owner confirmed'),'PLA-014 signal AI receives only selected field and reviewed metadata');
        if($signal_mode==='timeout')return new WP_Error('http_request_failed','Fixture uncertain AI response');
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'signal-fixture','model'=>'test/evolution','usage'=>[],'choices'=>[['message'=>['content'=>wp_json_encode(['value'=>'Verify output; record results.','reason'=>'Owner-confirmed review sequence; metadata alone is not competence evidence.'])]]]])];
    };
    add_filter('pre_http_request',$signal_mock,11,3);
    verify(request('POST',$sig_path,array_replace($sig_request,['share_evidence'=>false]))->get_status()===422&&request('POST',$sig_path,array_replace($sig_request,['field'=>'skills']))->get_status()===409&&request('POST',$sig_path,array_replace($sig_request,['digest'=>str_repeat('0',64)]))->get_status()===409&&$signal_calls===0,'PLA-011 exact signal and field consent required before AI');
    $sig_prop=ok(request('POST',$sig_path,$sig_request));
    verify($sig_prop['state']==='pending'&&$sig_prop['data']['signal_link']['signal']===$sig['id']&&$sig_prop['data']['level']==='E4'&&PLA_Core::get($sig_agent)['data']['sop']===''&&$signal_calls===1,'PLA-011 signal produces traceable pending proposal without profile mutation');
    verify(ok(request('POST',$sig_path,$sig_request))['id']===$sig_prop['id']&&request('POST',$sig_path,array_replace($sig_request,['evidence'=>'Different owner context']))->get_status()===409&&$signal_calls===1,'PLA-011 same signal/base/field cannot duplicate paid AI dispatch');
    $sig_review='/evolution-review/'.$sig_prop['id'];
    $sig_approval=$sig_scope+['action'=>'apply','reason'=>'Owner checked exact checklist','confirmed'=>true,'digest'=>$sig_prop['digest']];
    verify(ok(request('POST',$sig_review,$sig_approval))['state']==='applied'&&PLA_Core::get($sig_agent)['data']['sop']==='Verify output; record results.'&&PLA_Core::get($sig['id'])['state']==='resolved','PLA-011 approved content immediately re-observes and resolves fixed metadata condition');
    $sig_applied=PLA_Evolution::describe(PLA_Core::get($sig_prop['id']));
    verify(ok(request('POST',$sig_review,array_replace($sig_approval,['action'=>'rollback','digest'=>$sig_applied['digest']])))['state']==='rolled_back'&&PLA_Core::get($sig_agent)['data']['sop']===''&&PLA_Core::get($sig['id'])['state']==='open','PLA-011 rollback restores previous content and reopens condition');
    $sig_base2=ok(request('GET','/evolution/'.$sig_agent,[],$sig_scope));
    $sig_request2=array_replace($sig_request,['digest'=>PLA_Core::get($sig['id'])['data']['digest'],'base_digest'=>$sig_base2['base_digest']]);
    $sig_prop2=ok(request('POST',$sig_path,$sig_request2));
    ok(request('POST','/evolution-signals/'.$sig['id'].'/dismiss',$sig_scope+['digest'=>$sig_request2['digest'],'confirm'=>true]));
    verify(request('POST','/evolution-review/'.$sig_prop2['id'],array_replace($sig_approval,['digest'=>$sig_prop2['digest']]))->get_status()===409&&PLA_Core::get($sig_agent)['data']['sop']==='','PLA-011 dismissed signal blocks stale proposal application');
    $failure_agent=PLA_Core::create('agent',$enterprise,'Signal uncertain fixture',['skills'=>['QA'],'duties'=>['Review'],'sop'=>'']);
    PLA_Evolution_Monitor::observe($failure_agent);$failure_sig=PLA_Core::rows('evolution_signal',$failure_agent)[0];
    $failure_req=array_replace($sig_request,['digest'=>$failure_sig['data']['digest'],'base_digest'=>PLA_Evolution::hash(PLA_Evolution::snapshot(PLA_Core::get($failure_agent)))]);
    $failure_path='/evolution-signals/'.$failure_sig['id'].'/propose';
    $signal_mode='timeout';$signal_before=$signal_calls;
    verify(request('POST',$failure_path,$failure_req)->get_status()>=400&&request('POST',$failure_path,$failure_req)->get_status()===409&&$signal_calls===$signal_before+1&&PLA_Core::get($failure_agent)['data']['sop']==='','PLA-011 uncertain signal dispatch is retained and never replayed');
    $intent=PLA_Core::rows('evolution_intent',$failure_sig['id'])[0];
    $intent_history=$special_lookup('evolution_intent',$failure_sig['id'],$intent['id'],$sig_scope);
    verify($special_change($intent['id'],$intent_history['digest'],'archived',$sig_scope)->get_status()===409,'PLA-001 uncertain intent requires acknowledgment');
    $closed_intent=ok($special_change($intent['id'],$intent_history['digest'],'close',$sig_scope));
    $archived_intent=ok($special_change($intent['id'],$closed_intent['digest'],'archived',$sig_scope));
    ok($special_change($intent['id'],$archived_intent['digest'],'active',$sig_scope));
    verify(PLA_Core::get($intent['id'])['state']==='interrupted'&&request('POST',$failure_path,$failure_req)->get_status()===409&&$signal_calls===$signal_before+1,'PLA-001 restoring uncertain intent never replays paid request');
    remove_filter('pre_http_request',$signal_mock,11);
    // E3 advisory review binds to an exact proposal; cannot grant E4 authority.
    $advice_target=ok(request('POST','/records',['project'=>$project,'kind'=>'skill','title'=>'Advice fixture','content'=>'Original procedure','share_ai'=>true]));
    $advice_path='/evolution/'.$advice_target['id'];$advice_scope=['enterprise'=>$enterprise,'project'=>$project];
    $advice_snapshot=ok(request('GET',$advice_path,[],$advice_scope));
    $advice_proposal=ok(request('POST',$advice_path,$advice_scope+['base_digest'=>$advice_snapshot['base_digest'],'field'=>'content','value'=>'Improved procedure','source'=>'Owner fixture','evidence'=>'Observed result','reason'=>'Clarify steps','level'=>'E1']));
    verify($advice_proposal['data']['level']==='E4','PLA-011 caller cannot reduce approval level');
    ok(request('POST','/advanced-settings',['mode'=>'team','models'=>"test/author\ntest/reviewer",'critic'=>'test/reviewer','daily_calls'=>1000]));
    $advice_calls=0;
    $advice_mock=function($pre,$args,$url)use(&$advice_calls){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $advice_calls++;
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'advice-fixture','model'=>'test/reviewer','usage'=>['total_tokens'=>9],
            'choices'=>[['message'=>['content'=>'{"recommend":true,"summary":"Fixture advisory only","risks":["Unverified evidence"]}']]]])];
    };
    add_filter('pre_http_request',$advice_mock,11,3);
    $advice_request=$advice_scope+['digest'=>$advice_proposal['digest'],'share_evidence'=>true];
    $advice_endpoint='/evolution-advice/'.$advice_proposal['id'];
    verify(request('POST',$advice_endpoint,array_replace($advice_request,['share_evidence'=>false]))->get_status()===403&&$advice_calls===0,'PLA-014 advice requires explicit sharing');
    $advised=ok(request('POST',$advice_endpoint,$advice_request));
    verify($advised['state']==='pending'&&$advised['data']['advice']['level']==='E3'&&$advised['data']['advice']['recommend']===true&&PLA_Core::get($advice_target['id'])['data']['content']==='Original procedure','PLA-011 recommendation never applies content');
    verify(request('POST',$advice_endpoint,array_replace($advice_request,['digest'=>$advised['digest']]))->get_status()===409&&$advice_calls===1,'PLA-011 duplicate advisory review does not call provider again');
    remove_filter('pre_http_request',$advice_mock,11);
    $advice_review='/evolution-review/'.$advice_proposal['id'];
    $advice_approve=$advice_scope+['action'=>'apply','reason'=>'Owner checked advice','confirmed'=>true,'digest'=>$advice_proposal['digest']];
    verify(request('POST',$advice_review,$advice_approve)->get_status()===409,'PLA-011 advisory changes proposal digest and invalidates stale approval');
    verify(ok(request('POST',$advice_review,array_replace($advice_approve,['digest'=>$advised['digest']])))['state']==='applied','PLA-011 only exact owner approval applies advised proposal');
    // R&D: never execute AI code; only deterministic bounded CSS numeric changes.
    $rd_source='.row{display:flex;/*pla-rd:row_gap*/gap:10px}.card{/*pla-rd:card_padding*/padding:18px}.btn{/*pla-rd:button_height*/min-height:42px}';
    $actual_css=file_get_contents(dirname(__DIR__).'/wp-content/themes/projifylab/assets/app.css');
    $actual_tokens=PLA_RD_Drafts::values($actual_css);
    verify(!is_wp_error($actual_tokens)&&$actual_tokens['card_padding']>=16&&$actual_tokens['card_padding']<=24,'PLA-012 locate actual card padding beyond grouped selector');
    verify(!is_wp_error(PLA_RD_Drafts::transform($actual_css,['card_padding'=>$actual_tokens['card_padding']===20?21:20]))&&is_wp_error(PLA_RD_Drafts::transform($actual_css.'.card{/*pla-rd:card_padding*/padding:22px}',['card_padding'=>20])),'PLA-012 actual CSS transform and reject ambiguous token');
    verify(PLA_RD_Drafts::transform($rd_source,['card_padding'=>20])==='.row{display:flex;/*pla-rd:row_gap*/gap:10px}.card{/*pla-rd:card_padding*/padding:20px}.btn{/*pla-rd:button_height*/min-height:42px}','PLA-012 bounded CSS transform preserves unrelated bytes');
    verify(is_wp_error(PLA_RD_Drafts::transform($rd_source,['card_padding'=>'20;url(x)']))&&is_wp_error(PLA_RD_Drafts::transform($rd_source,['arbitrary_code'=>1]))&&is_wp_error(PLA_RD_Drafts::transform($rd_source,['row_gap'=>999])),'PLA-012 rejects arbitrary CSS, code and out-of-range values');
    $rd_base=str_repeat('1',40);$rd_tree=str_repeat('2',40);$rd_new_tree=str_repeat('3',40);$rd_commit=str_repeat('4',40);
    $rd_writes=[];$rd_calls=0;$rd_scope_tokens=[];
    $rd_fixture=function($pre,$args,$url)use($rd_source,$rd_base,$rd_tree,$rd_new_tree,$rd_commit,&$rd_writes,&$rd_calls,&$rd_scope_tokens){
        $reply=fn($data)=>['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode($data)];
        if($url==='https://openrouter.ai/api/v1/chat/completions'){
            $rd_calls++;
            return $reply(['id'=>'rd-generation','model'=>'test/rd','usage'=>['total_tokens'=>8],'choices'=>[['message'=>['content'=>'{"changes":{"card_padding":20},"reason":"Fixture spacing"}']]]]);
        }
        if($url==='https://api.github.com/app/installations/456/access_tokens'){
            $rd_scope_tokens[]=json_decode($args['body'],true);return $reply(['token'=>'rd-fixture-token']);
        }
        $prefix='https://api.github.com/repos/capt4780/projifylab/';
        if(!str_starts_with($url,$prefix))return $pre;
        $path=substr($url,strlen($prefix));$body=json_decode($args['body']??'',true);
        if($args['method']==='POST')$rd_writes[]=[$path,$body];
        return match($path){
            'branches/projifylab-ai-workspace'=>$reply(['name'=>'projifylab-ai-workspace','commit'=>['sha'=>$rd_base,'commit'=>['tree'=>['sha'=>$rd_tree]]]]),
            'contents/'.PLA_RD_Drafts::PATH.'?ref='.$rd_base=>$reply(['path'=>PLA_RD_Drafts::PATH,'type'=>'file','encoding'=>'base64','content'=>base64_encode($rd_source),'sha'=>PLA_RD_Drafts::blob($rd_source)]),
            'git/trees'=>$reply(['sha'=>$rd_new_tree]),
            'git/commits'=>$reply(['sha'=>$rd_commit,'tree'=>['sha'=>$rd_new_tree],'parents'=>[['sha'=>$rd_base]]]),
            'git/refs'=>$reply(['ref'=>$body['ref'],'object'=>['sha'=>$rd_commit]]),
            default=>new WP_Error('unexpected_request','Unexpected R&D request')
        };
    };
    add_filter('pre_http_request',$rd_fixture,11,3);
    $rd_input=['brief'=>'Fixture spacing','request_key'=>wp_generate_uuid4(),'confirm'=>true];
    verify(request('POST','/rd-drafts',array_replace($rd_input,['confirm'=>false]))->get_status()===422,'PLA-012 R&D requires scoped owner authorization');
    $rd_job=ok(request('POST','/rd-drafts',$rd_input));
    verify($rd_job['state']==='queued'&&ok(request('POST','/rd-drafts',$rd_input))['id']===$rd_job['id']&&$rd_calls===0,'PLA-012 R&D enqueued idempotently before AI or repository calls');
    for($i=0;$i<6;$i++)PLA_RD_Drafts::step($rd_job['id']);
    $rd_result=PLA_Core::get($rd_job['id']);
    verify($rd_result['state']==='published'&&$rd_result['data']['commit']===$rd_commit&&$rd_calls===1,'PLA-012 R&D six bounded checkpoints produce a new candidate branch');
    verify(array_column($rd_writes,0)===['git/trees','git/commits','git/refs']&&$rd_writes[0][1]['tree'][0]['path']===PLA_RD_Drafts::PATH&&count($rd_writes[0][1]['tree'])===1&&$rd_writes[1][1]['parents']===[$rd_base]&&str_starts_with($rd_writes[2][1]['ref'],'refs/heads/projifylab-rd-'),'PLA-012 only new CSS tree/commit/ref writes, no merge or workflow changes');
    verify(count($rd_scope_tokens)===5&&!array_filter($rd_scope_tokens,fn($x)=>($x['repositories']??[])!==['projifylab']||array_keys($x['permissions']??[])!==['contents']),'PLA-014 R&D uses repository restricted tokens');
    PLA_RD_Drafts::step($rd_job['id']);
    verify(count($rd_writes)===3,'PLA-012 published draft never replays remote writes');
    $rd_ci_run=$release_run;$rd_ci_run['head_branch']=$rd_result['data']['branch'];$rd_ci_run['head_sha']=$rd_commit;
    $rd_ci_artifact=$release_artifact;$rd_ci_artifact['name']='projifylab-ci-'.$rd_commit;
    $rd_ci_artifact['workflow_run']['head_sha']=$rd_commit;$rd_ci_artifact['workflow_run']['head_branch']=$rd_result['data']['branch'];
    verify(!is_wp_error(PLA_Self_Development::verify_run($rd_ci_run,[$rd_ci_artifact],$release_id,$rd_commit,time(),$rd_result['data']['branch']))&&
        is_wp_error(PLA_Self_Development::verify_run($rd_ci_run,[$rd_ci_artifact],$release_id,$rd_commit,time())),
        'PLA-012 isolated branch CI evidence must match exact authorized branch');
    verify(request('POST','/release-candidates',['run_id'=>$release_id,'sha'=>str_repeat('9',40),'rd_draft'=>$rd_job['id'],'confirm'=>true])->get_status()===409,
        'PLA-012 candidate cannot substitute a different R&D SHA');
    $rd_interrupted=$rd_result['data'];$rd_interrupted['stage']='ref';
    PLA_Core::update($rd_job['id'],$rd_interrupted,'interrupted');
    $rd_branch=$rd_interrupted['branch'];
    $rd_reconcile_fixture=function($pre,$args,$url)use($rd_branch,$rd_commit){
        if($url!=='https://api.github.com/repos/capt4780/projifylab/git/ref/heads/'.$rd_branch)return $pre;
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['ref'=>'refs/heads/'.$rd_branch,'object'=>['sha'=>$rd_commit]])];
    };
    add_filter('pre_http_request',$rd_reconcile_fixture,12,3);
    verify(ok(request('POST','/rd-drafts/'.$rd_job['id'].'/reconcile'))['state']==='published'&&count($rd_writes)===3,
        'PLA-012 interrupted branch write reconciles by exact ref read without replay');
    $rd_history=$special_lookup('rd_draft',0,$rd_job['id']);
    $rd_archive=ok($special_change($rd_job['id'],$rd_history['digest'],'archived'));
    verify(request('POST','/rd-drafts',$rd_input)->get_status()===409,'PLA-001 archived R&D request cannot replay');
    ok($special_change($rd_job['id'],$rd_archive['digest'],'active'));
    PLA_RD_Drafts::step($rd_job['id']);
    verify(count($rd_writes)===3&&$rd_calls===1,'PLA-001 restored R&D does not replay AI or GitHub writes');
    remove_filter('pre_http_request',$rd_reconcile_fixture,12);
    remove_filter('pre_http_request',$rd_fixture,11);
    // Exact commit import uses repository-restricted reads, validates every blob, never writes GitHub.
    $git_repo='fixture-org/fixture-web-pla-sandbox';$git_repo_id=701;$git_commit=str_repeat('a',40);$git_tree=str_repeat('b',40);
    $git_bytes='<h1>Verified source</h1>';$git_blob=PLA_GitHub_Studio::blob($git_bytes);
    $git_mode='valid';$git_requests=[];$git_permissions=[];
    $git_fixture=function($pre,$args,$url)use($git_repo,$git_repo_id,$git_commit,$git_tree,$git_bytes,$git_blob,&$git_mode,&$git_requests,&$git_permissions){
        $reply=fn($x)=>['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode($x)];
        if($url==='https://api.github.com/app/installations/456/access_tokens'){
            $git_permissions[]=json_decode($args['body'],true);return $reply(['token'=>'git-studio-fixture']);
        }
        $prefix='https://api.github.com/repos/'.$git_repo;
        if(!str_starts_with($url,$prefix))return $pre;
        $path=substr($url,strlen($prefix));$git_requests[]=[$args['method'],$path];
        $entry=['path'=>'index.html','type'=>'blob','mode'=>$git_mode==='symlink'?'120000':'100644','sha'=>$git_blob,'size'=>strlen($git_bytes)];
        $run=['id'=>902,'repository'=>['id'=>$git_repo_id,'full_name'=>$git_repo],'head_repository'=>['id'=>$git_repo_id],
            'head_sha'=>$git_mode==='wrong_commit'?str_repeat('f',40):$git_commit,'path'=>'.github/workflows/build.yml',
            'run_attempt'=>$git_mode==='rerun'?2:1,'status'=>$git_mode==='rerun'?'in_progress':'completed','conclusion'=>$git_mode==='rerun'?null:'success'];
        $artifact=['id'=>903,'name'=>'build-fixture','size_in_bytes'=>1234,'expired'=>false,'digest'=>'sha256:'.str_repeat('d',64),
            'workflow_run'=>['id'=>902,'repository_id'=>$git_repo_id,'head_repository_id'=>$git_repo_id,'head_sha'=>$git_mode==='wrong_artifact'?str_repeat('f',40):$git_commit]];
        return match($path){
            ''=>$reply(['id'=>$git_repo_id,'full_name'=>$git_repo]),
            '/git/commits/'.$git_commit=>$reply(['sha'=>$git_commit,'tree'=>['sha'=>$git_tree]]),
            '/git/trees/'.$git_tree.'?recursive=1'=>$reply(['sha'=>$git_tree,'truncated'=>$git_mode==='truncated','tree'=>[$entry]]),
            '/git/blobs/'.$git_blob=>$reply(['sha'=>$git_blob,'encoding'=>'base64','content'=>base64_encode($git_mode==='tampered'?'Wrong':$git_bytes)]),
            '/actions/runs/902'=>$reply($run),
            '/actions/runs/902/artifacts?per_page=30'=>$reply(['total_count'=>1,'artifacts'=>[$artifact]]),
            default=>new WP_Error('unexpected_request','Unexpected GitHub Studio request')
        };
    };
    add_filter('pre_http_request',$git_fixture,11,3);
    $git_input=['project'=>$project,'repo'=>$git_repo,'commit'=>$git_commit,'paths'=>['index.html'],'confirm'=>true,'request_key'=>wp_generate_uuid4()];
    verify(request('POST','/github-snapshots',array_replace($git_input,['confirm'=>false]))->get_status()===422&&count($git_requests)===0,'PLA-009 GitHub import needs explicit authorization');
    foreach(['symlink','truncated'] as $mode){
        $git_mode=$mode;
        verify(request('POST','/github-snapshots',array_replace($git_input,['request_key'=>wp_generate_uuid4()]))->get_status()===422,'PLA-009 import rejects '.$mode);
    }
    $git_mode='valid';$snap=ok(request('POST','/github-snapshots',$git_input));$snap_path='/github-snapshots/'.$snap['id'];
    $git_before=count($git_requests);
    verify(ok(request('POST','/github-snapshots',$git_input))['id']===$snap['id']&&count($git_requests)===$git_before,'PLA-009 immutable source selection replay is idempotent');
    $snap_life=$lifecycle_lookup('github_snapshot',$snap['id']);
    $snap_archive=array_replace($arch_args,['digest'=>$snap_life['digest']]);
    $snap_arch=ok(request('POST','/resource-lifecycle/'.$snap['id'],$snap_archive));
    verify($snap_arch['mode']==='history'&&$snap_arch['state']==='archived'&&$snap_arch['execution_state']==='active'&&
        !in_array($snap['id'],array_column(ok(request('GET','/github-snapshots',[],['project'=>$project])),'id'),true)&&
        PLA_GitHub_Studio::target($snap['id'],$project)['data']['commit']===$git_commit&&count($git_requests)===$git_before,
        'PLA-001 snapshot archive hides listing without revoking historical source or calling GitHub');
    verify(request('POST','/resource-lifecycle/'.$snap['id'],array_replace($restore_life,['digest'=>$snap_arch['digest'],'project'=>$foreign_project]))->get_status()===404,
        'PLA-014 snapshot restore is project scoped');
    ok(request('POST','/resource-lifecycle/'.$snap['id'],array_replace($restore_life,['digest'=>$snap_arch['digest']])));
    verify(request('POST','/resource-lifecycle/'.$snap['id'],$snap_archive)->get_status()===409&&PLA_Core::get($snap['id'])['updated']===$snap['updated'],'PLA-001 stale snapshot archive blocked and original observation timestamp retained');
    verify(request('GET',$snap_path.'/file',[],['project'=>$foreign_project,'path'=>'index.html'])->get_status()===404&&count($git_requests)===$git_before,'PLA-014 foreign project cannot read Git blob');
    verify(request('GET',$snap_path.'/file',[],['project'=>$project,'path'=>'secret.txt'])->get_status()===404,'PLA-014 unselected file cannot be read');
    $git_mode='tampered';
    verify(request('GET',$snap_path.'/file',[],['project'=>$project,'path'=>'index.html'])->get_status()===409,'PLA-009 exact Git blob mismatch rejected');
    $git_mode='valid';$git_file=ok(request('GET',$snap_path.'/file',[],['project'=>$project,'path'=>'index.html']));
    verify($git_file['content']===$git_bytes&&$git_file['blob']===$git_blob&&$git_file['commit']===$git_commit,'PLA-009 imported bytes match selected commit blob');
    $origin_files=[['path'=>'index.html','content'=>$git_bytes]];
    verify(PLA_GitHub_Studio::origin($snap['id'],$project,$origin_files)['exact_selected_files']===true&&PLA_GitHub_Studio::origin($snap['id'],$project,[['path'=>'index.html','content'=>'edited']])['exact_selected_files']===false,'PLA-009 source origin distinguishes modified draft from exact selected files');
    verify(is_wp_error(PLA_GitHub_Studio::origin($snap['id'],$foreign_project,$origin_files)),'PLA-014 source origin cannot cross project');
    $build_input=['project'=>$project,'run_id'=>902,'workflow'=>'.github/workflows/build.yml','confirm'=>true];
    foreach(['wrong_commit','wrong_artifact'] as $mode){
        $git_mode=$mode;
        verify(request('POST',$snap_path.'/builds',$build_input)->get_status()===409,'PLA-009 rejects build evidence '.$mode);
    }
    $git_mode='valid';$observed=ok(request('POST',$snap_path.'/builds',$build_input));
    verify($observed['data']['conclusion']==='success'&&$observed['data']['local_build']==='not_executed'&&$observed['data']['production']==='blocked'&&$observed['data']['artifacts'][0]['bytes_verified']===false,'PLA-009 GitHub success metadata is not a local build or release');
    $race_run_reads=0;
    $git_race=function($pre,$args,$url)use(&$race_run_reads,$git_repo){
        if($url==='https://api.github.com/repos/'.$git_repo.'/actions/runs/902'&&++$race_run_reads===2){
            $data=json_decode($pre['body'],true);$data['run_attempt']=2;$data['status']='in_progress';$data['conclusion']=null;$pre['body']=wp_json_encode($data);
        }
        return $pre;
    };
    add_filter('pre_http_request',$git_race,12,3);
    verify(request('POST',$snap_path.'/builds',$build_input)->get_status()===409&&PLA_Core::get($observed['id'])['data']['run_attempt']===1,'PLA-009 concurrent rerun cannot mix evidence from two attempts');
    remove_filter('pre_http_request',$git_race,12);
    $git_mode='rerun';$rerun=ok(request('POST',$snap_path.'/builds',$build_input));
    verify($rerun['id']===$observed['id']&&$rerun['data']['run_attempt']===2&&$rerun['data']['conclusion']===null&&$rerun['data']['artifacts']===[],'PLA-009 rerun supersedes old success without duplicate build record');
    $git_mode='valid';
    verify(request('POST',$snap_path.'/builds',$build_input)->get_status()===409,'PLA-009 older run attempt cannot replace newer evidence');
    verify(!array_filter($git_requests,fn($r)=>$r[0]!=='GET')&&!array_filter($git_permissions,fn($v)=>!isset($v['repository_ids'])&&!isset($v['repositories'])||array_values($v['permissions']??[])!==['read']),'PLA-014 GitHub Studio uses only repository-scoped read permissions');
    // Save imported source through the existing immutable Drive revision path.
    set_transient('pla_google_access','fixture-drive-token',60);$drive_mode='online';
    add_filter('pre_http_request',$drive,20,3);add_filter('pre_http_request',$source_id_fixture,21,3);
    $import_input=['project'=>$project,'title'=>'Imported source fixture','base_version'=>0,'files'=>$origin_files,'source_snapshot'=>$snap['id'],'request_key'=>wp_generate_uuid4()];
    $import_bundle=ok(request('POST','/code-bundles',$import_input));
    $origin1=$import_bundle['data']['versions'][0]['github_origin'];
    verify($origin1['commit']===$git_commit&&$origin1['exact_selected_files']===true,'PLA-009 saved source revision persists verified GitHub origin');
    $import_path='/code-bundles/'.$import_bundle['id'];
    $edit_import=['project'=>$project,'title'=>'Imported source fixture','base_version'=>1,'files'=>[['path'=>'index.html','content'=>'Edited']], 'source_snapshot'=>$snap['id'],'request_key'=>wp_generate_uuid4()];
    $edit_bundle=ok(request('POST',$import_path,$edit_import));
    verify($edit_bundle['data']['versions'][1]['github_origin']['exact_selected_files']===false&&$edit_bundle['data']['versions'][0]['github_origin']===$origin1,'PLA-009 edited version cannot inherit exact source match');
    $import_restored=ok(request('POST',$import_path,['project'=>$project,'title'=>'Imported source fixture','base_version'=>2,'restore_version'=>1,'confirm'=>true,'request_key'=>wp_generate_uuid4()]));
    verify($import_restored['data']['versions'][2]['github_origin']===$origin1,'PLA-009 restored source revision retains original provenance');
    // Controlled branch publication: private sandbox only, full tree comparison, exact approval.
    verify(!PLA_Source_Control::permitted_repo(['repo'=>'capt4780/projifylab','repo_id'=>1466104401])&&!PLA_Source_Control::safe_path('.github/workflows/build.yml')&&!PLA_Source_Control::safe_path('app.php'),'PLA-012 protected repository and executable/config paths blocked');
    $candidate_tree=str_repeat('c',40);$candidate_commit=str_repeat('e',40);$edited_blob=PLA_GitHub_Studio::blob('Edited');
    $unchanged_blob=str_repeat('1',40);$publish_mode='private';$source_writes=[];$source_ref=null;
    $source_fixture=function($pre,$args,$url)use($git_repo,$git_repo_id,$git_tree,$git_commit,$git_blob,$candidate_tree,$candidate_commit,$edited_blob,$unchanged_blob,&$publish_mode,&$source_writes,&$source_ref){
        $prefix='https://api.github.com/repos/'.$git_repo;if(!str_starts_with($url,$prefix))return $pre;
        $path=substr($url,strlen($prefix));$body=json_decode($args['body']??'',true);
        $reply=fn($v)=>['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode($v)];
        if($args['method']==='POST')$source_writes[]=[$path,$body];
        if($path==='')return $reply(['id'=>$git_repo_id,'full_name'=>$git_repo,'private'=>$publish_mode!=='public','visibility'=>$publish_mode==='public'?'public':'private','fork'=>false,'archived'=>false,'disabled'=>false]);
        if($path==='/git/trees/'.$git_tree.'?recursive=1'||$path==='/git/trees/'.$candidate_tree.'?recursive=1'){
            $base=str_contains($path,$git_tree);$extra=$publish_mode==='extra'&&!$base?str_repeat('2',40):$unchanged_blob;
            return $reply(['sha'=>$base?$git_tree:$candidate_tree,'truncated'=>false,'tree'=>[
                ['path'=>'index.html','type'=>'blob','mode'=>'100644','sha'=>$base?$git_blob:$edited_blob],
                ['path'=>'README.md','type'=>'blob','mode'=>'100644','sha'=>$extra]]]);
        }
        if($path==='/git/trees')return $reply(['sha'=>$candidate_tree]);
        if($path==='/git/commits')return $reply(['sha'=>$candidate_commit,'tree'=>['sha'=>$candidate_tree],'parents'=>[['sha'=>$git_commit]]]);
        if($path==='/git/refs'){$source_ref=$body['ref'];return new WP_Error('http_request_failed','fixture timeout after ref created');}
        if($source_ref&&$path==='/git/ref/'.substr($source_ref,5))return $reply(['ref'=>$source_ref,'object'=>['sha'=>$candidate_commit]]);
        return $pre;
    };
    add_filter('pre_http_request',$source_fixture,12,3);
    $sc_input=['project'=>$project,'bundle'=>$import_bundle['id'],'version'=>2,'request_key'=>wp_generate_uuid4(),'confirm'=>true];
    verify(request('POST','/source-candidates',array_replace($sc_input,['confirm'=>false]))->get_status()===422&&count($source_writes)===0,'PLA-012 remote candidate preparation requires consent');
    $publish_mode='public';$sc_public=ok(request('POST','/source-candidates',array_replace($sc_input,['request_key'=>wp_generate_uuid4()])));
    PLA_Source_Control::step($sc_public['id']);
    verify(PLA_Core::get($sc_public['id'])['state']==='interrupted'&&count($source_writes)===0,'PLA-012 public repo cannot receive Git objects');
    $abandon_view=PLA_Source_Control::describe(PLA_Core::get($sc_public['id']));
    $abandon_path='/source-candidates/'.$sc_public['id'].'/abandon';
    $abandon_input=['project'=>$project,'digest'=>$abandon_view['data']['abandon_digest'],'reason'=>'Close pre-ref attempt','confirm'=>true];
    $uncertain_life=$lifecycle_lookup('source_candidate',$sc_public['id']);
    verify(request('POST','/resource-lifecycle/'.$sc_public['id'],array_replace($arch_args,['digest'=>$uncertain_life['digest']]))->get_status()===409&&
        request('POST',$abandon_path,array_replace($abandon_input,['digest'=>str_repeat('0',64)]))->get_status()===409,
        'PLA-001 interrupted candidate must be resolved explicitly with fresh digest');
    $abandoned=ok(request('POST',$abandon_path,$abandon_input));
    PLA_Source_Control::step($sc_public['id']);
    verify($abandoned['state']==='failed'&&$abandoned['data']['abandoned']['remote_objects']==='not_reconciled'&&count($source_writes)===0&&
        request('POST',$abandon_path,$abandon_input)->get_status()===409,'PLA-012 close pre-ref candidate without replay or erasing uncertainty about objects');
    $abandoned_life=$lifecycle_lookup('source_candidate',$sc_public['id']);
    $archive_candidate=ok(request('POST','/resource-lifecycle/'.$sc_public['id'],array_replace($arch_args,['digest'=>$abandoned_life['digest']])));
    verify($archive_candidate['execution_state']==='failed'&&!in_array($sc_public['id'],array_column(ok(request('GET','/source-candidates',[],['project'=>$project])),'id'),true),'PLA-001 closed candidate hidden from current list');
    ok(request('POST','/resource-lifecycle/'.$sc_public['id'],array_replace($restore_life,['digest'=>$archive_candidate['digest']])));
    PLA_Source_Control::step($sc_public['id']);
    verify(PLA_Core::get($sc_public['id'])['state']==='failed'&&count($source_writes)===0,'PLA-001 restoring history never requeues closed candidate');
    $publish_mode='extra';$sc_extra=ok(request('POST','/source-candidates',array_replace($sc_input,['request_key'=>wp_generate_uuid4()])));
    PLA_Source_Control::step($sc_extra['id']);PLA_Source_Control::step($sc_extra['id']);
    verify(PLA_Core::get($sc_extra['id'])['state']==='failed'&&count($source_writes)===1,'PLA-012 whole-tree comparison rejects unrelated file modification');
    $publish_mode='private';$source_writes=[];
    // Real AI revision of the GitHub-origin bundle, then owner evidence and signoff.
    ok(request('POST','/agent/'.$agent['id'].'/tool-permission',['enabled'=>true,'tool'=>'developer.revise_code_bundle']));
    $git_edit_plan=array_replace($auto_plan,['title'=>'GitHub linked AI revision','depends_on'=>[],'share_code'=>true,'code_target'=>['bundle'=>$import_bundle['id'],'version'=>3]]);
    $git_edit=ok(request('POST','/task-plan',$git_edit_plan));$git_edit_id=$git_edit['id'];
    $git_edit_mock=function($pre,$args,$url){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'linked-source-fixture','model'=>'test/source','usage'=>[],'choices'=>[['message'=>['content'=>wp_json_encode(['draft'=>wp_json_encode([['path'=>'index.html','content'=>'Edited']]),'tool'=>['name'=>'developer.revise_code_bundle','title'=>'Edit fixture','format'=>'bundle']])]]]])];
    };
    update_option('pla_objective_cursor',0,false);PLA_Objective_Tasks::dispatch_waiting();
    add_filter('pre_http_request',$git_edit_mock,13,3);PLA_Core::run($git_edit_id);remove_filter('pre_http_request',$git_edit_mock,13);
    $git_edit=PLA_Core::get($git_edit_id);
    $linked_path='/task-plan/'.$git_edit_id.'/source-candidate';
    $linked_input=['project'=>$project,'signoff'=>str_repeat('0',64),'confirm'=>true];
    verify(request('POST',$linked_path,$linked_input)->get_status()===409&&count($source_writes)===0,'PLA-012 task cannot prepare Git commit before signoff');
    $approve_native($git_edit);PLA_Core::run($git_edit_id);
    $git_edit_done=PLA_Core::get($git_edit_id);
    verify($git_edit_done['data']['tool_result']['version']===4,'PLA-009 AI revision retains GitHub origin');
    $checked=ok(request('POST','/task-plan/'.$git_edit_id.'/verify',['source'=>'Fixture owner evidence','evidence'=>['failures'=>0]]));
    $signed_edit=ok(request('POST','/task-plan/'.$git_edit_id.'/signoff',['digest'=>$checked['data']['signoff_digest'],'verified_evidence'=>true,'reason'=>'Checked exact output']));
    $linked_input['signoff']=$signed_edit['data']['signoff']['digest'];
    verify(request('POST',$linked_path,array_replace($linked_input,['confirm'=>false]))->get_status()===422&&request('POST',$linked_path,array_replace($linked_input,['project'=>$foreign_project]))->get_status()===409&&request('POST',$linked_path,array_replace($linked_input,['signoff'=>str_repeat('0',64)]))->get_status()===409,'PLA-012 consent, exact signoff and scope required');
    $sc=ok(request('POST',$linked_path,$linked_input));
    verify(ok(request('POST',$linked_path,$linked_input))['id']===$sc['id']&&$sc['data']['version']===4&&$sc['data']['task_origin']['task']===$git_edit_id&&count($source_writes)===0,'PLA-012 linked task queues exact signed output once, no remote write yet');
    for($i=0;$i<3;$i++)PLA_Source_Control::step($sc['id']);
    $ready=PLA_Source_Control::describe(PLA_Core::get($sc['id']));
    verify($ready['state']==='awaiting_approval'&&$ready['data']['commit']===$candidate_commit&&array_column($source_writes,0)===['/git/trees','/git/commits'],'PLA-012 verified commit pauses before creating any branch');
    verify($source_writes[0][1]['base_tree']===$git_tree&&$source_writes[0][1]['tree']===[['path'=>'index.html','mode'=>'100644','type'=>'blob','content'=>'Edited']],'PLA-012 writes only changed selected file, keeps base tree');
    $sc_review=['project'=>$project,'action'=>'publish','digest'=>$ready['data']['approval_digest'],'confirm'=>true,'sandbox_confirmed'=>true];
    $review_path='/source-candidates/'.$sc['id'].'/review';
    verify(request('POST',$review_path,array_replace($sc_review,['project'=>$foreign_project]))->get_status()===409&&request('POST',$review_path,array_replace($sc_review,['digest'=>str_repeat('0',64)]))->get_status()===409,'PLA-012 exact project and digest required for ref approval');
    verify(request('POST',$review_path,array_replace($sc_review,['sandbox_confirmed'=>false]))->get_status()===422,'PLA-012 explicit workflow side-effect consent required');
    ok(request('POST',$review_path,$sc_review));
    PLA_Source_Control::step($sc['id']);
    verify(PLA_Core::get($sc['id'])['state']==='interrupted'&&array_column($source_writes,0)===['/git/trees','/git/commits','/git/refs'],'PLA-012 uncertain ref is not automatically replayed');
    $ref_life=$lifecycle_lookup('source_candidate',$sc['id']);
    verify(request('POST','/resource-lifecycle/'.$sc['id'],array_replace($arch_args,['digest'=>$ref_life['digest']]))->get_status()===409&&
        request('POST','/source-candidates/'.$sc['id'].'/abandon',array_replace($abandon_input,['digest'=>$ref_life['digest']]))->get_status()===409,
        'PLA-012 uncertain ref cannot be hidden or closed before reconciliation');
    PLA_Source_Control::step($sc['id']);
    $published=ok(request('POST','/source-candidates/'.$sc['id'].'/reconcile',['project'=>$project]));
    $published_snapshot=PLA_GitHub_Studio::target($published['data']['published_snapshot'],$project);
    verify($published['state']==='published'&&$published_snapshot['data']['commit']===$candidate_commit&&$published_snapshot['data']['files'][0]['blob']===$edited_blob&&count($source_writes)===3,'PLA-012 reconcile exact ref and link new commit snapshot for Actions monitoring');
    $pub_life=$lifecycle_lookup('source_candidate',$published['id']);
    $pub_archive=ok(request('POST','/resource-lifecycle/'.$published['id'],array_replace($arch_args,['digest'=>$pub_life['digest']])));
    verify($pub_archive['execution_state']==='published'&&PLA_Source_Control::target($published['id'],$project)['data']['published_snapshot']===$published_snapshot['id'],'PLA-001 published candidate keeps evidence links while hidden');
    ok(request('POST','/resource-lifecycle/'.$published['id'],array_replace($restore_life,['digest'=>$pub_archive['digest']])));
    PLA_Source_Control::step($published['id']);
    verify(count($source_writes)===3&&PLA_Core::get($published['id'])['updated']===$published['updated'],'PLA-001 restore published candidate preserves timestamp and never writes GitHub');
    $run_branch=$published['data']['branch'];$discovery_mode='valid';$discovery_calls=0;
    $discovery_fixture=function($pre,$args,$url)use($git_repo,$git_repo_id,$candidate_commit,$run_branch,&$discovery_mode,&$discovery_calls){
        if(!str_starts_with($url,'https://api.github.com/repos/'.$git_repo.'/actions/runs?'))return $pre;
        $discovery_calls++;
        parse_str(parse_url($url,PHP_URL_QUERY),$q);
        verify($args['method']==='GET'&&$q['head_sha']===$candidate_commit&&$q['branch']===$run_branch&&$q['event']==='push'&&$q['per_page']==='20','PLA-012 Actions discovery filtered by exact candidate branch and SHA');
        $run=['id'=>982,'repository'=>['id'=>$git_repo_id,'full_name'=>$git_repo],'head_repository'=>['id'=>$git_repo_id],'head_sha'=>$discovery_mode==='wrong_sha'?str_repeat('f',40):$candidate_commit,
            'head_branch'=>$discovery_mode==='wrong_branch'?'other':$run_branch,'event'=>'push','path'=>'.github/workflows/build.yml','run_attempt'=>1,'status'=>'completed','conclusion'=>'failure'];
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['total_count'=>1,'workflow_runs'=>[$run]])];
    };
    add_filter('pre_http_request',$discovery_fixture,13,3);
    $runs_path='/source-candidates/'.$published['id'].'/runs';
    verify(request('GET',$runs_path,[],['project'=>$foreign_project])->get_status()===409&&$discovery_calls===0,'PLA-014 build discovery is project scoped');
    $discovered=ok(request('GET',$runs_path,[],['project'=>$project]));
    verify($discovered['runs'][0]['run_id']===982&&$discovered['runs'][0]['conclusion']==='failure'&&$discovered['snapshot']===$published_snapshot['id']&&count($source_writes)===3,'PLA-012 discover failed run without triggering new workflow');
    $discovery_mode='wrong_branch';verify(request('GET',$runs_path,[],['project'=>$project])->get_status()===409,'PLA-012 wrong branch run rejected');
    $discovery_mode='wrong_sha';verify(request('GET',$runs_path,[],['project'=>$project])->get_status()===409,'PLA-012 wrong commit run rejected');
    remove_filter('pre_http_request',$discovery_fixture,13);
    // Self-Fix uses exact failed attempt metadata, explicitly reviewed by the owner, not raw log downloads.
    $failure_mode='valid';$failure_reads=0;$failure_job_reads=0;
    $failure_fixture=function($pre,$args,$url)use($git_repo,$git_repo_id,$candidate_commit,$run_branch,&$failure_mode,&$failure_reads,&$failure_job_reads){
        $prefix='https://api.github.com/repos/'.$git_repo.'/actions/runs/982';
        if(!str_starts_with($url,$prefix))return $pre;
        verify($args['method']==='GET','PLA-012 failure diagnostic only reads GitHub');
        $path=substr($url,strlen($prefix));$reply=fn($v)=>['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode($v)];
        if($path===''){
            $failure_reads++;
            $rerun=$failure_mode==='rerun'||($failure_mode==='race'&&$failure_reads%2===0);
            return $reply(['id'=>982,'repository'=>['id'=>$git_repo_id,'full_name'=>$git_repo],'head_repository'=>['id'=>$git_repo_id],
                'head_sha'=>$candidate_commit,'head_branch'=>$run_branch,'event'=>'push','path'=>'.github/workflows/build.yml','run_attempt'=>$rerun?2:1,
                'status'=>$rerun?'in_progress':'completed','conclusion'=>$rerun?null:'failure']);
        }
        if($path==='/artifacts?per_page=30')return $reply(['total_count'=>0,'artifacts'=>[]]);
        if($path==='/attempts/1/jobs?per_page=30'){
            $failure_job_reads++;
            return $reply(['total_count'=>1,'jobs'=>[['id'=>998,'name'=>$failure_mode==='different'?'Changed job':'Validation','run_id'=>982,
                'run_attempt'=>$failure_mode==='wrong_attempt'?2:1,'head_sha'=>$candidate_commit,'status'=>'completed','conclusion'=>'failure',
                'steps'=>[['number'=>1,'name'=>'Checkout','conclusion'=>'success'],['number'=>2,'name'=>'HTML check','conclusion'=>'failure']]]]]);
        }
        return new WP_Error('unexpected_request','Raw log or unexpected endpoint blocked by fixture');
    };
    add_filter('pre_http_request',$failure_fixture,13,3);
    $failed_build=ok(request('POST','/github-snapshots/'.$published_snapshot['id'].'/builds',['project'=>$project,'run_id'=>982,'workflow'=>'.github/workflows/build.yml','confirm'=>true]));
    $diag_path='/github-build/'.$failed_build['id'].'/diagnostics';$repair_path='/github-build/'.$failed_build['id'].'/repair';
    verify(request('GET',$diag_path,[],['project'=>$foreign_project])->get_status()===409,'PLA-014 diagnosis requires exact project');
    $diag=ok(request('GET',$diag_path,[],['project'=>$project]));
    verify($diag['report']['jobs'][0]['steps']===[['number'=>2,'name'=>'HTML check','conclusion'=>'failure']]&&$diag['report']['depth']===1,'PLA-012 report exposes only failed job and step metadata');
    $failure_mode='wrong_attempt';verify(request('GET',$diag_path,[],['project'=>$project])->get_status()===409,'PLA-012 wrong attempt job metadata rejected');
    $failure_mode='rerun';verify(request('GET',$diag_path,[],['project'=>$project])->get_status()===409,'PLA-012 rerun invalidates old failure');
    $failure_mode='valid';
    $repair_input=['project'=>$project,'digest'=>$diag['digest'],'excerpt'=>'Fixture excerpt after redaction','share_diagnostics'=>true,'share_code'=>true];
    verify(request('POST',$repair_path,array_replace($repair_input,['share_diagnostics'=>false]))->get_status()===403,'PLA-014 failure metadata sharing requires consent');
    $failure_mode='different';verify(request('POST',$repair_path,$repair_input)->get_status()===409,'PLA-012 changed report digest rejects stale consent');
    $failure_mode='valid';$repair_task=ok(request('POST',$repair_path,$repair_input));
    verify(ok(request('POST',$repair_path,$repair_input))['id']===$repair_task['id']&&request('POST',$repair_path,array_replace($repair_input,['excerpt'=>'Changed excerpt']))->get_status()===409,'PLA-012 one remediation task per candidate, retry idempotent');
    $repair_ai_calls=0;$repair_mock=function($pre,$args,$url)use(&$repair_ai_calls,$candidate_commit){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $repair_ai_calls++;$data=json_decode(json_decode($args['body'],true)['messages'][1]['content'],true);
        verify($data['failure_evidence']['report']['commit']===$candidate_commit&&$data['failure_evidence']['report']['attempt']===1&&$data['failure_evidence']['excerpt']==='Fixture excerpt after redaction'&&$data['selected_source']['files'][0]['content']==='Edited','PLA-014 exact reviewed diagnostics and source sent to AI');
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'repair-fixture','model'=>'test/source','usage'=>[],'choices'=>[['message'=>['content'=>wp_json_encode(['diagnosis'=>'Hypothesis: HTML validation. Metadata alone is not definitive.','draft'=>wp_json_encode([['path'=>'index.html','content'=>'<h1>Fixed candidate</h1>']]),'tool'=>['name'=>'developer.revise_code_bundle','title'=>'Proposed fix','format'=>'bundle']])]]]])];
    };
    update_option('pla_objective_cursor',0,false);PLA_Objective_Tasks::dispatch_waiting();
    add_filter('pre_http_request',$repair_mock,14,3);PLA_Core::run($repair_task['id']);remove_filter('pre_http_request',$repair_mock,14);
    $repair_proposal=PLA_Core::get($repair_task['id']);
    verify($repair_ai_calls===1&&$repair_proposal['state']==='needs_review'&&$repair_proposal['data']['stage']==='tool_proposed'&&!empty($repair_proposal['data']['repair_diagnosis'])&&count($source_writes)===3,'PLA-012 AI proposes repair and diagnosis without publishing or rerunning');
    $approve_native($repair_proposal);PLA_Core::run($repair_task['id']);
    $repair_done=PLA_Core::get($repair_task['id']);
    verify($repair_done['state']==='needs_review'&&$repair_done['data']['tool_result']['version']===5&&count($source_writes)===3,'PLA-012 approved repair saves new immutable version only');
    $repair_checked=ok(request('POST','/task-plan/'.$repair_task['id'].'/verify',['source'=>'Owner patch review, not a successful build','evidence'=>['reviewed_patch'=>true]]));
    $repair_signed=ok(request('POST','/task-plan/'.$repair_task['id'].'/signoff',['digest'=>$repair_checked['data']['signoff_digest'],'verified_evidence'=>true,'reason'=>'Reviewed patch, subsequent build not yet run']));
    verify(PLA_Source_Control::task_origin($repair_signed)['repair_depth']===1&&PLA_Self_Fix::MAX_DEPTH===3,'PLA-012 lineage carries bounded repair depth');
    $build_path='/github-snapshots/'.$published_snapshot['id'].'/builds';
    $observe=['project'=>$project,'run_id'=>982,'workflow'=>'.github/workflows/build.yml','confirm'=>true];
    $build_life=$lifecycle_lookup('github_build',$failed_build['id']);
    $build_arch=ok(request('POST','/resource-lifecycle/'.$failed_build['id'],array_replace($arch_args,['digest'=>$build_life['digest']])));
    verify($build_arch['execution_state']==='completed'&&!in_array($failed_build['id'],array_column(ok(request('GET',$build_path,[],['project'=>$project])),'id'),true)&&
        request('POST','/resource-lifecycle/'.$failed_build['id'],array_replace($restore_life,['digest'=>$build_arch['digest'],'project'=>$foreign_project]))->get_status()===404,
        'PLA-001 build history hidden locally and scoped through parent snapshot');
    $same_build=ok(request('POST',$build_path,$observe));
    verify(PLA_Workspace::history_archived($same_build)&&$same_build['data']['history_archive']['revision']===1,'PLA-001 re-observing same run attempt preserves archive flag');
    $failure_mode='rerun';$fresh_build=ok(request('POST',$build_path,$observe));
    verify(!PLA_Workspace::history_archived($fresh_build)&&$fresh_build['data']['run_attempt']===2&&$fresh_build['data']['history_archive']['revision']===2&&
        in_array($failed_build['id'],array_column(ok(request('GET',$build_path,[],['project'=>$project])),'id'),true)&&count($source_writes)===3,
        'PLA-001 new remote attempt becomes visible without launching a workflow');
    remove_filter('pre_http_request',$failure_fixture,13);
    remove_filter('pre_http_request',$source_fixture,12);
    remove_filter('pre_http_request',$source_id_fixture,21);remove_filter('pre_http_request',$drive,20);delete_transient('pla_google_access');
    remove_filter('pre_http_request',$git_fixture,11);
    // Project-local health telemetry: actual recorded metrics, no provider traffic or raw task contents.
    $hp=PLA_Core::create('project',$enterprise,'Health fixture');
    $hc=PLA_Core::create('conversation',$hp,'Health conversation');
    $ha=PLA_Core::create('conversation',$hp,'Archived health conversation',[],'archived');
    $now_log=gmdate('c',time()-10);$old_log=gmdate('c',time()-8*86400);
    $log=['model'=>'fixture/model','agent'=>$agent['id'],'generation'=>'private-health-generation','usage'=>['total_tokens'=>120],'latency_ms'=>200,'at'=>$now_log];
    $objective=['type'=>'objective','raci'=>['R'=>[$agent['id']]]];
    PLA_Core::create('task',$hc,'PRIVATE_HEALTH_TITLE',$objective+['gate'=>'passed_objective_checks','signoff'=>['digest'=>'fixture'],'usage'=>['total_tokens'=>9999],'logs'=>[$log,$log,array_replace($log,['generation'=>'old','at'=>$old_log,'usage'=>['total_tokens'=>9999]])]],'done');
    PLA_Core::create('task',$hc,'Failure',$objective+['gate'=>'failed_objective_checks','remote_status'=>429,'logs'=>[array_replace($log,['generation'=>'second','usage'=>[],'latency_ms'=>300]),['model_requested'=>'fixture/failed','agent'=>$agent['id'],'error'=>'SECRET_HEALTH_ERROR','at'=>$now_log]]],'failed');
    PLA_Core::create('task',$hc,'Interrupted',$objective+['gate'=>'failed_objective_checks','uncertain'=>true,'usage'=>['total_tokens'=>9999]],'interrupted');
    PLA_Core::create('task',$hc,'Remote failed',['remote_status'=>503,'logs'=>[array_replace($log,['model'=>'fixture/other','agent'=>$foreign_agent['id'],'generation'=>'third','usage'=>['total_tokens'=>50],'latency_ms'=>400])]],'failed');
    PLA_Core::create('task',$ha,'Excluded',['logs'=>[$log]],'done');
    $old_task=PLA_Core::create('task',$hc,'Old task',[],'done');
    $wpdb->update(PLA_Core::table(),['updated'=>gmdate('Y-m-d H:i:s',time()-8*86400)],['id'=>$old_task]);
    PLA_Core::create('task',$hc,'Oversized',['padding'=>str_repeat('x',65537)],'planned');
    $health_scope=['project'=>$hp,'enterprise'=>$enterprise,'days'=>7];
    $health_http=0;$health_guard=function($pre)use(&$health_http){$health_http++;return new WP_Error('unexpected_health_http','Health must not call providers');};
    add_filter('pre_http_request',$health_guard,99);
    $h=ok(request('GET','/system-health',[],$health_scope));
    verify($h['sample']['tasks']===5&&$h['sample']['payload_skipped']===1&&$h['states']===['done'=>1,'failed'=>2,'interrupted'=>1,'planned'=>1],'Health scopes tasks by live conversation and observation window; bounds payload');
    verify($h['quality']===['objective_tasks'=>3,'checked_pass'=>1,'checked_fail'=>2,'owner_signed'=>1],'Health separates objective gate checks from signoff');
    verify($h['usage']===['calls'=>3,'token_calls'=>2,'tokens'=>170,'latency_calls'=>3,'failed_attempt_logs'=>1,'avg_latency_ms'=>300]&&$h['unlogged_usage_tasks']===1&&$h['unattributed_calls']===1,'Health deduplicates recorded model generations, excludes task aggregate and marks missing coverage');
    verify(count($h['agents'])===1&&$h['agents'][0]['id']===$agent['id']&&$h['agents'][0]['assigned']===3&&$h['agents'][0]['calls']===2&&$h['agents'][0]['tokens']===120&&$h['agents'][0]['avg_latency_ms']===250,'Health separates R assignment from model calls; rejects foreign roster attribution');
    verify(count($h['models'])===3&&$h['errors']['terminal_failure_types']===['other_or_unknown'=>1,'rate_limit'=>1,'remote_5xx'=>1]&&array_column($h['signals'],'code')===['repeated_task_failure','quality_checks_failed','uncertain_execution','telemetry_incomplete'],'Health includes model/error grouping and deterministic review signals');
    verify(!str_contains(wp_json_encode($h),'PRIVATE_HEALTH_TITLE')&&!str_contains(wp_json_encode($h),'SECRET_HEALTH_ERROR')&&!str_contains(wp_json_encode($h),'private-health-generation'),'Health exposes no raw task title, error or generation metadata');
    verify(ok(request('GET','/system-health',[],array_replace($health_scope,['days'=>30])))['sample']['tasks']===6,'Health selectable observation window');
    verify(request('GET','/system-health',[],array_replace($health_scope,['days'=>8]))->get_status()===422&&request('GET','/system-health',[],array_replace($health_scope,['enterprise'=>$foreign]))->get_status()===404,'Health rejects invalid window and mismatched enterprise');
    wp_set_current_user($other);
    verify(request('GET','/system-health',[],$health_scope)->get_status()===403,'Health owner-only REST');
    wp_set_current_user($owner);
    for($i=0;$i<201;$i++)PLA_Core::create('task',$hc,'Bound fixture',[],'planned');
    $bounded=ok(request('GET','/system-health',[],$health_scope));
    verify($bounded['sample']['tasks']===200&&$bounded['sample']['tasks_partial']===true,'Health discloses bounded task sampling');
    $log_hp=PLA_Core::create('project',$enterprise,'Health log bound');
    $log_hc=PLA_Core::create('conversation',$log_hp,'Health log bound conversation');
    $many=[];for($i=0;$i<101;$i++)$many[]=array_replace($log,['generation'=>'bound-'.$i]);
    PLA_Core::create('task',$log_hc,'Bound logs',['logs'=>$many],'done');
    $hl=ok(request('GET','/system-health',[],array_replace($health_scope,['project'=>$log_hp])));
    verify($hl['usage']['calls']===100&&$hl['sample']['logs_partial']===true&&$health_http===0,'Health discloses log truncation and never contacts providers');
    remove_filter('pre_http_request',$health_guard,99);
    // Evidence-bound performance advisory: no raw task data, no silent replay, no policy writes.
    $optimization_old=PLA_Advanced::cfg();
    $optimization_cfg=array_replace($optimization_old,['models'=>"openai/gpt-4.1-mini\ngoogle/gemini-2.5-flash\ntest/other","paused"=>false,'key_budget'=>0,'daily_calls'=>1000]);
    update_option('pla_advanced',$optimization_cfg,false);
    $op_project=PLA_Core::create('project',$enterprise,'PRIVATE_OPT_PROJECT');
    $op_conv=PLA_Core::create('conversation',$op_project,'PRIVATE_OPT_CONVERSATION');
    $op_scope=['enterprise'=>$enterprise,'project'=>$op_project,'days'=>7];
    $op_log=array_replace($log,['model'=>'openai/gpt-4.1-mini','step'=>'objective_draft','generation'=>'PRIVATE_OPT_GENERATION']);
    $op_task=PLA_Core::create('task',$op_conv,'PRIVATE_OPT_TASK',$objective+['gate'=>'passed_objective_checks','logs'=>[$op_log,array_replace($op_log,['model'=>'google/gemini-2.5-flash','step'=>'objective_review','generation'=>'second','latency_ms'=>500])],'prompt'=>'PRIVATE_OPT_PROMPT'],'done');
    $op_calls=0;$op_mode='valid';$op_sent=null;
    $op_mock=function($pre,$args,$url)use(&$op_calls,&$op_mode,&$op_sent){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $op_calls++;$payload=json_decode($args['body'],true);$op_sent=json_decode($payload['messages'][1]['content'],true);
        if($op_mode==='timeout')return new WP_Error('http_request_failed','Synthetic timeout');
        $finding=['category'=>'model_trial','refs'=>['stage:objective_draft:openai/gpt-4.1-mini','overview'],'hypothesis'=>'Only a hypothesis from a small sample','action'=>'Compare matched objective drafts with unchanged Quality Gate','validation'=>'Measure tokens, latency and checked outcomes','risk'=>'Tiny sample; no estimated savings','candidate_model'=>$op_mode==='invalid'?'test/other':'google/gemini-2.5-flash'];
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['model'=>$payload['model'],'id'=>'performance-fixture','usage'=>['total_tokens'=>21],'choices'=>[['message'=>['content'=>wp_json_encode(['summary'=>'Limited evidence','findings'=>[$finding]])]]]])];
    };
    add_filter('pre_http_request',$op_mock,15,3);
    $op=ok(request('GET','/performance-optimization',[],$op_scope));
    verify($op_calls===0&&count($op['evidence']['stages'])===2&&$op['evidence']['configured_models']===['openai/gpt-4.1-mini','google/gemini-2.5-flash'],'Optimization preview is read-only and stage-specific; only configured ChatGPT/Gemini allowed');
    $op_json=wp_json_encode($op['evidence']);
    verify(!str_contains($op_json,'PRIVATE_OPT')&&!isset($op['evidence']['agents'][0]['role'])&&!isset($op['evidence']['agents'][0]['id']),'Optimization evidence excludes raw context, role titles and agent DB IDs');
    $op_input=$op_scope+['digest'=>$op['digest'],'share_aggregates'=>true];
    verify(request('POST','/performance-optimization',array_replace($op_input,['share_aggregates'=>false]))->get_status()===403&&request('POST','/performance-optimization',array_replace($op_input,['digest'=>str_repeat('0',64)]))->get_status()===409&&$op_calls===0,'Optimization requires exact preview digest and explicit consent');
    verify(request('GET','/performance-optimization',[],array_replace($op_scope,['enterprise'=>$foreign]))->get_status()===404,'Optimization rejects foreign scope');
    $op_policy=get_option('pla_advanced');$op_base=get_option('pla_config');
    $op_report=ok(request('POST','/performance-optimization',$op_input));
    verify($op_calls===1&&$op_sent===$op['evidence']&&$op_report['state']==='pending'&&$op_report['data']['analysis']['findings'][0]['candidate_model']==='google/gemini-2.5-flash','Optimization sends exact approved aggregate payload and stores structured advisory');
    verify(ok(request('POST','/performance-optimization',$op_input))['id']===$op_report['id']&&$op_calls===1,'Optimization identical submission does not repeat generation');
    $op_review='/performance-optimization/'.$op_report['id'].'/review';
    $op_decision=['enterprise'=>$enterprise,'project'=>$op_project,'digest'=>$op_report['digest'],'action'=>'accept','reason'=>'Review bounded matched-task trial','confirm'=>true];
    verify(request('POST',$op_review,array_replace($op_decision,['digest'=>str_repeat('0',64)]))->get_status()===409,'Optimization decision requires exact stored digest');
    $accepted=ok(request('POST',$op_review,$op_decision));
    verify($accepted['state']==='accepted'&&$accepted['data']['decision']['effect']==='record_only_no_configuration_change'&&get_option('pla_advanced')===$op_policy&&get_option('pla_config')===$op_base&&$op_calls===1,'Optimization approval records plan only; no routing, policy, or provider changes');
    PLA_Core::create('task',$op_conv,'Changed sample',[],'planned');
    $op2=ok(request('GET','/performance-optimization',[],$op_scope));
    verify($op2['digest']!==$op['digest'],'Optimization changing aggregate evidence changes digest');
    $op_input2=array_replace($op_input,['digest'=>$op2['digest']]);$op_mode='valid';
    $op_report2=ok(request('POST','/performance-optimization',$op_input2));
    PLA_Core::create('task',$op_conv,'New sample',[],'planned');
    $op_review2='/performance-optimization/'.$op_report2['id'].'/review';
    $op_decision2=array_replace($op_decision,['digest'=>$op_report2['digest']]);
    verify(request('POST',$op_review2,$op_decision2)->get_status()===409&&ok(request('POST',$op_review2,array_replace($op_decision2,['action'=>'reject'])))['state']==='rejected','Optimization stale evidence cannot be accepted but can be rejected');
    $op3=ok(request('GET','/performance-optimization',[],$op_scope));$op_input3=array_replace($op_input,['digest'=>$op3['digest']]);$op_mode='invalid';
    verify(request('POST','/performance-optimization',$op_input3)->get_status()===502&&request('POST','/performance-optimization',$op_input3)->get_status()===409&&$op_calls===3,'Optimization rejects invalid model advice and does not repeat interrupted calls');
    $op_foreign=ok(request('GET','/performance-optimization',[],['enterprise'=>$foreign,'project'=>$foreign_project,'days'=>7]));
    verify(request('POST','/performance-optimization',['enterprise'=>$foreign,'project'=>$foreign_project,'days'=>7,'digest'=>$op_foreign['digest'],'share_aggregates'=>true])->get_status()===403&&$op_calls===3,'Optimization respects enterprise AI consent');
    wp_set_current_user($other);
    verify(request('GET','/performance-optimization',[],$op_scope)->get_status()===403,'Optimization owner-only REST');
    wp_set_current_user($owner);
    remove_filter('pre_http_request',$op_mock,15);
    // Paired synthetic planner trial: one provider call/checkpoint, independent grading, scoped route.
    $trial_input=['enterprise'=>$enterprise,'project'=>$op_project,'plan'=>$accepted['id'],'plan_digest'=>$accepted['digest'],'finding'=>0,'baseline'=>'openai/gpt-4.1-mini','confirm'=>true];
    $trial_calls=[];$trial_mode='valid';
    $trial_mock=function($pre,$args,$url)use(&$trial_calls,&$trial_mode){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $payload=json_decode($args['body'],true);$input=json_decode($payload['messages'][1]['content'],true);
        $trial_calls[]=['model'=>$payload['model'],'input'=>$input,'system'=>$payload['messages'][0]['content']];
        if($trial_mode==='timeout')return new WP_Error('http_request_failed','Synthetic trial timeout');
        $case=null;foreach(PLA_Model_Trials::cases() as $c)if($c['goal']===$input['goal'])$case=$c;
        $steps=[];foreach($case['expected'] as [$key,$deps,$critical,$r,$v])$steps[]=['key'=>$key,'title'=>'Fixture '.$key,'instructions'=>'Fictional output','critical'=>$critical,'depends_on'=>$deps,'raci'=>['R'=>[$r],'A'=>[$r],'V'=>$v?[$v]:[]],'criteria'=>[['field'=>'output','op'=>'exists']]];
        if($payload['model']==='openai/gpt-4.1-mini'&&count($case['expected'])===2)$steps[1]['raci']['V']=$steps[1]['raci']['R'];
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['model'=>$payload['model'],'id'=>'trial-gen-'.count($trial_calls),'usage'=>['total_tokens'=>100,'cost'=>0.001],'choices'=>[['message'=>['content'=>wp_json_encode(['steps'=>$steps])]]]])];
    };
    add_filter('pre_http_request',$trial_mock,15,3);
    $trial_preview=ok(request('GET','/model-trials',[],$op_scope));
    verify($trial_preview['calls']===6&&count($trial_preview['cases'])===3&&$trial_preview['default_model']==='openai/gpt-4.1-mini'&&count($trial_calls)===0,'A/B preview uses three synthetic paired cases and actual default');
    verify(request('POST','/model-trials',array_replace($trial_input,['confirm'=>false]))->get_status()===422&&request('POST','/model-trials',array_replace($trial_input,['baseline'=>'google/gemini-2.5-flash']))->get_status()===422&&count($trial_calls)===0,'A/B consent and cross-provider eligibility');
    $trial=ok(request('POST','/model-trials',$trial_input));
    verify($trial['state']==='queued'&&ok(request('POST','/model-trials',$trial_input))['id']===$trial['id']&&count($trial_calls)===0,'A/B queue idempotent and no provider call on creation');
    $tr_dec='/model-trials/'.$trial['id'].'/decision';$tr_approve=['enterprise'=>$enterprise,'project'=>$op_project,'digest'=>$trial['digest'],'action'=>'activate','reason'=>'Fixture bounded routing','confirm'=>true];
    $model_life=function($kind,$id,$state='active')use($op_project){
        $r=ok(request('GET','/resource-lifecycle',[],['project'=>$op_project,'kind'=>$kind,'state'=>$state]));
        return current(array_filter($r['items'],fn($i)=>$i['id']===$id));
    };
    $model_transition=function($id,$digest,$state='archived')use($op_project){
        return request('POST','/resource-lifecycle/'.$id,['project'=>$op_project,'state'=>$state,'digest'=>$digest,'reason'=>'Model history fixture','confirm'=>true]);
    };
    $plan_before=PLA_Core::get($accepted['id']);
    $plan_archive=ok($model_transition($accepted['id'],$model_life('performance_plan',$accepted['id'])['digest']));
    $plan_hidden=PLA_Performance_Optimization::describe(PLA_Core::get($accepted['id']));
    verify($plan_archive['execution_state']==='accepted'&&!in_array($accepted['id'],array_column(ok(request('GET','/performance-optimization',[],$op_scope))['reports'],'id'),true)&&
        request('POST','/model-trials',array_replace($trial_input,['plan_digest'=>$plan_hidden['digest']]))->get_status()===422&&count($trial_calls)===0,
        'PLA-001 archived performance plan hides and blocks new trial but preserves approved state');
    verify($model_transition($trial['id'],$model_life('model_trial',$trial['id'])['digest'])->get_status()===409,
        'PLA-001 queued model trial cannot be archived');
    verify(request('POST',$tr_dec,$tr_approve)->get_status()===409,'A/B cannot activate incomplete trial');
    for($i=0;$i<6;$i++){
        verify(PLA_Model_Trials::step($trial['id'])&&count($trial_calls)===$i+1,'A/B checkpoint one call '.($i+1));
        $live_trial=PLA_Core::get($trial['id']);
        verify($live_trial['state']===($i===5?'done':'queued')&&count($live_trial['data']['results'])===$i+1,'A/B durable checkpoint '.($i+1));
    }
    verify(!PLA_Model_Trials::step($trial['id'])&&count($trial_calls)===6,'A/B never replays completed trials');
    foreach([0,2,4] as $i)verify($trial_calls[$i]['input']===$trial_calls[$i+1]['input']&&$trial_calls[$i]['model']!==$trial_calls[$i+1]['model']&&$trial_calls[$i]['system']===PLA_Objective_Planner::SYSTEM,'A/B identical paired inputs and actual planner schema');
    verify(array_column($trial_calls,'model')===['openai/gpt-4.1-mini','google/gemini-2.5-flash','google/gemini-2.5-flash','openai/gpt-4.1-mini','openai/gpt-4.1-mini','google/gemini-2.5-flash'],'A/B alternates ordering by case');
    ok($model_transition($accepted['id'],$plan_archive['digest'],'active'));
    $plan_restored=PLA_Performance_Optimization::describe(PLA_Core::get($accepted['id']));
    verify(PLA_Model_Trials::evidence_digest($plan_restored['data'])===$accepted['digest']&&PLA_Core::get($accepted['id'])['updated']===$plan_before['updated']&&
        request('POST','/model-trials',$trial_input)->get_status()===422&&ok(request('POST','/model-trials',array_replace($trial_input,['plan_digest'=>$plan_restored['digest']])))['id']===$trial['id']&&count($trial_calls)===6,
        'PLA-001 plan restore preserves existing trial evidence and request idempotency but rejects stale form');
    $done_trial=PLA_Model_Trials::describe($live_trial);$ts=$done_trial['data']['summary'];
    verify($ts['baseline']['passed']===2&&$ts['candidate']['passed']===3&&$ts['recommend_candidate']&&$ts['candidate']['tokens']===300,'A/B independent actual schema and constraints grading');
    $before_trial_archive=PLA_Core::get($trial['id']);
    $trial_arch=ok($model_transition($trial['id'],$model_life('model_trial',$trial['id'])['digest']));
    $hidden_trial=PLA_Model_Trials::describe(PLA_Core::get($trial['id']));
    verify($trial_arch['execution_state']==='done'&&!in_array($trial['id'],array_column(ok(request('GET','/model-trials',[],$op_scope))['trials'],'id'),true)&&
        request('POST',$tr_dec,array_replace($tr_approve,['digest'=>$hidden_trial['digest']]))->get_status()===409&&count($trial_calls)===6,
        'PLA-001 archived trial cannot activate policy and never calls AI');
    ok($model_transition($trial['id'],$trial_arch['digest'],'active'));
    $restored_trial=PLA_Model_Trials::describe(PLA_Core::get($trial['id']));
    verify(request('POST',$tr_dec,array_replace($tr_approve,['digest'=>$done_trial['digest']]))->get_status()===409&&
        PLA_Model_Trials::evidence_digest($restored_trial['data'])===$done_trial['digest']&&
        PLA_Core::get($trial['id'])['updated']===$before_trial_archive['updated'],
        'PLA-001 restore preserves trial evidence and timestamp but rejects stale activation');
    $trial_policy=ok(request('POST',$tr_dec,array_replace($tr_approve,['digest'=>$restored_trial['digest']])));
    $chain=PLA_Core::chain($op_conv);
    verify($trial_policy['state']==='active'&&PLA_Model_Trials::route($chain,[])['model']==='google/gemini-2.5-flash'&&PLA_Model_Trials::route($chain,['model_override'=>'openai/gpt-4.1-mini'])===null&&PLA_Model_Trials::route(PLA_Core::chain($conversation),[])===null,'A/B routing only selected project and never overrides fallback');
    verify(get_option('pla_advanced')===$op_policy&&get_option('pla_config')===$op_base&&count($trial_calls)===6,'A/B activation leaves global config and provider unchanged');
    verify($model_transition($trial_policy['id'],$model_life('model_route',$trial_policy['id'])['digest'])->get_status()===409,'PLA-001 active routing policy cannot be hidden');
    $trial_arch2=ok($model_transition($trial['id'],$model_life('model_trial',$trial['id'])['digest']));
    verify(PLA_Model_Trials::route($chain,[])['policy']===$trial_policy['id'],'PLA-001 archived trial remains immutable evidence for active routing');
    ok($model_transition($trial['id'],$trial_arch2['digest'],'active'));
    verify(PLA_Model_Trials::route($chain,[])['policy']===$trial_policy['id'],'PLA-001 restoring trial does not alter active routing');
    $tr_rollback='/model-trials/'.$trial_policy['id'].'/decision';
    $rollback=ok(request('POST',$tr_rollback,array_replace($tr_approve,['digest'=>$trial_policy['digest'],'action'=>'rollback','reason'=>'Restoring default'])));
    verify($rollback['state']==='rolled_back'&&PLA_Model_Trials::route($chain,[])===null,'A/B rollback restores default on future planner runs');
    $route_arch=ok($model_transition($trial_policy['id'],$model_life('model_route',$trial_policy['id'])['digest']));
    verify(!in_array($trial_policy['id'],array_column(ok(request('GET','/model-trials',[],$op_scope))['guardrails'],'id'),true)&&
        $route_arch['execution_state']==='rolled_back','PLA-001 archive rolled-back policy preserves its terminal state');
    ok($model_transition($trial_policy['id'],$route_arch['digest'],'active'));
    verify(PLA_Core::get($trial_policy['id'])['state']==='rolled_back'&&PLA_Model_Trials::route($chain,[])===null&&count($trial_calls)===6,'PLA-001 restoring policy visibility never activates model or charges AI');
    // A lost checkpoint cannot be retried, even after timeout.
    $lost=$done_trial['data'];$lost['results']=[];$lost['intent']=['index'=>0];unset($lost['summary'],$lost['completed_at']);
    $lostid=PLA_Core::create('model_trial',$op_project,'Lost checkpoint',$lost,'running');
    $wpdb->update(PLA_Core::table(),['updated'=>gmdate('Y-m-d H:i:s',time()-180)],['id'=>$lostid]);
    verify(PLA_Model_Trials::step($lostid)&&PLA_Core::get($lostid)['state']==='interrupted'&&!PLA_Model_Trials::step($lostid)&&count($trial_calls)===6,'A/B interrupted checkpoint never repeats model call');
    $lost_trial=PLA_Model_Trials::describe(PLA_Core::get($lostid));
    verify($model_transition($lostid,$model_life('model_trial',$lostid)['digest'])->get_status()===409,'PLA-001 unresolved trial interruption requires acknowledgement');
    $ack_input=array_replace($tr_approve,['action'=>'acknowledge','digest'=>$lost_trial['digest'],'reason'=>'Acknowledge unknown cost']);
    $ack=ok(request('POST','/model-trials/'.$lostid.'/decision',$ack_input));
    verify($ack['state']==='interrupted'&&$ack['data']['intent']===$lost_trial['data']['intent']&&$ack['data']['interruption_ack']['effect']==='no_replay_or_cost_confirmation'&&
        request('POST','/model-trials/'.$lostid.'/decision',$ack_input)->get_status()===409,'PLA-001 acknowledgement retains unknown intent and cannot be replayed');
    $lost_arch=ok($model_transition($lostid,$model_life('model_trial',$lostid)['digest']));
    ok($model_transition($lostid,$lost_arch['digest'],'active'));
    verify(!PLA_Model_Trials::step($lostid)&&count($trial_calls)===6&&PLA_Core::get($lostid)['state']==='interrupted','PLA-001 restored interrupted trial never repeats provider call');
    remove_filter('pre_http_request',$trial_mock,15);
    // Role-linked synthetic exercises: exact objective grading and cross-provider review.
    $wb_ent=PLA_Core::create('enterprise',0,'Private enterprise WB_SENTINEL',['ai_allowed'=>true]);
    $wb_agent=PLA_Core::create('agent',$wb_ent,'Private role WB_SENTINEL',['code'=>'PLA-DEV99','skills'=>['WB_SENTINEL']]);
    $wb_path='/workforce-benchmark/'.$wb_agent;$wb_scope=['enterprise'=>$wb_ent];
    $wb_preview=ok(request('GET',$wb_path,[],$wb_scope));
    verify($wb_preview['assessment']['state']==='no_current_evidence','PLA-011 missing evidence is not a failed capability');
    verify(count($wb_preview['suites'])===21&&$wb_preview['recommended_track']==='DEV'&&$wb_preview['calls']===6&&$wb_preview['runs']===[]&&
        !str_contains(wp_json_encode($wb_preview),'expected'),'PLA-003 seventeen versioned exercise tracks, preview omits answer key');
    foreach(PLA_Setup_Catalog::catalog() as $entry)foreach($entry['roles'] as $role){
        $track=$role['group'];
        verify(isset(PLA_Workforce_Benchmark::suites()[$track])&&PLA_Workforce_Benchmark::track(['data'=>['code'=>'PLA-'.$track.'01']])===$track,
            'PLA-002 every curated catalog role has an exact synthetic exercise track');
    }
    verify(PLA_Workforce_Benchmark::track(['data'=>['code'=>'PLA-DEVOPS01']])===null,'PLA-003 never infer role by prefix');
    foreach(PLA_Workforce_Benchmark::suites() as $suite)foreach($suite['cases'] as $case){
        verify(!array_filter(PLA_Workforce_Benchmark::grade($case['expected'],$case),fn($c)=>!$c['pass']),'PLA-003 deterministic correct fixture per role case');
    }
    $wb_body=$wb_scope+['track'=>'DEV','suite_digest'=>$wb_preview['suites'][0]['digest'],'profile'=>$wb_preview['profile'],
        'model_a'=>'openai/gpt-4.1-mini','model_b'=>'google/gemini-2.5-flash','request_key'=>wp_generate_uuid4(),'confirm'=>true];
    $wb_calls=[];$wb_mode='normal';
    $wb_mock=function($pre,$args,$url)use(&$wb_calls,&$wb_mode){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $p=json_decode($args['body'],true);$input=json_decode($p['messages'][1]['content'],true);$wb_calls[]=$p;
        if($wb_mode==='timeout')return new WP_Error('http_request_failed','Synthetic timeout');
        $cases=PLA_Workforce_Benchmark::suites()['DEV']['cases'];$answer=[];
        if(isset($input['exercise']))foreach($cases as $c)if($c['prompt']===$input['exercise']){
            $answer=$c['expected'];
            if($p['model']==='google/gemini-2.5-flash'&&isset($answer['n']))$answer['n']='WB_UNTRUSTED_STRING';
        }
        if(isset($input['samples']))$answer=['issues'=>$p['model']==='openai/gpt-4.1-mini'?[['n'],[]]:[[],[]]];
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['model'=>$p['model'],'id'=>'wb-gen-'.count($wb_calls),'usage'=>['total_tokens'=>20],'choices'=>[['message'=>['content'=>wp_json_encode($answer)]]]])];
    };
    add_filter('pre_http_request',$wb_mock,15,3);
    verify(request('POST',$wb_path,array_replace($wb_body,['confirm'=>false]))->get_status()===422&&
        request('POST',$wb_path,array_replace($wb_body,['model_b'=>$wb_body['model_a']]))->get_status()===422&&
        request('POST',$wb_path,array_replace($wb_body,['suite_digest'=>str_repeat('0',64)]))->get_status()===422&&
        request('GET',$wb_path,[],['enterprise'=>$enterprise])->get_status()===404&&count($wb_calls)===0,'PLA-003 benchmark consent, version and scope gates');
    wp_set_current_user($other);verify(request('GET',$wb_path,[],$wb_scope)->get_status()===403,'PLA-014 benchmark owner-only');wp_set_current_user($owner);
    $wb_run=ok(request('POST',$wb_path,$wb_body));
    verify($wb_run['state']==='queued'&&ok(request('POST',$wb_path,$wb_body))['id']===$wb_run['id']&&
        request('POST',$wb_path,array_replace($wb_body,['request_key'=>wp_generate_uuid4()]))->get_status()===409&&count($wb_calls)===0,'PLA-003 durable idempotent queue, one live run per agent');
    $wb_before=PLA_Core::get($wb_agent);
    for($i=0;$i<6;$i++){
        verify(PLA_Workforce_Benchmark::step($wb_run['id'])&&count($wb_calls)===$i+1,'PLA-003 one paid request per checkpoint '.($i+1));
        $wb_live=PLA_Core::get($wb_run['id']);
        verify($wb_live['state']===($i===5?'done':'queued')&&count($wb_live['data']['results'])+count($wb_live['data']['reviews'])===$i+1,'PLA-003 durable role exercise checkpoint '.($i+1));
    }
    $wb_done=$wb_live['data'];
    verify($wb_done['summary']['a']===['passed'=>6,'total'=>6]&&$wb_done['summary']['b']===['passed'=>5,'total'=>6]&&
        $wb_done['reviews'][0]['agrees']===true&&$wb_done['reviews'][1]['agrees']===true,'PLA-003 independent cross-review concordance, grade sourced from deterministic checks');
    verify($wb_calls[0]['messages']===$wb_calls[1]['messages']&&$wb_calls[2]['messages']===$wb_calls[3]['messages']&&
        !str_contains(wp_json_encode($wb_calls),'WB_SENTINEL')&&!str_contains(wp_json_encode($wb_calls),'WB_UNTRUSTED_STRING')&&
        !str_contains(wp_json_encode($wb_calls),'expected'),'PLA-003 matched prompts; no private profile, answer key, or arbitrary output sent');
    $wb_report=ok(request('GET',$wb_path,[],$wb_scope))['assessment'];
    verify($wb_report['state']==='observed_gap'&&$wb_report['run']===$wb_run['id']&&count($wb_report['models'])===2&&
        in_array('exercise_errors',array_column($wb_report['models'],'gap'),true),'PLA-011 current exact role evidence identifies observed synthetic errors');
    $wb_tampered=PLA_Workforce_Benchmark::describe(PLA_Core::get($wb_run['id']));
    $wb_tampered['data']['results'][0]['checks']['n']['pass']=false;
    verify(PLA_Workforce_Benchmark::assessment(PLA_Core::get($wb_agent),[$wb_tampered])['state']==='invalid_evidence',
        'PLA-011 tampered grade is not accepted as evidence');
    $wb_stale=PLA_Core::get($wb_agent);$wb_stale['data']['skills']=['changed'];
    verify(PLA_Workforce_Benchmark::assessment($wb_stale,[$wb_tampered])['state']==='no_current_evidence',
        'PLA-011 changed profile cannot inherit previous evidence');
    verify(!PLA_Workforce_Benchmark::step($wb_run['id'])&&count($wb_calls)===6&&PLA_Core::get($wb_agent)===$wb_before&&
        get_option('pla_advanced')===$op_policy&&get_option('pla_config')===$op_base,'PLA-003 no replay, no profile or routing mutation');
    $wb_new=fn()=>ok(request('POST',$wb_path,array_replace($wb_body,['request_key'=>wp_generate_uuid4()])));
    $wb_cancel=$wb_new();
    verify(ok(request('POST','/workforce-benchmark/'.$wb_cancel['id'].'/cancel',$wb_scope+['agent'=>$wb_agent,'digest'=>$wb_cancel['digest'],'confirm'=>true]))['state']==='cancelled'&&
        !PLA_Workforce_Benchmark::step($wb_cancel['id'])&&count($wb_calls)===6,'PLA-003 owner cancels queued exercise without provider calls');
    $wb_changed=$wb_new();PLA_Core::update($wb_agent,array_replace($wb_before['data'],['skills'=>['New skill']]));
    verify(PLA_Workforce_Benchmark::step($wb_changed['id'])&&PLA_Core::get($wb_changed['id'])['state']==='interrupted'&&count($wb_calls)===6,'PLA-003 profile changes stop exercise before dispatch');
    PLA_Core::update($wb_agent,$wb_before['data']);
    $wb_lost=$wb_new();$wb_lost_data=$wb_lost['data'];$wb_lost_data['intent']=['index'=>0];PLA_Core::update($wb_lost['id'],$wb_lost_data,'running');
    $wpdb->update(PLA_Core::table(),['updated'=>gmdate('Y-m-d H:i:s',time()-180)],['id'=>$wb_lost['id']]);
    verify(PLA_Workforce_Benchmark::step($wb_lost['id'])&&PLA_Core::get($wb_lost['id'])['state']==='interrupted'&&!PLA_Workforce_Benchmark::step($wb_lost['id'])&&count($wb_calls)===6,'PLA-003 lost checkpoint cannot replay');
    $wb_timeout=$wb_new();$wb_mode='timeout';verify(PLA_Workforce_Benchmark::step($wb_timeout['id'])&&PLA_Core::get($wb_timeout['id'])['state']==='interrupted'&&!PLA_Workforce_Benchmark::step($wb_timeout['id'])&&count($wb_calls)===7,'PLA-003 timeout does not replay');
    $wb_history_scope=$wb_scope+['agent'=>$wb_agent];
    $wb_history=function($id,$state='active')use($wb_history_scope){
        return current(array_filter(ok(request('GET','/role-benchmark-history',[],$wb_history_scope+['state'=>$state]))['items'],fn($row)=>$row['id']===$id));
    };
    $wb_transition=function($id,$digest,$state='archived',$override=[])use($wb_history_scope){
        return request('POST','/role-benchmark-history/'.$id,array_replace($wb_history_scope+['digest'=>$digest,'state'=>$state,'reason'=>'Fixture history','confirm'=>true],$override));
    };
    $wb_history_done=$wb_history($wb_run['id']);
    verify($wb_history_done['can_archive']&&$wb_transition($wb_run['id'],$wb_history_done['digest'],'archived',['enterprise'=>$enterprise])->get_status()===404,'PLA-001 role benchmark lifecycle is enterprise and agent scoped');
    $wb_archive=ok($wb_transition($wb_run['id'],$wb_history_done['digest']));
    verify(!in_array($wb_run['id'],array_column(ok(request('GET',$wb_path,[],$wb_scope))['runs'],'id'),true)&&
        $wb_transition($wb_run['id'],$wb_history_done['digest'])->get_status()===409&&request('POST',$wb_path,$wb_body)->get_status()===409&&count($wb_calls)===7,'PLA-001 hidden benchmark rejects stale requests without provider calls');
    ok($wb_transition($wb_run['id'],$wb_archive['digest'],'active'));
    $wb_restored=PLA_Core::get($wb_run['id']);
    verify($wb_restored['state']==='done'&&PLA_Model_Trials::evidence_digest($wb_restored['data'])===PLA_Model_Trials::digest($wb_done)&&$wb_restored['updated']===$wb_live['updated']&&count($wb_calls)===7,'PLA-001 benchmark restore preserves evidence, timestamp and terminal state');
    $wb_unresolved=$wb_history($wb_lost['id']);
    verify($wb_unresolved['can_close']&&!$wb_unresolved['can_archive']&&$wb_transition($wb_lost['id'],$wb_unresolved['digest'])->get_status()===409,'PLA-001 interrupted role benchmark requires acknowledgement');
    $wb_ack=ok($wb_transition($wb_lost['id'],$wb_unresolved['digest'],'close'));
    verify($wb_ack['execution_state']==='interrupted'&&PLA_Core::get($wb_lost['id'])['data']['intent']===['index'=>0]&&$wb_transition($wb_lost['id'],$wb_unresolved['digest'],'close')->get_status()===409,'PLA-001 benchmark acknowledgement retains uncertain intent and rejects duplicate');
    $wb_lost_archive=ok($wb_transition($wb_lost['id'],$wb_ack['digest']));
    ok($wb_transition($wb_lost['id'],$wb_lost_archive['digest'],'active'));
    verify(!PLA_Workforce_Benchmark::step($wb_lost['id'])&&count($wb_calls)===7,'PLA-001 restored interrupted benchmark never restarts');
    remove_filter('pre_http_request',$wb_mock,15);
    // Runtime guardrails: actual Objective Planner with mocked provider; no automatic reactivation.
    verify(request('POST',$tr_dec,array_replace($tr_approve,['digest'=>PLA_Model_Trials::describe(PLA_Core::get($trial['id']))['digest']]))->get_status()===409,'Guardrails require a new trial after policy rollback');
    $new_trial=function()use($done_trial,$op_project,$accepted,$enterprise,$tr_approve){
        // Separate already-validated synthetic trial fixture; policy activation still uses the real REST gate.
        $d=$done_trial['data'];$pid=PLA_Core::create('model_trial',$op_project,'Guardrail trial fixture',$d,'done');
        $n=PLA_Model_Trials::describe(PLA_Core::get($pid));
        $p=ok(request('POST','/model-trials/'.$pid.'/decision',array_replace($tr_approve,['digest'=>$n['digest']])));
        return [$pid,$p,$n];
    };
    [$guard_trial,$guard_policy,$guard_source]=$new_trial();
    $guard_calls=[];$guard_mode='valid';
    $guard_mock=function($pre,$args,$url)use(&$guard_calls,&$guard_mode){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $payload=json_decode($args['body'],true);$input=json_decode($payload['messages'][1]['content'],true);$guard_calls[]=$payload['model'];
        $id=$input['roster'][0]['id'];
        $steps=[['key'=>'T1','title'=>'Test plan','instructions'=>'Synthetic result','critical'=>false,'depends_on'=>[],'raci'=>['R'=>[$id],'A'=>[$id]],'criteria'=>[['field'=>'output','op'=>'exists']]]];
        if($guard_mode==='invalid')$steps=[];
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['model'=>$guard_mode==='mismatch'?'openai/gpt-4.1-mini':$payload['model'],'id'=>'guard-gen-'.count($guard_calls),'usage'=>['total_tokens'=>40],'choices'=>[['message'=>['content'=>wp_json_encode(['steps'=>$steps])]]]])];
    };
    add_filter('pre_http_request',$guard_mock,15,3);
    $guard_run=function()use($op_conv){
        $t=ok(request('POST','/objective-plan',['conversation'=>$op_conv,'goal'=>'PRIVATE_GUARD_GOAL','share_planning'=>true]));
        PLA_Core::run($t['id']);return PLA_Core::get($t['id']);
    };
    $guard_valid=$guard_run();
    verify($guard_valid['state']==='needs_review'&&$guard_calls===['google/gemini-2.5-flash'],'Guardrail monitors actual approved planner route without weakening owner approval');
    $guard_mode='invalid';
    verify($guard_run()['state']==='failed'&&PLA_Core::get($guard_policy['id'])['state']==='active','Guardrail tolerates one structural failure');
    verify($guard_run()['state']==='failed'&&PLA_Core::get($guard_policy['id'])['state']==='suspended','Guardrail suspends after two structural failures');
    $gs=PLA_Core::get($guard_policy['id']);
    verify($gs['data']['guardrail']['reason']==='repeated_invalid_plan'&&$gs['data']['guardrail']['metrics']['valid']===1&&$gs['data']['guardrail']['metrics']['invalid']===2&&$gs['data']['guardrail']['metrics']['tokens']===120,'Guardrail records exact bounded metric snapshot');
    $guard_mode='valid';$default_guard=$guard_run();
    verify($default_guard['state']==='needs_review'&&$guard_calls===['google/gemini-2.5-flash','google/gemini-2.5-flash','google/gemini-2.5-flash','openai/gpt-4.1-mini'],'Guardrail returns to default only for subsequent calls; no silent retry');
    $gp=ok(request('GET','/model-trials',[],$op_scope));
    verify($gp['policy']===null&&$gp['guardrails'][0]['guardrail']['reason']==='repeated_invalid_plan'&&!str_contains(wp_json_encode($gp['guardrails']),'PRIVATE_GUARD_GOAL'),'Guardrail history exposes aggregate reasons, not goal content');
    $gh=ok(request('GET','/system-health',[],$op_scope));
    verify(in_array('policy_suspended',array_column($gh['signals'],'code'),true)&&in_array('policy_suspended',array_column(ok(request('GET','/performance-optimization',[],$op_scope))['evidence']['signals'],'code'),true),'Guardrail suspension feeds health and performance optimization evidence');
    verify(request('POST','/model-trials/'.$guard_trial.'/decision',array_replace($tr_approve,['digest'=>$guard_source['digest']]))->get_status()===409,'Guardrail cannot reactivate suspended policy with the same trial');
    [$guard_trial2,$guard_policy2]=$new_trial();$guard_mode='mismatch';
    verify($guard_run()['state']==='failed'&&PLA_Core::get($guard_policy2['id'])['data']['guardrail']['reason']==='model_mismatch','Guardrail suspends immediately when actual model mismatches approved model');
    [$guard_trial3,$guard_policy3]=$new_trial();$guard_mode='valid';
    // A persisted intent without result blocks candidate immediately, then automatically suspends.
    $obs=PLA_Core::create('model_observation',$guard_policy3['id'],'Lost intent fixture',['task'=>$guard_valid['id'],'project'=>$op_project,'enterprise'=>$enterprise,'requested_model'=>'google/gemini-2.5-flash','started_at'=>time(),'outcome'=>'pending'],'running');
    $obs_list=ok(request('GET','/model-observation-history',[],['project'=>$op_project,'policy'=>$guard_policy3['id']]));
    verify($obs_list['mode']==='protected_evidence'&&in_array($obs,array_column($obs_list['items'],'id'),true)&&request('GET','/model-observation-history',[],['project'=>$foreign_project,'policy'=>$guard_policy3['id']])->get_status()===404,'PLA-001 observations are protected, scoped evidence under model route');
    verify(PLA_Model_Trials::route($chain,[])===null&&PLA_Core::get($guard_policy3['id'])['state']==='active','Guardrail blocks concurrent candidate while intent is unconfirmed');
    $obs_data=PLA_Core::get($obs)['data'];$obs_data['started_at']=time()-180;PLA_Core::update($obs,$obs_data,'running');
    update_option('pla_guard_cursor',0,false);$before_guard_calls=count($guard_calls);PLA_Model_Guard::tick();
    verify(PLA_Core::get($guard_policy3['id'])['data']['guardrail']['reason']==='lost_checkpoint'&&count($guard_calls)===$before_guard_calls,'Guardrail Cron suspends lost intent without remote call');
    $slow=[];for($i=0;$i<3;$i++)$slow[]=['data'=>['outcome'=>'valid_plan','ms'=>20000,'tokens'=>10]];
    verify(PLA_Model_Guard::assess($slow,time())['suspend_reason']==='repeated_slow_response','Guardrail absolute latency threshold');
    $remote=[];for($i=0;$i<3;$i++)$remote[]=['data'=>['outcome'=>'provider_error']];
    verify(PLA_Model_Guard::assess($remote,time())['suspend_reason']==='repeated_unavailable_response'&&PLA_Model_Guard::error_outcome(new WP_Error('pla_provider','fixture',['phase'=>'preflight','remote_status'=>429]))==='local_or_unknown','Guardrail separates preflight/budget errors from response availability');
    verify(get_option('pla_advanced')===$op_policy&&get_option('pla_config')===$op_base,'Guardrail never modifies global config');
    remove_filter('pre_http_request',$guard_mock,15);
    // Customer simulation: scoped synthetic hypotheses, explicit provenance and distinct-model advocate.
    $sim_scope=['enterprise'=>$enterprise,'project'=>$op_project];
    $sim_input=$sim_scope+['request_key'=>wp_generate_uuid4(),'scenario'=>'Fictional customer considering a service','assumptions'=>'Assume customers ask about timing','facts'=>'Owner reports a generic process','source'=>'Owner note (not verified)','forecast'=>'Possible increased questions','forecast_basis'=>'Hypothesis only','author'=>'openai/gpt-4.1-mini','advocate'=>'google/gemini-2.5-flash','confirm'=>true];
    $sim_calls=[];$sim_mode='valid';
    $sim_mock=function($pre,$args,$url)use(&$sim_calls,&$sim_mode){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $payload=json_decode($args['body'],true);$in=json_decode($payload['messages'][1]['content'],true);$sim_calls[]=['model'=>$payload['model'],'input'=>$in];
        if($sim_mode==='timeout')return new WP_Error('http_request_failed','Synthetic simulation timeout');
        $is_review=$payload['model']==='google/gemini-2.5-flash';
        $out=$is_review?['summary'=>'Synthetic independent critique','verdict'=>'needs_validation','concerns'=>['Sampling bias'],'tests'=>['Interview consenting customers']]:['summary'=>'Synthetic observation only','hypotheses'=>[['profile'=>'Hypothetical group','objection'=>'Timing uncertainty','response'=>'Clarify process','unknown'=>'Actual timing preferences','validation'=>'Collect real feedback']],'limitations'=>['Not real customer evidence']];
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['model'=>$sim_mode==='wrong_model'?'openai/gpt-4.1-mini':$payload['model'],'id'=>'sim-gen-'.count($sim_calls),'usage'=>['total_tokens'=>31],'choices'=>[['message'=>['content'=>wp_json_encode($out)]]]])];
    };
    add_filter('pre_http_request',$sim_mock,15,3);
    $ss=ok(request('GET','/customer-simulations',[],$sim_scope));
    verify($ss['basis']==='synthetic_not_real_customer'&&count($sim_calls)===0,'PLA-010 simulation list is read-only, explicitly synthetic');
    verify(request('POST','/customer-simulations',array_replace($sim_input,['confirm'=>false]))->get_status()===403&&request('POST','/customer-simulations',array_replace($sim_input,['source'=>'']))->get_status()===422&&request('POST','/customer-simulations',array_replace($sim_input,['advocate'=>'openai/gpt-4.1-mini']))->get_status()===422&&count($sim_calls)===0,'PLA-010 rejects missing consent, provenance or independent provider');
    $sim=ok(request('POST','/customer-simulations',$sim_input));
    verify($sim['state']==='awaiting_advocate'&&$sim['data']['simulation']['basis']==='synthetic_not_real_customer'&&$sim_calls[0]['input']===$sim['data']['input']&&$sim_calls[0]['input']['owner_facts']['kind']==='owner_reported_unverified'&&$sim_calls[0]['input']['owner_forecast']['kind']==='forecast_unverified','PLA-010 separate synthetic input provenance and structured hypotheses');
    verify(ok(request('POST','/customer-simulations',$sim_input))['id']===$sim['id']&&request('POST','/customer-simulations',array_replace($sim_input,['scenario'=>'Changed']))->get_status()===409&&count($sim_calls)===1,'PLA-010 exact author request idempotency and immutable input');
    $sim_review='/customer-simulations/'.$sim['id'].'/advocate';$sim_approve=$sim_scope+['digest'=>$sim['digest'],'confirm'=>true];
    verify(request('POST',$sim_review,array_replace($sim_approve,['confirm'=>false]))->get_status()===403&&request('POST',$sim_review,array_replace($sim_approve,['digest'=>str_repeat('0',64)]))->get_status()===409&&count($sim_calls)===1,'PLA-010 advocate requires exact digest and separate consent');
    verify(request('POST',$sim_review,array_replace($sim_approve,['project'=>$project]))->get_status()===404,'PLA-010 advocate cannot access another project');
    $sim_done=ok(request('POST',$sim_review,$sim_approve));
    verify($sim_done['state']==='reviewed'&&$sim_done['data']['author_model']==='openai/gpt-4.1-mini'&&$sim_done['data']['advocate_model']==='google/gemini-2.5-flash'&&$sim_done['data']['review']['authority']==='advisory_not_empirical_validation'&&$sim_calls[1]['input']===['input'=>$sim['data']['input'],'simulation'=>$sim['data']['simulation']],'PLA-010 independent advocate gets exact reviewed synthetic evidence, no empirical approval');
    verify(ok(request('POST',$sim_review,$sim_approve))['id']===$sim['id']&&count($sim_calls)===2,'PLA-010 advocate idempotent');
    $sim2=ok(request('POST','/customer-simulations',array_replace($sim_input,['request_key'=>wp_generate_uuid4()])));
    $sim_mode='wrong_model';$sim_approve2=$sim_scope+['digest'=>$sim2['digest'],'confirm'=>true];
    verify(request('POST','/customer-simulations/'.$sim2['id'].'/advocate',$sim_approve2)->get_status()===409&&PLA_Core::get($sim2['id'])['state']==='interrupted'&&request('POST','/customer-simulations/'.$sim2['id'].'/advocate',$sim_approve2)->get_status()===409&&count($sim_calls)===4,'PLA-010 mismatched actual advocate cannot be certified or retried');
    $sim_mode='timeout';$sim3=array_replace($sim_input,['request_key'=>wp_generate_uuid4()]);
    verify(request('POST','/customer-simulations',$sim3)->get_status()>=400&&request('POST','/customer-simulations',$sim3)->get_status()===409&&count($sim_calls)===5,'PLA-010 unknown author result never automatically replayed');
    verify(request('GET','/customer-simulations',[],['enterprise'=>$foreign,'project'=>$op_project])->get_status()===404&&ok(request('GET','/customer-simulations',[],['enterprise'=>$enterprise,'project'=>$project]))['sessions']===[],'PLA-010 simulation isolation across projects');
    wp_set_current_user($other);verify(request('GET','/customer-simulations',[],$sim_scope)->get_status()===403,'PLA-010 owner-only simulation');wp_set_current_user($owner);
    verify(get_option('pla_advanced')===$op_policy&&get_option('pla_config')===$op_base,'PLA-010 simulation does not change global policy');
    // Archived and interrupted synchronous workflows preserve their evidence and never resend.
    $close_workflow=function($id,$digest)use($op_project){
        return request('POST','/resource-lifecycle/'.$id.'/close',['project'=>$op_project,'digest'=>$digest,'reason'=>'Owner closed fixture','confirm'=>true]);
    };
    $sim_archive=ok($model_transition($sim['id'],$model_life('customer_simulation',$sim['id'])['digest']));
    verify($sim_archive['execution_state']==='reviewed'&&!in_array($sim['id'],array_column(ok(request('GET','/customer-simulations',[],$sim_scope))['sessions'],'id'),true)&&
        request('POST','/customer-simulations',$sim_input)->get_status()===409&&request('POST',$sim_review,$sim_approve)->get_status()===409&&count($sim_calls)===5,
        'PLA-001 archived reviewed simulation blocks old submissions and stays hidden');
    ok($model_transition($sim['id'],$sim_archive['digest'],'active'));
    verify(PLA_Model_Trials::evidence_digest(PLA_Core::get($sim['id'])['data'])===$sim_done['digest']&&count($sim_calls)===5,'PLA-001 reviewed simulation restored without changing evidence or AI calls');
    $lost_sim=$model_life('customer_simulation',$sim2['id']);
    verify($lost_sim['can_close']&&!$lost_sim['can_archive']&&$model_transition($sim2['id'],$lost_sim['digest'])->get_status()===409,'PLA-001 interrupted simulation requires acknowledgement before archive');
    $ack_sim=ok($close_workflow($sim2['id'],$lost_sim['digest']));
    verify(PLA_Core::get($sim2['id'])['data']['interruption_ack']['effect']==='no_replay_or_cost_confirmation'&&$close_workflow($sim2['id'],$lost_sim['digest'])->get_status()===409,'PLA-001 interrupted simulation acknowledgement is not cost confirmation');
    $arch_sim2=ok($model_transition($sim2['id'],$ack_sim['digest']));
    ok($model_transition($sim2['id'],$arch_sim2['digest'],'active'));
    verify(request('POST','/customer-simulations/'.$sim2['id'].'/advocate',$sim_approve2)->get_status()===409&&count($sim_calls)===5,'PLA-001 restored interruption cannot replay advocate');
    $incomplete=$sim['data'];$incomplete['intent']='author';
    $stale_sim=PLA_Core::create('customer_simulation',$op_project,'Stale simulation',$incomplete,'running');
    $fresh_sim=$model_life('customer_simulation',$stale_sim);
    verify(!$fresh_sim['can_close']&&$close_workflow($stale_sim,$fresh_sim['digest'])->get_status()===409,'PLA-001 fresh running workflow cannot be closed');
    $wpdb->update(PLA_Core::table(),['updated'=>gmdate('Y-m-d H:i:s',time()-180)],['id'=>$stale_sim]);
    $stale_summary=$model_life('customer_simulation',$stale_sim);
    $stale_closed=ok($close_workflow($stale_sim,$stale_summary['digest']));
    verify($stale_closed['execution_state']==='interrupted'&&PLA_Core::get($stale_sim)['data']['intent']==='author'&&count($sim_calls)===5,'PLA-001 stale lost checkpoint closed without external call');
    $unreviewed=PLA_Core::create('customer_simulation',$op_project,'Unreviewed simulation',$sim['data'],'awaiting_advocate');
    $waiting=$model_life('customer_simulation',$unreviewed);
    verify(!$waiting['can_archive']&&$waiting['can_close'],'PLA-001 awaiting advocate must explicitly close before archive');
    $closed=ok($close_workflow($unreviewed,$waiting['digest']));
    $closed_archive=ok($model_transition($unreviewed,$closed['digest']));
    ok($model_transition($unreviewed,$closed_archive['digest'],'active'));
    verify(PLA_Core::get($unreviewed)['state']==='closed'&&request('POST','/customer-simulations/'.$unreviewed.'/advocate',$sim_scope+['digest'=>PLA_Customer_Simulation::describe(PLA_Core::get($unreviewed))['digest'],'confirm'=>true])->get_status()===409&&count($sim_calls)===5,'PLA-001 closed simulation stays closed after restore');
    $lost_plan=PLA_Core::create('performance_plan',$op_project,'Stale performance analysis',$op_report['data'],'running');
    $wpdb->update(PLA_Core::table(),['updated'=>gmdate('Y-m-d H:i:s',time()-180)],['id'=>$lost_plan]);
    $lost_plan_ack=ok($close_workflow($lost_plan,$model_life('performance_plan',$lost_plan)['digest']));
    $lost_plan_archive=ok($model_transition($lost_plan,$lost_plan_ack['digest']));
    ok($model_transition($lost_plan,$lost_plan_archive['digest'],'active'));
    verify(PLA_Core::get($lost_plan)['state']==='interrupted'&&PLA_Core::get($lost_plan)['data']['interruption_ack']['effect']==='no_replay_or_cost_confirmation'&&count($sim_calls)===5,'PLA-001 stale performance workflow can close and archive without replay');
    remove_filter('pre_http_request',$sim_mock,15);
    // Meeting: independent first-round opinions, bounded rebuttals, separate moderator, recorded owner decision.
    $mp_project=PLA_Core::create('project',$enterprise,'Meeting fixture');
    $mp_conv=PLA_Core::create('conversation',$mp_project,'Meeting conversation');
    PLA_Core::message($mp_conv,'user','DO_NOT_SEND_HISTORY');
    $ml=ok(request('POST','/records',['project'=>$mp_project,'kind'=>'requirement','title'=>'Meeting lock','content'=>'Synthetic locked requirement','locked'=>true,'share_ai'=>true]));
    $mp=ok(request('GET','/meetings',[],['conversation'=>$mp_conv]));
    $mi=array_column($mp['roster'],'id');
    verify(count($mi)>=3&&!$mp['blocked']&&$mp['coverage']['total']===1,'PLA-004 scoped meeting roster and exact locked requirements');
    $meeting_input=['conversation'=>$mp_conv,'digest'=>$mp['digest'],'agenda'=>'Evaluate synthetic plan','speakers'=>array_slice($mi,0,2),'moderator'=>$mi[2],'speaker_model'=>'openai/gpt-4.1-mini','moderator_model'=>'google/gemini-2.5-flash','confirm'=>true,'request_key'=>wp_generate_uuid4()];
    $meeting_calls=[];$meeting_mode='valid';
    $meeting_mock=function($pre,$args,$url)use(&$meeting_calls,&$meeting_mode){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $payload=json_decode($args['body'],true);$in=json_decode($payload['messages'][1]['content'],true);
        $meeting_calls[]=['model'=>$payload['model'],'input'=>$in];
        if($meeting_mode==='timeout')return new WP_Error('http_request_failed','Synthetic meeting timeout');
        $out=$in['phase']==='moderate'?['summary'=>'Synthetic conclusion','agreements'=>'Shared opinion','disagreements'=>'Different hypotheses','questions'=>'Need evidence','recommendations'=>'Collect evidence']:['position'=>'Synthetic opinion','reasoning'=>'Role-based hypothesis','risks'=>'Limited evidence','questions'=>'Collect evidence'];
        $out['refs']=array_column($in['locked_requirements'],'ref');
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['model'=>$payload['model'],'id'=>'meeting-gen-'.count($meeting_calls),'usage'=>['total_tokens'=>20],'choices'=>[['message'=>['content'=>wp_json_encode($out)]]]])];
    };
    add_filter('pre_http_request',$meeting_mock,15,3);
    verify(request('POST','/meetings',array_replace($meeting_input,['confirm'=>false]))->get_status()===403&&request('POST','/meetings',array_replace($meeting_input,['moderator'=>$mi[0]]))->get_status()===422&&request('POST','/meetings',array_replace($meeting_input,['moderator'=>$foreign_agent['id']]))->get_status()===404&&request('POST','/meetings',array_replace($meeting_input,['moderator_model'=>'openai/gpt-4.1-mini']))->get_status()===422&&count($meeting_calls)===0,'PLA-004 reject unconsented, foreign or non-independent meeting');
    $mt=ok(request('POST','/meetings',$meeting_input))['task'];
    verify(ok(request('POST','/meetings',$meeting_input))['task']===$mt&&request('POST','/meetings',array_replace($meeting_input,['agenda'=>'Different']))->get_status()===409&&count($meeting_calls)===0,'PLA-004 exact meeting request idempotency');
    for($i=0;$i<5;$i++){PLA_Core::run($mt);$task=PLA_Core::get($mt);verify(count($task['data']['turns'])===$i+1&&$task['state']===($i===4?'needs_review':'queued'),'PLA-004 checkpointed meeting turn '.($i+1));}
    verify(array_map(fn($r)=>$r['input']['phase'],$meeting_calls)===['statement','statement','rebuttal','rebuttal','moderate']&&array_map(fn($r)=>count($r['input']['previous_turns']),$meeting_calls)===[0,0,2,2,4]&&$meeting_calls[4]['model']==='google/gemini-2.5-flash'&&!str_contains(wp_json_encode($meeting_calls),'DO_NOT_SEND_HISTORY'),'PLA-004 independent rounds and independent-model moderator; no unrelated history');
    $mtd=ok(request('GET','/meetings/'.$mt));
    $review=['conversation'=>$mp_conv,'digest'=>$mtd['digest'],'decision'=>'acknowledge','reason'=>'Record advisory minutes only','confirm'=>true];
    verify(request('POST','/meetings/'.$mt.'/review',array_replace($review,['digest'=>str_repeat('0',64)]))->get_status()===409&&request('POST','/meetings/'.$mt.'/review',array_replace($review,['conversation'=>$foreign_conversation]))->get_status()===404,'PLA-004 meeting review exact digest and scope');
    $signed=ok(request('POST','/meetings/'.$mt.'/review',$review));$meeting_history=PLA_Core::hist($mp_conv);
    verify($signed['state']==='done'&&$signed['data']['decision']['effect']==='record_only_no_execution'&&count(PLA_Core::rows('task',$mp_conv))===1&&str_contains(end($meeting_history)['content'],'Biên bản họp AI')&&count(PLA_Core::hist($mp_conv))===3,'PLA-004 one chat summary and owner decision without executing recommendations');
    $mc=ok(request('POST','/meetings',array_replace($meeting_input,['request_key'=>wp_generate_uuid4()])))['task'];
    ok(request('PATCH','/task/'.$mc,['action'=>'cancel']));PLA_Core::run($mc);
    verify(PLA_Core::get($mc)['state']==='cancelled'&&count($meeting_calls)===5,'PLA-004 cancelled meeting does not dispatch');
    $mi_timeout=array_replace($meeting_input,['request_key'=>wp_generate_uuid4()]);$mt2=ok(request('POST','/meetings',$mi_timeout))['task'];
    $meeting_mode='timeout';PLA_Core::run($mt2);PLA_Core::run($mt2);
    verify(PLA_Core::get($mt2)['state']==='interrupted'&&ok(request('POST','/meetings',$mi_timeout))['task']===$mt2&&count($meeting_calls)===6,'PLA-004 unknown meeting result never automatically replayed');
    $meeting_cfg=PLA_Advanced::cfg();
    update_option('pla_advanced',array_replace($meeting_cfg,['parallel_review'=>true]),false);
    $parallel_preview=ok(request('GET','/meetings',[],['conversation'=>$mp_conv]));
    verify($parallel_preview['parallel_available'],'PLA-005 meeting parallel mode available on fixture host');
    $parallel_input=array_replace($meeting_input,['digest'=>$parallel_preview['digest'],'parallel_discussion'=>true,'request_key'=>wp_generate_uuid4()]);
    $batches=[];$batch_mode='valid';
    $parallel_meeting_fixture=function($unused,$payloads)use(&$batches,&$batch_mode){
        $requests=array_map(fn($body)=>json_decode($body,true),$payloads);
        $batches[]=array_map(fn($r)=>['model'=>$r['model'],'input'=>json_decode($r['messages'][1]['content'],true)],$requests);
        $out=[];foreach($requests as $key=>$r){
            $in=json_decode($r['messages'][1]['content'],true);
            $content=['position'=>'Synthetic opinion','reasoning'=>'Role-based hypothesis','risks'=>'Limited evidence','questions'=>'Need evidence','refs'=>array_column($in['locked_requirements'],'ref')];
            $out[$key]=['body'=>wp_json_encode(['model'=>$r['model'],'id'=>'parallel-meeting-'.count($batches).'-'.$key,'usage'=>['total_tokens'=>20],'choices'=>[['finish_reason'=>'stop','message'=>['content'=>wp_json_encode($content)]]]])];
        }
        if($batch_mode==='partial')$out[array_key_last($out)]=['error'=>'Synthetic timeout','uncertain'=>true];
        return $out;
    };
    add_filter('pla_meeting_parallel_fixture',$parallel_meeting_fixture,10,2);
    $pm=ok(request('POST','/meetings',$parallel_input))['task'];
    PLA_Core::run($pm);$pv=PLA_Core::get($pm);
    verify($pv['state']==='queued'&&count($pv['data']['turns'])===2&&$pv['data']['parallel_batches'][0]['status']==='complete'&&count($batches)===1,'PLA-005 two parallel turns checkpointed together');
    PLA_Core::run($pm);$pv=PLA_Core::get($pm);
    verify(count($pv['data']['turns'])===4&&count($batches)===2&&count(array_unique(array_column($pv['data']['turns'],'generation')))===4,'PLA-005 parallel rebuttal batch with unique generations');
    $first=array_values($batches[0]);$second=array_values($batches[1]);
    verify($first[0]['model']===$first[1]['model']&&$first[0]['input']['role']['code']!==$first[1]['input']['role']['code']&&$first[0]['input']['previous_turns']===[]&&$first[1]['input']['previous_turns']===[]&&count($second[0]['input']['previous_turns'])===2&&$second[0]['input']['previous_turns']===$second[1]['input']['previous_turns'],'PLA-005 same-model distinct roles and exact round barrier');
    $meeting_mode='valid';PLA_Core::run($pm);$pv=PLA_Core::get($pm);
    verify($pv['state']==='needs_review'&&count($pv['data']['turns'])===5&&count($batches)===2&&$pv['data']['usage']['total_tokens']===100,'PLA-005 parallel meeting finishes with independent moderator, five total calls');
    $partial=ok(request('POST','/meetings',array_replace($parallel_input,['request_key'=>wp_generate_uuid4()])))['task'];
    $batch_mode='partial';PLA_Core::run($partial);PLA_Core::run($partial);$pv=PLA_Core::get($partial);
    verify($pv['state']==='interrupted'&&$pv['data']['turns']===[]&&$pv['data']['parallel_batches'][0]['status']==='uncertain'&&count($batches)===3&&$pv['data']['usage']['total_tokens']===20,'PLA-005 partial parallel batch quarantined without replay and observed usage retained');
    $mt_history=function($id,$state='active')use($mp_project){
        return current(array_filter(ok(request('GET','/task-lifecycle',[],['project'=>$mp_project,'state'=>$state]))['items'],fn($row)=>$row['id']===$id));
    };
    $mt_scope=['project'=>$mp_project,'reason'=>'Fixture minutes history','confirm'=>true];
    $mt_archive=ok(request('POST','/task-lifecycle/'.$mt,$mt_scope+['archived'=>true,'digest'=>$mt_history($mt)['digest']]));
    ok(request('POST','/task-lifecycle/'.$mt,$mt_scope+['archived'=>false,'digest'=>$mt_archive['digest']]));
    verify(PLA_Meetings::digest(PLA_Core::get($mt))===$mtd['digest']&&PLA_Core::get($mt)['state']==='done'&&request('POST','/meetings/'.$mt.'/review',$review)->get_status()===409,'PLA-001 restored signed meeting retains minutes and decision');
    $mt_uncertain=$mt_history($partial);
    verify($mt_uncertain['can_close']&&!$mt_uncertain['can_archive']&&request('POST','/task-lifecycle/'.$partial,$mt_scope+['archived'=>true,'digest'=>$mt_uncertain['digest']])->get_status()===409,'PLA-001 uncertain parallel meeting requires explicit acknowledgement');
    verify(request('POST','/task-lifecycle/'.$partial.'/close',array_replace($mt_scope,['project'=>$foreign_project])+['digest'=>$mt_uncertain['digest']])->get_status()===404,'PLA-001 meeting closure is project scoped');
    $mt_ack=ok(request('POST','/task-lifecycle/'.$partial.'/close',$mt_scope+['digest'=>$mt_uncertain['digest']]));
    verify($mt_ack['state']==='interrupted'&&$mt_ack['can_archive']&&PLA_Core::get($partial)['data']['parallel_batches']===$pv['data']['parallel_batches']&&
        PLA_Core::get($partial)['data']['usage']===$pv['data']['usage']&&request('POST','/task-lifecycle/'.$partial.'/close',$mt_scope+['digest'=>$mt_uncertain['digest']])->get_status()===409,'PLA-001 acknowledgement retains parallel batch evidence, observed usage and uncertain state');
    $mt_partial_archive=ok(request('POST','/task-lifecycle/'.$partial,$mt_scope+['archived'=>true,'digest'=>$mt_ack['digest']]));
    ok(request('POST','/task-lifecycle/'.$partial,$mt_scope+['archived'=>false,'digest'=>$mt_partial_archive['digest']]));
    PLA_Core::run($partial);
    verify(PLA_Core::get($partial)['state']==='interrupted'&&count($batches)===3&&count($meeting_calls)===7,'PLA-001 restored meeting does not replay parallel or serial model calls');
    remove_filter('pla_meeting_parallel_fixture',$parallel_meeting_fixture,10);
    update_option('pla_advanced',$meeting_cfg,false);
    $meeting_mode='timeout';
    $mt3=ok(request('POST','/meetings',array_replace($meeting_input,['request_key'=>wp_generate_uuid4()])))['task'];
    ok(request('POST','/records',['project'=>$mp_project,'kind'=>'requirement','title'=>'Private lock','content'=>'PRIVATE_LOCK_SENTINEL','locked'=>true,'share_ai'=>false]));
    PLA_Core::run($mt3);$mp2=ok(request('GET','/meetings',[],['conversation'=>$mp_conv]));
    verify(PLA_Core::get($mt3)['state']==='failed'&&$mp2['blocked']&&request('POST','/meetings',array_replace($meeting_input,['digest'=>$mp2['digest'],'request_key'=>wp_generate_uuid4()]))->get_status()===409&&count($meeting_calls)===7&&!str_contains(wp_json_encode($mp2),'PRIVATE_LOCK_SENTINEL'),'PLA-004 changed or private locks stop before provider dispatch');
    wp_set_current_user($other);verify(request('GET','/meetings/'.$mt)->get_status()===403,'PLA-004 meeting owner-only access');wp_set_current_user($owner);
    remove_filter('pre_http_request',$meeting_mock,15);
    // Exact-byte chat attachments and advisory owner decision.
    $ac_cfg=PLA_Advanced::cfg();
    update_option('pla_advanced',array_replace($ac_cfg,['mode'=>'team','embedding_model'=>'','cross_review'=>false,'parallel_review'=>false]),false);
    $acp=PLA_Core::create('project',$enterprise,'Attachment fixture',['team'=>[$agent['id'],$other_agent['id']]]);
    $acc=PLA_Core::create('conversation',$acp,'Attachment conversation');
    $acbody="ATTACHMENT_SENTINEL\nFull plain UTF-8 nội dung.";
    $acmeta=['size'=>strlen($acbody),'drive_id'=>'chat-file-fixture','category'=>'knowledge','mime'=>'text/plain','sha256'=>hash('sha256',$acbody)];
    $acf=PLA_Core::create('file',$acp,'Attached note.txt',$acmeta);
    $acalien=PLA_Core::create('file',$foreign_project,'Foreign note.txt',$acmeta);
    $acpdf=PLA_Core::create('file',$acp,'Unsupported archive',array_replace($acmeta,['mime'=>'application/zip']));
    $acartifact=PLA_Core::create('artifact',$acp,'Readme',['size'=>strlen($acbody),'drive_id'=>'chat-file-fixture','format'=>'md','version'=>1,'sha256'=>hash('sha256',$acbody)]);
    $acremote=$acbody;$acreads=0;$accalls=[];
    $ac_mock=function($pre,$args,$url)use(&$acremote,&$acreads,&$accalls,$agent,$other_agent){
        if($url==='https://www.googleapis.com/drive/v3/files/chat-file-fixture?alt=media'){
            $acreads++;return ['response'=>['code'=>200],'headers'=>[],'body'=>$acremote];
        }
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $payload=json_decode($args['body'],true);$in=json_decode($payload['messages'][1]['content'],true);
        $accalls[]=$in;$sys=$payload['messages'][0]['content'];
        $out='Synthetic attached-file draft';
        if(str_contains($sys,'Chọn R'))$out=wp_json_encode(['R'=>$agent['id'],'A'=>$agent['id'],'V'=>$other_agent['id'],'plan'=>'Synthetic plan','criteria'=>['Check exact note']]);
        if(str_contains($sys,'Bạn là người kiểm định'))$out=wp_json_encode(['pass'=>true,'summary'=>'Mock advisory review','findings'=>[]]);
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['model'=>$payload['model'],'id'=>'ac-gen-'.count($accalls),'usage'=>['total_tokens'=>20],'choices'=>[['message'=>['content'=>$out]]]])];
    };
    set_transient('pla_google_access','chat-attachment-fixture',60);add_filter('pre_http_request',$ac_mock,15,3);
    $acpreview=ok(request('GET','/chat-attachment/'.$acf,[],['conversation'=>$acc]));
    $acap=ok(request('GET','/chat-attachment/'.$acartifact,[],['conversation'=>$acc]));
    verify($acpreview['content']===$acbody&&$acpreview['reference']['sha256']===hash('sha256',$acbody)&&$acap['reference']['version']===1&&$acreads===2&&count($accalls)===0,'PLA-004 exact text preview, artifact version and no model call');
    verify(request('GET','/chat-attachment/'.$acalien,[],['conversation'=>$acc])->get_status()===404&&request('GET','/chat-attachment/'.$acpdf,[],['conversation'=>$acc])->get_status()===422&&$acreads===2,'PLA-004 foreign and unsupported file attachments rejected before download');
    $acr=$acpreview['reference']+['confirm'=>true];$acr2=$acap['reference']+['confirm'=>true];
    $aci=['conversation'=>$acc,'text'=>'Review attachment','request_key'=>wp_generate_uuid4(),'attachment_refs'=>[$acr,$acr2]];
    verify(request('POST','/chat',array_replace($aci,['attachment_refs'=>[array_replace($acr,['confirm'=>false])]]))->get_status()===422&&request('POST','/chat',array_replace($aci,['attachment_refs'=>[$acr,$acr,$acr2]]))->get_status()===422&&request('POST','/chat',array_replace($aci,['attachment_refs'=>[array_replace($acr,['sha256'=>str_repeat('0',64)])]]))->get_status()===409&&count($accalls)===0,'PLA-004 strict per-file confirmation, bounds and checksum');
    $act=ok(request('POST','/chat',$aci))['task'];
    verify(ok(request('POST','/chat',$aci))['task']===$act&&request('POST','/chat',array_replace($aci,['attachment_refs'=>[$acr]]))->get_status()===409&&$acreads===2,'PLA-004 idempotency binds attachments and enqueue is metadata-only');
    for($i=0;$i<3;$i++)PLA_Core::run($act);
    $actask=PLA_Core::get($act);$acmsgs=PLA_Core::hist($acc);$aclast=end($acmsgs);
    verify($actask['state']==='needs_review'&&count($accalls)===3&&$acreads===8&&$actask['data']['answer_message']===(int)$aclast['id']&&isset($actask['data']['chat_review_digest']),'PLA-004 file reads on every checkpoint and exact answer linked to review');
    foreach($accalls as $acpayload)verify(array_column($acpayload['context']['attachments'],'content')===[$acbody,$acbody]&&str_starts_with($acpayload['context']['attachments'][0]['ref'],'chat-file:'.$acf.'@0#'),'PLA-004 entire exact attachment bytes and reference reach each model');
    verify(!str_contains(wp_json_encode($actask),'ATTACHMENT_SENTINEL'),'PLA-004 task stores file references not file bodies');
    $acreview=['conversation'=>$acc,'digest'=>$actask['data']['chat_review_digest'],'decision'=>'acknowledge','reason'=>'Read advisory draft','confirm'=>true];
    verify(request('POST','/chat-review/'.$act,array_replace($acreview,['digest'=>str_repeat('0',64)]))->get_status()===409&&request('POST','/chat-review/'.$act,array_replace($acreview,['conversation'=>$foreign_conversation]))->get_status()===404,'PLA-004 stale and foreign chat review rejected');
    $wpdb->update(PLA_Core::messages(),['content'=>'changed'],['id'=>(int)$aclast['id']]);
    verify(request('POST','/chat-review/'.$act,$acreview)->get_status()===409,'PLA-004 changed message cannot be approved');
    $wpdb->update(PLA_Core::messages(),['content'=>$aclast['content']],['id'=>(int)$aclast['id']]);
    $acdone=ok(request('POST','/chat-review/'.$act,$acreview));
    verify($acdone['state']==='done'&&$acdone['data']['chat_decision']['basis']==='advisory_only'&&$acdone['data']['gate']===$actask['data']['gate']&&count($accalls)===3&&count(PLA_Core::rows('task',$acc))===1,'PLA-004 owner decision is record only, preserves gate and never executes');
    $acbad=ok(request('POST','/chat',array_replace($aci,['request_key'=>wp_generate_uuid4()])))['task'];
    $acremote=str_repeat('x',strlen($acbody));PLA_Core::run($acbad);
    verify(PLA_Core::get($acbad)['state']==='failed'&&count($accalls)===3,'PLA-004 corrupt Drive content stops before AI');
    $acremote=$acbody;
    $acchanged=ok(request('POST','/chat',array_replace($aci,['request_key'=>wp_generate_uuid4()])))['task'];
    PLA_Core::run($acchanged);
    $node=PLA_Core::get($acartifact);$node['data']['version']=2;PLA_Core::update($acartifact,$node['data']);
    PLA_Core::run($acchanged);
    verify(PLA_Core::get($acchanged)['state']==='failed'&&count($accalls)===4,'PLA-004 artifact version changes between AI checkpoints stop execution');
    wp_set_current_user($other);verify(request('GET','/chat-attachment/'.$acf,[],['conversation'=>$acc])->get_status()===403&&request('POST','/chat-review/'.$act,$acreview)->get_status()===403,'PLA-004 attachment and review restricted to owner');wp_set_current_user($owner);
    remove_filter('pre_http_request',$ac_mock,15);delete_transient('pla_google_access');
    // Office extraction and native multimodal dispatch: no binaries in stored task payload.
    $make_ooxml=function(string $format,array $parts){
        $main=['docx'=>'word/document.xml','xlsx'=>'xl/workbook.xml','pptx'=>'ppt/presentation.xml'][$format];
        $type=['docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml','xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml','pptx'=>'application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml'][$format];
        $path=tempnam(sys_get_temp_dir(),'pla-test-office-');$z=new ZipArchive();
        if($z->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('zip fixture');
        $z->addFromString('[Content_Types].xml','<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/'.$main.'" ContentType="'.$type.'"/></Types>');
        foreach($parts as $name=>$data)$z->addFromString($name,$data);
        $z->close();$bytes=file_get_contents($path);unlink($path);return $bytes;
    };
    $doc=$make_ooxml('docx',['word/document.xml'=>'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>OFFICE_DOC_MARKER</w:t></w:r></w:p></w:body></w:document>']);
    $xlsx=$make_ooxml('xlsx',['xl/workbook.xml'=>'<workbook/>','xl/sharedStrings.xml'=>'<sst><si><t>OFFICE_CELL_MARKER</t></si></sst>','xl/worksheets/sheet1.xml'=>'<worksheet><sheetData><row><c r="A1" t="s"><v>0</v></c><c r="B1"><f>1+2</f><v>3</v></c></row></sheetData></worksheet>']);
    $ppt=$make_ooxml('pptx',['ppt/presentation.xml'=>'<presentation/>','ppt/slides/slide1.xml'=>'<p:sld xmlns:p="urn:p" xmlns:a="urn:a"><a:p><a:r><a:t>OFFICE_SLIDE_MARKER</a:t></a:r></a:p></p:sld>']);
    $exdoc=PLA_Chat_Office::extract($doc,'docx');$exsheet=PLA_Chat_Office::extract($xlsx,'xlsx');$exslide=PLA_Chat_Office::extract($ppt,'pptx');
    verify(is_string($exdoc)&&str_contains($exdoc,'OFFICE_DOC_MARKER')&&str_contains($exsheet,'A1: OFFICE_CELL_MARKER')&&str_contains($exsheet,'B1: 3 [formula: 1+2; cached value only]')&&str_contains($exslide,'OFFICE_SLIDE_MARKER'),'PLA-004 real OOXML ZIP extraction preserves text, cells, cached formula and slide order');
    $xxe=$make_ooxml('docx',['word/document.xml'=>'<!DOCTYPE doc [<!ENTITY x SYSTEM "file:///etc/passwd">]><doc><p><t>&x;</t></p></doc>']);
    $huge=$make_ooxml('docx',['word/document.xml'=>'<doc><p><t>'.str_repeat('x',16001).'</t></p></doc>']);
    $macro=$make_ooxml('docx',['word/document.xml'=>'<doc><p><t>Example</t></p></doc>','word/vbaProject.bin'=>'macro fixture']);
    verify(is_wp_error(PLA_Chat_Office::extract($xxe,'docx'))&&is_wp_error(PLA_Chat_Office::extract($huge,'docx'))&&is_wp_error(PLA_Chat_Office::extract($macro,'docx'))&&is_wp_error(PLA_Chat_Office::extract($doc,'xlsx')),'PLA-004 rejects XXE, oversized text, macro package and format mismatch');
    foreach(['docx'=>[$doc,'OFFICE_DOC_MARKER'],'xlsx'=>[$xlsx,'OFFICE_CELL_MARKER'],'pptx'=>[$ppt,'OFFICE_SLIDE_MARKER']] as $format=>[$office_bytes,$marker]){
        $setup_office=ok(request('POST','/setup-document',['name'=>'source.'.$format,'base64'=>base64_encode($office_bytes),'authorized'=>true]));
        verify(str_contains($setup_office['excerpt'],$marker)&&$setup_office['source_sha256']===hash('sha256',$office_bytes)&&$setup_office['format']===$format,
            'PLA-002 setup reads bounded Office text '.$format);
    }
    verify(request('POST','/setup-document',['name'=>'source.docx','base64'=>base64_encode($xxe),'authorized'=>true])->get_status()===422 &&
        request('POST','/setup-document',['name'=>'source.docx','base64'=>base64_encode($macro),'authorized'=>true])->get_status()===422,
        'PLA-002 setup Office path rejects XXE and macro package');
    $big_setup=ok(request('POST','/setup-document',['name'=>'large.docx','base64'=>base64_encode($huge),'offset'=>15000,'authorized'=>true]));
    verify($big_setup['excerpt_offset']===15000&&$big_setup['characters']>16000&&$big_setup['excerpt_truncated'],'PLA-002 larger Office source supports later excerpt without widening chat limits');
    $make_odf=function($format,$xml,$extra=[]){
        $path=tempnam(sys_get_temp_dir(),'pla-test-odf-');$z=new ZipArchive();
        if($z->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('odf fixture');
        $z->addFromString('mimetype',PLA_Setup_Sources::ODF[$format]);$z->addFromString('content.xml',$xml);
        foreach($extra as $name=>$data)$z->addFromString($name,$data);
        $z->close();$bytes=file_get_contents($path);unlink($path);return $bytes;
    };
    $odf_prefix='<o:document-content xmlns:o="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:t="urn:oasis:names:tc:opendocument:xmlns:text:1.0" xmlns:tb="urn:oasis:names:tc:opendocument:xmlns:table:1.0"><o:body>';
    $odf_end='</o:body></o:document-content>';
    $odf_docs=['odt'=>$make_odf('odt',$odf_prefix.'<o:text><t:p>ODT_MARKER</t:p></o:text>'.$odf_end),
        'ods'=>$make_odf('ods',$odf_prefix.'<o:spreadsheet><tb:table><tb:table-row><tb:table-cell tb:formula="of:=1+2"><t:p>ODS_MARKER</t:p></tb:table-cell></tb:table-row></tb:table></o:spreadsheet>'.$odf_end),
        'odp'=>$make_odf('odp',$odf_prefix.'<o:presentation><t:p>ODP_MARKER</t:p></o:presentation>'.$odf_end)];
    foreach($odf_docs as $format=>$bytes){
        $got=ok(request('POST','/setup-document',['name'=>'source.'.$format,'base64'=>base64_encode($bytes),'authorized'=>true]));
        verify(str_contains($got['excerpt'],strtoupper($format).'_MARKER')&&$got['source_sha256']===hash('sha256',$bytes)&&$got['verified']===false,
            'PLA-002 reads OpenDocument '.$format.' without provider calls');
    }
    $odf_bad=$make_odf('odt','<!DOCTYPE doc [<!ENTITY x SYSTEM "file:///etc/passwd">]><doc>&x;</doc>');
    $odf_macro=$make_odf('odt',$odf_prefix.'<o:text><t:p>example</t:p></o:text>'.$odf_end,['Basic/macro.xml'=>'macro fixture']);
    verify(request('POST','/setup-document',['name'=>'bad.odt','base64'=>base64_encode($odf_bad),'authorized'=>true])->get_status()===422&&
        request('POST','/setup-document',['name'=>'bad.odt','base64'=>base64_encode($odf_macro),'authorized'=>true])->get_status()===422&&
        request('POST','/setup-document',['name'=>'bad.ods','base64'=>base64_encode($odf_docs['odt']),'authorized'=>true])->get_status()===422,
        'PLA-002 ODF rejects XXE, macro and mismatched MIME');
    update_option('pla_advanced',array_replace($ac_cfg,['mode'=>'quick','models'=>'openai/gpt-4.1-mini','embedding_model'=>'','cross_review'=>false,'parallel_review'=>false]),false);
    $np=PLA_Core::create('project',$enterprise,'Multimodal fixture');$nc=PLA_Core::create('conversation',$np,'Office and native');
    $pdf="%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF";
    $files=['fixture-doc'=>$doc,'fixture-pdf'=>$pdf,'fixture-img'=>$raster];
    $make_file=fn($key,$mime)=>PLA_Core::create('file',$np,$key,['size'=>strlen($files[$key]),'drive_id'=>$key,'category'=>'knowledge','mime'=>$mime,'sha256'=>hash('sha256',$files[$key])]);
    $officeid=$make_file('fixture-doc','application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    $pdfid=$make_file('fixture-pdf','application/pdf');$imgid=$make_file('fixture-img','image/png');
    $native_calls=[];$native_modes=['text','image','file'];
    $native_mock=function($pre,$args,$url)use(&$files,&$native_calls,&$native_modes){
        if(preg_match('~^https://www.googleapis.com/drive/v3/files/([^?]+)\?alt=media$~',$url,$m)&&isset($files[$m[1]]))return ['response'=>['code'=>200],'headers'=>[],'body'=>$files[$m[1]]];
        if($url==='https://openrouter.ai/api/v1/models')return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['data'=>[['id'=>'openai/gpt-4.1-mini','architecture'=>['input_modalities'=>$native_modes]]]])];
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $payload=json_decode($args['body'],true);$native_calls[]=$payload;
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['model'=>$payload['model'],'id'=>'native-gen-'.count($native_calls),'usage'=>['total_tokens'=>20],'choices'=>[['message'=>['content'=>'Synthetic interpretation only']]]])];
    };
    add_filter('pre_http_request',$native_mock,16,3);set_transient('pla_google_access','native-fixture-token',60);
    $op=ok(request('GET','/chat-attachment/'.$officeid,[],['conversation'=>$nc]));$pp=ok(request('GET','/chat-attachment/'.$pdfid,[],['conversation'=>$nc]));$ip=ok(request('GET','/chat-attachment/'.$imgid,[],['conversation'=>$nc]));
    verify($op['content']===$exdoc&&$op['reference']['view_sha256']===hash('sha256',$exdoc)&&$pp['data_uri']==='data:application/pdf;base64,'.base64_encode($pdf)&&$ip['data_uri']==='data:image/png;base64,'.base64_encode($raster)&&count($native_calls)===0,'PLA-004 preview shows exact extracted text or exact native bytes before consent');
    $or=$op['reference']+['confirm'=>true];$pr=$pp['reference']+['confirm'=>true,'native_confirm'=>true];$ir=$ip['reference']+['confirm'=>true,'native_confirm'=>true];
    $base=['conversation'=>$nc,'text'=>'Review fixture','request_key'=>wp_generate_uuid4()];
    verify(request('POST','/chat',$base+['attachment_refs'=>[$pp['reference']+['confirm'=>true]]])->get_status()===422&&request('POST','/chat',$base+['attachment_refs'=>[array_diff_key($or,['view_sha256'=>true])]])->get_status()===422,'PLA-004 exact derived view and native-byte consent required');
    $ot=ok(request('POST','/chat',$base+['attachment_refs'=>[$or]]))['task'];PLA_Core::run($ot);
    $octx=json_decode($native_calls[0]['messages'][1]['content'],true)['context']['attachments'][0];
    verify(PLA_Core::get($ot)['state']==='done'&&$octx['content']===$exdoc&&$octx['basis']==='owner_selected_ooxml_text_only'&&!str_contains(wp_json_encode($native_calls[0]),base64_encode($doc)),'PLA-004 Office sends only confirmed extracted text');
    $nt=ok(request('POST','/chat',array_replace($base,['request_key'=>wp_generate_uuid4(),'attachment_refs'=>[$pr,$ir]])))['task'];PLA_Core::run($nt);
    $native_task=PLA_Core::get($nt);verify(count($native_calls)===2,'PLA-004 native dispatch state: '.$native_task['state'].'; error: '.($native_task['data']['error']??'').' ; model: '.($native_task['data']['attempted_model']??''));
    $payload=$native_calls[1];$parts=$payload['messages'][1]['content'];
    verify(PLA_Core::get($nt)['state']==='done'&&array_column($parts,'type')===['text','text','file','text','image_url']&&$parts[2]['file']['file_data']===$pp['data_uri']&&$parts[4]['image_url']['url']===$ip['data_uri']&&$payload['plugins']===[['id'=>'file-parser','pdf'=>['engine'=>'native']]],'PLA-004 sends exact PDF/image in native content parts, explicit native parser');
    verify(!str_contains(wp_json_encode(PLA_Core::get($nt)),'data:application/pdf')&&!str_contains(wp_json_encode(PLA_Core::get($nt)),'data:image/png'),'PLA-004 binary contents not persisted in task');
    $native_modes=['text'];$blocked=ok(request('POST','/chat',array_replace($base,['request_key'=>wp_generate_uuid4(),'attachment_refs'=>[$ir]])))['task'];PLA_Core::run($blocked);
    verify(PLA_Core::get($blocked)['state']==='failed'&&count($native_calls)===2,'PLA-004 incompatible model fails before generation without fallback');
    $badview=ok(request('POST','/chat',array_replace($base,['request_key'=>wp_generate_uuid4(),'attachment_refs'=>[array_replace($or,['view_sha256'=>str_repeat('0',64)])]])))['task'];PLA_Core::run($badview);
    verify(PLA_Core::get($badview)['state']==='failed'&&count($native_calls)===2,'PLA-004 wrong extracted-view digest blocks AI');
    // Intelligent Setup native transcription is separate consent and exact model.
    $sn_cfg=PLA_Core::config();update_option('pla_config',array_replace($sn_cfg,['model'=>'openai/gpt-4.1-mini']),false);
    $native_modes=['text','image','file'];$sn_before=count($native_calls);
    $sn_pdf=['name'=>'setup.pdf','base64'=>base64_encode($pdf),'authorized'=>true,'model'=>'openai/gpt-4.1-mini'];
    verify(request('POST','/setup-document',$sn_pdf)->get_status()===403&&
        request('POST','/setup-document',array_replace($sn_pdf,['native_confirm'=>true,'model'=>'openrouter/auto']))->get_status()===422&&
        count($native_calls)===$sn_before,'PLA-002 native setup requires separate original-byte consent and exact configured model');
    $sn=ok(request('POST','/setup-document',$sn_pdf+['native_confirm'=>true]));
    $sn_payload=$native_calls[$sn_before];
    verify($sn['excerpt']==='Synthetic interpretation only'&&$sn['verified']===false&&$sn['excerpt_truncated']===true&&
        $sn['extraction']==='ai_transcription_unverified'&&$sn['source_sha256']===hash('sha256',$pdf)&&
        $sn_payload['plugins'][0]['pdf']['engine']==='native'&&
        $sn_payload['messages'][1]['content'][2]['file']['file_data']==='data:application/pdf;base64,'.base64_encode($pdf)&&
        !str_contains(wp_json_encode($sn),base64_encode($pdf)),'PLA-002 one native PDF generation with unverified excerpt and exact source digest');
    $sn_image=ok(request('POST','/setup-document',array_replace($sn_pdf,['name'=>'fixture.png','base64'=>base64_encode($raster),'native_confirm'=>true])));
    verify($sn_image['format']==='png'&&$native_calls[$sn_before+1]['messages'][1]['content'][2]['image_url']['url']==='data:image/png;base64,'.base64_encode($raster),
        'PLA-002 exact image bytes for vision transcription');
    $native_modes=['text'];verify(request('POST','/setup-document',$sn_pdf+['native_confirm'=>true])->get_status()===422&&count($native_calls)===$sn_before+2,
        'PLA-002 unsupported model rejects before generation');
    wp_set_current_user($other);verify(request('POST','/setup-document',$sn_pdf+['native_confirm'=>true])->get_status()===403,'PLA-014 native setup owner only');wp_set_current_user($owner);
    update_option('pla_config',$sn_cfg,false);
    remove_filter('pre_http_request',$native_mock,16);delete_transient('pla_google_access');
    update_option('pla_advanced',$ac_cfg,false);
    update_option('pla_advanced',$optimization_old,false);
    // Preflight: no generation, no remote file/repository writes, no secret leakage.
    $pf_old=get_option(PLA_Preflight::OPTION,[]);delete_option(PLA_Preflight::OPTION);
    $pf_calls=[];
    PLA_Core::put_secret('google_refresh','preflight-refresh-fixture');
    set_transient('pla_google_access','preflight-drive-fixture',60);
    $pf_fixture=function($pre,$args,$url)use(&$pf_calls,$rd_base){
        $pf_calls[]=[$args['method'],$url];
        $data=match($url){
            'https://openrouter.ai/api/v1/key'=>['data'=>['limit'=>5,'limit_remaining'=>4,'label'=>'provider-secret-label']],
            'https://www.googleapis.com/drive/v3/about?fields=storageQuota'=>['storageQuota'=>['usage'=>'1234','limit'=>'10000']],
            'https://api.github.com/app/installations/456/access_tokens'=>['token'=>'preflight-secret-token'],
            'https://api.github.com/repos/capt4780/projifylab/branches/projifylab-ai-workspace'=>['name'=>'projifylab-ai-workspace','commit'=>['sha'=>$rd_base]],
            default=>null};
        if($data===null)return new WP_Error('unexpected_request','unexpected preflight request');
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode($data)];
    };
    add_filter('pre_http_request',$pf_fixture,11,3);
    $initial_pf=ok(request('GET','/preflight'));
    verify($initial_pf['services']['openrouter']['status']==='not_checked'&&$initial_pf['release']==='blocked'&&count($pf_calls)===0,'PLA-013 readiness GET does not contact providers');
    verify(request('POST','/preflight',['service'=>'openrouter','confirm'=>false])->get_status()===422&&count($pf_calls)===0,'PLA-014 explicit preflight consent');
    foreach(['openrouter','google','github'] as $svc)$pf=ok(request('POST','/preflight',['service'=>$svc,'confirm'=>true]));
    verify(!array_filter($pf['services'],fn($v)=>$v['status']!=='ok')&&$pf['release']==='blocked','PLA-013 read-only metadata evidence cannot authorize release');
    verify(count($pf_calls)===4&&!array_filter($pf_calls,fn($v)=>$v[0]!=='GET'&&!str_contains($v[1],'/access_tokens')),'PLA-014 preflight makes only metadata reads and token exchange');
    verify(!str_contains(wp_json_encode($pf),'provider-secret-label')&&!str_contains(wp_json_encode($pf),'preflight-secret-token')&&!str_contains(wp_json_encode($pf),'fingerprint'),'PLA-014 provider labels tokens and fingerprint not disclosed');
    $pf_record=get_option(PLA_Preflight::OPTION);$pf_record['google']['checked_at']=time()-3601;update_option(PLA_Preflight::OPTION,$pf_record,false);
    verify(ok(request('GET','/preflight'))['services']['google']['status']==='stale','PLA-013 old connection evidence expires');
    $pf_cfg=PLA_Core::config();$pf_changed=$pf_cfg;$pf_changed['model']='test/changed';update_option('pla_config',$pf_changed,false);
    verify(ok(request('GET','/preflight'))['services']['openrouter']['status']==='stale','PLA-013 changed configuration invalidates preflight evidence');
    update_option('pla_config',$pf_cfg,false);
    wp_set_current_user($other);
    verify(request('GET','/preflight')->get_status()===403,'PLA-014 preflight restricted to owner');
    wp_set_current_user($owner);
    remove_filter('pre_http_request',$pf_fixture,11);
    update_option(PLA_Preflight::OPTION,$pf_old,false);
    delete_transient('pla_google_access');
    // Personal knowledge: private by default, explicit pin, no parallel/tools, revoked at execution.
    $kn_ent=PLA_Core::create('enterprise',0,'Knowledge fixture',['ai_allowed'=>true]);
    $kn_agent=PLA_Core::create('agent',$kn_ent,'Writer',['code'=>'PLA-CRE99']);
    $kn_other=PLA_Core::create('agent',$kn_ent,'Reviewer',['code'=>'PLA-EXE99']);
    $kn_project=PLA_Core::create('project',$kn_ent,'Knowledge project',['team'=>[$kn_agent,$kn_other]]);
    $kn_project2=PLA_Core::create('project',$kn_ent,'Other project',['team'=>[$kn_agent]]);
    $kn_conv=PLA_Core::create('conversation',$kn_project,'Knowledge conversation',[]);
    $kn_path='/agent-knowledge/'.$kn_agent;$kn_scope=['enterprise'=>$kn_ent,'project'=>$kn_project];
    $kn_input=$kn_scope+['title'=>'Reference','source'=>'Fixture handbook','content'=>'KNOWLEDGE_PRIVATE_SENTINEL'];
    $kn=ok(request('POST',$kn_path,$kn_input));
    verify(!$kn['data']['share_ai']&&count(ok(request('GET',$kn_path,[],$kn_scope))['notes'])===1,'PLA-003 private knowledge defaults to no AI');
    verify(ok(request('GET',$kn_path,[],['enterprise'=>$kn_ent,'project'=>$kn_project2]))['notes']===[]&&
        ok(request('GET','/agent-knowledge/'.$kn_other,[],$kn_scope))['notes']===[]&&request('GET',$kn_path,[],['enterprise'=>$foreign,'project'=>$foreign_project])->get_status()===404,'PLA-003 notes scoped to agent, project and enterprise');
    wp_set_current_user($other);verify(request('GET',$kn_path,[],$kn_scope)->get_status()===403,'PLA-014 knowledge owner only');wp_set_current_user($owner);
    verify(is_wp_error(PLA_Agent_Knowledge::resolve([$kn['pin']],$kn_agent,$kn_project,$kn_ent)),'PLA-003 private pin denied');
    $kn_edit=$kn_input+['id'=>$kn['pin']['id'],'expected'=>$kn['pin'],'share_ai'=>true];
    $kn2=ok(request('POST',$kn_path,$kn_edit));
    verify($kn2['pin']['version']===2&&$kn2['data']['history'][0]['pin']===$kn['pin']&&request('POST',$kn_path,$kn_edit)->get_status()===409,'PLA-003 history plus optimistic version check');
    verify(is_wp_error(PLA_Agent_Knowledge::resolve([$kn2['pin']],$kn_other,$kn_project,$kn_ent))&&is_wp_error(PLA_Agent_Knowledge::resolve([$kn2['pin']],$kn_agent,$kn_project2,$kn_ent))&&is_wp_error(PLA_Agent_Knowledge::resolve([$kn['pin']],$kn_agent,$kn_project,$kn_ent)),'PLA-003 reject other R, other project and stale version');
    $kn_cfg=get_option('pla_advanced');$kn_base=get_option('pla_config');
    update_option('pla_advanced',array_replace(PLA_Advanced::cfg(),['models'=>'openai/gpt-4.1-mini','paused'=>false,'daily_calls'=>10000]),false);
    update_option('pla_config',array_replace(PLA_Core::config(),['model'=>'openai/gpt-4.1-mini']),false);
    $kn_task=['conversation'=>$kn_conv,'title'=>'Knowledge draft','raci'=>['R'=>[$kn_agent],'A'=>[$kn_agent]],'criteria'=>[['field'=>'failures','op'=>'equals','value'=>0]],'auto_execute'=>true,'share_execution'=>true,'instructions'=>'Summarize selected reference','knowledge_refs'=>[$kn2['pin']],'share_knowledge'=>true];
    verify(request('POST','/task-plan',array_replace($kn_task,['share_knowledge'=>false]))->get_status()===403&&
        request('POST','/task-plan',$kn_task+['receive_handoffs'=>true])->get_status()===403&&
        request('POST','/task-plan',array_replace($kn_task,['raci'=>['R'=>[$kn_other],'A'=>[$kn_other]]]))->get_status()===409,'PLA-003 task selection requires consent, isolated execution and exact R');
    $kn_queue=function($body){$n=ok(request('POST','/task-plan',$body));PLA_Core::update($n['id'],array_replace($n['data'],['stage'=>'objective_draft']),'queued');return $n['id'];};
    $kn_calls=[];$kn_revoke=false;
    $kn_mock=function($pre,$args,$url)use(&$kn_calls,&$kn_revoke,$kn2,$kn_input,$kn_path){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $kn_calls[]=json_decode($args['body'],true);
        if($kn_revoke)ok(request('POST',$kn_path,$kn_input+['id'=>$kn2['pin']['id'],'expected'=>$kn2['pin'],'share_ai'=>false]));
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'knowledge-fixture','model'=>'openai/gpt-4.1-mini','usage'=>['total_tokens'=>5],'choices'=>[['message'=>['content'=>'Knowledge fixture output']]]])];
    };
    add_filter('pre_http_request',$kn_mock,18,3);
    $kn_id=$kn_queue($kn_task);PLA_Core::run($kn_id);
    $kn_sent=json_decode($kn_calls[0]['messages'][1]['content'],true);
    verify(count($kn_calls)===1&&$kn_sent['selected_knowledge'][0]['content']===$kn_input['content']&&
        PLA_Core::get($kn_id)['state']==='needs_review'&&!str_contains(wp_json_encode(PLA_Core::get($kn_id)),$kn_input['content']),'PLA-003 exact note dispatched only to R; only pins persisted on task');
    $kn_id2=$kn_queue($kn_task);$kn_id3=$kn_queue($kn_task);$kn_revoke=true;PLA_Core::run($kn_id2);PLA_Core::run($kn_id3);
    verify(count($kn_calls)===2&&PLA_Core::get($kn_id2)['state']==='failed'&&empty(PLA_Core::get($kn_id2)['data']['draft'])&&PLA_Core::get($kn_id3)['state']==='failed','PLA-003 revocation during call discards result; queued pin cannot make a further network call');
    verify(!str_contains(wp_json_encode(PLA_Advanced::context(PLA_Core::get($kn_project),PLA_Core::get($kn_ent),PLA_Core::get($kn_conv),'Knowledge')),$kn_input['content'])&&
        request('GET','/items',[],['kind'=>'agent_knowledge','parent'=>$kn_agent])->get_status()===400,'PLA-003 notes excluded from ordinary context and generic items');
    remove_filter('pre_http_request',$kn_mock,18);
    // Drive-backed knowledge keeps bytes out of notes and task metadata.
    $kd_body='DRIVE_KNOWLEDGE_SENTINEL';$kd_calls=0;$kd_reads=0;$kd_sent=[];$kd_mutate=false;
    $kd_file=PLA_Core::create('file',$kn_project,'Drive handbook',['category'=>'knowledge','mime'=>'text/plain','drive_id'=>'knowledge-drive-fixture','size'=>strlen($kd_body)]);
    $kd_mock=function($pre,$args,$url)use(&$kd_body,&$kd_calls,&$kd_reads,&$kd_sent,&$kd_mutate){
        if($url==='https://www.googleapis.com/drive/v3/files/knowledge-drive-fixture?alt=media'){
            $kd_reads++;return ['response'=>['code'=>200],'headers'=>[],'body'=>$kd_body];
        }
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $kd_calls++;$kd_sent[]=json_decode(json_decode($args['body'],true)['messages'][1]['content'],true);
        if($kd_mutate)$kd_body=str_repeat('Z',strlen($kd_body));
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'drive-knowledge-fixture','model'=>'openai/gpt-4.1-mini','usage'=>['total_tokens'=>5],'choices'=>[['message'=>['content'=>'Drive knowledge fixture output']]]])];
    };
    set_transient('pla_google_access','knowledge-drive-token',60);add_filter('pre_http_request',$kd_mock,18,3);
    $kd_preview=ok(request('GET',$kn_path.'/drive-preview',[],$kn_scope+['file'=>$kd_file]));
    verify($kd_preview['content']===$kd_body&&count(ok(request('GET',$kn_path,[],$kn_scope))['files'])===1&&
        request('GET',$kn_path.'/drive-preview',[],['enterprise'=>$kn_ent,'project'=>$kn_project2,'file'=>$kd_file])->get_status()===404,'PLA-003 exact Drive preview and project isolation');
    $kd_input=$kn_scope+['title'=>'Drive handbook','source'=>'Project file','drive'=>$kd_preview['reference'],'share_ai'=>true];
    verify(request('POST',$kn_path,$kd_input)->get_status()===422,'PLA-003 Drive pin requires explicit confirmation');
    $kd_note=ok(request('POST',$kn_path,$kd_input+['confirm_drive'=>true]));
    verify($kd_note['data']['content']===''&&!str_contains(wp_json_encode($kd_note),$kd_body)&&
        is_wp_error(PLA_Agent_Knowledge::resolve([$kd_note['pin']],$kn_other,$kn_project,$kn_ent)),'PLA-003 stores only Drive reference; another R denied');
    // Discovery uses metadata and short notes only; no provider calls, no implicit sharing.
    $kr_path=$kn_path.'/recommend';$kr_query=$kn_scope+['query'=>'CHĂM SÓC'];
    $kr_make=function($title,$content,$tags,$until='',$share=true,$archive=false)use($kn_path,$kn_scope){
        return ok(request('POST',$kn_path,$kn_scope+['title'=>$title,'content'=>$content,'source'=>'Handbook','share_ai'=>$share,'archive'=>$archive,
            'classification'=>['tags'=>$tags,'valid_until'=>$until]]));
    };
    $kr1=$kr_make('Chăm sóc khách hàng','Exact handbook',['chăm sóc']);
    $kr2=$kr_make('Chăm sóc khách hàng','Different instructions',['chăm sóc']);
    $kr_dup=$kr_make('Chăm sóc khách hàng','Exact handbook',['chăm sóc']);
    $kr_exp=$kr_make('Chăm sóc khách hàng','Expired source',['chăm sóc'],'2000-01-01');
    $kr_private=$kr_make('Chăm sóc khách hàng','Private sentinel',['chăm sóc'],'',false);
    $kr_archived=$kr_make('Chăm sóc khách hàng','Archive sentinel',['chăm sóc'],'',true,true);
    $kr_before=[$kd_reads,$kd_calls];
    $kr=ok(request('POST',$kr_path,$kr_query));
    verify(count($kr['recommendations'])===2&&$kr['recommendations'][0]['pin']===$kr_dup['pin']&&$kr['recommendations'][0]['duplicate_count']===1&&
        $kr['recommendations'][0]['title_conflict']&&$kr['recommendations'][1]['title_conflict']&&$kr['excluded']['expired']===1&&
        $kr['excluded']['archived']===1&&$kr['excluded']['private']>=1&&!str_contains(wp_json_encode($kr),'Private sentinel'),
        'PLA-003 accent-insensitive ranking, exact duplicate collapse, title collision and exclusions');
    $kr_drive=ok(request('POST',$kr_path,$kn_scope+['query'=>'Drive handbook']));
    verify($kr_drive['recommendations'][0]['pin']===$kd_note['pin']&&[$kd_reads,$kd_calls]===$kr_before&&
        !str_contains(wp_json_encode($kr_drive),$kd_body),'PLA-003 metadata-only Drive discovery, zero external calls');
    $kd_search=$kn_path.'/search-drive';
    $kd_search_body=$kn_scope+['query'=>'SENTINEL','pins'=>[$kd_note['pin']],'confirm_read'=>true];
    $reads_before=$kd_reads;
    verify(request('POST',$kd_search,array_replace($kd_search_body,['confirm_read'=>false]))->get_status()===403&&
        request('POST',$kd_search,array_replace($kd_search_body,['pins'=>[$kr1['pin']]]))->get_status()===422&&
        request('POST','/agent-knowledge/'.$kn_other.'/search-drive',$kd_search_body)->get_status()===409&&$kd_reads===$reads_before,
        'PLA-003 deep search requires consent, Drive-only pins and exact staff scope before read');
    $kd_found=ok(request('POST',$kd_search,$kd_search_body));
    verify(count($kd_found['results'])===1&&$kd_found['results'][0]['pin']===$kd_note['pin']&&
        $kd_found['results'][0]['passages'][0]['excerpt']===$kd_body&&$kd_reads===$reads_before+1&&$kd_calls===0&&
        PLA_Core::get($kd_note['pin']['id'])['data']['content']==='','PLA-003 deep search matches actual pinned Drive text without AI or persisted text');
    $kd_unicode=str_repeat('x ',300).'Chăm sóc khách hàng '.str_repeat('z ',300);
    $kd_passages=PLA_Agent_Knowledge::passages($kd_unicode,PLA_Agent_Knowledge::terms('CHAM SOC'));
    verify(count($kd_passages)>=1&&count($kd_passages)<=3&&$kd_passages[0]['score']===2&&mb_strlen($kd_passages[0]['excerpt'])<=600&&
        mb_substr($kd_unicode,$kd_passages[0]['start'],$kd_passages[0]['end']-$kd_passages[0]['start'])===$kd_passages[0]['excerpt'],'PLA-003 bounded accent-insensitive passages with exact UTF-8 character offsets');
    $kd_nohit=ok(request('POST',$kd_search,array_replace($kd_search_body,['query'=>'absent phrase'])));
    verify($kd_nohit['results'][0]['passages']===[],'PLA-003 no match does not fabricate evidence');
    $kd_compare_route='/evolution-compare/'.$kn_agent;
    $kd_compare_sources=[['kind'=>'record','id'=>$kd_note['pin']['id'],'offset'=>0],['kind'=>'record','id'=>$kr1['pin']['id'],'offset'=>0]];
    $kd_compare_args=$kn_scope+['action'=>'preview','sources'=>$kd_compare_sources];
    $kd_compare_reads=$kd_reads;
    verify(request('POST',$kd_compare_route,$kd_compare_args)->get_status()===403&&$kd_reads===$kd_compare_reads,'PLA-011 semantic preview requires separate Drive read consent');
    $kd_compare=ok(request('POST',$kd_compare_route,$kd_compare_args+['confirm_read'=>true]));
    verify($kd_compare['sources'][0]['content']===$kd_body&&$kd_compare['sources'][1]['content']==='Exact handbook'&&$kd_reads===$kd_compare_reads+1&&$kd_calls===0,
        'PLA-011 Drive semantic preview validates pinned bytes without AI');
    $kd_original=$kd_body;$kd_body=str_repeat('Z',strlen($kd_body));
    verify(request('POST',$kd_search,$kd_search_body)->get_status()===409,'PLA-003 same-length Drive revision blocks search');
    $kd_body=$kd_original;
    wp_set_current_user($other);verify(request('POST',$kd_search,$kd_search_body)->get_status()===403,'PLA-014 deep search owner only');wp_set_current_user($owner);
    verify(is_wp_error(PLA_Agent_Knowledge::resolve([$kr_exp['pin']],$kn_agent,$kn_project,$kn_ent))&&
        request('POST','/task-plan',array_replace($kn_task,['knowledge_refs'=>[$kr_exp['pin']]]))->get_status()===409,
        'PLA-003 expired reference cannot execute even when explicitly shared');
    verify(ok(request('POST','/agent-knowledge/'.$kn_other.'/recommend',$kr_query))['recommendations']===[]&&
        ok(request('POST',$kr_path,['enterprise'=>$kn_ent,'project'=>$kn_project2,'query'=>'Chăm sóc']))['recommendations']===[]&&
        request('POST',$kr_path,$kn_scope+['query'=>'và của'])->get_status()===422,'PLA-003 discovery isolated by agent/project and rejects empty term set');
    wp_set_current_user($other);verify(request('POST',$kr_path,$kr_query)->get_status()===403,'PLA-014 discovery owner only');wp_set_current_user($owner);
    verify(request('POST',$kn_path,$kn_scope+['title'=>'Bad date','source'=>'Fixture','content'=>'Data','classification'=>['tags'=>[],'valid_until'=>'2026-02-30']])->get_status()===422,'PLA-003 invalid calendar date rejected');
    $kd_task=array_replace($kn_task,['knowledge_refs'=>[$kd_note['pin']]]);
    $kd_id=$kn_queue($kd_task);PLA_Core::run($kd_id);
    verify($kd_calls===1&&$kd_sent[0]['selected_knowledge'][0]['content']===$kd_body&&
        PLA_Core::get($kd_id)['state']==='needs_review'&&!str_contains(wp_json_encode(PLA_Core::get($kd_id)),$kd_body),'PLA-003 exact Drive bytes sent; no raw persistence');
    $kd_id2=$kn_queue($kd_task);$kd_id3=$kn_queue($kd_task);$kd_mutate=true;
    PLA_Core::run($kd_id2);PLA_Core::run($kd_id3);
    verify($kd_calls===2&&PLA_Core::get($kd_id2)['state']==='failed'&&empty(PLA_Core::get($kd_id2)['data']['draft'])&&
        PLA_Core::get($kd_id3)['state']==='failed','PLA-003 same-length Drive mutation during AI discards draft and blocks later dispatch');
    // Chat mode: only R's authorized knowledge, no raw source persisted.
    $kd_body=$kd_original;$kd_mutate=false;
    $chat_kn=ok(request('POST',$kn_path,$kn_scope+['title'=>'Sentinel specialist','source'=>'Fixture','content'=>'Sentinel R exclusive evidence','share_ai'=>true]));
    $chat_other=ok(request('POST','/agent-knowledge/'.$kn_other,$kn_scope+['title'=>'Sentinel specialist','source'=>'Fixture','content'=>'Sentinel OTHER_AGENT_PRIVATE','share_ai'=>true]));
    $chat_private=ok(request('POST',$kn_path,$kn_scope+['title'=>'Sentinel specialist','source'=>'Fixture','content'=>'Sentinel PRIVATE_ONLY_R','share_ai'=>false]));
    $chat_sibling=ok(request('POST',$kn_path,['enterprise'=>$kn_ent,'project'=>$kn_project2,'title'=>'Sentinel specialist','source'=>'Fixture','content'=>'Sentinel OTHER_PROJECT_ONLY','share_ai'=>true]));
    update_option('pla_advanced',array_replace(PLA_Advanced::cfg(),['mode'=>'quick','embedding_model'=>'']),false);
    $chat_conv=PLA_Core::create('conversation',$kn_project,'Agent auto chat',[]);
    $chat_input=['conversation'=>$chat_conv,'agent'=>$kn_agent,'text'=>'Drive Sentinel','request_key'=>wp_generate_uuid4(),
        'archive_reference'=>['mode'=>'auto_agent','confirm'=>true]];
    verify(request('POST','/chat',array_replace($chat_input,['archive_reference'=>['mode'=>'auto_agent','confirm'=>false]]))->get_status()===422,'PLA-003 automatic agent context requires explicit consent');
    $chat_task=ok(request('POST','/chat',$chat_input))['task'];$before_chat=$kd_calls;$before_reads=$kd_reads;
    PLA_Core::run($chat_task);
    verify($kd_calls===$before_chat&&$kd_reads===$before_reads,'PLA-003 public archive context prepared separately before R selection');
    PLA_Core::run($chat_task);
    verify($kd_calls===$before_chat&&PLA_Core::get($chat_task)['data']['agent_context']['scanned']===1,'PLA-003 one selected source per agent context checkpoint');
    for($step=0;$step<5&&PLA_Core::get($chat_task)['state']==='queued';$step++)PLA_Core::run($chat_task);
    $chat_done=PLA_Core::get($chat_task);$chat_sent=end($kd_sent);$staff=$chat_sent['context']['agent_knowledge']??[];
    verify($kd_calls===$before_chat+1&&$chat_done['state']==='done'&&count($staff)===2&&
        in_array($kd_body,array_column($staff,'content'),true)&&in_array('Sentinel R exclusive evidence',array_column($staff,'content'),true)&&
        !str_contains(wp_json_encode($chat_done),'Sentinel R exclusive evidence')&&
        get_transient(PLA_Agent_Knowledge::chat_cache_key($chat_task))===false,
        'PLA-003 R chat gets exact verified note and Drive excerpt, excludes other agents, private, sibling; clears cache');
    $chat_mutated=ok(request('POST','/chat',array_replace($chat_input,['request_key'=>wp_generate_uuid4()])))['task'];$before_chat=$kd_calls;$kd_mutate=true;
    for($step=0;$step<7&&PLA_Core::get($chat_mutated)['state']==='queued';$step++)PLA_Core::run($chat_mutated);
    verify($kd_calls===$before_chat+1&&PLA_Core::get($chat_mutated)['state']==='failed'&&
        get_transient(PLA_Agent_Knowledge::chat_cache_key($chat_mutated))===false,'PLA-003 same-length Drive mutation during chat discards result');
    $kd_mutate=false;$kd_body=$kd_original;
    $chat_revoked=ok(request('POST','/chat',array_replace($chat_input,['request_key'=>wp_generate_uuid4()])))['task'];$before_chat=$kd_calls;
    PLA_Core::run($chat_revoked);PLA_Core::run($chat_revoked);
    $chat_node=PLA_Core::get($chat_kn['pin']['id']);PLA_Core::update($chat_node['id'],array_replace($chat_node['data'],['share_ai'=>false]));
    PLA_Core::run($chat_revoked);
    verify($kd_calls===$before_chat&&PLA_Core::get($chat_revoked)['state']==='failed','PLA-003 revocation of selected R note before dispatch blocks AI');
    foreach([$chat_kn,$chat_other,$chat_private,$chat_sibling] as $note){$node=PLA_Core::get($note['pin']['id']);PLA_Core::update($node['id'],$node['data'],'archived');}
    $kd_body=str_repeat('Z',strlen($kd_original));
    $kd_node=PLA_Core::get($kd_file);PLA_Core::update($kd_file,$kd_node['data'],'active','Renamed file');
    $kr_stale=ok(request('POST',$kr_path,$kn_scope+['query'=>'Drive handbook']));
    verify($kr_stale['excluded']['stale']===1&&!in_array($kd_note['pin'],array_column($kr_stale['recommendations'],'pin'),true),'PLA-003 changed Drive metadata excluded from discovery');
    remove_filter('pre_http_request',$kd_mock,18);delete_transient('pla_google_access');

    // Same-project conversation carryover is exact, explicit and single-request.
    update_option('pla_advanced',array_replace(PLA_Advanced::cfg(),['mode'=>'quick','embedding_model'=>'','models'=>'openai/gpt-4.1-mini']),false);
    $cc_source=PLA_Core::create('conversation',$kn_project,'Carry source',[]);
    $cc_target=PLA_Core::create('conversation',$kn_project,'Carry target',[]);
    $cc_other=PLA_Core::create('conversation',$kn_project2,'Carry foreign project',[]);
    PLA_Core::message($cc_source,'user','CARRY_EXACT_SENTINEL');
    PLA_Core::message($cc_source,'assistant','CARRY_SECOND_SENTINEL','openai/gpt-4.1-mini');
    PLA_Core::message($cc_source,'user',str_repeat('a',4001));
    $cc_path='/conversation-context/'.$cc_target;
    $cc_preview=ok(request('GET',$cc_path,[],['source'=>$cc_source]));
    verify(count($cc_preview['messages'])===2&&$cc_preview['messages'][0]['content']==='CARRY_EXACT_SENTINEL'&&
        request('GET',$cc_path,[],['source'=>$cc_other])->get_status()===404&&request('GET',$cc_path,[],['source'=>$cc_target])->get_status()===404,
        'PLA-006 same-project carry preview, complete bounded messages only');
    wp_set_current_user($other);verify(request('GET',$cc_path,[],['source'=>$cc_source])->get_status()===403,'PLA-014 carry owner only');wp_set_current_user($owner);
    $cc_ref=$cc_preview['messages'][0]['reference']+['confirm'=>true];
    $cc_body=['conversation'=>$cc_target,'text'=>'Continue prior work','request_key'=>wp_generate_uuid4(),'conversation_refs'=>[$cc_ref]];
    verify(request('POST','/chat',array_replace($cc_body,['conversation_refs'=>[array_replace($cc_ref,['confirm'=>false])]]))->get_status()===422&&
        request('POST','/chat',array_replace($cc_body,['conversation_refs'=>[array_replace($cc_ref,['sha256'=>str_repeat('0',64)])]]))->get_status()===409&&
        request('POST','/chat',array_replace($cc_body,['conversation_refs'=>[$cc_ref,$cc_ref]]))->get_status()===422,'PLA-006 explicit exact consent and duplicate rejection');
    $cc_calls=[];$cc_revoke=false;
    $cc_mock=function($pre,$args,$url)use(&$cc_calls,&$cc_revoke,$cc_source){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $cc_calls[]=json_decode(json_decode($args['body'],true)['messages'][1]['content'],true);
        if($cc_revoke){$n=PLA_Core::get($cc_source);PLA_Core::update($cc_source,$n['data'],'archived');}
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'carry-fixture','model'=>'openai/gpt-4.1-mini','usage'=>['total_tokens'=>5],'choices'=>[['message'=>['content'=>'Carry fixture output']]]])];
    };
    add_filter('pre_http_request',$cc_mock,18,3);
    $cc_task=ok(request('POST','/chat',$cc_body))['task'];
    verify(ok(request('POST','/chat',$cc_body))['task']===$cc_task&&request('POST','/chat',array_replace($cc_body,['conversation_refs'=>[]]))->get_status()===409,'PLA-008 carry references bind idempotency');
    PLA_Core::run($cc_task);
    verify(count($cc_calls)===1&&$cc_calls[0]['context']['carried_history'][0]['content']==='CARRY_EXACT_SENTINEL'&&
        !str_contains(wp_json_encode($cc_calls[0]),'CARRY_SECOND_SENTINEL')&&PLA_Core::get($cc_task)['state']==='done'&&
        !str_contains(wp_json_encode(PLA_Core::get($cc_task)),'CARRY_EXACT_SENTINEL'),'PLA-006 exact selected context only, pins persisted');
    $cc_plain=ok(request('POST','/chat',array_replace($cc_body,['request_key'=>wp_generate_uuid4(),'conversation_refs'=>[]])))['task'];PLA_Core::run($cc_plain);
    verify(count($cc_calls)===2&&!isset($cc_calls[1]['context']['carried_history']),'PLA-006 no implicit carry to later requests');
    $cc_rev=ok(request('POST','/chat',array_replace($cc_body,['request_key'=>wp_generate_uuid4()])))['task'];
    $cc_revoke=true;PLA_Core::run($cc_rev);
    verify(count($cc_calls)===3&&PLA_Core::get($cc_rev)['state']==='failed'&&empty(PLA_Core::get($cc_rev)['data']['answer_message'])&&
        request('POST','/chat',array_replace($cc_body,['request_key'=>wp_generate_uuid4()]))->get_status()===404,
        'PLA-006 source archive during provider call discards answer and blocks future usage');
    remove_filter('pre_http_request',$cc_mock,18);
    update_option('pla_advanced',$kn_cfg,false);update_option('pla_config',$kn_base,false);
    // Project-specific RACI eligibility and descriptive organizational relations.
    $wp_project=PLA_Core::create('project',$kn_ent,'Policy project',['team'=>[$kn_agent,$kn_other]]);
    $wp_conv=PLA_Core::create('conversation',$wp_project,'Policy conversation',[]);
    $wp_path='/workforce-policy/'.$wp_project;$wp_scope=['enterprise'=>$kn_ent];
    $wp_before=ok(request('GET',$wp_path,[],$wp_scope));
    verify(!$wp_before['enabled']&&$wp_before['revision']===0&&count($wp_before['roster'])===2&&$wp_before['roster'][0]['roles']===PLA_Workforce_Policy::ROLES,'PLA-003 existing projects preserve roster-based allocation');
    $wp_rows=[['id'=>$kn_agent,'roles'=>['R','C','I'],'manager'=>$kn_other,'collaborators'=>[$kn_other]],['id'=>$kn_other,'roles'=>['A','V','S'],'manager'=>0,'collaborators'=>[]]];
    $wp_write=$wp_scope+['digest'=>$wp_before['digest'],'enabled'=>true,'confirm'=>true,'members'=>$wp_rows];
    verify(request('POST',$wp_path,array_replace($wp_write,['confirm'=>false]))->get_status()===422&&request('GET',$wp_path,[],['enterprise'=>$foreign])->get_status()===404,'PLA-003 explicit consent and enterprise boundary');
    $wp_cycle=$wp_rows;$wp_cycle[1]['manager']=$kn_agent;
    $wp_foreign=$wp_rows;$wp_foreign[0]['collaborators']=[$agent['id']];
    verify(request('POST',$wp_path,array_replace($wp_write,['members'=>$wp_cycle]))->get_status()===422&&request('POST',$wp_path,array_replace($wp_write,['members'=>$wp_foreign]))->get_status()===422,'PLA-003 rejects reporting cycles and foreign collaboration');
    wp_set_current_user($other);verify(request('POST',$wp_path,$wp_write)->get_status()===403,'PLA-014 only owner can update workforce policy');wp_set_current_user($owner);
    $wp_live=ok(request('POST',$wp_path,$wp_write));
    verify($wp_live['enabled']&&$wp_live['revision']===1&&request('POST',$wp_path,$wp_write)->get_status()===409,'PLA-003 policy revisions reject stale update');
    $wp_plan=['conversation'=>$wp_conv,'title'=>'Policy draft','raci'=>['R'=>[$kn_agent],'A'=>[$kn_other],'V'=>[$kn_other]],'critical'=>true,'criteria'=>[['field'=>'output','op'=>'exists']]];
    $wp_bad=array_replace($wp_plan,['raci'=>['R'=>[$kn_other],'A'=>[$kn_other],'V'=>[$kn_agent]]]);
    verify(request('POST','/task-plan',$wp_bad)->get_status()===403,'PLA-003 reporting relationship does not inherit RACI authority');
    $wp_task=ok(request('POST','/task-plan',$wp_plan));
    verify($wp_task['state']==='planned','PLA-003 explicitly eligible roles may create objective');
    $wp_roster=PLA_Advanced::roster(PLA_Core::get($wp_project),PLA_Core::get($kn_ent));
    $wp_step=['key'=>'T1','title'=>'Reviewer','instructions'=>'Reviewer','critical'=>true,'depends_on'=>[],'raci'=>$wp_plan['raci'],'criteria'=>$wp_plan['criteria']];
    $wp_assign=PLA_Workforce_Assignment::assign([$wp_step],$wp_roster,['known'=>true,'counts'=>[]],PLA_Core::get($wp_project));
    verify($wp_assign['steps'][0]['raci']===$wp_step['raci'],'PLA-003 smart assignment respects permissions despite stronger match');
    $wp_cfg=get_option('pla_advanced');$wp_bas=get_option('pla_config');
    update_option('pla_advanced',array_replace(PLA_Advanced::cfg(),['models'=>'openai/gpt-4.1-mini','paused'=>false,'daily_calls'=>10000]),false);
    update_option('pla_config',array_replace(PLA_Core::config(),['model'=>'openai/gpt-4.1-mini']),false);
    $wp_auto=$wp_plan+['auto_execute'=>true,'share_execution'=>true,'instructions'=>'Create draft'];
    $wp_queued=$kn_queue($wp_auto);
    $wp_planner=['conversation'=>$wp_conv,'goal'=>'Test RACI permissions','share_planning'=>true,'smart_assignment'=>true];
    verify(request('POST','/objective-plan',$wp_planner)->get_status()===403,'PLA-003 planner requires separate permission metadata consent');
    $wp_planned=ok(request('POST','/objective-plan',$wp_planner+['share_policy'=>true]));
    $wp_calls=[];$wp_mock=function($pre,$args,$url)use(&$wp_calls,$wp_step){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $wp_calls[]=json_decode($args['body'],true);
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'policy-fixture','model'=>'openai/gpt-4.1-mini','usage'=>['total_tokens'=>5],'choices'=>[['message'=>['content'=>wp_json_encode(['steps'=>[$wp_step]])]]]])];
    };
    add_filter('pre_http_request',$wp_mock,19,3);
    PLA_Core::run($wp_planned['id']);$wp_proposed=PLA_Core::get($wp_planned['id']);
    $wp_payload=json_decode($wp_calls[0]['messages'][1]['content'],true);
    verify($wp_proposed['state']==='needs_review'&&count($wp_calls)===1&&isset($wp_payload['roster'][0]['allowed_raci'])&&!isset($wp_payload['roster'][0]['manager']),'PLA-003 planner receives only consented role restrictions, not reporting or collaboration graph');
    $wp_revoke=$wp_rows;$wp_revoke[0]['roles']=['C','I'];
    $wp_rev=ok(request('POST',$wp_path,array_replace($wp_write,['digest'=>$wp_live['digest'],'members'=>$wp_revoke])));
    verify(request('POST','/objective-plan/'.$wp_planned['id'].'/approve',['digest'=>$wp_proposed['data']['approval_digest'],'share_execution'=>true])->get_status()===409,'PLA-003 revocation blocks plan approval');
    PLA_Core::run($wp_queued);
    verify(PLA_Core::get($wp_queued)['state']==='failed'&&count($wp_calls)===1,'PLA-003 revocation blocks queued draft before provider dispatch');
    $wp_new=PLA_Core::create('agent',$kn_ent,'New member',['code'=>'PLA-CRE98']);
    ok(request('PATCH','/node/'.$wp_project,['team'=>[$kn_agent,$kn_other,$wp_new]]));
    $wp_now=PLA_Core::get($wp_project);
    verify(PLA_Workforce_Policy::roles($wp_now,$wp_new)===[]&&PLA_Workforce_Policy::roles(PLA_Core::get($kn_project),$wp_new)===PLA_Workforce_Policy::ROLES,'PLA-003 new member denied by default only on restricted project; project isolation');
    verify(request('POST',$wp_path,array_replace($wp_write,['digest'=>$wp_rev['digest']]))->get_status()===409,'PLA-003 roster change invalidates policy edit digest');
    remove_filter('pre_http_request',$wp_mock,19);
    // Chat and advisory meeting share the same owner-controlled project policy, with a pinned roster.
    $wc_project=PLA_Core::create('project',$kn_ent,'Restricted chat project',['team'=>[$kn_agent,$kn_other,$wp_new]]);
    $wc_conv=PLA_Core::create('conversation',$wc_project,'Restricted chat conversation',[]);
    $wc_path='/workforce-policy/'.$wc_project;$wc_scope=['enterprise'=>$kn_ent];
    $wc_rows=[
        ['id'=>$kn_agent,'roles'=>['R'],'manager'=>0,'collaborators'=>[]],
        ['id'=>$kn_other,'roles'=>['A','V'],'manager'=>0,'collaborators'=>[]],
        ['id'=>$wp_new,'roles'=>['R'],'manager'=>0,'collaborators'=>[]]
    ];
    $wc_update=function($rows)use($wc_path,$wc_scope){
        $snapshot=ok(request('GET',$wc_path,[],$wc_scope));
        return ok(request('POST',$wc_path,$wc_scope+['digest'=>$snapshot['digest'],'enabled'=>true,'confirm'=>true,'members'=>$rows]));
    };
    $wc_update($wc_rows);
    update_option('pla_advanced',array_replace(PLA_Advanced::cfg(),['mode'=>'quick','embedding_model'=>'','cross_review'=>false,'parallel_review'=>false]),false);
    $wc_calls=[];$wc_revoke=false;
    $wc_mock=function($pre,$args,$url)use(&$wc_calls,&$wc_revoke,$wc_update,$wc_rows,$kn_agent,$kn_other){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $payload=json_decode($args['body'],true);$wc_calls[]=$payload;
        if($wc_revoke){$rows=$wc_rows;$rows[0]['roles']=[];$wc_update($rows);}
        $content=str_contains($payload['messages'][0]['content'],'Chọn R (thực hiện)')?wp_json_encode(['R'=>$kn_other,'A'=>$kn_agent,'V'=>$kn_agent,'C'=>[$kn_other],'I'=>[$kn_agent],'plan'=>'Allowed role fixture','criteria'=>[]]):'RESTRICTED_CHAT_REPLY';
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'chat-policy-fixture','model'=>'openai/gpt-4.1-mini','usage'=>['total_tokens'=>5],'choices'=>[['message'=>['content'=>$content]]]])];
    };
    add_filter('pre_http_request',$wc_mock,19,3);
    $wc_chat=['conversation'=>$wc_conv,'text'=>'Policy quick fixture','request_key'=>wp_generate_uuid4()];
    verify(request('POST','/chat',$wc_chat+['agent'=>$kn_other])->get_status()===403&&count($wc_calls)===0,'PLA-003 restricted chat rejects direct mention without R');
    $wc_quick=ok(request('POST','/chat',$wc_chat))['task'];PLA_Core::run($wc_quick);
    $wc_done=PLA_Core::get($wc_quick);
    verify($wc_done['state']==='done'&&in_array($wc_done['data']['raci']['R'],[$kn_agent,$wp_new],true)&&count($wc_calls)===1,'PLA-003 restricted quick chat auto-selects granted R');
    update_option('pla_advanced',array_replace(PLA_Advanced::cfg(),['mode'=>'team']),false);
    $wc_team=ok(request('POST','/chat',array_replace($wc_chat,['request_key'=>wp_generate_uuid4(),'agent'=>$kn_agent])))['task'];PLA_Core::run($wc_team);
    $wc_planned=PLA_Core::get($wc_team);
    verify($wc_planned['state']==='queued'&&$wc_planned['data']['raci']['R']===$kn_agent&&$wc_planned['data']['raci']['A']===$kn_other&&$wc_planned['data']['raci']['V']===$kn_other&&$wc_planned['data']['raci']['C']===[]&&$wc_planned['data']['raci']['I']===[],'PLA-003 model cannot assign forbidden chat roles');
    $wc_denied=$wc_rows;$wc_denied[0]['roles']=[];$wc_update($wc_denied);PLA_Core::run($wc_team);
    verify(PLA_Core::get($wc_team)['state']==='failed'&&count($wc_calls)===2,'PLA-003 changed policy blocks draft before provider dispatch');
    $wc_update($wc_rows);
    update_option('pla_advanced',array_replace(PLA_Advanced::cfg(),['mode'=>'quick']),false);
    $wc_inflight=ok(request('POST','/chat',array_replace($wc_chat,['request_key'=>wp_generate_uuid4(),'agent'=>$kn_agent])))['task'];
    $wc_revoke=true;PLA_Core::run($wc_inflight);$wc_revoke=false;
    verify(PLA_Core::get($wc_inflight)['state']==='failed'&&empty(PLA_Core::get($wc_inflight)['data']['answer_message'])&&count($wc_calls)===3,'PLA-003 revoked during provider response discards unauthorized answer');
    verify(request('POST','/retry/'.$wc_inflight)->get_status()===409,'PLA-003 revoked chat cannot be replayed via retry');
    $wc_update($wc_rows);
    update_option('pla_advanced',array_replace(PLA_Advanced::cfg(),['models'=>'openai/gpt-4.1-mini,google/gemini-2.5-flash']),false);
    $wc_preview=ok(request('GET','/meetings',[],['conversation'=>$wc_conv]));
    verify(count($wc_preview['eligible_speakers'])===2&&in_array($kn_agent,$wc_preview['eligible_speakers'],true)&&in_array($wp_new,$wc_preview['eligible_speakers'],true)&&$wc_preview['eligible_moderators']===[$kn_other],'PLA-003 meeting picker exposes only eligible speakers and moderators');
    $wc_meeting=['conversation'=>$wc_conv,'digest'=>$wc_preview['digest'],'agenda'=>'Policy meeting fixture','speakers'=>[$kn_agent,$wp_new],'moderator'=>$kn_other,'speaker_model'=>'openai/gpt-4.1-mini','moderator_model'=>'google/gemini-2.5-flash','confirm'=>true,'request_key'=>wp_generate_uuid4()];
    verify(request('POST','/meetings',array_replace($wc_meeting,['speakers'=>[$kn_agent,$kn_other],'moderator'=>$wp_new]))->get_status()===403,'PLA-003 meeting rejects unauthorized speaker or moderator');
    $wc_mt=ok(request('POST','/meetings',$wc_meeting))['task'];$wc_update($wc_denied);PLA_Core::run($wc_mt);
    verify(PLA_Core::get($wc_mt)['state']==='failed'&&count($wc_calls)===3,'PLA-003 meeting policy revocation blocks provider dispatch');
    // Tool permissions are the intersection of staff and project grants with exact policy revisions.
    $pt_project=PLA_Core::create('project',$kn_ent,'Tool policy project',['team'=>[$kn_agent,$kn_other]]);
    $pt_con=PLA_Core::create('conversation',$pt_project,'Tool policy conversation',[]);
    $pt_path='/workforce-policy/'.$pt_project;$pt_scope=['enterprise'=>$kn_ent];
    $pt_rows=[['id'=>$kn_agent,'roles'=>['R'],'manager'=>0,'collaborators'=>[],'tools'=>[]],
        ['id'=>$kn_other,'roles'=>['A','V'],'manager'=>0,'collaborators'=>[],'tools'=>[]]];
    $pt_update=function($rows,$enabled=true)use($pt_path,$pt_scope){
        $snap=ok(request('GET',$pt_path,[],$pt_scope));
        return ok(request('POST',$pt_path,$pt_scope+['digest'=>$snap['digest'],'enabled'=>$enabled,'confirm'=>true,'members'=>$rows]));
    };
    $pt_global='/agent/'.$kn_agent.'/tool-permission';$pt_before=PLA_Core::get($kn_agent)['data'];
    ok(request('POST',$pt_global,['tool'=>PLA_Objective_Tools::NAME,'enabled'=>true]));
    ok(request('POST',$pt_global,['tool'=>PLA_Objective_Tools::OFFICE,'enabled'=>false]));
    $pt_update($pt_rows);
    $pt_body=['conversation'=>$pt_con,'title'=>'Scoped tool','raci'=>['R'=>[$kn_agent],'A'=>[$kn_other]],'criteria'=>[['field'=>'output','op'=>'exists']],
        'auto_execute'=>true,'share_execution'=>true,'instructions'=>'Create scoped artifact','allow_drive_tool'=>true];
    verify(request('POST','/task-plan',$pt_body)->get_status()===403&&
        PLA_Objective_Tools::allowed($kn_agent,PLA_Objective_Tools::NAME,$kn_project)&&!PLA_Objective_Tools::allowed($kn_agent,PLA_Objective_Tools::NAME,$foreign_project),
        'PLA-003 global grant cannot bypass project tool restriction or foreign project');
    $pt_invalid=$pt_rows;$pt_invalid[1]['tools']=[PLA_Objective_Tools::NAME];
    $pt_snap=ok(request('GET',$pt_path,[],$pt_scope));
    verify(request('POST',$pt_path,$pt_scope+['digest'=>$pt_snap['digest'],'enabled'=>true,'confirm'=>true,'members'=>$pt_invalid])->get_status()===422,
        'PLA-003 non-R cannot be granted project tool by organization relationship');
    $pt_rows[0]['tools']=[PLA_Objective_Tools::NAME,PLA_Objective_Tools::OFFICE];
    $pt_live=$pt_update($pt_rows);
    $pt_member=array_column($pt_live['roster'],null,'id')[$kn_agent];
    verify($pt_member['effective_tools']===[PLA_Objective_Tools::NAME]&&
        request('POST','/task-plan',array_replace($pt_body,['allow_drive_tool'=>false,'allow_office_tool'=>true]))->get_status()===403,
        'PLA-003 project grant cannot expand missing profile permission');
    $pt_queued=$kn_queue($pt_body);
    $pt_plan=ok(request('POST','/objective-plan',['conversation'=>$pt_con,'goal'=>'Pinned project plan','share_planning'=>true,'share_policy'=>true]));
    $pt_calls=0;$pt_mutate=false;
    $pt_mock=function($pre,$args,$url)use(&$pt_calls,&$pt_mutate,$pt_update,$pt_rows){
        if($url!=='https://openrouter.ai/api/v1/chat/completions')return $pre;
        $pt_calls++;if($pt_mutate)$pt_update($pt_rows);
        $out=['draft'=>'Scoped fixture artifact','tool'=>['name'=>PLA_Objective_Tools::NAME,'title'=>'Scoped fixture','format'=>'txt']];
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['id'=>'project-tool-fixture','model'=>'openai/gpt-4.1-mini','usage'=>['total_tokens'=>5],'choices'=>[['message'=>['content'=>wp_json_encode($out)]]]])];
    };
    add_filter('pre_http_request',$pt_mock,19,3);
    $pt_update($pt_rows); // even retaining the same roles, the revision is no longer approved
    PLA_Core::run($pt_queued);PLA_Core::run($pt_plan['id']);
    verify(PLA_Core::get($pt_queued)['state']==='failed'&&PLA_Core::get($pt_plan['id'])['state']==='failed'&&$pt_calls===0,
        'PLA-003 exact policy revision invalidates queued objectives and plans before provider dispatch');
    $pt_inflight=$kn_queue($pt_body);$pt_mutate=true;PLA_Core::run($pt_inflight);$pt_mutate=false;
    verify(PLA_Core::get($pt_inflight)['state']==='failed'&&empty(PLA_Core::get($pt_inflight)['data']['draft'])&&$pt_calls===1,
        'PLA-003 revision changed during AI call discards tool proposal');
    $pt_fresh=$kn_queue($pt_body);PLA_Core::run($pt_fresh);$pt_proposal=PLA_Core::get($pt_fresh);
    verify($pt_proposal['state']==='needs_review'&&$pt_proposal['data']['stage']==='tool_proposed'&&$pt_calls===2,'PLA-003 dual grant can propose a tool but cannot write without owner approval');
    $pt_decision=['digest'=>$pt_proposal['data']['tool_digest'],'decision'=>'approve','confirm_write'=>true];
    $pt_revoked=$pt_rows;$pt_revoked[0]['tools']=[];$pt_update($pt_revoked);
    verify(request('POST','/task-plan/'.$pt_fresh.'/tool-decision',$pt_decision)->get_status()===409,'PLA-003 project tool revocation blocks recorded proposal');
    $pt_update($pt_rows);verify(request('POST','/task-plan/'.$pt_fresh.'/tool-decision',$pt_decision)->get_status()===409,
        'PLA-003 restoring a tool grant does not revive old proposal');
    $pt_toggle=$kn_queue($pt_body);$pt_update($pt_rows,false);$pt_update($pt_rows,true);PLA_Core::run($pt_toggle);
    verify(PLA_Core::get($pt_toggle)['state']==='failed'&&$pt_calls===2,'PLA-003 enable-disable-enable cannot revive stale execution');
    remove_filter('pre_http_request',$pt_mock,19);PLA_Core::update($kn_agent,$pt_before);
    PLA_Core::update($pt_project,PLA_Core::get($pt_project)['data'],'archived');
    // Search older consented metadata before applying the shortlist; long records retain exact excerpts.
    $ks_ent=PLA_Core::create('enterprise',0,'Keyword coverage fixture',['ai_allowed'=>true]);
    $ks_project=PLA_Core::create('project',$ks_ent,'Keyword project');
    $ks_other=PLA_Core::create('project',$ks_ent,'Sibling keyword project');
    $ks_conv=PLA_Core::create('conversation',$ks_project,'Keyword conversation');
    $ks_term='chronologicalneedle';
    $ks_text=str_repeat('prefix noise ',700).' '.$ks_term.' exact verified excerpt';
    $ks_old=PLA_Core::create('memory',$ks_project,'Old project memory',['content'=>$ks_text,'version'=>1,'share_ai'=>true]);
    $ks_company=PLA_Core::create('memory',$ks_ent,'Old company memory',['content'=>$ks_term.' company context','version'=>1,'share_ai'=>true]);
    $ks_lock=PLA_Core::create('requirement',$ks_project,'Old lock',['content'=>'Keep the exact rule.','locked'=>true,'share_ai'=>true,'version'=>1]);
    $ks_private=PLA_Core::create('memory',$ks_project,$ks_term.' private',['content'=>'PRIVATE_KEYWORD_SENTINEL','share_ai'=>false]);
    $ks_archived=PLA_Core::create('memory',$ks_project,$ks_term.' archived',['content'=>'ARCHIVED_KEYWORD_SENTINEL','share_ai'=>true],'archived');
    $ks_sibling=PLA_Core::create('memory',$ks_other,$ks_term.' sibling',['content'=>'SIBLING_KEYWORD_SENTINEL','share_ai'=>true]);
    for($n=0;$n<55;$n++){
        PLA_Core::create('memory',$ks_project,'New project noise',['content'=>'Unrelated record','share_ai'=>true,'version'=>1]);
        PLA_Core::create('memory',$ks_ent,'New enterprise noise',['content'=>'Unrelated record','share_ai'=>true,'version'=>1]);
        PLA_Core::create('requirement',$ks_project,'New unlocked requirement',['content'=>'Unrelated record','share_ai'=>true,'version'=>1]);
    }
    $ks_candidates=PLA_Context_Search::candidates($ks_project,$ks_term);
    $ks_ids=array_column($ks_candidates['memory'],'id');
    verify(count($ks_ids)===80&&in_array($ks_old,$ks_ids,true)&&in_array($ks_company,$ks_ids,true)&&!array_intersect($ks_ids,[$ks_private,$ks_archived,$ks_sibling]),
        'PLA-006 older search matches selected before bounded scope limit; private archived and sibling excluded');
    $ks_chain=PLA_Core::chain($ks_conv);
    $ks_context=PLA_Advanced::context($ks_chain[1],$ks_chain[2],$ks_chain[0],$ks_term);
    $ks_refs=array_column($ks_context['records'],null,'ref');
    $ks_excerpt=$ks_refs['memory:'.$ks_old.'@1'];
    verify($ks_excerpt['truncated']&&$ks_excerpt['excerpt_start']>2000&&str_contains($ks_excerpt['content'],$ks_term.' exact verified excerpt')&&mb_strlen($ks_excerpt['content'])<=2000&&
        $ks_refs['memory:'.$ks_company.'@1']['scope']==='enterprise'&&PLA_Advanced::locked_coverage($ks_project,$ks_context['records'])['missing']===0,
        'PLA-006 exact late-content excerpt and old locked requirement retained');
    PLA_Core::update($ks_old,['content'=>$ks_text,'version'=>2,'share_ai'=>false]);
    $ks_context=PLA_Advanced::context($ks_chain[1],$ks_chain[2],$ks_chain[0],$ks_term);
    verify(!str_contains(wp_json_encode($ks_context),'exact verified excerpt'),'PLA-006 historical keyword match removed on consent revocation');
    // Inventory paging includes old records even when the newest 50 are archived.
    $tl_page_project=PLA_Core::create('project',$kn_ent,'Task lifecycle paging');
    $tl_page_conv=PLA_Core::create('conversation',$tl_page_project,'Lifecycle conversation');
    $tl_old=PLA_Core::create('task',$tl_page_conv,'Old active task',['type'=>'chat'],'cancelled');
    for($n=0;$n<51;$n++)PLA_Core::create('task',$tl_page_conv,'Archived fixture',['type'=>'chat','task_archive'=>['archived'=>true,'revision'=>1]],'done');
    $tl_archive=ok(request('GET','/task-lifecycle',[],['project'=>$tl_page_project,'state'=>'archived']));
    $tl_next=ok(request('GET','/task-lifecycle',[],['project'=>$tl_page_project,'state'=>'archived','before'=>$tl_archive['next']]));
    $tl_live=ok(request('GET','/task-lifecycle',[],['project'=>$tl_page_project]));
    verify(count($tl_archive['items'])===50&&count($tl_next['items'])===1&&$tl_next['next']===null&&array_column($tl_live['items'],'id')===[$tl_old],'PLA-001 archive paging does not displace older active work');
    $tl_pending=PLA_Core::create('task',$tl_page_conv,'Queued work',['type'=>'chat'],'queued');
    $tl_uncertain=PLA_Core::create('task',$tl_page_conv,'Uncertain cancelled work',['type'=>'objective','uncertain'=>true],'cancelled');
    $tl_live=array_column(ok(request('GET','/task-lifecycle',[],['project'=>$tl_page_project]))['items'],null,'id');
    foreach([$tl_pending,$tl_uncertain] as $rejected){
        verify(!$tl_live[$rejected]['can_archive']&&request('POST','/task-lifecycle/'.$rejected,['project'=>$tl_page_project,'archived'=>true,'digest'=>$tl_live[$rejected]['digest'],'reason'=>'No','confirm'=>true])->get_status()===409,'PLA-001 unresolved work cannot be archived');
    }
    $tl_args=['project'=>$tl_page_project,'reason'=>'Owner acknowledges unresolved external result','confirm'=>true,'digest'=>$tl_live[$tl_uncertain]['digest']];
    $tl_ack=ok(request('POST','/task-lifecycle/'.$tl_uncertain.'/close',$tl_args));
    $tl_arch=ok(request('POST','/task-lifecycle/'.$tl_uncertain,array_replace($tl_args,['archived'=>true,'digest'=>$tl_ack['digest']])));
    ok(request('POST','/task-lifecycle/'.$tl_uncertain,array_replace($tl_args,['archived'=>false,'digest'=>$tl_arch['digest']])));
    verify(PLA_Core::get($tl_uncertain)['state']==='cancelled'&&PLA_Core::get($tl_uncertain)['data']['uncertain']===true,'PLA-001 non-meeting unresolved task archive and restore retains uncertainty');
    $tl_failed=PLA_Core::create('task',$tl_page_conv,'Failed chat fixture',['type'=>'chat'],'failed');
    $tl_data=array_column(ok(request('GET','/task-lifecycle',[],['project'=>$tl_page_project]))['items'],null,'id');
    $tl_failed_archive=ok(request('POST','/task-lifecycle/'.$tl_failed,array_replace($tl_args,['archived'=>true,'digest'=>$tl_data[$tl_failed]['digest']])));
    verify(request('POST','/retry/'.$tl_failed,[])->get_status()===409,'PLA-001 archived failed task cannot retry');
    ok(request('POST','/task-lifecycle/'.$tl_failed,array_replace($tl_args,['archived'=>false,'digest'=>$tl_failed_archive['digest']])));
    // A remote rerun of previously completed workflow reappears without a local dispatch.
    $tl_workflow=PLA_Core::create('task',0,'Completed workflow fixture',['type'=>'workflow','run_id'=>12345678,'run_attempt'=>1,'github_status'=>'completed','conclusion'=>'success'],'done');
    $tl_root=array_column(ok(request('GET','/task-lifecycle',[],['project'=>0]))['items'],null,'id');
    $tl_wf_arch=ok(request('POST','/task-lifecycle/'.$tl_workflow,['project'=>0,'archived'=>true,'digest'=>$tl_root[$tl_workflow]['digest'],'reason'=>'Completed workflow','confirm'=>true]));
    $tl_wf_live=PLA_Connectors::update_run($tl_workflow,['id'=>12345678,'run_attempt'=>2,'status'=>'in_progress']);
    verify($tl_wf_arch['archived']&&!is_wp_error($tl_wf_live)&&!PLA_Workspace::task_archived($tl_wf_live)&&$tl_wf_live['state']==='dispatched'&&$tl_wf_live['data']['task_archive']['revision']===2,'PLA-001 remote workflow rerun restores visibility automatically');
    wp_set_current_user($other);
    verify(request('GET','/task-lifecycle',[],['project'=>$tl_page_project])->get_status()===403,'PLA-014 task lifecycle owner-only');
    wp_set_current_user($owner);
    remove_filter('pre_http_request',$wc_mock,19);
    update_option('pla_config',$wp_bas,false);update_option('pla_advanced',$wp_cfg,false);
} finally {
    wp_set_current_user($owner);
    remove_filter('pre_http_request',$network,10);
    update_option('pla_config',$previous,false);
    update_option('pla_advanced',$previous_advanced,false);
}
