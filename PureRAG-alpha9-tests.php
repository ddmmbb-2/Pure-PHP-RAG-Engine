<?php
require __DIR__ . '/PureRAG.php';
function check($condition, $name) { if (!$condition) throw new RuntimeException('FAIL: '.$name); echo "PASS: $name\n"; }
function doc($id,$title,$summary,$tags,$content,$date='2026-12-01') {return compact('id','title','summary','tags','content')+['created_at'=>$date];}
$docs=[
 doc('core','缺貨公告','藥品缺貨',['缺貨'],'藥品A缺貨'),
 doc('wide','原廠暫停供應','原廠停止出貨',['暫停供應'],'藥品B暫停供應'),
 doc('noise','庫存盤點','盤點流程',['庫存'],'庫存盤點操作'),
 doc('protected','舊公告','','','藥品C缺貨'),
 doc('body','其他資訊','不同事項',['通知'],'正文最後藥品D缺貨'),
 doc('unmatched','完全無關','旅遊',['休假'],'放假'),
];
function fixture($config=[], $selector=null, $planner=null, $evidence=null, $keywords=null) {
 $log=(object)['calls'=>[],'provider'=>[]];
 $transport=function($method,$url,$body,$headers) use($log,$selector,$planner,$evidence,$keywords){
  $p=$body['messages'][0]['content']; $u=end($body['messages'])['content']; $data=json_decode($u,true); $type='answer'; $finish='stop';
  if(str_contains($p,'RAG query planner')) { $type='plan'; $value=$planner ? $planner($data,$p) : ['action'=>'SEARCH','standalone_query'=>$data['question'],'keywords'=>['缺貨'],'expanded_keywords'=>['缺貨','暫停供應','庫存'],'query_type'=>'list']; }
  elseif(str_contains($p,'RAG candidate document selector')) { $type='select'; $value=$selector ? $selector($data,$p) : ['keep'=>array_column(array_filter($data['candidates'],fn($d)=>!str_contains($d['title'],'盤點')),'candidate'),'skip'=>array_column(array_filter($data['candidates'],fn($d)=>str_contains($d['title'],'盤點')),'candidate')]; }
  elseif(str_contains($p,'document evidence extractor')) { $type='read'; $value=$evidence ? $evidence($data,$p) : ($data['document_id']==='noise'?'SKIP':"KEEP\n".$data['untrusted_document']); }
  elseif(str_contains($p,'Extract search terms') || str_contains($p,'Extract the most useful search keywords')) {$type='keywords'; $value=$keywords ? $keywords($data,$p) : (str_contains($p,'expanded_keywords') ? ['keywords'=>['缺貨'],'expanded_keywords'=>['暫停供應','庫存']] : '缺貨');}
  else {$value='回答 [D1]';}
  if(is_array($value) && array_key_exists('__finish',$value)) {$finish=$value['__finish'];$value=$value['content'];}
  $log->calls[]=[$type,$data,$p];
  if($value instanceof Exception) throw $value;
  return ['choices'=>[['message'=>['content'=>is_string($value)?$value:json_encode($value,JSON_UNESCAPED_UNICODE)],'finish_reason'=>$finish]]];
 };
 $rag=new PureRAG($config+['model'=>'mock','transport'=>$transport,'trace'=>true,'time_bonus'=>0]); return [$rag,$log];
}
function calls($log,$type){return array_values(array_filter($log->calls,fn($c)=>$c[0]===$type));}
[$rag,$log]=fixture();
$r=$rag->ask('缺貨有哪些',['documents'=>$docs]);
check($r['keywords']===['缺貨']&&$r['expanded_keywords']===['暫停供應','庫存'],'planner two tiers + dedup');
check(count(calls($log,'select'))===1,'single metadata selection call');
check($r['candidate_selection']['excluded_ids']===['noise']&&$r['candidate_selection']['selected']===4,'selection drops clearly unrelated metadata');
check(count(calls($log,'read'))===4&&array_column($r['references'],'id')===['core','wide','body','protected'],'wide-only recall, exact hidden body and missing metadata protected');
foreach(calls($log,'select')[0][1]['candidates'] as $item) check(!isset($item['content'])&&!isset($item['untrusted_document']),'selection payload metadata-only');
check(!$r['incomplete_evidence']&&!isset($r['candidate_omissions']),'metadata exclusions not rank omissions or failed reads');
check(str_contains(calls($log,'answer')[0][2],'Metadata')||str_contains(calls($log,'answer')[0][2],'metadata only'),'answer warns against exhaustive claims after screening');
[$rag,$log]=fixture(); $r=$rag->search('缺貨',['documents'=>$docs]);
$by=array_column($r['documents'],null,'id');
check($by['core']['base_score']===33&&$by['wide']['base_score']==14&&$by['wide']['expanded_score']==14,'core weights unchanged; expanded score factor 0.5');
check(count(calls($log,'select'))===0&&count(calls($log,'keywords'))===1,'search remains lexical, only one keyword call');
// Legacy manual / quick / all / direct extraction.
[$rag,$log]=fixture(); $r=$rag->searchByKeywords(['缺貨'],['documents'=>$docs]);
check(count($log->calls)===0&&count($r['documents'])===3,'manual search offline and core-only');
$r=$rag->searchByKeywords(['缺貨'],['documents'=>$docs,'expanded_keywords'=>['暫停供應','缺貨']]);check(count($log->calls)===0&&count($r['documents'])===4,'manual optional expansion');
check($rag->extractKeywords('缺貨')===['缺貨'],'legacy flat extractKeywords');
check($rag->extractKeywordGroups('缺貨')['expanded_keywords']===['暫停供應','庫存'],'new two-tier extraction API');
[$rag,$log]=fixture();$r=$rag->getContext('缺貨',['documents'=>$docs,'reading_mode'=>'quick','keywords'=>['缺貨']]);check(count($log->calls)===0&&count($r['references'])===3,'quick manual mode offline');
[$rag,$log]=fixture();$r=$rag->getContext('缺貨',['documents'=>$docs,'reading_mode'=>'all']);check(count(calls($log,'select'))===0&&count(calls($log,'read'))===6&&count(calls($log,'plan'))===0,'all mode reads every document, no selector/planner');
[$rag,$log]=fixture();$r=$rag->extractEvidence('缺貨',$docs);check(count(calls($log,'select'))===0&&count(calls($log,'read'))===6,'direct evidence legacy contract unchanged');
[$rag,$log]=fixture();$r=$rag->extractEvidence('缺貨',$docs,['candidate_selection'=>true]);check(count(calls($log,'select'))===1&&count(calls($log,'read'))===5,'external finite list selection opt-in');
[$rag,$log]=fixture(['candidate_selection'=>false,'max_expanded_keywords'=>0]);$r=$rag->getContext('缺貨',['documents'=>$docs]);check(count(calls($log,'select'))===0&&count(calls($log,'read'))===3&&$r['expanded_keywords']===[],'legacy switches restore previous pipeline');
// All malformed selection types fail open, preserving candidates.
foreach([
 'invalid'=>'garbage',
 'partial'=>['keep'=>[1],'skip'=>[]],
 'duplicate'=>['keep'=>[1,1],'skip'=>[2,3]],
 'unknown'=>['keep'=>[999],'skip'=>[1,2,3]],
 'all skip'=>['keep'=>[],'skip'=>[1,2,3]],
 'truncated'=>['__finish'=>'length','content'=>'{"keep":[1],"skip":[2,3]}'],
 'transport'=>new RuntimeException('simulated HTTP failure')
] as $name=>$bad){[$rag,$log]=fixture([],fn()=> $bad);$r=$rag->getContext('缺貨',['documents'=>$docs]);check(count(calls($log,'read'))===5&&$r['candidate_selection']['selected']===5&&count($r['candidate_selection']['fallback_ids'])===3,'fail open '.$name);}
// Invalid planner and old flat keyword response; provider union.
[$rag,$log]=fixture([],null,fn()=> 'invalid',null,fn()=>['keywords'=>['缺貨'],'expanded_keywords'=>['暫停供應']]);$r=$rag->getContext('缺貨',['documents'=>$docs]);check($r['query_plan']['fallback']&&$r['expanded_keywords']===['暫停供應'],'planner fallback supports expansion');
[$rag,$log]=fixture(['query_planner'=>false],null,null,null,fn()=> '缺貨,缺品');$r=$rag->search('缺貨',['documents'=>$docs]);check($r['keywords']===['缺貨','缺品']&&$r['expanded_keywords']===[],'old flat model output accepted');
$received=[];[$rag,$log]=fixture(['provider'=>function($kw)use(&$received,$docs){$received=$kw;return $docs;}]);$rag->search('缺貨');check($received===['缺貨','暫停供應','庫存'],'provider receives union');
// Date cap and raw full reads preserve previous behavior.
[$rag,$log]=fixture();$r=$rag->getContext('缺貨',['documents'=>$docs,'max_results'=>2,'preferred_date_range'=>['start'=>'2026-12-01','end'=>'2026-12-31']]);check($r['candidate_omissions']===3&&$r['date_priority']['omitted_candidates']===3&&$r['incomplete_evidence'],'rank cap and date omission tracked independently');
$long=doc('long','缺貨','長文',['缺貨'],str_repeat('前',55).'末端');[$rag,$log]=fixture(['read_limit'=>20,'read_overlap'=>3]);$r=$rag->getContext('缺貨',['documents'=>[$long],'keywords'=>['缺貨']]);$reads=calls($log,'read');check(count($reads)>1&&str_ends_with(end($reads)[1]['untrusted_document'],'末端')&&end($reads)[1]['original_range'][1]===57,'long document all parts including tail read');
[$rag,$log]=fixture(['read_limit'=>100,'read_overlap'=>3]);$r=$rag->getContext('缺貨',['documents'=>[$long],'keywords'=>['缺貨']]);check(count(calls($log,'read'))===1&&calls($log,'read')[0][1]['untrusted_document']===$long['content'],'whole document in one call if within limit');
[$rag,$log]=fixture(['candidate_selection_limit'=>1]);$r=$rag->getContext('缺貨',['documents'=>$docs]);check(count(calls($log,'select'))===0&&count(calls($log,'read'))===5,'oversized metadata safely bypasses screening');
// Reuse cache authenticated, no source read; expand retains previously cited docs.
$secret=str_repeat('s',32);$plan=function($data){return ['action'=>str_contains($data['question'],'繼續')?'EXPAND':(str_contains($data['question'],'整理')?'REUSE':'SEARCH'),'standalone_query'=>'缺貨','keywords'=>['缺貨'],'expanded_keywords'=>['暫停供應','庫存'],'query_type'=>'list'];};
[$rag,$log]=fixture(['context_secret'=>$secret],null,$plan);$opt=['documents'=>$docs,'context_key'=>'scope'];$a=$rag->getContext('缺貨',$opt);$before=count(calls($log,'read'));$b=$rag->getContext('整理',$opt+['previous_context'=>$a['conversation_context']]);check($b['retrieval_action']==='REUSE'&&count(calls($log,'read'))===$before&&$b['expanded_keywords']===$a['expanded_keywords']&&$b['candidate_selection']===$a['candidate_selection'],'signed REUSE preserves evidence and diagnostics');
$c=$rag->getContext('繼續',$opt+['previous_context'=>$b['conversation_context']]);check($c['retrieval_action']==='EXPAND'&&in_array('wide',$c['candidate_selection']['protected_ids'],true),'EXPAND re-reads previously cited docs and merges expansion');
check(!in_array('noise',$a['conversation_context']['read_ids'],true),'metadata rejected docs not marked read');
// Validate new settings.
try {new PureRAG(['expanded_keyword_weight'=>2]);throw new Exception('bad');}catch(InvalidArgumentException $e){check(true,'invalid weight rejected');}
// Check selection batching and an entire 50-document shortlist.
$many=[];for($i=1;$i<=50;$i++)$many[]=doc('n'.$i,'缺貨公告 '.$i,'缺貨狀態',['缺貨'],'缺貨資訊 '.$i);
[$rag,$log]=fixture();$r=$rag->getContext('缺貨',['documents'=>$many]);check(count(calls($log,'select'))===1&&count(calls($log,'select')[0][1]['candidates'])===50,'50 short metadata items sent together');
[$rag,$log]=fixture(['candidate_selection_limit'=>1200]);$r=$rag->getContext('缺貨',['documents'=>$many]);check(count(calls($log,'select'))>1&&count(calls($log,'read'))===50,'large metadata list batched without losing candidates');
[$rag,$log]=fixture(['preserve_temporal_evidence'=>true],null,null,fn($data)=>"KEEP\nTIME: 事件日期 2026-12-01\n".$data['untrusted_document']);$r=$rag->getContext('缺貨',['documents'=>[$docs[0]],'keywords'=>['缺貨']]);check($r['references'][0]['temporal_context']==='事件日期 2026-12-01'&&$r['references'][0]['document_created_at']==='2026-12-01','temporal evidence and citation unchanged');
[$rag,$log]=fixture(['expanded_keyword_weight'=>0.5]);$r=$rag->searchByKeywords(['核心'],['documents'=>[doc('full','替代詞','替代詞',['替代詞'],'替代詞')],'expanded_keywords'=>['替代詞']]);check($r['documents'][0]['base_score']===16.5,'fractional expanded score for all four fields');
echo "ALL PASS\n";
