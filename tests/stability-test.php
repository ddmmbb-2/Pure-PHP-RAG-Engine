<?php
declare(strict_types=1);
require __DIR__.'/../PureRAG.php';
error_reporting(E_ALL);
set_error_handler(static function($n,$s,$f,$l){throw new ErrorException($s,0,$n,$f,$l);});
function check($ok,string $case): void {
    if (!$ok) throw new RuntimeException("FAIL $case");
    echo "PASS $case\n";
}
function failWith(callable $f,string $class,string $message): void {
    try { $f(); }
    catch (Throwable $e) { check($e instanceof $class && str_contains($e->getMessage(),$message),$message); return; }
    throw new RuntimeException("Expected failure: $message");
}
function doc($id,$date='2026-12-01',$content='needle'): array {
    return ['id'=>$id,'title'=>'needle '.$id,'summary'=>'needle','tags'=>['needle'],'content'=>$content,'created_at'=>$date];
}
function invoke($rag,$method,...$args) { return (new ReflectionMethod(PureRAG::class,$method))->invoke($rag,...$args); }
date_default_timezone_set('UTC');
$pdo=new PDO('sqlite::memory:');
$rag=new PureRAG(['database'=>$pdo,'trace'=>true,'time_bonus'=>0]);
$rag->initialize();
$stmt=$pdo->prepare('INSERT INTO articles(title,summary,tags,content,created_at,updated_at) VALUES(?,?,?,?,?,?)');
foreach (['2026-11-30 16:30:00','2026-11-30 15:59:59'] as $date) $stmt->execute(['needle','needle','["needle"]','needle',$date,$date]);
$day=$rag->addDocument(['title'=>'needle','content'=>'needle','created_at'=>'2026-12-01']);
$iso=$rag->addDocument(['title'=>'needle','content'=>'needle','created_at'=>'2026-11-30T16:15:00Z']);
$now=$rag->addDocument(['title'=>'needle','content'=>'needle']);
$opt=['keywords'=>['needle'],'current_time'=>'2026-12-01 00:45:00 +08:00','outside_date_limit'=>0];
$r=$rag->search('本月 needle',$opt);
$ids=array_map('strval',array_column($r['documents'],'id'));
check(in_array('1',$ids,true)&&!in_array('2',$ids,true)&&in_array((string)$day,$ids,true)&&in_array((string)$iso,$ids,true),'legacy UTC and explicit timestamps cross Taipei midnight correctly');
check($pdo->query('SELECT created_at FROM articles WHERE id=1')->fetchColumn()==='2026-11-30 16:30:00','legacy rows unchanged');
check(str_starts_with($rag->getDocument(1)['created_at'],'2026-12-01 00:30:00'),'fetch returns local publication timestamp');
check($rag->getDocument($day)['created_at']==='2026-12-01','date-only remains a calendar date');
check(str_ends_with($pdo->query('SELECT created_at FROM articles WHERE id='.$now)->fetchColumn(),'+00:00'),'new timestamp stores explicit UTC offset');
foreach (['2026-01-01 xyz','2026-02-30','2026-12-01 24:01:00','2026-12-01T12:00:60Z','2026-12-01T12:00:00+08:99'] as $bad)
    failWith(fn()=>$rag->addDocument(['content'=>'needle','created_at'=>$bad]),InvalidArgumentException::class,'Invalid created_at.');
$docs=[doc('utc','2026-11-30T16:30:00Z'),doc('local','2026-12-01 00:30:00'),doc('old','2026-11-30T15:59:59Z')];
$opt['documents']=$docs;$opt['current_time']='2026-11-30T16:45:00Z';
$r=$rag->search('本月 needle',$opt);
check($r['time_scope']['range']===['start'=>'2026-12-01','end'=>'2026-12-01']&&count($r['documents'])===2,'provider explicit and naive local dates; clock converted');
date_default_timezone_set('America/Los_Angeles');
check($rag->search('本月 needle',$opt)['documents']===$r['documents'],'independent of host PHP timezone');
date_default_timezone_set('UTC');

$state=['issued_at'=>time(),'value'=>'evidence'];$scope='test';
$rag=new PureRAG(['context_secret'=>str_repeat('x',32),'context_ttl_seconds'=>30,'trace'=>true]);
$state['signature']=invoke($rag,'stateSignature',$scope,$state);
check(invoke($rag,'validStateSignature',$scope,$state),'signed issued_at accepted');
$state['issued_at']-=60;
check(!invoke($rag,'validStateSignature',$scope,$state),'tampered issued_at rejected');
$state['signature']=invoke($rag,'stateSignature',$scope,$state);
check(!invoke($rag,'validStateSignature',$scope,$state),'signed but expired state rejected');
$state['issued_at']=time()+60;$state['signature']=invoke($rag,'stateSignature',$scope,$state);
check(!invoke($rag,'validStateSignature',$scope,$state),'future issued_at rejected');

$answer='<think>PRIVATE_REASONING';$finish='length';$action='SEARCH';$calls=[];
$transport=static function($method,$url,$body,$headers) use (&$answer,&$finish,&$action,&$calls) {
    $calls[]=parse_url($url,PHP_URL_PATH);
    $sys=$body['messages'][0]['content'];
    if (str_contains($sys,'query planner')) return ['choices'=>[['finish_reason'=>'stop','message'=>['content'=>json_encode(['action'=>$action,'standalone_query'=>'needle','keywords'=>['needle'],'query_type'=>'lookup'])]]]];
    return ['choices'=>[['finish_reason'=>$finish,'message'=>['content'=>$answer,'reasoning_content'=>'PRIVATE_REASONING']]]];
};
$rag=new PureRAG(['model'=>'mock','transport'=>$transport,'reading_mode'=>'quick','context_secret'=>str_repeat('z',32),'trace'=>true]);
$opts=['documents'=>[doc(1)],'context_key'=>'test-context','current_time'=>'2026-12-01'];
$x=$rag->ask('needle',$opts);
check($x['answer']===''&&$x['answer_truncated']&&$x['error_code']==='REASONING_TRUNCATED'&&count($x['references'])===1,'unclosed thinking preserves retrieved evidence without reasoning');
check(!str_contains(json_encode($rag->getTrace()),'PRIVATE_REASONING'),'trace excludes private reasoning');
$answer=null;
$x=$rag->ask('needle',$opts);
check($x['answer']===''&&$x['answer_truncated']&&$x['error_code']==='ANSWER_TRUNCATED_EMPTY','empty truncated output is explicit');
$answer='Partial [D1]';
$x=$rag->ask('needle',$opts);
check($x['answer']===$answer&&$x['answer_truncated'],'partial final answer kept and marked');
$finish='stop';$action='REUSE';
$y=$rag->ask('format',$opts+['previous_context'=>$x['conversation_context']]);
check($y['retrieval_action']==='REUSE'&&$y['conversation_context']['issued_at']===$x['conversation_context']['issued_at'],'reuse does not renew signed issue timestamp');
$answer='<think>PRIVATE_REASONING';
failWith(fn()=>$rag->ask('needle',$opts+['keywords'=>['needle']]),UnexpectedValueException::class,'reasoning');
$answer='Answer';
failWith(fn()=>$rag->ask('needle',$opts+['keywords'=>['needle'],'history_limit'=>3,'history'=>[['role'=>'system','content'=>'invalid'],['role'=>'user','content'=>'long recent history']]]),InvalidArgumentException::class,'Invalid history message.');

$log=[];$act='SEARCH';$native=true;
$mock=static function($method,$url,$body,$headers)use(&$log,&$act,&$native){
    $path=parse_url($url,PHP_URL_PATH);$log[]=$path;
    if (in_array($path,['/props','/slots'],true)) {
        if (!$native) throw new RuntimeException('PRIVATE_UPSTREAM');
        return $path==='/props'?['default_generation_settings'=>['n_ctx'=>8192]]:[['n_ctx'=>8192]];
    }
    if ($path==='/apply-template') return ['prompt'=>implode("\n",array_column($body['messages'],'content'))];
    if ($path==='/tokenize') {
        $p=$body['content'];
        $probe=str_contains($p,'Some candidates were screened out by metadata only')||str_contains($p,'Only a subset of matching documents was read');
        $n=!$probe&&str_contains($p,'BODY_CORE')&&str_contains($p,'BODY_SUPPLEMENT')?7500:1500;
        return ['tokens'=>array_fill(0,$n,1)];
    }
    $sys=$body['messages'][0]['content'];
    if (str_contains($sys,'query planner')) $out=json_encode(['action'=>$act,'standalone_query'=>'needle','keywords'=>['needle'],'query_type'=>'lookup']);
    elseif (str_contains($sys,'document evidence extractor')) $out="KEEP\nneedle evidence";
    else $out='Answer [D1]';
    return ['choices'=>[['finish_reason'=>'stop','message'=>['content'=>$out]]]];
};
$rag=new PureRAG(['model'=>'mock','base_url'=>'http://localhost:8080/v1','transport'=>$mock,'reading_mode'=>'adaptive','trace'=>true,'context_secret'=>str_repeat('k',32),'time_bonus'=>0]);
$opts=['documents'=>[doc('core','2026-12-01','BODY_CORE needle'),['id'=>'supplement','title'=>'other','content'=>'BODY_SUPPLEMENT needle','created_at'=>'2026-12-01']],'context_key'=>'fit','current_time'=>'2026-12-01'];
$x=$rag->ask('needle',$opts);
check(array_column($x['references'],'id')===['core']&&$x['adaptive_stats']['final_budget_dropped_ids']===['supplement'],'final budget drops weakest source and keeps core');
check($x['incomplete_evidence']&&$x['conversation_context']['incomplete']&&!str_contains($x['conversation_context']['context'],'BODY_SUPPLEMENT')&&!in_array('supplement',$x['conversation_context']['read_ids'],true),'final budget repairs signed evidence and read IDs');
check($x['adaptive_stats']['answer_max_tokens']===8192-1500-512,'exact final generation allowance');
$act='REUSE';
$y=$rag->ask('format',$opts+['previous_context'=>$x['conversation_context']]);
check($y['retrieval_action']==='REUSE'&&array_column($y['references'],'id')===['core'],'resigned reduced context can be reused');
check(count(array_filter($log,fn($p)=>in_array($p,['/props','/slots'],true)))===2,'capacity cached within same instance');
$native=false;
$rag=new PureRAG(['model'=>'mock','transport'=>$mock,'reading_mode'=>'adaptive','trace'=>true]);
$x=$rag->ask('needle',['documents'=>[doc(1)],'keywords'=>['needle']]);
check($x['adaptive_stats']['fallback']&&isset($x['adaptive_stats']['failure_type'],$x['adaptive_stats']['capacity_diagnostics']['endpoint_issues']['props']),'capacity fallback reports endpoint issue types');
check(!str_contains(json_encode($rag->getTrace()),'PRIVATE_UPSTREAM'),'capacity diagnostics redact exception message');

$rag=new PureRAG(['model'=>'mock','trace'=>true,'transport'=>static fn()=>['error'=>['code'=>'PRIVATE_KEY','type'=>'PRIVATE_PROMPT','message'=>'PRIVATE_DOC']]]);
failWith(fn()=>$rag->extractKeywords('needle'),RuntimeException::class,'LLM API returned an error.');
$t=json_encode($rag->getTrace());
check(str_contains($t,'upstream_error')&&!str_contains($t,'PRIVATE_'),'upstream error trace contains only safe categories');
check(invoke($rag,'retryDelay',429,0,null,10.0)===250&&invoke($rag,'retryDelay',503,1,'1',10.0)===1000,'retry backoff and Retry-After');
check(invoke($rag,'retryDelay',400,0,null,10.0)===null&&invoke($rag,'retryDelay',503,0,'10',15.0)===null&&invoke($rag,'retryDelay',429,0,null,0.2)===null,'no retry on bad request, long Retry-After or exhausted deadline');
echo "ALL STABILITY TESTS PASS\n";
