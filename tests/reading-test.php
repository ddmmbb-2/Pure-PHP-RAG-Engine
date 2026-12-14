<?php
require __DIR__.'/../PureRAG.php';
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "PASS: $msg\n";}
$calls=0;$answerPayload=null;
$transport=function($method,$url,$body,$headers)use(&$calls,&$answerPayload){
  ++$calls;$user=end($body['messages'])['content'];$p=json_decode($user,true);$sys=$body['messages'][0]['content'];
  if(isset($p['untrusted_document'])){
    $t=$p['untrusted_document'];
    if(strpos($t,'INVALID')!==false)$v='bad format';
    elseif(strpos($t,'RETRY')!==false && strpos($sys,'Previous format invalid')===false)$v='bad format';
    elseif(strpos($t,'TRUNCATED')!==false)return ['choices'=>[['finish_reason'=>'length','message'=>['content'=>'KEEP\npartial']]]];
    elseif(strpos($t,'證據')!==false || strpos($t,'RETRY')!==false)$v="KEEP\n每月分享會，60分鐘";
    else $v='SKIP';
  }elseif(isset($p['reference_documents'])){$answerPayload=$body['messages'];$v='每月分享會 [D1]';}
  else $v='分享會';
  return ['choices'=>[['finish_reason'=>'stop','message'=>['content'=>$v]]]];
};
$r=new PureRAG(['model'=>'mock','transport'=>$transport,'trace'=>true,'read_limit'=>40,'read_overlap'=>5]);
$docs=[['id'=>1,'title'=>'分享會文件','content'=>str_repeat('甲',80).'證據'],['id'=>2,'title'=>'分享會軟體','content'=>'一般會議系統'],['id'=>3,'title'=>'分享會通知','content'=>'證據']];
$x=$r->ask('分享會',['documents'=>$docs,'keywords'=>['分享會']]);
check($x['reading_stats']['skipped_documents']===1,'unrelated document skipped');
check($x['reading_stats']['reading_api_calls']===5,'one call per batch (five batches)');
check($x['reading_stats']['reading_chars']===100,'Unicode ranges with overlap');
check(count($x['references'])===2 && $x['references'][0]['original_range'][1]===82,'long-document tail retained');
check($calls===6 && strpos(end($answerPayload)['content'],'一般會議系統')===false,'only retained evidence sent to final answer');
check($x['references'][0]['type']==='ai_evidence' && !$x['incomplete_evidence'],'references marked as extracted');
$x=$r->getContext('分享會',['documents'=>[['id'=>4,'content'=>'RETRY'],['id'=>5,'content'=>'INVALID'],['id'=>6,'content'=>'TRUNCATED']],'reading_mode'=>'all']);
check($x['reading_stats']['format_retries']===2 && $x['reading_stats']['failed_batches']===2,'retry malformed or truncated output and mark failed');
check(count($x['references'])===1 && $x['reading_stats']['skipped_documents']===0,'failure not treated as skip');
$x=$r->getContext('分享會',['documents'=>$docs,'reading_mode'=>'all','context_limit'=>1]);
check(count($x['omitted_evidence'])===2 && $x['context_chars']===0,'budget omission explicitly reported');
$old=$calls;$x=$r->getContext('分享會',['documents'=>$docs,'keywords'=>['分享會'],'reading_mode'=>'quick']);
check($calls===$old && count($x['references'])===3,'legacy quick mode and no extra API calls');
$old=$calls;$x=$r->buildContext($docs);check($calls===$old,'buildContext remains offline');
$x=$r->ask('分享會',['documents'=>[['id'=>5,'title'=>'分享會','content'=>'INVALID']],'keywords'=>['分享會']]);
check($x['incomplete_evidence'] && !$x['has_context'] && strpos($answerPayload[0]['content'],'Acknowledge this limitation')!==false,'final answer warned of read failure');
$x=$r->getContext('分享會',['documents'=>[['id'=>7,'title'=>'no match','content'=>'證據']],'reading_mode'=>'all']);
check(count($x['references'])===1,'all mode bypasses keyword filtering');

