<?php
declare(strict_types=1);
require __DIR__.'/../PureRAG.php';
date_default_timezone_set('UTC');
error_reporting(E_ALL);
set_error_handler(function($n,$s,$f,$l){throw new ErrorException($s,0,$n,$f,$l);});
$passed=0;
function ok($result,$case) {
    global $passed;
    if (!$result) throw new Exception("FAIL $case");
    $passed++;
    echo "PASS $case\n";
}
function row($id,$date,$strength=true){
    return ['id'=>$id,'created_at'=>$date,'title'=>'人事獎勵案 '.$id,'tags'=>$strength?['獎勵案','獎勵']:['工作表現'],
        'summary'=>$strength?'獎勵案 獎勵':'內部通知','content'=>'原文 '.$id];
}
$today='2026-12-18 10:00:00 +08:00';
$base=['keywords'=>['獎勵'],'documents'=>[],'current_time'=>$today];
$engine=new PureRAG(['trace'=>true]);
$cases=[
 ['本月有哪些獎勵案?', '2026-12-01','2026-12-18'],
 ['本月獎勵案有哪些','2026-12-01','2026-12-18'],
 ['這個月份的人事獎勵','2026-12-01','2026-12-18'],
 ['本月截至今日的獎勵','2026-12-01','2026-12-18'],
 ['本月缺貨 或 未到貨 的品項有哪些?', '2026-12-01','2026-12-18'],
 ['上個月','2026-11-01','2026-11-30'],
 ['上個月','2024-02-01','2024-02-29','2024-03-31'],
 ['上個月','2025-12-01','2025-12-31','2026-01-17'],
 ['去年','2025-01-01','2025-12-31'],
 ['今年','2026-01-01','2026-12-18'],
 ['今日','2026-12-18','2026-12-18'],
 ['昨天','2024-02-29','2024-02-29','2024-03-01'],
 ['前天','2025-12-31','2025-12-31','2026-01-02'],
 ['本週','2026-12-14','2026-12-18'],
 ['上週','2026-12-07','2026-12-13'],
 ['上週五','2026-12-11','2026-12-11'],
 ['上個星期','2025-12-22','2025-12-28','2026-01-01'],
 ['最近兩週','2026-12-05','2026-12-18'],
 ['最近 14 天內','2026-12-05','2026-12-18'],
 ['近七天','2026-12-12','2026-12-18'],
 ['最近三十天','2026-11-19','2026-12-18'],
 ['過去一個月','2024-03-01','2024-03-31','2024-03-31'],
 ['上季','2025-10-01','2025-12-31','2026-01-01'],
 ['本季','2026-10-01','2026-12-18'],
 ['2026 年 12 月','2026-12-01','2026-12-18'],
 ['去年的十二月','2025-12-01','2025-12-31'],
 ['2026年12月9日','2026-12-09','2026-12-09'],
 ['民國 115 年 12 月','2026-12-01','2026-12-18'],
 ['115/12/03','2026-12-03','2026-12-03'],
 ['１２月１日至９日','2026-12-01','2026-12-09'],
 ['12/1～12/18','2026-12-01','2026-12-18'],
 ['2026-11-29 到 2026-12-03','2026-11-29','2026-12-03'],
 ['2026/12/01～2026/12/18','2026-12-01','2026-12-18'],
 ['12月9號','2026-12-09','2026-12-09'],
 ['去年12月到今年1月','2025-12-01','2026-01-31'],
 ['本月（2026年12月）的公告','2026-12-01','2026-12-18'],
 ['當天時區：本月','2027-01-01','2027-01-01','2027-01-01 00:01:10 +08:00'],
];
foreach ($cases as $a) {
    $s=$engine->search($a[0],['current_time'=>$a[3]??$today]+$base)['time_scope'];
    ok($s['source']==='auto' && $s['range']===['start'=>$a[1],'end'=>$a[2]],$a[0].' '.$a[1].' to '.$a[2].' '.json_encode($s['range']));
}
foreach (['目前有哪些缺貨品項？'=>'current_status','目前適用的獎勵制度'=>'validity','目前還有貨嗎'=>'current_status','最近缺貨品項'=>'recent','最新公告'=>'recent','主治醫師工作內容'=>'none','3ON005-4'=>'none','劑量是1/2嗎'=>'none','比較上個月和本月獎勵'=>'ambiguous','2026-02-30'=>'ambiguous','12月15日到5日'=>'ambiguous','2026-13-31'=>'ambiguous','本月仍有效的制度'=>'validity'] as $q=>$intent){
    $s=$engine->search($q,$base)['time_scope'];
    ok($s['intent']===$intent && $s['range']===null,'no forced period '.$q);
}
$manual=['start'=>'2025-02-01','end'=>'2025-02-28'];
$r=$engine->search('本月獎勵案',['preferred_date_range'=>$manual,'outside_date_limit'=>0]+$base);
ok($r['time_scope']['source']==='manual' && $r['time_scope']['range']===$manual && $r['time_scope']['outside_date_limit']===0,'manual wins, including zero cap');
$r=$engine->search('本月獎勵案',['auto_time_scope'=>false]+$base);
ok($r['time_scope']['source']==='disabled' && $r['date_priority']===null,'auto opt out');
$r=$engine->search('本月獎勵案',['auto_time_scope'=>false,'preferred_date_range'=>$manual]+$base);
ok($r['time_scope']['range']===$manual,'manual with automatic disabled');
$r=$engine->search('本月獎勵案',['documents'=>[row('old','2024-12-01')]]+$base);
ok($r['time_scope']['fallback'] && $r['documents'][0]['id']==='old','no in-range records keeps fallback');
$docs=[row('a','2026-12-01'),row('b','2026-12-18'),row('c','2026-12-19'),row('d','2026-11-30'),row('e','')];
$r=$engine->search('本月獎勵案',['documents'=>$docs,'outside_date_limit'=>0]+$base);
ok(array_column($r['documents'],'id')===['b','a'],'inclusive endpoints, zero outside');
$r=$engine->search('最近獎勵案',['documents'=>$docs]+$base);
$regular=$engine->search('獎勵案',['documents'=>$docs]+$base);
ok($r['documents'][0]['time_bonus']==2*$regular['documents'][0]['time_bonus'] && count($r['documents'])===5,'recent boosts recency without calendar exclusion');
try{$engine->search('本月獎勵案',['preferred_date_range'=>['start'=>'2026-02-29','end'=>'2026-12-01']]+$base);ok(false,'invalid manual date accepted');}catch(InvalidArgumentException $e){ok(true,'invalid manual dates still rejected');}
ok(count($engine->getTrace()['llm_calls'])===0,'manual keywords never ask a model to parse time');
$now=(new DateTimeImmutable('now', new DateTimeZone('Asia/Taipei')))->format('Y-m-d');
$r=$engine->search('今天獎勵案',['documents'=>[],'keywords'=>['獎勵']]);
ok($r['time_scope']['range']['start']===$now && date_default_timezone_get()==='UTC','Taiwan clock fallback without changing PHP timezone');
class MockTime {
    public $calls=[], $docs=[], $answer=[], $planner=[], $select=[], $read=[], $action='SEARCH', $words=['本月','獎勵案','2026年12月'], $hint='publication';
    public function transport($method,$url,$body) {
        $path=parse_url($url,PHP_URL_PATH);
        if ($path==='/props')return ['default_generation_settings'=>['n_ctx'=>16384]];
        if ($path==='/slots')return [['n_ctx'=>16384]];
        if ($path==='/apply-template')return ['prompt'=>json_encode($body['messages'],JSON_UNESCAPED_UNICODE)];
        if ($path==='/tokenize')return ['tokens'=>array_fill(0,max(1,(int)ceil(strlen($body['content'])/3)),1)];
        $prompt=$body['messages'][0]['content'];
        $input=json_decode(end($body['messages'])['content'],true);
        if (strpos($prompt,'RAG query planner')!==false) {
            $this->planner=$input; $this->calls[]='plan';
            $out=json_encode(['action'=>$this->action,'standalone_query'=>'有哪些獎勵案？','keywords'=>$this->words,
                'expanded_keywords'=>['本月','獎勵','2026-12-18','人事表揚'],'query_type'=>'list','time_intent'=>$this->hint,'time_scope'=>['start'=>'1990-01-01','end'=>'1990-12-31']]);
        } elseif(strpos($prompt,'RAG candidate document selector')!==false) {
            $this->select=$input; $this->calls[]='select';
            $ids=array_column($input['candidates'],'candidate');
            $out=json_encode(['keep'=>array_slice($ids,0,15),'skip'=>array_slice($ids,15)]);
        } elseif(strpos($prompt,'Answer in the language')===0) {
            $this->calls[]='answer'; $this->answer=$input; $out='模擬回答 [D1]';
        } elseif(strpos($prompt,'document evidence extractor')!==false) {
            $this->calls[]='read'; $this->read=$input; $out="KEEP\nTIME: 2026年12月9日\n獎勵案原文";
        } elseif(strpos($prompt,'Extract the most useful')!==false || strpos($prompt,'Extract search terms')!==false) {
            $this->calls[]='keywords'; $out=json_encode(['keywords'=>['本月獎勵案','2026年12月'],'expanded_keywords'=>['本月','獎勵','2026-12-18','人事表揚']]);
        } else throw new Exception('Unrecognized call');
        return ['choices'=>[['message'=>['content'=>$out],'finish_reason'=>'stop']]];
    }
}
$month=['start'=>'2026-12-01','end'=>'2026-12-18'];
$nov=['start'=>'2026-11-01','end'=>'2026-11-30'];
$mock=new MockTime;
for ($i=1;$i<=69;++$i) $mock->docs[]=row('fixture/'.(100+$i),'2026-11-'.sprintf('%02d',1+($i%29)).' 00:00:00');
for ($i=1;$i<=24;++$i) $mock->docs[]=row('fixture/'.$i,'2026-12-'.sprintf('%02d',1+($i%9)).' 00:00:00',false);
$mock->docs[76]['title']='2026.11 同仁服務表揚獎勵公告';
$settings=['model'=>'mock','trace'=>true,'transport'=>[$mock,'transport'],'max_results'=>50,'reading_mode'=>'adaptive',
           'adaptive_answer_tokens'=>4096,'context_secret'=>str_repeat('s',32),'preserve_temporal_evidence'=>true,'constellation_enabled'=>false,'adaptive_min_per_source'=>0];
$rag=new PureRAG($settings);
$opt=['documents'=>$mock->docs,'current_time'=>$today,'context_key'=>'ACL-corpus-test1'];
$auto=$rag->ask('本月有哪些獎勵案?',$opt);
$autoInput=$mock->select;
ok(count($mock->docs)===93 && count($autoInput['candidates'])===27,'93 announcements to 27 shortlisted');
ok($auto['time_scope']['in_range_candidates']===24 && $auto['time_scope']['outside_candidates']===3,'24 in period and 3 outside');
ok($auto['adaptive_stats']['time_scope']===$auto['time_scope'] && $auto['query_plan']['time_scope']['range']===$month,'scope in adaptive stats and query plan');
ok(count($auto['references'])===15 && count(array_filter($auto['references'],function($item){return strpos($item['document_created_at'],'2026-12-')===0;}))===15,'15 references in period');
ok(in_array('2026.11 同仁服務表揚獎勵公告',array_column(array_slice($autoInput['candidates'],0,24),'title'),true),'December publication about November work remains in period candidates');
ok($auto['keywords']===['獎勵案'] && $auto['expanded_keywords']===['獎勵','人事表揚'],'both keyword tiers retain subject and strip date words');
ok($mock->calls===['plan','select','answer'],'no extra model call for time analysis');
ok($mock->planner['preferred_date_range']===$month && $mock->select['preferred_date_range']===$month && $mock->answer['preferred_date_range']===$month,'same scope for planner, selection and answer despite stripped rewrite / invented dates');
$manualAuto=$rag->ask('本月有哪些獎勵案?',['preferred_date_range'=>$month,'outside_date_limit'=>3]+$opt);
ok($mock->select['candidates']===$autoInput['candidates'],'auto and manual present identical 27 records in identical order');
ok($manualAuto['references']===$auto['references'],'auto and manual produce identical references under the same mock choices');
$manualOther=$rag->ask('本月獎勵案有哪些',['preferred_date_range'=>$nov,'outside_date_limit'=>3]+$opt);
ok($mock->answer['preferred_date_range']===$nov && $manualOther['time_scope']['source']==='manual','contradictory manual override reaches final prompt');
$off=$rag->ask('本月有哪些獎勵案?',['auto_time_scope'=>false]+$opt);
ok(count($mock->select['candidates'])===50 && $off['date_priority']===null,'disabled retains original unrestricted 50');
$mock->calls=[]; $mock->action='REUSE';
$follow=$rag->ask('幫我整理成表格',['previous_context'=>$auto['conversation_context']]+$opt);
ok($follow['retrieval_action']==='REUSE' && $follow['time_scope']['source']==='inherited' && $mock->answer['preferred_date_range']===$month && $mock->calls===['plan','answer'],'signed reuse inherits December');
$mock->calls=[]; $mock->words=['上個月','獎勵案'];
$changed=$rag->ask('那上個月呢？',['previous_context'=>$follow['conversation_context']]+$opt);
ok($changed['retrieval_action']==='SEARCH' && $mock->answer['preferred_date_range']===$nov && $mock->planner['existing_evidence']==='' && !empty($mock->planner['previous_question']),'period switch prevents stale REUSE and keeps previous subject');
$mock->action='EXPAND'; $mock->words=['獎勵案'];
$expand=$rag->ask('還有其他人嗎？',['previous_context'=>$auto['conversation_context']]+$opt);
ok($expand['retrieval_action']==='EXPAND' && $mock->select['preferred_date_range']===$month,'EXPAND keeps signed period');
$bad=$auto['conversation_context'];$bad['time_scope']['range']=$nov;
$mock->action='REUSE';
$tamper=$rag->ask('幫我整理成表格',['previous_context'=>$bad]+$opt);
ok($tamper['retrieval_action']==='SEARCH' && $tamper['time_scope']['range']===null,'invalid state cannot inject a date');
$mock->action='SEARCH';
$plain=$rag->ask('獎勵案有哪些？',['previous_context'=>$auto['conversation_context']]+$opt);
ok($plain['time_scope']['range']===null && $mock->answer['preferred_date_range']===null,'new undated search drops old period');
$deep=$rag->ask('本月獎勵案有哪些',['reading_mode'=>'deep']+$opt);
ok($mock->read['preferred_date_range']===$month && $deep['reading_stats']['time_scope']['range']===$month,'deep extraction receives automatic period');
$hint=$rag->ask('本月還有哪些未到貨品項？',$opt);
ok($mock->answer['time_intent']==='event','event not mistaken for publication date');

$mock->words=['上個月'];$mock->calls=[];$mock->action='REUSE';
$back=$rag->ask('那上個月呢？',['previous_context'=>$follow['conversation_context']]+$opt);
ok($back['keywords']===['獎勵案'] && $mock->calls===['plan','select','answer'] && $mock->answer['preferred_date_range']===$nov,'period-only turn with no subject uses verified keywords, no old evidence');
$mock->action='SEARCH';$mock->words=['本月獎勵案','2026年12月'];
$combo=$rag->ask('本月獎勵案有哪些',$opt);
ok($combo['keywords']===['獎勵案'],'strip combined period prefix from model keywords');
$mock->words=['獎勵案'];$mock->action='REUSE';
$change=$rag->ask('整理成表格',['previous_context'=>$combo['conversation_context'],'current_time'=>'2026-12-19 00:00:10 +08:00']+$opt);
ok($change['retrieval_action']==='SEARCH' && $mock->planner['existing_evidence']==='','signed cache reset at local midnight');
$change=$rag->ask('整理成表格',['previous_context'=>$combo['conversation_context'],'context_key'=>'other-ACL']+$opt);
ok($change['retrieval_action']==='SEARCH' && $mock->planner['existing_evidence']==='','changed authorization scope still blocks reuse');
$r=$engine->search('2026-12-01 - 2026-12-18 獎勵案',$base);
ok($r['time_scope']['range']===$month,'ISO pair with dash');
$r=$rag->getContext('本月獎勵案有哪些',['preferred_date_range'=>null,'keywords'=>['獎勵案']]+$opt);
ok($r['time_scope']['range']===$month && $r['keywords']===['獎勵案'],'null UI date and manual topic terms');
$r=$rag->getContext('本月有哪些獎勵案？',['query_planner'=>false]+$opt);
ok($r['time_scope']['range']===$month && count($r['references'])===15,'no planner route');
$r=$engine->getContext('本月獎勵案',['reading_mode'=>'quick','documents'=>$docs,'outside_date_limit'=>0]+$base);
ok(count($r['references'])===2 && $r['references'][0]['document_created_at']==='2026-12-18' && str_contains($r['context'],'2026-12-18'),'quick keeps publication metadata for final answer');
$r=$rag->extractKeywordGroups('本月獎勵案',$opt);
ok($r['keywords']===['獎勵案'] && $r['expanded_keywords']===['獎勵','人事表揚'],'two-tier keyword API has automatic time analysis');
$r=$engine->searchByKeywords(['本月獎勵案'],['documents'=>$docs,'current_time'=>$today]);
ok($r['date_priority']===null && $r['keywords']===['本月獎勵案'],'manual keyword endpoint preserves literal keywords');
$r=$engine->searchByKeywords(['獎勵'],['documents'=>$docs,'current_time'=>$today,'preferred_date_range'=>$month,'outside_date_limit'=>0]);
ok($r['time_scope']['source']==='manual' && count($r['documents'])===2,'manual keyword endpoint supports explicit period');
$utc=new PureRAG(['auto_time_timezone'=>'UTC']);
$r=$utc->search('今天',['documents'=>[],'keywords'=>['獎勵']]);
ok($r['time_scope']['range']['start']===gmdate('Y-m-d'),'timezone configurable');
foreach ([['auto_time_scope'=>1],['auto_time_timezone'=>'BAD/ZONE'],['auto_outside_date_limit'=>-1]] as $invalid) {
    try { new PureRAG($invalid); ok(false,'invalid config accepted'); } catch (InvalidArgumentException $e) {ok(true,'invalid temporal config rejected');}
}
$graphSettings=array_replace($settings,['constellation_enabled'=>true,'adaptive_min_per_source'=>3]);
$graphRag=new PureRAG($graphSettings);
$mock->action='SEARCH'; $mock->words=['獎勵案'];
$r=$graphRag->ask('本月獎勵案',['outside_date_limit'=>0]+$opt);
ok(count($r['references'])>=15 && count(array_filter($r['references'],fn($ref)=>!str_starts_with($ref['document_created_at'],'2026-12-')))===0,'graph cannot promote across a zero outside-date cap');
ok(($r['constellation']['fuzzy_weight']??null)===0.5,'fuzzy graph enabled by default');
echo 'TIME PASS '.$passed."\n";
