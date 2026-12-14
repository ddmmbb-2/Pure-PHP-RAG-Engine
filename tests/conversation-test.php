<?php
require __DIR__.'/../PureRAG.php';
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "PASS: $msg\n";}
$calls=[];$action='SEARCH';$fault='';$queryType='list';$stateKey='user:scope:revision1:conversation1';
$transport=function($method,$url,$body,$headers)use(&$calls,&$action,&$fault,&$queryType){
    $p=json_decode(end($body['messages'])['content'],true);$sys=$body['messages'][0]['content'];
    if(isset($p['untrusted_document'])){
        $calls[]=['read',$p,$body];
        if($fault==='http')throw new RuntimeException('LLM API returned HTTP 401.');
        if($fault==='truncate')return ['choices'=>[['finish_reason'=>'length','message'=>['content'=>'KEEP: partial']]]];
        if($fault==='bad')$v="KEEP\nSKIP: contradictory";
        else $v=str_contains($p['untrusted_document'],'無關')?'<think>reason</think>SKIP: irrelevant':"<think>reason</think>KEEP：".$p['untrusted_document'];
    }elseif(isset($p['reference_documents'])){$calls[]=['answer',$p,$body];$v='<think>normal chat preserved</think> answer [D1]';}
    elseif(str_contains($sys,'query planner')){$calls[]=['plan',$p,$body];$v=$fault==='planner'?'invalid { output':'<think>analysis</think>'.json_encode(['action'=>$action,'standalone_query'=>'獎勵案完整清單','keywords'=>['獎勵案'],'query_type'=>$queryType],JSON_UNESCAPED_UNICODE);}
    else{$calls[]=['keywords',$p,$body];$v='<think>reason</think>獎勵案';}
    return ['choices'=>[['finish_reason'=>'stop','message'=>['content'=>$v]]]];
};
$rag=new PureRAG(['model'=>'mock','transport'=>$transport,'trace'=>true,'max_results'=>2,'time_bonus'=>0,'read_limit'=>100,'read_overlap'=>5]);
$docs=[['id'=>1,'title'=>'獎勵案甲','content'=>'證據甲','created_at'=>'2026-12-01'],['id'=>2,'title'=>'獎勵案乙','content'=>'無關','created_at'=>'2026-12-02'],['id'=>3,'title'=>'獎勵案丙','content'=>'證據丙','created_at'=>'2026-12-03']];
$opts=['documents'=>$docs,'context_key'=>$stateKey,'current_time'=>'2026-12-14 10:00:00 +08:00','preferred_date_range'=>['start'=>'2026-12-01','end'=>'2026-12-31']];
$x=$rag->ask('本月獎勵案',$opts);
check(array_column($calls,0)===['plan','read','read','answer'] && $x['retrieval_action']==='SEARCH','planner replaces keyword call; first turn SEARCH');
check($x['query_plan']['standalone_query']==='獎勵案完整清單' && $x['reading_stats']['skipped_documents']===1 && count($x['references'])===1,'think blocks, inline KEEP and SKIP reason parsed');
check($x['incomplete_evidence'] && $x['conversation_context']['incomplete'],'candidate omissions preserved in saved context');
check(str_starts_with($x['answer'],'<think>'),'normal answer is not modified');
$prev=$x['conversation_context'];$action='REUSE';$calls=[];
$y=$rag->ask('整理成表格',$opts+['previous_context'=>$prev]);
check(array_column($calls,0)===['plan','answer'] && $y['references']===$x['references'] && $y['incomplete_evidence'],'REUSE calls only planner and answer, citation and omissions preserved');
$calls=[];$z=$rag->ask('同樣問題',array_replace($opts,['previous_context'=>$prev,'context_key'=>'revision2']));
check($z['retrieval_action']==='SEARCH' && count($calls)===4,'changed authorization/revision scope invalidates state');
$calls=[];$z=$rag->ask('那上月呢',array_replace($opts,['previous_context'=>$prev,'preferred_date_range'=>['start'=>'2026-11-01','end'=>'2026-11-30']]));
check($z['retrieval_action']==='SEARCH','changed date range prevents reuse');
$calls=[];$z=$rag->ask('再查一次',$opts+['previous_context'=>$prev,'force_search'=>true]);
check($z['retrieval_action']==='SEARCH','force_search prevents reuse');
$calls=[];$z=$rag->ask('整理一下',array_replace($opts,['previous_context'=>$prev,'context_key'=>null]));
check($z['retrieval_action']==='SEARCH','no server scope key means no reuse');
$action='EXPAND';$calls=[];$z=$rag->ask('還有其他嗎',$opts+['previous_context'=>$prev]);
$readIds=array_map(fn($a)=>$a[1]['document_id'],array_filter($calls,fn($a)=>$a[0]==='read'));
check($z['retrieval_action']==='EXPAND' && in_array(3,$readIds) && in_array(1,$readIds),'EXPAND re-reads prior source and prioritizes previously unread source');
$calls=[];$newDocs=array_values(array_filter($docs,fn($d)=>$d['id']!==1));$z=$rag->ask('補充',array_replace($opts,['documents'=>$newDocs,'previous_context'=>$prev]));
check(!in_array(1,array_column($z['references'],'id')),'EXPAND never merges stale evidence from missing source');
$action='SEARCH';$calls=[];$z=$rag->ask('完整列表',$opts+['list_max_results'=>3]);
check($z['reading_stats']['documents']===3,'host opt-in list candidate cap');
$calls=[];$z=$rag->ask('追問',$opts+['history'=>[['role'=>'user','content'=>'舊問題']]]);
$read=array_values(array_filter($calls,fn($a)=>$a[0]==='read'))[0];check($read[1]['question']==='獎勵案完整清單' && !$read[1]['conversation_for_reference'],'rewritten question avoids repeating history in each batch');
$calls=[];$z=$rag->ask('列表',$opts+['max_reading_calls'=>1,'evidence_max_tokens'=>123]);
$read=array_values(array_filter($calls,fn($a)=>$a[0]==='read'))[0];
check($z['reading_stats']['reading_api_calls']===1 && $z['incomplete_evidence'] && $read[2]['max_tokens']===123 && count($z['omitted_evidence'])>=1,'reading-call budget and max_tokens honored; omissions explicit');
$calls=[];$z=$rag->getContext('全部',['documents'=>$docs,'reading_mode'=>'all','max_reading_documents'=>1]);check($z['reading_stats']['reading_api_calls']===1 && $z['incomplete_evidence'],'all-mode document limit');
$fault='http';$z=$rag->getContext('獎勵案',['documents'=>$docs,'keywords'=>['獎勵案']]);
check($z['reading_decisions'][0]['batches'][0]['error_code']==='http_401' && $z['incomplete_evidence'],'safe HTTP diagnostic');
$fault='truncate';$z=$rag->getContext('獎勵案',['documents'=>$docs,'keywords'=>['獎勵案']]);check($z['reading_stats']['format_retries']===0 && $z['reading_decisions'][0]['batches'][0]['error_code']==='truncated','truncation not repeated with identical prompt');
$fault='bad';$z=$rag->getContext('獎勵案',['documents'=>$docs,'keywords'=>['獎勵案']]);check($z['reading_stats']['format_retries']===2 && $z['reading_stats']['failed_batches']===2,'contradictory protocol rejected');
$fault='';$z=$rag->extractKeywords('獎勵案');check($z===['獎勵案'],'keyword extraction removes think blocks');
try{$rag->searchByKeywords(['x'],['documents'=>[['id'=>1,'content'=>"\xff"]]]);throw new RuntimeException('not rejected');}catch(InvalidArgumentException $e){check(str_contains($e->getMessage(),'UTF-8'),'invalid UTF-8 rejected');}
$long=str_repeat('甲😀',50000).'證據';$r=new ReflectionMethod(PureRAG::class,'readingParts');$last=0;foreach($r->invoke(null,$long,18000,300) as $p){$last=$p['end'];}check($last===100002,'large Unicode document scanned to tail without full character array');
