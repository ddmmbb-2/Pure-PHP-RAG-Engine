<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/PureRAG.php';
function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); echo "PASS: $message\n"; }
$doc = ['id'=>1,'title'=>'活動公告','created_at'=>'2026-12-01','content'=>'報名至2026-12-20，活動於2026-12-25舉行。'];
$replies = ['KEEP\n只有活動', 'KEEP\nTIME: 報名期限：2026-12-20；活動日期：2026-12-25\n活動需報名', '回答 [D1]', '{"action":"REUSE","standalone_query":"活動整理","keywords":[],"query_type":"format"}', '整理 [D1]', 'KEEP\nTIME: NONE\n一般規定', 'KEEP\n一般規定', 'KEEP\n缺少時間', 'KEEP\n缺少時間'];
$requests=[];
$rag=new PureRAG(['model'=>'mock','reading_mode'=>'all','preserve_temporal_evidence'=>true,'context_secret'=>str_repeat('s',32),'transport'=>function($method,$url,$body,$headers)use(&$replies,&$requests){$requests[]=$body; if (!$replies) throw new RuntimeException('Unexpected call');return ['choices'=>[['message'=>['content'=>str_replace('\\n',"\n",array_shift($replies))],'finish_reason'=>'stop']]];}]);
$first=$rag->ask('如何報名？',['documents'=>[$doc],'context_key'=>'test']);
check($first['reading_stats']['format_retries']===1,'missing TIME retries');
check($first['references'][0]['temporal_context']==='報名期限：2026-12-20；活動日期：2026-12-25','time categories');
check($first['references'][0]['document_created_at']==='2026-12-01','publication metadata');
check(str_contains($requests[2]['messages'][count($requests[2]['messages'])-1]['content'],'2026-12-20'),'answer receives temporal evidence');
$next=$rag->ask('整理一下',['documents'=>[$doc],'context_key'=>'test','previous_context'=>$first['conversation_context']]);
check($next['retrieval_action']==='REUSE' && $next['references']===$first['references'],'reuse preserves time');
$none=$rag->extractEvidence('一般規定',[$doc]);check(array_key_exists('temporal_context',$none['references'][0]) && $none['references'][0]['temporal_context']===null,'TIME NONE');
$legacy=$rag->extractEvidence('一般規定',[$doc],['preserve_temporal_evidence'=>false]);check(!array_key_exists('temporal_context',$legacy['references'][0]),'legacy format');
$bad=$rag->extractEvidence('一般規定',[$doc]);check($bad['reading_stats']['failed_batches']===1 && !$bad['references'],'invalid format fails explicitly');
