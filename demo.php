<?php
/** PureRAG Web Demo v0.1.0-alpha.10 (stability hardening) — requires PureRAG.php in the same directory. Local/trusted use by default; optional restricted public mode. */
declare(strict_types=1);
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('PURE_RAG_DEMO');
session_set_cookie_params(['httponly'=>true,'samesite'=>'Strict','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_start();
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
$publicMode = getenv('PURERAG_DEMO_PUBLIC') === '1';
$allowedUrls = array_values(array_filter(array_map('trim', explode(',', (string)getenv('PURERAG_DEMO_ALLOWED_URLS')))));
$defaults = ['base_url'=>'','api_key'=>'','model'=>'','context_limit'=>6000,'strict'=>true,'weights'=>['tag'=>15,'title'=>10,'summary'=>5,'content'=>3],'time_bonus'=>10,'time_half_life_days'=>30,'fuzzy_percent'=>50,'auto_time_scope'=>true,'auto_time_timezone'=>'Asia/Taipei','max_results'=>50,'max_keywords'=>12,'max_expanded_keywords'=>24,'expanded_keyword_percent'=>50,'candidate_selection'=>true,'candidate_selection_limit'=>18000,'demo_mode'=>'adaptive'];
if (!isset($_SESSION['demo'])) $_SESSION['demo']=['csrf'=>bin2hex(random_bytes(32)), 'id'=>bin2hex(random_bytes(24))];
// Remove legacy saved configuration while retaining the existing database identity.
unset($_SESSION['demo']['config']);
$state = $_SESSION['demo'];
session_write_close();
function strvalField(array $a, string $k): string { if (!is_string($a[$k]??null)) throw new InvalidArgumentException('欄位格式錯誤：'.$k); return trim($a[$k]); }
function intField(array $a,string $k,int $min,int $max): int { $v=filter_var($a[$k]??null,FILTER_VALIDATE_INT); if($v===false||$v<$min||$v>$max) throw new InvalidArgumentException('數值超出範圍：'.$k); return $v; }
function configFrom(array $p, bool $needsLLM): array {
    global $publicMode, $allowedUrls;
    // Preserve compatibility with older pages posting only the original settings.
    $p += ['auto_time_scope'=>true,'auto_time_timezone'=>'Asia/Taipei','max_results'=>50,'max_keywords'=>12,'max_expanded_keywords'=>24,'expanded_keyword_percent'=>50,'candidate_selection'=>true,'candidate_selection_limit'=>18000];
    $mode=$p['demo_mode']??'adaptive';
    if ($mode==='math') $mode='adaptive'; // accept older open pages
    if (!in_array($mode,['quick','deep','all','adaptive'],true)) throw new InvalidArgumentException('閱讀策略格式錯誤。');
    if (!is_bool($p['auto_time_scope'])) throw new InvalidArgumentException('自動時間分析設定格式錯誤。');
    if (!is_string($p['auto_time_timezone'])) throw new InvalidArgumentException('時區格式錯誤。');
    try { new DateTimeZone($p['auto_time_timezone']); } catch (Exception $e) { throw new InvalidArgumentException('時區無效，請使用 IANA 時區名稱。'); }
    if (!is_bool($p['candidate_selection'])) throw new InvalidArgumentException('候選文件挑選設定格式錯誤。');
    $url=$needsLLM?rtrim(strvalField($p,'base_url'),'/'):'';
    $url=preg_replace('~/chat/completions$~','',$url);
    $parts=parse_url($url);
    if ($needsLLM && (!$parts || !in_array(strtolower($parts['scheme']??''),['http','https'],true) || empty($parts['host']) || isset($parts['user'],$parts['pass']) || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment']) || preg_match('/[\x00-\x20\x7f\\\\]/',$url))) throw new InvalidArgumentException('請輸入有效的 HTTP(S) API 網址，例如 http://127.0.0.1:11435/v1');
    if ($needsLLM && $publicMode && (($parts['scheme']??'')!=='https' || !in_array($url,$allowedUrls,true))) throw new InvalidArgumentException('公開測試模式只允許管理員核准的 HTTPS API 網址。');
    $key=$needsLLM?strvalField($p,'api_key'):'';
    if(preg_match('/[\r\n]/',$key)) throw new InvalidArgumentException('API Key 格式錯誤。');
    $weights=[]; foreach(['tag','title','summary','content'] as $k) $weights[$k]=intField($p,$k,0,100);
    return ['reading_mode'=>$mode,'base_url'=>$url,'api_key'=>$key,'model'=>$needsLLM?strvalField($p,'model'):'','context_limit'=>intField($p,'context_limit',100,500000),'strict'=>!empty($p['strict']),'weights'=>$weights,'time_bonus'=>intField($p,'time_bonus',0,100),'time_half_life_days'=>intField($p+['time_half_life_days'=>30],'time_half_life_days',1,36500),'fuzzy_weight'=>intField($p+['fuzzy_percent'=>50],'fuzzy_percent',0,100)/100,'auto_time_scope'=>$p['auto_time_scope'],'auto_time_timezone'=>$p['auto_time_timezone'],'max_results'=>intField($p,'max_results',1,500),'max_keywords'=>intField($p,'max_keywords',1,100),'max_expanded_keywords'=>intField($p,'max_expanded_keywords',0,100),'expanded_keyword_weight'=>intField($p,'expanded_keyword_percent',0,100)/100,'candidate_selection'=>$p['candidate_selection'],'candidate_selection_limit'=>intField($p,'candidate_selection_limit',100,500000)];
}
function dbPath(string $id): string {
    // No SQLite database or secrets under the web document directory.
    $dir=rtrim(sys_get_temp_dir(),'/\\').DIRECTORY_SEPARATOR.'purerag-demo-'.$id;
    if (!is_dir($dir) && !@mkdir($dir,0700) && !is_dir($dir)) throw new RuntimeException('無法建立暫存知識庫資料夾，請檢查 PHP 暫存目錄權限。');
    if (is_link($dir)) throw new RuntimeException('不安全的暫存資料夾。');
    return $dir.DIRECTORY_SEPARATOR.'knowledge.db';
}
function engine(array $config, ?string $id=null): PureRAG {
    $file=__DIR__.'/PureRAG.php';
    if (!is_file($file)) throw new RuntimeException('找不到 PureRAG.php，請將核心套件放在 demo.php 同一個資料夾。');
    require_once $file;
    return new PureRAG($config+['trace'=>true,'database'=>$id===null?null:dbPath($id)]);
}
function statusInfo(): array { return ['php'=>PHP_VERSION,'library'=>is_file(__DIR__.'/PureRAG.php'),'sqlite'=>class_exists('PDO')&&in_array('sqlite',PDO::getAvailableDrivers(),true),'curl'=>function_exists('curl_init'),'mbstring'=>function_exists('mb_strlen')]; }
function documentInput(array $p): array {
    $d=['content'=>strvalField($p,'content')]; if($d['content']==='') throw new InvalidArgumentException('請輸入文件內容。');
    foreach(['title','summary','tags'] as $k) { $value=strvalField($p,$k); if($value!=='') $d[$k]=$value; elseif(!empty($p['auto'])) $d['auto_'.$k]=true; else $d[$k]=$k==='title'?null:''; }
    if (array_key_exists('title',$d) && $d['title']===null) unset($d['title']);
    if (($p['action']??'')==='add' && isset($p['created_at']) && $p['created_at']!=='') {
        $date=strvalField($p,'created_at');
        if (!preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/',$date,$match) || !checkdate((int)$match[2],(int)$match[3],(int)$match[1])) throw new InvalidArgumentException('原始發文日期格式錯誤。');
        $d['created_at']=$date;
    }
    return $d;
}
function timeQueryOptions(array $p): array {
    $start=$p['date_start']??''; $end=$p['date_end']??'';
    if (!is_string($start)||!is_string($end)) throw new InvalidArgumentException('發文期間格式錯誤。');
    if ($start==='' && $end==='') return [];
    if ($start==='' || $end==='') throw new InvalidArgumentException('手動發文期間須同時填寫起訖日期。');
    // Strict inclusive ISO-date validation is also enforced by the SDK.
    return ['preferred_date_range'=>['start'=>$start,'end'=>$end],'outside_date_limit'=>3];
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    @set_time_limit(420); // AI metadata may require three sequential requests.
    header('Content-Type: application/json; charset=utf-8');
    try {
        $p=json_decode(file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR);
        if(!is_array($p)||!is_string($p['csrf']??null)||!hash_equals($state['csrf'],$p['csrf'])) { http_response_code(403); throw new RuntimeException('工作階段已失效，請重新整理網頁。'); }
        $action=strvalField($p,'action'); $r=[]; $rag=null;
        $needsLLM=in_array($action,['models','test','ask','search'],true);
        if(in_array($action,['add','update'],true) && !empty($p['auto'])) {
            foreach(['title','summary','tags'] as $k) if(strvalField($p,$k)==='') $needsLLM=true;
        }
        $config=$defaults;
        if(!in_array($action,['list','delete'],true)) {
            if(!is_array($p['config']??null)) throw new InvalidArgumentException('缺少本次操作的設定。');
            $config=configFrom($p['config'],$needsLLM);
        }
        switch($action) {
            case 'models': case 'test':
                $rag=engine($config);
                if($action==='models') $r['models']=$rag->getModels();
                else $r['reply']=$rag->chat([['role'=>'user','content'=>'請只回答 OK，以確認 API 連線成功。']],0.1);
                break;
            case 'list': case 'add': case 'update': case 'delete': case 'ask': case 'search': case 'manual':
                $rag=engine($config,$state['id']); $rag->initialize();
                if($action==='list') { $offset=intField($p,'offset',0,1000000); $r['documents']=$rag->listDocuments(31,$offset); }
                elseif($action==='add') $r['id']=$rag->addDocument(documentInput($p));
                elseif($action==='update') { $id=intField($p,'id',1,PHP_INT_MAX); $d=documentInput($p); if(!isset($d['title'])&&!isset($d['auto_title'])) throw new InvalidArgumentException('修改文件時請填寫標題，或勾選 AI 自動產生。'); $r['updated']=$rag->updateDocument($id,$d); }
                elseif($action==='delete') $r['deleted']=$rag->deleteDocument(intField($p,'id',1,PHP_INT_MAX));
                else {
                    $q=strvalField($p,'query'); $timeOptions=timeQueryOptions($p);
                    if($action==='ask') { $history=$p['history']??[]; if(!is_array($history)||count($history)>40) throw new InvalidArgumentException('對話歷史格式錯誤或過長。'); $r['result']=$rag->ask($q,['history'=>$history]+$timeOptions); }
                    elseif($action==='search') $r['result']=$rag->search($q,$timeOptions);
                    else $r['result']=$rag->searchByKeywords(preg_split('/[,，、;；\r\n]+/u',$q,-1,PREG_SPLIT_NO_EMPTY)?:[],$timeOptions);
                }
                break;
            default: throw new InvalidArgumentException('未知操作。');
        }
        if($rag!==null) $r['trace']=$rag->getTrace();
        echo json_encode(['ok'=>true]+$r,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
    } catch(Throwable $e) { if(http_response_code()===200) http_response_code(400); echo json_encode(['ok'=>false,'error'=>$e->getMessage()],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE); }
    exit;
}
$boot=json_encode(['csrf'=>$state['csrf'],'config'=>$defaults,'publicMode'=>$publicMode,'allowedUrls'=>$publicMode?$allowedUrls:[],'status'=>statusInfo()],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
?>
<!DOCTYPE html><html lang="zh-Hant"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>PureRAG · Web Demo</title>
<style>
:root{color-scheme:light;--bg:#f4f6f8;--panel:#fff;--ink:#192b36;--muted:#61727f;--line:#dbe2e8;--accent:#087c79;--soft:#e6f4f2;--error:#a42929}*{box-sizing:border-box}body{margin:0;background:var(--bg);font:15px/1.6 system-ui,"Microsoft JhengHei",sans-serif;color:var(--ink)}header{background:#18333c;color:white;padding:24px max(20px,calc((100vw - 1240px)/2));display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}h1{font-size:25px;margin:0;letter-spacing:-.5px}header p{margin:0;color:#b9d1d6;font-size:13px}main{max-width:1280px;margin:auto;padding:22px}h2{font-size:18px;margin:0 0 14px}h3{font-size:15px;margin:0 0 8px}section,.panel{background:var(--panel);border:1px solid var(--line);border-radius:12px;padding:20px;min-width:0}details>summary{cursor:pointer;font-weight:650}details>div{margin-top:12px}.settings{margin-bottom:16px}.grid{display:grid;grid-template-columns: minmax(0,1.15fr) minmax(0,1fr);gap:16px;align-items:start}.stack{display:grid;gap:16px}.fields{display:grid;grid-template-columns:2fr 1fr 1.4fr;gap:12px}.mini{display:grid;grid-template-columns:repeat(auto-fit,minmax(100px,1fr));gap:10px}.field{display:flex;flex-direction:column;gap:5px;min-width:0;margin-bottom:10px}label{font-weight:600;font-size:13px}input:not([type=checkbox]),textarea{width:100%;border:1px solid var(--line);border-radius:7px;padding:10px;background:white;color:var(--ink);font:inherit}textarea{resize:vertical;min-height:88px}input:focus,textarea:focus{outline:2px solid #80c9c4;outline-offset:1px}button{border:1px solid var(--line);border-radius:7px;background:white;color:var(--ink);font:inherit;font-weight:600;padding:9px 13px;cursor:pointer}button.primary{background:var(--accent);color:white;border-color:var(--accent)}button.danger{color:var(--error)}button:disabled{opacity:.55;cursor:wait}.actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:10px}.muted,small{font-size:12px;color:var(--muted)}.status{display:flex;gap:6px;flex-wrap:wrap}.pill{border:1px solid var(--line);padding:3px 9px;border-radius:20px;font-size:12px}.good{color:#11685a;background:#eaf7ef}.bad{color:var(--error);background:#fff0f0}.notice{margin:0 0 16px;padding:10px 14px;border:1px solid var(--line);border-radius:8px;background:white;white-space:pre-wrap;overflow-wrap:anywhere}.notice.error{color:var(--error);border-color:#e0b1b1}.notice.ok{color:#11685a}.messages{min-height:110px;max-height:460px;overflow:auto;display:flex;flex-direction:column;gap:12px;margin-bottom:12px}.message{padding:11px 14px;border-radius:9px;white-space:pre-wrap;overflow-wrap:anywhere;background:#f3f6f8}.message.user{background:var(--soft);align-self:flex-end;max-width:90%}.message strong{display:block;font-size:12px;color:var(--muted);margin-bottom:5px}.doc,.result{border-top:1px solid var(--line);padding:12px 0;overflow-wrap:anywhere}.doc:first-child,.result:first-child{border-top:0}.tags{font-size:12px;color:var(--accent);margin:3px 0}.excerpt,pre{white-space:pre-wrap;overflow-wrap:anywhere;margin:8px 0;font:13px/1.6 system-ui,sans-serif;background:#f5f7f9;padding:10px;border-radius:6px;max-height:360px;overflow:auto}pre{font-family:Consolas,monospace}.split{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}.check{display:flex;align-items:center;gap:7px;font-weight:400}.rule{height:1px;background:var(--line);margin:16px 0}.empty{color:var(--muted);font-size:13px;padding:10px 0}footer{font-size:12px;color:var(--muted);padding:15px 0}.hidden{display:none!important}@media(max-width:850px){.grid,.fields{grid-template-columns:1fr}main{padding:12px}section,.panel{padding:15px}header{padding:18px}}
</style></head><body><header><div><h1>PureRAG <span style="font-weight:400;color:#9ad8d4">/ Web Demo</span></h1><p>Web Demo alpha.10 · SDK alpha.12-math.6 · OpenAI 相容 API · SQLite</p></div><div class="status" id="env"></div></header><main>
<div class="notice" id="notice" role="status">請先設定 LLM API，或使用手動關鍵字檢索（無需模型）。</div>
<section class="settings"><details open id="settings"><summary>LLM API 設定</summary><div><div class="fields"><div class="field"><label for="base_url">API Base URL</label><input id="base_url" placeholder="http://127.0.0.1:11435/v1" autocomplete="off"><small>也接受完整 /chat/completions 網址；公開模式僅允許核准的網址。</small></div><div class="field"><label for="api_key">API Key（地端可留空）</label><input id="api_key" type="password" autocomplete="new-password" placeholder="不需要可留空"><small>只於此頁暫時使用，不儲存於伺服器或瀏覽器儲存空間。</small></div><div class="field"><label for="model">模型名稱</label><input id="model" list="models" placeholder="輸入或選擇模型" autocomplete="off"><datalist id="models"></datalist><small id="modelHint">可自動抓取模型清單，亦可手動輸入。</small></div></div><div class="actions"><button id="clearApi">清除 API 設定</button><button id="fetchModels">取得模型清單</button><button id="test">測試 API 連線</button></div><div class="rule"></div><details open><summary>進階 RAG 參數</summary><div class="field"><label for="demo_mode">閱讀模式</label><select id="demo_mode" style="width:100%;padding:10px;border:1px solid var(--line);border-radius:7px;background:white;font:inherit"><option value="quick">Quick — 直接組合</option><option value="deep">Deep — 逐篇萃取</option><option value="all">All — 全部閱讀</option><option value="adaptive">Adaptive — 數學決策（預設）</option></select><small>Adaptive 需 llama.cpp 原生 tokenizer 端點；不支援時會回退 Deep。</small></div><div class="mini"><div class="field"><label for="tag">標籤權重</label><input type="number" id="tag" min="0" max="100"></div><div class="field"><label for="title">標題權重</label><input type="number" id="title" min="0" max="100"></div><div class="field"><label for="summary">摘要權重</label><input type="number" id="summary" min="0" max="100"></div><div class="field"><label for="content">內文權重</label><input type="number" id="content" min="0" max="100"></div><div class="field"><label for="time_bonus">時間權重上限（%）</label><input type="number" id="time_bonus" min="0" max="100"><small>依文件相關性比例加權。</small></div><div class="field"><label for="time_half_life_days">時間半衰期（天）</label><input type="number" id="time_half_life_days" min="1" max="36500"><small>相對最新命中文件。</small></div><div class="field"><label for="fuzzy_percent">模糊星圖權重（%）</label><input type="number" id="fuzzy_percent" min="0" max="100" step="5"><small>預設 50；0＝停用。僅 Adaptive、已命中種子的中文標籤及純中文標題；不是語意等價。請使用正確且一致的專業名詞。</small></div><div class="field"><label for="context_limit">Context 字元上限</label><input type="number" id="context_limit" min="100" max="500000"></div><div class="field"><label for="max_results">候選文件上限</label><input type="number" id="max_results" min="1" max="500"></div><div class="field"><label for="max_keywords">基本關鍵字上限</label><input type="number" id="max_keywords" min="1" max="100"></div><div class="field"><label for="max_expanded_keywords">廣域關鍵字上限</label><input type="number" id="max_expanded_keywords" min="0" max="100"></div><div class="field"><label for="expanded_keyword_percent">廣域權重（%）</label><input type="number" id="expanded_keyword_percent" min="0" max="100"></div><div class="field"><label for="candidate_selection_limit">挑選清單字元上限</label><input type="number" id="candidate_selection_limit" min="100" max="500000"></div></div><label class="check"><input type="checkbox" id="auto_time_scope"> 自動分析問題中的時間區間（預設啟用）</label><div class="field"><label for="auto_time_timezone">日期判定時區</label><input id="auto_time_timezone" placeholder="Asia/Taipei"><small>使用 IANA 時區名稱，例如 Asia/Taipei。</small></div><label class="check"><input type="checkbox" id="candidate_selection"> 啟用 LLM 候選文件集中挑選（RAG 問答）</label><small>廣域關鍵字上限設為 0 或權重設為 0 可停用擴展。挑選僅比較標題、摘要、標籤與日期；若模型輸出異常，回退全文閱讀。只檢索不執行挑選。</small><label class="check"><input type="checkbox" id="strict"> 僅根據知識庫回答</label><small>調整後下次操作立即生效。此限制由 LLM 提示詞執行，並非絕對保證。</small></details></div></details></section>
<div class="grid"><div class="stack"><section><div class="split"><h2>RAG 問答與檢索</h2><button id="clearChat">清除對話</button></div><div class="messages" id="messages" aria-live="polite"><div class="empty">新增文件後，就可以開始提問。</div></div><div class="field"><label for="query">問題／關鍵字</label><textarea id="query" placeholder="例如：本月有哪些獎勵案？"></textarea></div><details id="manualPeriod"><summary>發文期間（選填，預設自動分析）</summary><div class="fields"><div class="field"><label for="date_start">起始日</label><input type="date" id="date_start"></div><div class="field"><label for="date_end">結束日</label><input type="date" id="date_end"></div></div><small>兩欄留空即可自動判斷；手動指定期間會覆蓋自動區間。</small><div class="actions"><button id="clearPeriod">清除指定期間</button></div></details><div class="actions"><button class="primary" id="ask">RAG 問答</button><button id="search">只檢索（AI）</button><button id="manual">手動關鍵字</button></div><small>RAG 問答：自動時間分析 → 雙層關鍵字 → 候選排序 → LLM 挑選 → 原文／必要萃取 → 回答。只檢索（AI）僅執行關鍵字及排序；手動關鍵字以逗號分隔，不呼叫 LLM。問答歷史保留於此頁，重新整理即清除。</small></section><section><div class="split"><h2>參考資料與檢索結果</h2><span class="muted" id="resultMeta"></span></div><div id="results" class="empty">尚未檢索。</div></section><section><details open><summary>Debug Trace · 檢索流程</summary><div><pre id="trace">尚無紀錄</pre></div></details></section></div>
<div class="stack"><section><div class="split"><h2 id="editorTitle">新增知識文件</h2><button id="sample">載入範例</button></div><div class="field"><label for="docContent">文件內文</label><textarea id="docContent" rows="7" placeholder="貼上需要納入知識庫的文字"></textarea><label for="txt">或載入 TXT 文件</label><input type="file" id="txt" accept=".txt,text/plain"></div><div class="field"><label for="docTitle">標題</label><input id="docTitle" placeholder="留空可由 AI 產生"></div><div class="field"><label for="docSummary">摘要</label><textarea id="docSummary" rows="2" placeholder="留空可由 AI 產生"></textarea></div><div class="field"><label for="docTags">標籤（逗號分隔）</label><input id="docTags" placeholder="例如：EPSON,印表機,故障"></div><div class="field" id="docDateField"><label for="docDate">原始發文日期（選填）</label><input type="date" id="docDate"><small>測試歷史公告時請填真實發文日。留空使用資料庫建立時間（UTC 儲存、依指定時區顯示）；批次匯入仍使用建立日。修改文件不變更原始日期。</small></div><label class="check"><input type="checkbox" id="auto" checked> 用 AI 自動補齊空白的標題、摘要與標籤</label><div class="actions"><button class="primary" id="add">新增至知識庫</button><button id="cancelEdit" class="hidden">取消修改</button></div><small>取消勾選 AI，並手動填入標題及標籤，即可離線新增文件。</small></section><section><h2>批次匯入測試文件</h2>
<div id="batchDrop" style="border:2px dashed var(--line);border-radius:9px;padding:16px;text-align:center">
<label for="batchFiles">選擇多個文字檔，或拖曳到這裡</label>
<input type="file" id="batchFiles" multiple accept=".txt,.md,.markdown,.wiki,.csv,.tsv,.json,.log,.html,.htm,.xml,text/plain">
<small>每個檔案建立一篇文件；UTF-8 文字，單檔最多 5 MiB，每批最多 500 檔。HTML/XML 保留原始碼，不執行。</small></div>
<label class="check"><input type="checkbox" id="batchAuto" checked> AI 自動產生缺少的 Metadata（摘要、標籤、標題）</label>
<label class="check"><input type="checkbox" id="batchFilename" checked> 使用原始檔名作為標題（節省一次 AI 呼叫）</label>
<small>取消 AI 可快速離線建立資料；啟用 AI 才會產生摘要與標籤。原文完整保留，依序逐檔儲存，不會自動重試失敗的請求。</small>
<div class="actions"><button class="primary" id="batchStart">開始批次匯入</button><button id="batchStop" disabled>停止（完成目前檔案後）</button></div>
<progress id="batchProgress" value="0" max="1" style="width:100%;margin-top:12px"></progress>
<div id="batchSummary" class="muted" role="status">尚未選擇檔案。</div><div id="batchLog" class="excerpt" style="max-height:240px" aria-live="polite"></div></section>
<section><div class="split"><h2>知識庫文件</h2><button id="reload">重新整理</button></div><div id="docs" class="empty">讀取中…</div><div class="actions"><button id="prev">上一頁</button><span id="page" class="muted"></span><button id="next">下一頁</button></div></section></div></div>
<footer>API URL、Key、模型及檢索參數僅於本頁使用，重新整理即清除或恢復預設。Session 僅保留 CSRF 與知識庫識別碼；SQLite 仍按工作階段獨立存放於伺服器暫存目錄。未內建登入；公開部署需額外限制 API 來源與流量。請勿輸入機密資料。</footer></main>
<script>
'use strict';const boot=<?=$boot?>;const $=id=>document.getElementById(id);const el=(tag,txt,cls)=>{const n=document.createElement(tag);if(txt!==undefined)n.textContent=txt;if(cls)n.className=cls;return n};let busy=false,history=[],offset=0,editId=null,hasNext=false;
function note(text,kind=''){ $('notice').textContent=text;$('notice').className='notice '+kind; }
const ragNumericFields=['context_limit','time_bonus','time_half_life_days','fuzzy_percent','max_results','max_keywords','max_expanded_keywords','expanded_keyword_percent','candidate_selection_limit'];
function applyConfig(c){for(const k of ['base_url','model','demo_mode','auto_time_timezone',...ragNumericFields])$(k).value=c[k];for(const k of ['tag','title','summary','content'])$(k).value=c.weights[k];$('strict').checked=c.strict;$('auto_time_scope').checked=c.auto_time_scope;$('candidate_selection').checked=c.candidate_selection;$('api_key').value='';}
function clearApi(){for(const k of ['base_url','api_key','model'])$(k).value='';$('models').replaceChildren();$('modelHint').textContent='可自動抓取模型清單，亦可手動輸入。';}
function cfg(needsLLM){const p={};for(const k of [...ragNumericFields,'tag','title','summary','content'])p[k]=$(k).value;p.demo_mode=$('demo_mode').value;p.auto_time_scope=$('auto_time_scope').checked;p.auto_time_timezone=$('auto_time_timezone').value.trim();p.strict=$('strict').checked;p.candidate_selection=$('candidate_selection').checked;if(needsLLM)for(const k of ['base_url','api_key','model'])p[k]=$(k).value;return p;}
async function rpc(action,data={}){const needsLLM=['models','test','ask','search'].includes(action)||(['add','update'].includes(action)&&data.auto&&['title','summary','tags'].some(k=>!data[k].trim()));const config=['list','delete'].includes(action)?{}:{config:cfg(needsLLM)};const res=await fetch(location.pathname,{method:'POST',headers:{'Content-Type':'application/json'},credentials:'same-origin',cache:'no-store',body:JSON.stringify({action,csrf:boot.csrf,...data,...config})});let j;try{j=await res.json()}catch(e){throw Error('伺服器未回傳 JSON（HTTP '+res.status+'），請檢查 PHP 錯誤紀錄。')}if(!j.ok)throw Error(j.error||'操作失敗');if(j.trace&&action!=='list'&&Object.keys(j.trace).length)$('trace').textContent=JSON.stringify(j.trace,null,2);return j;}
async function run(fn,working='處理中…'){if(busy)return;busy=true;document.querySelectorAll('button,#settings input,#settings select,#batchFiles,#batchAuto,#batchFilename,#manualPeriod input,#docDate').forEach(b=>b.disabled=true);note(working);try{await fn()}catch(e){note(e.message,'error')}finally{busy=false;document.querySelectorAll('button,#settings input,#settings select,#batchFiles,#batchAuto,#batchFilename,#manualPeriod input,#docDate').forEach(b=>b.disabled=false);$('batchStop').disabled=true;pagination();}}
function pagination(){$('prev').disabled=busy||offset===0;$('next').disabled=busy||!hasNext;$('page').textContent='第 '+(Math.floor(offset/30)+1)+' 頁';}
function resetEditor(){editId=null;$('docDate').value='';$('docDateField').classList.remove('hidden');$('editorTitle').textContent='新增知識文件';$('add').textContent='新增至知識庫';$('cancelEdit').classList.add('hidden');for(const k of ['docContent','docTitle','docSummary','docTags','docDate','txt'])$(k).value='';$('auto').checked=true;}
function edit(d){editId=d.id;$('docDateField').classList.add('hidden');$('editorTitle').textContent='修改文件 #'+d.id;$('add').textContent='儲存修改';$('cancelEdit').classList.remove('hidden');$('docContent').value=d.content;$('docTitle').value=d.title;$('docSummary').value=d.summary;$('docTags').value=(d.tags||[]).join(', ');$('auto').checked=false;$('docContent').focus();}
function detail(text,label='查看全文'){const d=el('details');d.append(el('summary',label),el('div',text,'excerpt'));return d;}
async function list(){const j=await rpc('list',{offset});hasNext=j.documents.length>30;const docs=j.documents.slice(0,30),root=$('docs');root.replaceChildren();root.className='';if(!docs.length)root.append(el('div','尚無文件。','empty'));for(const d of docs){const item=el('div',undefined,'doc');item.append(el('h3','#'+d.id+' · '+d.title),el('div','發文／建立日期：'+(d.created_at||'未知'),'muted'),el('div',(d.tags||[]).join(' · '),'tags'),el('div',d.summary,'muted'),detail(d.content));const a=el('div',undefined,'actions'),b=el('button','修改'),del=el('button','刪除','danger');b.onclick=()=>edit(d);del.onclick=()=>{if(confirm('確定刪除「'+d.title+'」？'))run(async()=>{await rpc('delete',{id:d.id});if(editId===d.id)resetEditor();if(docs.length===1&&offset>0)offset-=30;await list();note('文件已刪除。','ok')})};a.append(b,del);item.append(a);root.append(item)}pagination();}
function addMessage(role,text){const root=$('messages');if(root.querySelector('.empty'))root.replaceChildren();const m=el('div',undefined,'message '+role);m.append(el('strong',role==='user'?'你':'AI'),el('div',text));root.append(m);root.scrollTop=root.scrollHeight;}
function showResults(r,mode,trace){
    const root=$('results');root.replaceChildren();root.className='';
    const docs=(mode==='ask'?r.references:r.documents)||[];
    $('resultMeta').textContent=mode==='ask'?`${r.context_chars} 字元 · ${docs.length} 份來源`:`命中 ${r.matched_count} 份 · 顯示 ${docs.length} 份`;
    const scope=r.time_scope;
    if(scope?.range){
        const label=scope.source==='manual'?'手動發文期間':scope.source==='inherited'?'沿用發文期間':'自動發文期間';
        let line=label+' '+scope.range.start+' ～ '+scope.range.end;
        if(Number.isInteger(scope.in_range_candidates))line+='（候選期間內 '+scope.in_range_candidates+' 篇／跨期 '+scope.outside_candidates+' 篇）';
        root.append(el('div',line,'tags'));
        if(scope.fallback)root.append(el('div','期間內沒有命中，已回退一般相關性排序；跨期資料不能證明期間內無事件。','muted'));
        if(scope.intent==='event')root.append(el('div','發文日期僅用於排序；實際事件日期由文件確認。','muted'));
    }else if(scope?.intent==='recent')root.append(el('div','近期查詢：提高新近文件權重，不限制日期。','tags'));
    else if(['validity','current_status','ambiguous'].includes(scope?.intent))root.append(el('div','未強制時間區間：'+({validity:'有效期間查詢',current_status:'目前狀態查詢',ambiguous:'時間表述不明確或包含多段期間'}[scope.intent]),'tags'));
    root.append(el('div','基本關鍵字：'+((r.keywords||[]).join('、')||'無'),'tags'));
    root.append(el('div','廣域關鍵字：'+((r.expanded_keywords||[]).join('、')||'無'),'tags'));
    const s=r.candidate_selection;
    if(s){
        const panel=el('div',undefined,'result');
        panel.append(el('h3','LLM 候選文件挑選'));
        panel.append(el('div',s.enabled?`候選 ${s.candidates} 份 → 保留 ${s.selected} 份 · 排除 ${(s.excluded_ids||[]).length} 份 · 模型呼叫 ${s.api_calls} 次`:'已停用挑選，直接閱讀候選文件。','muted'));
        const weakIds=new Set((s.weak_lexical_ids||[]).map(String)),protectedIds=new Set((s.protected_ids||[]).map(String)),fallbackIds=new Set((s.fallback_ids||[]).map(String)),excludedIds=new Set((s.excluded_ids||[]).map(String));
        if(protectedIds.size||fallbackIds.size)panel.append(el('div',`保護保留 ${protectedIds.size} 份 · 降級／略過挑選 ${fallbackIds.size} 份`,'muted'));
        const rank=(trace?.events||[]).filter(e=>e.stage==='ranking').at(-1);
        const listing=el('details');listing.append(el('summary','查看候選文件挑選結果'));
        const rows=rank?.scores||[];
        if(rows.length){
            for(const d of rows){const id=String(d.id);const state=excludedIds.has(id)?'排除':fallbackIds.has(id)?'降級閱讀':protectedIds.has(id)?'保護保留':weakIds.has(id)?'低相關 · 保留':'保留';listing.append(el('div',`${state} · #${id} · ${d.title} · 分數 ${d.final_score}`,'excerpt'));}
        }else{
            for(const [label,ids] of [['排除',excludedIds],['保護保留',protectedIds],['降級閱讀',fallbackIds]])if(ids.size)listing.append(el('div',label+'：'+[...ids].join('、'),'muted'));
            if(!excludedIds.size&&!protectedIds.size&&!fallbackIds.size)listing.append(el('div','無額外挑選明細。','muted'));
        }
        panel.append(listing,el('div','候選排除僅依文件摘要資訊，不能證明知識庫中沒有相關證據。','muted'));root.append(panel);
    }
    if(mode==='ask'&&r.reading_stats){
        const t=r.reading_stats;
        root.append(el('div',`全文閱讀 ${t.documents} 份 · 保留 ${t.kept_documents} 份 · 略過 ${t.skipped_documents} 份 · 失敗 ${t.failed_documents} 份 · 部分閱讀 ${t.partial_documents} 份 · 閱讀呼叫 ${t.reading_api_calls} 次`,'muted'));
    }
    if(mode==='ask'&&r.adaptive_stats){const a=r.adaptive_stats;root.append(el('div',a.fallback?'Adaptive 已回退 Deep：'+(a.reason||'原生 tokenizer 不可用'):'Adaptive：原始 Prompt '+a.initial_prompt_tokens+' → '+a.prompt_tokens+' tokens · 全文 '+a.full_documents+' · 萃取 '+a.extracted_documents+' · 呼叫 '+a.reading_calls,'muted'));}
    if(mode==='ask'){
        const events=trace?.events||[],math=events.filter(e=>e.stage==='mathematical_policy').at(-1),graph=events.filter(e=>e.stage==='constellation').at(-1);
        if(math?.documents||graph?.seed_strengths){
            const panel=el('details');panel.append(el('summary','數學決策：星圖重力與邊際資訊增益'));
            const fmt=v=>Number.isFinite(v)?v.toFixed(4):'—';
            if(graph?.fuzzy_weight)panel.append(el('div','模糊星圖：權重 '+fmt(graph.fuzzy_weight)+' · '+(graph.fuzzy_index_ready?'索引就緒':'索引達上限，回退精確星圖')+' · 星圖補入 '+(graph.graph_added_ids||[]).join(', '),'muted'));
            for(const d of graph?.seed_strengths||[])panel.append(el('div','#'+d.id+' · 星圖重力 '+fmt(d.strength)+' · '+(d.semantic_keep?'語意確認':'詞彙估計'),'muted'));
            for(const d of math?.documents||[])panel.append(el('div','#'+d.id+' · 效用 '+fmt(d.utility)+' · 重疊 '+fmt(d.coverage)+' · 資訊增益 '+fmt(d.information_gain)+' · 密度 '+fmt(d.information_density)+' · 壓縮收益 '+fmt(d.compression_gain)+(d.exact_duplicate?' · 完全相同原文':''),'muted'));
            if(math?.drop_order)panel.append(el('div','容量不足時排除順序：'+math.drop_order.join(' → '),'muted'));
            panel.append(el('div','資訊增益為原文重疊估計，不代表語意等價；容量足夠時仍保留原文。','muted'));root.append(panel);
        }
    }
    if(mode==='ask'&&r.answer_truncated)root.append(el('div',r.answer?'注意：回答因生成上限而截斷，可能尚未完整。':'模型已達生成上限，未產生可顯示的回答；仍保留本次檢索來源。'+(r.error_code?' ('+r.error_code+')':''),'notice error'));
    if(mode==='ask'&&r.adaptive_stats?.final_budget_dropped_ids?.length)root.append(el('div','最終 Prompt 容量不足，已排除 '+r.adaptive_stats.final_budget_dropped_ids.length+' 份較低優先證據。','notice error'));
    if(r.candidate_omissions)root.append(el('div','候選上限略過 '+r.candidate_omissions+' 份命中文件。','muted'));
    if(r.incomplete_evidence)root.append(el('div','注意：證據可能不完整，請核對原始文件與 Debug Trace。','notice error'));
    if(!docs.length)root.append(el('div','沒有可顯示的相關文件或證據。','empty'));
    for(const d of docs){
        const item=el('div',undefined,'result');
        item.append(el('h3',(d.citation?'['+d.citation+'] ':'')+d.title),el('div','文件 #'+d.id+(d.final_score!=null?' · 分數 '+d.final_score:'')+(d.truncated?' · 內容截斷':''),'muted'));
        if(d.core_score!=null||d.expanded_score!=null)item.append(el('div','基本 +'+(d.core_score??0)+' · 廣域 +'+(d.expanded_score??0),'muted'));
        if(d.score_breakdown)item.append(el('div',Object.entries(d.score_breakdown).map(([k,v])=>k+' +'+v).join(' · ')+' · 時間 +'+(d.time_bonus||0),'muted'));
        if(d.document_created_at)item.append(el('div','發文日期：'+d.document_created_at,'muted'));
        if(d.temporal_context)item.append(el('div','時間證據：'+d.temporal_context,'muted'));
        item.append(detail(d.content,mode==='ask'?'查看送入模型的證據':'查看文件內容'));root.append(item);
    }
}
applyConfig(boot.config);for(const [k,v] of Object.entries(boot.status)){const n=el('span',k==='php'?'PHP '+v:k.toUpperCase()+' '+(v?'OK':'缺少'),'pill '+(v?'good':'bad'));$('env').append(n)}
$('clearApi').onclick=()=>{clearApi();note('已清除本頁 API 設定。','ok')};
$('base_url').addEventListener('input',()=>{$('api_key').value='';$('model').value='';$('models').replaceChildren();});
window.addEventListener('pageshow',e=>{if(e.persisted)clearApi();});
if(boot.publicMode){$('base_url').placeholder=boot.allowedUrls[0]||'尚未設定允許的 API';$('modelHint').textContent='公開模式：僅允許管理員核准的 HTTPS API。';}
$('fetchModels').onclick=()=>run(async()=>{const j=await rpc('models');$('models').replaceChildren();for(const m of j.models){const o=el('option');o.value=m;$('models').append(o)}if(!$('model').value&&j.models.length===1)$('model').value=j.models[0];$('modelHint').textContent='取得 '+j.models.length+' 個模型；點選欄位或輸入名稱。';note('成功取得 '+j.models.length+' 個模型。','ok')},'正在取得模型清單…');
$('test').onclick=()=>run(async()=>{const j=await rpc('test');note('API 連線成功，模型回覆：'+j.reply,'ok')},'正在測試 LLM API…');
$('add').onclick=()=>run(async()=>{const j=await rpc(editId===null?'add':'update',{id:editId,content:$('docContent').value,title:$('docTitle').value,summary:$('docSummary').value,tags:$('docTags').value,...(editId===null?{created_at:$('docDate').value}:{}),auto:$('auto').checked});const msg=editId===null?'已新增文件 #'+j.id:'文件已更新。';resetEditor();offset=0;await list();note(msg,'ok')},'正在儲存文件；AI 補齊欄位時可能需要數次模型呼叫…');
$('cancelEdit').onclick=resetEditor;$('sample').onclick=()=>{resetEditor();$('docContent').value='EPSON 印表機無法列印時，先確認電源與 USB 連線，再檢查墨水存量。若仍無法列印，確認列印佇列與預設印表機設定。';$('docTitle').value='EPSON 印表機故障排除';$('docSummary').value='印表機無法列印時的基本檢查方式';$('docTags').value='EPSON,印表機,故障,列印';$('auto').checked=false;};
$('txt').onchange=async()=>{const f=$('txt').files[0];if(!f)return;if(f.size>5*1024*1024){note('TXT 檔案請小於 5 MB。','error');$('txt').value='';return}try{$('docContent').value=await f.text();note('TXT 已載入，請確認編碼與內文。','ok')}catch(e){note('無法讀取 TXT。','error')}};
let batchFiles=[],batchStopped=false;
const batchLog=(msg)=>{$('batchLog').append(el('div',msg));$('batchLog').scrollTop=$('batchLog').scrollHeight;};
function chooseBatch(files){
    if(busy)return;
    if(files.length>500){note('每批最多 500 檔，請分批選擇。','error');return;}
    batchFiles=Array.from(files);$('batchLog').replaceChildren();$('batchProgress').max=Math.max(1,batchFiles.length);$('batchProgress').value=0;
    $('batchSummary').textContent='已選 '+batchFiles.length+' 檔 · '+(batchFiles.reduce((n,f)=>n+f.size,0)/1048576).toFixed(2)+' MiB';
    for(const f of batchFiles)batchLog('待匯入 · '+f.name);
}
$('batchFiles').onchange=()=>chooseBatch($('batchFiles').files);
$('batchDrop').ondragover=e=>{e.preventDefault();};
$('batchDrop').ondrop=e=>{e.preventDefault();if(!busy)chooseBatch(e.dataTransfer.files);};
$('batchStop').onclick=()=>{batchStopped=true;$('batchStop').disabled=true;$('batchSummary').textContent+=' · 已要求停止';};
$('batchStart').onclick=()=>run(async()=>{
    if(!batchFiles.length)throw Error('請先選擇多個文字檔。');
    const files=batchFiles.slice(),auto=$('batchAuto').checked,useName=$('batchFilename').checked;
    if(auto&&(!$('base_url').value.trim()||!$('model').value.trim()))throw Error('AI 匯入需要先填寫 API 網址與模型，或取消 AI 自動產生。');
    batchStopped=false;$('batchStop').disabled=false;$('batchLog').replaceChildren();$('batchProgress').max=files.length;$('batchProgress').value=0;
    let ok=0,failed=0,unknown=0,done=0;
    for(const f of files){
        if(batchStopped)break;
        $('batchSummary').textContent='處理 '+(done+1)+' / '+files.length+' · '+f.name;
        let content;
        try{
            if(!/\.(txt|md|markdown|wiki|csv|tsv|json|log|html|htm|xml)$/i.test(f.name))throw Error('不支援的副檔名');
            if(f.size>5*1024*1024)throw Error('超過 5 MiB');
            content=new TextDecoder('utf-8',{fatal:true}).decode(await f.arrayBuffer());
            if(!content.trim()||content.includes('\0'))throw Error('空白或非純文字檔');
        }catch(e){failed++;done++;batchLog('失敗 · '+f.name+' · '+e.message);$('batchProgress').value=done;continue;}
        if(batchStopped)break;
        try{
            const title=useName?f.name.replace(/\.[^.]+$/,''): '';
            const j=await rpc('add',{content,title,summary:'',tags:'',auto});
            ok++;batchLog('成功 · #'+j.id+' · '+f.name);
        }catch(e){
            unknown++;batchLog('未確認 · '+f.name+' · '+e.message+'（請核對知識庫後再匯入）');
            done++;$('batchProgress').value=done;break;
        }
        done++;$('batchProgress').value=done;
    }
    batchFiles=[];$('batchFiles').value='';$('batchStop').disabled=true;
    const message='批次完成：成功 '+ok+'、檔案失敗 '+failed+'、未確認 '+unknown+'、未處理 '+(files.length-done)+' / '+files.length+' 檔';
    $('batchSummary').textContent=message;offset=0;await list();note(message,failed||unknown||done<files.length?'error':'ok');
},'正在逐檔匯入測試資料…');
for(const mode of ['ask','search','manual'])$(mode).onclick=()=>run(async()=>{const q=$('query').value.trim();if(!q)throw Error('請輸入問題或關鍵字。');const j=await rpc(mode,{query:q,date_start:$('date_start').value,date_end:$('date_end').value,...(mode==='ask'?{history:history.slice(-40)}:{})});const r=j.result;if(mode==='ask'){addMessage('user',q);addMessage('assistant',r.answer||'模型未產生可顯示的完整回答，請參考本次檢索來源。');if(r.answer&&!r.answer_truncated){history.push({role:'user',content:q},{role:'assistant',content:r.answer});history=history.slice(-40);}$('query').value=''}showResults(r,mode,j.trace);note(mode==='ask'&&r.answer_truncated?'回答已截斷，檢索來源仍可查看。':mode==='ask'?'問答完成。':'檢索完成。',mode==='ask'&&r.answer_truncated?'error':'ok')},mode==='ask'?'正在分析問題、挑選候選文件、閱讀全文並生成回答…':'正在檢索…');
function clearPeriod(){$('date_start').value='';$('date_end').value='';$('manualPeriod').open=false;}
$('clearPeriod').onclick=clearPeriod;
$('clearChat').onclick=()=>{history=[];clearPeriod();$('messages').replaceChildren(el('div','對話已清除。','empty'));$('results').replaceChildren(el('div','尚未檢索。','empty'));$('resultMeta').textContent='';$('trace').textContent='尚無紀錄';};
$('reload').onclick=()=>run(async()=>{await list();note('知識庫已更新。','ok')});$('prev').onclick=()=>run(async()=>{offset=Math.max(0,offset-30);await list();note('知識庫已更新。','ok')});$('next').onclick=()=>run(async()=>{offset+=30;await list();note('知識庫已更新。','ok')});
run(async()=>{await list();note('請設定 LLM API，或載入範例文件開始測試。')},'正在初始化知識庫…');
</script></body></html>
