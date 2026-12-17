<?php
declare(strict_types=1);
require __DIR__.'/PureRAG.php';

function check(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    echo "PASS: ".$label."\n";
}
function doc(string $id,string $title,array $tags,string $content='',string $group='internal'): array {
    return ['id'=>$id,'title'=>$title,'summary'=>$title,'tags'=>$tags,'content'=>$content?:$title,'source_group'=>$group,'created_at'=>'2026-12-01'];
}
function runPolicy(array $docs,string $q,array $words,string $kind='lookup',array $config=[],bool $bad=false,array $options=[]): array {
    $log=(object)['select'=>0,'extract'=>[],'answer'=>''];
    $transport=static function($method,$url,$body,$headers) use ($log,$q,$words,$kind,$bad) {
        $path=parse_url($url,PHP_URL_PATH);
        if ($path==='/props') return ['default_generation_settings'=>['n_ctx'=>16384]];
        if ($path==='/slots') return [['n_ctx'=>16384]];
        if ($path==='/apply-template') return ['prompt'=>implode("\n",array_column($body['messages'],'content'))];
        if ($path==='/tokenize') return ['tokens'=>array_fill(0,strlen($body['content']),1)];
        $sys=$body['messages'][0]['content'];
        $u=json_decode(end($body['messages'])['content'],true);
        if (str_contains($sys,'RAG query planner')) $out=json_encode(['action'=>'SEARCH','standalone_query'=>$q,'keywords'=>$words,'expanded_keywords'=>[],'query_type'=>$kind]);
        elseif (str_contains($sys,'RAG candidate document selector')) {
            ++$log->select; $ids=array_column($u['candidates'],'candidate');
            $out=$bad?'invalid':json_encode(['keep'=>array_slice($ids,0,1),'skip'=>array_slice($ids,1)]);
        } elseif (str_contains($sys,'document evidence extractor')) {
            $log->extract[]=$u; $out="KEEP\nRelevant evidence.";
        } else { $log->answer=$sys; $out='Answer [D1]'; }
        return ['choices'=>[['message'=>['content'=>$out],'finish_reason'=>'stop']]];
    };
    $rag=new PureRAG(array_replace(['model'=>'mock','base_url'=>'http://127.0.0.1:8080/v1','transport'=>$transport,
        'reading_mode'=>'adaptive','trace'=>true,'time_bonus'=>0],$config));
    return [$rag->ask($q,array_replace(['documents'=>$docs],$options)),$log];
}
$docs=[doc('vet','Vetplus 1N3041 shortage',['Vetplus','1N3041','fiber','vendor','stock']),
    doc('other','Other stock notice',['vendor','stock'],'Other stock','external'),
    doc('new','1N3041 fiber arrival',['1N3041','fiber','vendor','stock'],'1N3041 arrived','external')];
[$r,$log]=runPolicy($docs,'Vetplus stock?',['Vetplus','stock','product']);
check(in_array('vet',array_column($r['references'],'id'),true),'precise core hit');
check(!in_array('other',array_column($r['references'],'id'),true),'unrelated product excluded');
check(in_array('new',array_column($r['references'],'id'),true),'same-code graph expansion');
check($log->select===0,'small set bypass');
check($r['adaptive_stats']['answer_reserved_tokens']===2048,'lookup reserve');
check(str_contains($log->answer,'Historical notices'),'current-state guard');
check($r['evidence_accounting']['excluded_by_scope']>=1,'scope diagnostics');
$many=[];for($i=0;$i<12;$i++) $many[]=doc('d'.$i,'work '.sprintf('%02d',$i),['work']);
[$r,$log]=runPolicy($many,'work duties',['work'],'list',['constellation_enabled'=>false,'adaptive_min_per_source'=>0]);
check($r['evidence_accounting']['filtered_by_relevance']===11&&!$r['incomplete_evidence'],'semantic exclusions not missing evidence');
check($r['adaptive_stats']['answer_reserved_tokens']===4096,'complex reserve');
[$r]=runPolicy($many,'work duties',['work'],'list',['constellation_enabled'=>false,'adaptive_min_per_source'=>0],false,['max_results'=>10]);
check($r['evidence_accounting']['omitted_by_limit']===2&&$r['incomplete_evidence'],'rank cap is incomplete');
$many=[];for($i=0;$i<20;$i++) $many[]=doc('d'.$i,'work '.sprintf('%02d',$i),['work']);
[$r]=runPolicy($many,'work duties',['work'],'lookup',['constellation_enabled'=>false],true);
check(count($r['references'])===6&&$r['evidence_accounting']['omitted_by_limit']===14,'bounded invalid selector fallback');
$large=[doc('a','work 1',['work'],str_repeat('core ',1700)),doc('b','work 2',['work'],str_repeat('secondary ',600))];
[$r,$log]=runPolicy($large,'work duties',['work'],'list',['constellation_enabled'=>false]);
check($r['adaptive_stats']['compression_order']===['b','a'],'priority before length');
check($r['adaptive_stats']['prompt_tokens']<=$r['adaptive_stats']['prompt_budget'],'within prompt budget');
$engine=new PureRAG();
$m=new ReflectionMethod(PureRAG::class,'constellation');
$pool=[]; $rows=[];
foreach(['a','b','c','d','e','f','g','z'] as $id) {
    $row=doc($id,'work '.$id,['shared-one','shared-two','shared-three']);
    $row+=['base_score'=>10,'final_score'=>10,'score_breakdown'=>[]];
    $pool[$id]=$row; $rows[]=$row;
}
[$expanded,$graph]=$m->invoke($engine,$rows,$pool,8,null,false,array_slice($rows,0,7),[]);
check(array_column(array_values(array_filter($graph['nodes'],static fn($n)=>$n['promoted'])),'id')===['z'],'all selected IDs protected from graph quota');
echo "ALL ALPHA.11 POLICY TESTS PASS\n";
