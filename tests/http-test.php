<?php
/** Native cURL integration test. Runs a temporary HTTP server, never uses a real LLM or API key. */
declare(strict_types=1);
require __DIR__.'/../PureRAG.php';
if (PHP_SAPI!=='cli' || !extension_loaded('curl') || !function_exists('proc_open')) {
    echo "SKIP: native PHP CLI, cURL and proc_open required\n"; exit;
}
function check($ok,string $case): void {
    if (!$ok) throw new RuntimeException("FAIL $case");
    echo "PASS $case\n";
}
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
if (!$socket) throw new RuntimeException('Could not reserve test port.');
$address=stream_socket_get_name($socket,false); fclose($socket);
$dir=sys_get_temp_dir().'/purerag-http-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
$router=<<<'ROUTER'
<?php
header('Content-Type: application/json');
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if (str_starts_with($path,'/large/')) { echo str_repeat('x',100000); return; }
if (str_starts_with($path,'/bad/')) { http_response_code(400); echo '{"error":{"code":"context_length_exceeded","message":"PRIVATE_PROMPT"}}'; return; }
if (str_starts_with($path,'/busy/')) {
    $file=__DIR__.'/attempt';
    if (!file_exists($file)) { file_put_contents($file,'1'); http_response_code(503); header('Retry-After: 0'); echo '{"error":{"type":"server_error","message":"PRIVATE_KEY"}}'; return; }
}
if (str_starts_with($path,'/later/')) { http_response_code(429); header('Retry-After: 60'); echo '{"error":{"code":"rate_limit_exceeded"}}'; return; }
echo '{"data":[{"id":"mock"}]}';
ROUTER;
file_put_contents($dir.'/router.php',$router);
$proc=null;
try {
    $proc=proc_open([PHP_BINARY,'-S',$address,$dir.'/router.php'],[0=>['pipe','r'],1=>['file',$dir.'/stdout','a'],2=>['file',$dir.'/stderr','a']],$pipes,$dir);
    if (!is_resource($proc)) throw new RuntimeException('Could not start test server.');
    fclose($pipes[0]);
    $ready=false;
    for ($i=0;$i<100;$i++) {
        $client=@stream_socket_client('tcp://'.$address,$errno,$error,0.1);
        if ($client) { fclose($client); $ready=true; break; }
        usleep(50000);
    }
    if (!$ready) throw new RuntimeException('Test server did not start.');
    $engine=static fn($name,$retries=0)=>new PureRAG(['base_url'=>'http://'.$address.'/'.$name,'trace'=>true,'timeout'=>10,'http_response_max_bytes'=>65536,'http_retries'=>$retries]);
    $rag=$engine('ok');
    check($rag->getModels()===['mock'],'native cURL success JSON');
    $rag=$engine('large');
    try { $rag->getModels(); throw new LogicException('Expected size failure'); }
    catch (RuntimeException $e) { check(str_contains($e->getMessage(),'byte limit'),'native cURL streaming byte cap'); }
    check($rag->getTrace()['llm_calls'][0]['error_code']==='response_too_large','oversized response trace');
    $rag=$engine('bad',2);
    try { $rag->getModels(); throw new LogicException('Expected HTTP 400'); }
    catch (RuntimeException $e) { check(str_contains($e->getMessage(),'HTTP 400'),'native HTTP 400 reported'); }
    $trace=$rag->getTrace()['llm_calls'][0];
    check(count($trace['attempts'])===1&&$trace['api_error_category']==='context_length_exceeded'&&!str_contains(json_encode($trace),'PRIVATE_PROMPT'),'400 not retried; safe error category only');
    $rag=$engine('busy',1);
    check($rag->getModels()===['mock'],'503 retry succeeds');
    $attempts=$rag->getTrace()['llm_calls'][0]['attempts'];
    check(count($attempts)===2&&$attempts[0]['http_status']===503&&$attempts[1]['http_status']===200,'retry attempt trace');
    $rag=$engine('later',2);
    try { $rag->getModels(); throw new LogicException('Expected HTTP 429'); }
    catch (RuntimeException $e) { check(str_contains($e->getMessage(),'HTTP 429'),'long Retry-After does not repeat request'); }
    check(count($rag->getTrace()['llm_calls'][0]['attempts'])===1,'429 long wait is not shortened');
} finally {
    if (is_resource($proc)) { proc_terminate($proc); proc_close($proc); }
    foreach (glob($dir.'/*') as $file) unlink($file);
    rmdir($dir);
}
echo "ALL NATIVE HTTP TESTS PASS\n";
