<?php
declare(strict_types=1);
require __DIR__.'/PureRAG.php';

function verify(bool $condition, string $label): void {
    if (!$condition) throw new RuntimeException('FAIL: '.$label);
    echo "PASS: ".$label."\n";
}
function article(string $id, string $body, string $group='internal', bool $high=true, string $date='2026-12-01'): array {
    return ['id'=>$id,'title'=>$high?'needle '.$id:$id,'summary'=>'needle','tags'=>$high?['needle']:[],
        'content'=>'needle '.$body,'created_at'=>$date,'source_group'=>$group];
}
function mockAdaptive(bool $native=true, int $capacity=16384, bool $truncate=false): array {
    $log=(object)['selection'=>0,'reads'=>[],'answer'=>null,'answer_prompt'=>null,'answer_tokens'=>null];
    $transport=function($method,$url,$body,$headers) use ($native,$capacity,$truncate,$log) {
        $path=parse_url($url,PHP_URL_PATH);
        if ($path==='/props' || $path==='/slots') {
            if (!$native) throw new RuntimeException('native unavailable');
            return $path==='/props'?['default_generation_settings'=>['n_ctx'=>$capacity]]:[['n_ctx'=>$capacity]];
        }
        if ($path==='/apply-template') {
            if (!$native) throw new RuntimeException('native unavailable');
            return ['prompt'=>implode("\n",array_column($body['messages'],'content'))];
        }
        if ($path==='/tokenize') return ['tokens'=>array_fill(0,strlen($body['content']),1)];
        if ($path!=='/v1/chat/completions') throw new RuntimeException('Unexpected endpoint '.$path);
        $p=$body['messages'][0]['content']; $u=json_decode(end($body['messages'])['content'],true);
        $finish='stop';
        if (str_contains($p,'RAG candidate document selector')) {
            ++$log->selection;
            $ids=array_column($u['candidates'],'candidate');
            $value=json_encode(['keep'=>array_slice($ids,0,1),'skip'=>array_slice($ids,1)]);
        } elseif (str_contains($p,'document evidence extractor')) {
            $log->reads[]=$u;
            $value="KEEP\nneedle retained ".substr($u['untrusted_document'],0,15);
        } else {
            $log->answer=$body; $log->answer_prompt=$p;
            $log->answer_tokens=strlen(implode("\n",array_column($body['messages'],'content')));
            $value='Answer [D1]';
            if ($truncate) $finish='length';
        }
        return ['choices'=>[['message'=>['content'=>$value],'finish_reason'=>$finish]]];
    };
    return [new PureRAG(['model'=>'mock','base_url'=>'http://127.0.0.1:8080/v1','transport'=>$transport,
        'reading_mode'=>'adaptive','read_limit'=>120,'read_overlap'=>20,'evidence_max_tokens'=>256,
        'time_bonus'=>0,'trace'=>true]),$log];
}
[$rag,$log]=mockAdaptive();
$docs=[]; for($i=0;$i<9;$i++) $docs[]=article('a'.$i,'short');
$r=$rag->ask('needle',['documents'=>$docs,'keywords'=>['needle'],'max_results'=>2]);
verify($log->selection===0 && $r['candidate_selection']['small_match_all'] && count($r['references'])===9,'1–9 matches bypass selector and ranked cap');
verify($r['adaptive_stats']['full_documents']===9 && count($log->reads)===0,'full original passthrough');
verify($log->answer['max_tokens']===16384-512-$log->answer_tokens && $log->answer['max_tokens']>=4096,'exact dynamic answer allowance');
verify(str_contains($log->answer_prompt,'Briefly include important related conditions'),'modest proactive answer instruction');

[$rag,$log]=mockAdaptive();
$docs=[];for($i=0;$i<60;$i++) $docs[]=article('i'.$i,'short','internal');
for($i=0;$i<4;$i++) $docs[]=article('e'.$i,'short','external',false);
$r=$rag->ask('needle',['documents'=>$docs,'keywords'=>['needle'],'max_results'=>50]);
$groups=array_count_values(array_column($r['references'],'source_group'));
verify($log->selection===1 && $r['candidate_selection']['original_selected']===1,'normal semantic selection for many candidates');
verify(($groups['internal']??0)===3 && ($groups['external']??0)===3,'source floor also recovers candidates beyond top 50');
verify($r['candidate_selection']['supplemented_by_source']===['internal'=>2,'external'=>3],'source supplementation diagnostics');
verify(count(array_unique(array_column($r['references'],'id')))===6,'supplement deduplication');

[$rag,$log]=mockAdaptive();
$docs=[];for($i=0;$i<10;$i++) $docs[]=article('i'.$i,'short','internal');
$docs[]=article('old','short','external',false,'2025-01-01');
$r=$rag->ask('needle',['documents'=>$docs,'keywords'=>['needle'],'preferred_date_range'=>['start'=>'2026-12-01','end'=>'2026-12-31'],'outside_date_limit'=>0]);
verify(!in_array('old',array_column($r['references'],'id'),true),'date eligibility preserved during supplementation');

[$rag,$log]=mockAdaptive();
$r=$rag->ask('needle',['documents'=>[article('a',str_repeat('a',7000)),article('b',str_repeat('b',7000))],'keywords'=>['needle']]);
verify(count($log->reads)===1 && strlen($log->reads[0]['untrusted_document'])>7000,'whole extraction despite legacy read_limit');
verify($r['adaptive_stats']['full_documents']===1 && $r['adaptive_stats']['extracted_documents']===1,'stop extraction once capacity fits');
verify(count($r['references'])===2,'one reference per source');

[$rag,$log]=mockAdaptive();
$r=$rag->ask('needle',['documents'=>[article('huge',str_repeat('x',35000))],'keywords'=>['needle']]);
verify(count($log->reads)>1 && count($r['references'])===1,'oversized document splits but merges into one reference');
verify(end($log->reads)['original_range'][1]===35007,'split covers the tail');

[$rag,$log]=mockAdaptive(false);
$r=$rag->ask('needle',['documents'=>[article('a','short')],'keywords'=>['needle']]);
verify($r['adaptive_stats']['fallback'] && count($log->reads)===1,'non-native API falls back to existing deep reading');
verify(!isset($log->answer['max_tokens']),'fallback does not pretend to know token limit');

[$rag,$log]=mockAdaptive(true,16384,true);
$r=$rag->ask('needle',['documents'=>[article('a','short')],'keywords'=>['needle']]);
verify($r['adaptive_stats']['answer_truncated']===true,'answer generation length diagnostic');
echo "ALL ADAPTIVE TESTS PASS\n";
