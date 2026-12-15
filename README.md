# Pure PHP RAG Engine

**Lightweight, single-file RAG SDK for PHP — no Composer, no embeddings, no vector database.**

以純 PHP 實作的輕量檢索增強生成（RAG）函式庫。透過 LLM 理解查詢、判斷是否沿用上一輪證據並產生基本與廣域關鍵字，再比對標籤、標題、摘要與完整內文，進行加權排序、時間優先檢索、LLM 候選文件集中挑選、全文閱讀與條件式證據萃取，再組合 Context 生成回答。適合既有 PHP 系統、內部知識庫及地端 AI 應用。

**目前版本 / Current version:** SDK v0.1.0-alpha.9 (PHP 8.5 target) · Web Demo v0.1.0-alpha.4

## 給 LLM 與 AI Coding Agent 的使用指南 / AI-ready SDK

**[PureRAG.php](PureRAG.php) 本身就是自包含的整合文件。** 檔案開頭的 `AI / LLM INTEGRATION & MAINTENANCE GUIDE` 包含快速整合範例、自訂 provider、所有主要 API、回傳欄位、日期選項、錯誤處理、安全責任及維護測試原則。不需另外下載 README 才能請 AI 整合。

可將 PHP 檔案及既有應用程式交給 AI，並提供以下指示：

> 請閱讀 PureRAG.php 開頭的 AI / LLM INTEGRATION & MAINTENANCE GUIDE 與實際程式，將它整合至現有專案。保留既有資料庫、介面、權限及附件連結；依需求選擇閱讀模式，若有相對日期查詢，請在應用端解析日期後透過 options 傳入。不要另外架設向量資料庫，不要猜測 API 方法或模型名稱。

The single PHP source includes the integration contract and maintenance guidance. Give your coding assistant that file and your host application; instruct it to preserve your existing data, permissions, and UI.

## 線上測試 / Live Demo

**[Try PureRAG Web Demo](https://test2.ddmmbb.org/test/rag/PureRAG-2.php)**

- 直接在網頁填寫 OpenAI-compatible API Base URL、API Key 與模型；可抓取模型清單並測試連線。
- 支援 TXT 或貼上文字建檔、AI 產生標題／摘要／標籤、文件管理、純檢索、完整 RAG 問答及 Debug Trace。
- Web Demo alpha.4 支援 SDK alpha.9：可調整候選文件上限、基本／廣域關鍵字上限、廣域權重、集中挑選開關及挑選清單字元上限。
- 檢索結果分別顯示基本及廣域關鍵字與命中分數；完整問答顯示候選挑選前後數量、文件明細、保護保留與降級狀態、全文閱讀統計及證據不完整警告。只檢索與手動檢索不執行 LLM 集中挑選。
- GitHub 的 Demo 原始碼已更新；線上測試站須由站方部署同版 demo.php 與 PureRAG.php 才能使用新功能。
- API 設定僅在當前頁面使用；Demo 不將其寫入 Session、SQLite 或設定檔。重新整理即重設設定。
- 知識庫依 PHP Session 隔離，SQLite 存放於伺服器暫存目錄。不同瀏覽器通常有各自的知識庫；同一 Session 的分頁共用資料。
- Demo 非永久知識庫服務，請只使用非敏感測試資料。API Key 會經由 Demo 伺服器轉送至指定 LLM 服務；請確認信任主機及 API 服務。公開站點可限制允許的 API 網址。

Bring your own OpenAI-compatible endpoint, key and model. Settings are page-scoped; the demo does not persist them. Each PHP session has its own temporary SQLite knowledge base. Do not upload confidential data. A remote demo's localhost points to its server, not your PC.

## 下載 / Download

| File | 用途 / Purpose |
|---|---|
| [PureRAG.php](PureRAG.php) · [Raw](https://raw.githubusercontent.com/ddmmbb-2/Pure-PHP-RAG-Engine/main/PureRAG.php) | 單檔 SDK / Single-file library |
| [PureRAG-alpha9-tests.php](PureRAG-alpha9-tests.php) | alpha.9 模擬回歸測試 / Mocked regression tests |
| [demo.php](demo.php) · [Raw](https://raw.githubusercontent.com/ddmmbb-2/Pure-PHP-RAG-Engine/main/demo.php) | Web Demo / 網頁測試介面 |
| [Download ZIP](https://github.com/ddmmbb-2/Pure-PHP-RAG-Engine/archive/refs/heads/main.zip) | 完整專案 / Repository archive |

只需要下載 PureRAG.php 並 require_once 即可整合。不需要安裝框架或 Composer，也不需要向量模型。LLM 呼叫仍需可用的 API 服務。

## 核心特色 / Features

- 單檔、零第三方 PHP 套件依賴 / Single-file, no third-party PHP packages.
- 統一 OpenAI-compatible API：支援符合協定的 OpenAI、Ollama、llama.cpp 等服務 / Unified OpenAI-compatible API.
- SQLite、自訂 PDO 連線、外部文件陣列或自訂 provider / Flexible document sources.
- AI 自動產生文件標題、摘要、標籤，以及查詢關鍵字 / AI metadata and keyword extraction.
- 基本與廣域關鍵字雙層加權檢索；同義詞、替代用語與相關狀態擴展召回，不需要 embeddings / Two-tier query expansion and weighted lexical retrieval.
- LLM 集中挑選候選文件：只使用標題、摘要、標籤及發文日期，保留可能相關的文件，再閱讀完整原文 / LLM metadata-based candidate selection before full-text evidence extraction.
- 可獨立執行純檢索、Context 組合、完整 RAG 問答 / Independent retrieval, context building and answering.
- 三種閱讀模式：quick、deep（預設）、all；完整分批閱讀與 Unicode 重疊範圍 / Three reading modes and overlapping full-document batches.
- 單次閱讀內判斷 KEEP／SKIP，無關即結束生成 / Single-pass relevance gating and question-specific evidence extraction.
- 時間感知排序，查詢期間內的公告優先，保留可設定的跨期候選 / Date-aware ranking and cross-period supplements.
- 內嵌 AI／LLM 整合與維護指南：僅提供 PureRAG.php 即可讓 AI coding agent 理解 API、資料格式和修改原則。 / Embedded AI integration and maintenance guide.
- 可調整權重、上下文長度、時間獎勵；支援檢索流程追蹤與引用 / Configurable scoring, context, trace and references.
- 核心不啟動 PHP Session、不輸出 HTML、不保存對話 / No session or UI side effects; caller-owned history.

## 系統需求 / Requirements

- **PHP 8.5**（目前主版開發目標 / main SDK target runtime）。此版不再承諾 PHP 7.2 相容性；舊環境請保留既有相容版。
- PDO + PDO_SQLite：使用 SQLite 時需要 / for SQLite mode
- cURL：使用內建 HTTP 傳輸時需要 / for built-in HTTP transport
- mbstring：建議啟用 / recommended
- OpenAI 相容 LLM API：AI 功能需要；手動關鍵字檢索不需要 / required for AI operations only
- Web Demo 另需 PHP Session 與可寫入的伺服器暫存目錄 / writable temporary storage and PHP sessions

## 快速開始 / Quick start

```php
<?php
require_once __DIR__ . '/PureRAG.php';

$rag = new PureRAG([
    // Use a private, writable directory outside the web document root.
    'database' => '/path/to/private/knowledge.db',
    'base_url' => 'http://127.0.0.1:11434/v1',
    'api_key'  => '',
    'model'    => 'your-model-name',
    'trace'    => true,
]);

$rag->initialize();

$id = $rag->addDocument([
    'content'      => '印表機無法列印時，請檢查電源與連線。',
    'auto_title'   => true,
    'auto_summary' => true,
    'auto_tags'    => true,
]);

$result = $rag->ask('印表機無法列印怎麼辦？');
echo $result['answer'];
print_r($result['references']);
print_r($rag->getTrace());
```

可直接指定 title、summary、tags 及 content，無須 AI 建檔。雲端 API 金鑰請由應用程式安全注入，不要寫入公開原始碼。

## 只使用檢索 / Retrieval only

```php
// LLM extracts keywords; no answer generation.
$result = $rag->search('印表機故障');
print_r($result['documents']);

// No LLM request.
$result = $rag->searchByKeywords(['印表機', '故障']);

// Build context from the existing result without repeating the search.
$context = $rag->buildContext($result['documents']);
echo $context['context'];
```

## 不使用 SQLite / Use external documents

可以直接將既有系統的資料轉換成文件陣列，無須複製至另一個資料庫。每份文件應有唯一 ID。

```php
require_once __DIR__ . '/PureRAG.php';

$rag = new PureRAG(['trace' => true]);
$documents = [
    [
        'id' => 1,
        'title' => '設備維護',
        'summary' => '日常檢查',
        'tags' => ['維護'],
        'content' => '印表機故障時先檢查電源。',
    ],
];

$result = $rag->searchByKeywords(
    ['印表機'],
    ['documents' => $documents]
);
print_r($result['documents']);
```

亦可透過 searchDocuments() 或 provider callback 接入其他資料來源。使用 AI 自動萃取關鍵字時，仍需設定 LLM API。

## 對話感知檢索 / Conversational RAG (alpha.8)

在 ask()/getContext() 中，Query Planner 取代原本的關鍵詞萃取呼叫，同時解析追問、獨立問句、搜尋關鍵詞及查詢意圖。原有 search()/extractKeywords() 的純檢索介面保持不變。

| Action | 行為 / Behavior |
|---|---|
| REUSE | 既有證據足夠：沿用上輪 Context 與引用，不再讀取原始文件 |
| EXPAND | 同主題需補充：重新查詢授權來源，保留部分舊文件名額並優先補充未讀候選，重新萃取而非混入舊證據 |
| SEARCH | 新主題、期間變更或無有效舊資料：重新搜尋及閱讀 |

```php
// Configure the existing PureRAG constructor with a persistent server-only secret:
// 'context_secret' => $serverStoredSecret, // >=32 bytes; generate once with bin2hex(random_bytes(32)).
// Trusted server-side state, never directly from an HTTP request body.
// Bind the key to authenticated user/ACL, authorized corpus, revision, conversation.
$options = [
    'context_key' => $serverOwnedScopeKey,
    'previous_context' => $serverStoredContext ?? null,
    'history' => $serverStoredHistory ?? [],
    'force_search' => false,
    'list_max_results' => 30, // Optional; host-controlled upper candidate target.
];
// For temporal questions also pass the effective current_time and date range.
$result = $rag->ask($question, $options);
$serverStoredContext = $result['conversation_context'];
echo $result['answer'];
print_r($result['query_plan']);
echo $result['retrieval_action'];
```

宿主必須在權限、資料版本或對話變更時更新 context_key。alpha.8 使用 HMAC-SHA256 驗證整份上一輪 Context（包含引用、已讀清單及完整性旗標）與查詢範圍。必須在建構器設定至少 32 bytes 的持久隨機 `context_secret`，不得由 HTTP 輸入提供；沒有有效的 secret、key、簽章或上一輪證據時只能 SEARCH。alpha.7 的快取須重新建立。請原樣保存伺服器端狀態，不要改寫內容或欄位順序。HMAC 不取代權限檢查。日期範圍、日期（提供 current_time 時）、模型及閱讀設定變更會使舊資料失效。PureRAG 不建立 Session、不持久保存聊天紀錄，無法自行判斷外部資料庫或 ACL 是否變更。日期期間由宿主解析，每一輪傳入有效範圍（包括單純整理追問）。若 provider 本身先行限縮結果，EXPAND 要重新提供可存取的舊文件，才有機會再次閱讀。既有證據不完整時，REUSE 保留警告，不聲稱清單完整。未讀、失敗及部分閱讀文件不列入已完成的 read_ids，仍可在 EXPAND 重試。

傳入手動 keywords 或設定 query_planner=false 可沿用原本的檢索路徑；沒有 history/previous_context 的 all 模式不需額外規劃呼叫。query_type 可以是 lookup、list、summary、compare、analysis、format；只有宿主明確設定 list_max_results 時，清單／彙整型查詢才會提高候選上限。此上限不保證完整性。規劃器回傳無效格式或搜尋關鍵詞為空時，回退原有關鍵詞萃取器並保留對話參考；僅異常時增加一次呼叫，不把整句問題當成唯一關鍵詞。公開 options 不接受底線開頭的內部控制旗標。

## 閱讀模式 / Reading modes

| Mode | 行為 / Behavior |
|---|---|
| `quick` | 關鍵字排序後直接組裝原文；舊版截斷策略 / Legacy ranked raw context |
| `deep` (default) | 雙層關鍵字排序，LLM 集中挑選候選文件，再逐篇完整閱讀，KEEP/SKIP 並萃取相關證據 |
| `all` | 不做關鍵字排序與候選上限，閱讀提供的所有文件；大量文件會增加時間與費用 |

```php
$result = $rag->ask($question, ['reading_mode' => 'deep']);
$result = $rag->ask($question, ['reading_mode' => 'all']);
```

正常情況每批只呼叫一次模型；無關批次回傳 SKIP，相關批次回傳 KEEP 加證據。支援結構化輸出前的完整 think 區塊、同行 KEEP: 證據及 SKIP: 原因。alpha.8 的 ask() 預設去除開頭的 think 區塊，可在可信建構器設定 `strip_answer_thinking=false` 保留原始輸出；chat() 不變。格式異常可重試，截斷則明確標記失敗，不重複相同截斷請求。不因某批無關而捨棄同篇其他批次。錯誤與無關分開記錄，證據不會覆寫原文。長文件依 `read_limit`（預設 18000 字元）及 `read_overlap`（預設 300 字元）分批。回傳的 AI evidence 不等於逐字原文，請透過原始文件 ID 追溯。

```php
// Direct evidence extraction for caller-selected documents (no final answer):
$ctx = $rag->extractEvidence($question, $documents, [
    'context_limit' => 24000,
    'read_limit' => 18000,
    'read_overlap' => 300,
    'strict_relevance' => true,
    'evidence_retries' => 1,
]);
print_r($ctx['reading_stats']);
print_r($ctx['reading_decisions']);
print_r($ctx['omitted_evidence']);
```

## 資源限制及診斷 / Resource budgets and diagnostics

預設 Context 已提高至 24000 字元；所有以下限制皆為可選設定（null = 不額外限制）。

```php
$rag = new PureRAG([
    'model' => 'your-model-name',
    'context_limit' => 24000,
    'evidence_max_tokens' => null,
    'max_reading_calls' => 100,
    'deadline_ms' => 120000,
    'max_reading_documents' => 100,
    'trace' => true,
]);
```

deadline_ms 是閱讀階段呼叫前檢查的軟上限，單次請求可能超過；請另設 timeout。達預算上限時回報 unread_batches / unread_documents 與 omitted_evidence，未讀不是 SKIP；若 iterable 尚未遍歷完，未讀總數可能未知。error_type / error_code 提供例外分類及 HTTP 狀態等安全診斷，不直接記錄 API 原始錯誤或金鑰。超出 Context 的證據單元仍完整略過並回報，不偷偷截斷。

長文件切段採 UTF-8 byte offset 掃描，避免配置整篇字元陣列。內建 SQLite 的預設時間為 UTC，addDocument() 可明確提供 created_at；若依本地日曆日期篩選，宿主需先正規化日期。

## 時間證據保留 / Temporal evidence preservation (alpha.8.1)

日期排序與證據萃取是不同的工作。即使使用者沒有詢問日期，相關事實的有效期間、截止日、活動日期、實施日期、排程、延期或取消等時間條件也應隨證據保留。

```php
$rag = new PureRAG([
    'base_url' => 'http://127.0.0.1:11434/v1',
    'model' => 'YOUR_MODEL_ID',
    'preserve_temporal_evidence' => true,
]);
```

也可在 ask()、getContext() 或 extractEvidence() 的 options 中設定此布林值。預設 false 以維持既有整合的輸出格式；公告、制度、法規與時效性知識庫建議啟用。適用於 deep / all 的 AI 證據閱讀；quick 不執行萃取。

啟用時，KEEP 必須在首行後附上獨立的 TIME: 欄位，包含與保留事實關聯的時間類別、對象及原始日期或期間；無時間條件則為 TIME: NONE。SKIP 不變。格式不符使用原有重試與錯誤記錄機制。參考文件新增 temporal_context（NONE 時為 null）及 document_created_at，兩者亦納入最終 Context；發文日期不能直接視為事件日期。模型應保留相對時間的原始語意，不可憑空推斷缺失日期或事件狀態。

正常情況不新增 LLM 呼叫階段，但格式重試可能增加呼叫，時間欄位也會占用 Context 額度。版本或此設定變更會使舊 HMAC Context 快取失效；REUSE 保留既有時間證據。此機制驗證格式而非日期事實，無法保證模型完全不遺漏或誤讀時間。

Temporal preservation is opt-in and keeps the existing KEEP/SKIP contract when disabled. When enabled, every KEEP requires a categorized TIME line, or TIME: NONE, followed by evidence. Publication metadata and temporal qualifiers are retained separately in references and the final context. No extra normal-stage LLM call; malformed output follows existing retry limits.

## 時間感知檢索 / Temporal-aware RAG

相對日期由應用端依實際時區及問題解析；函式庫不假設使用者時區，也不自動推斷所有日期詞。以本月問題為例：

```php
$now = new DateTimeImmutable('now', new DateTimeZone('Asia/Taipei'));
$result = $rag->ask($question, [
    'current_time' => $now->format('Y-m-d H:i:s P'),
    'preferred_date_range' => [
        'start' => $now->format('Y-m-01'),
        'end' => $now->format('Y-m-t'),
    ],
    'outside_date_limit' => 3,
    'max_results' => 15,
]);
print_r($result['date_priority']);
```

將公告日期映射至文件的 `created_at`。日期區間（YYYY-MM-DD，含起訖日）在排序與候選上限之前優先套用；若期間內有命中，最多補充指定數量的跨期文件；若無命中則回退一般排序。未指定期間時沿用一般排序。公告日期不是實際事件日期，仍由 AI 判斷正文中的事件時間；候選與 Context 上限可能使清單不完整。`all` 模式不套用日期候選上限。

上述時間選項屬於每次查詢的 options，不是建構器設定。請不要對無時間限制的問題一律套用本月範圍。

## alpha.9：雙層關鍵字與候選文件挑選 / Query expansion and candidate selection

流程：文件入庫（標題、摘要、標籤、日期標籤、原文）→ LLM 問題分析（基本／廣域關鍵字）→ PHP 加權檢索與排序 → LLM 集中挑選候選文件 → 逐篇全文閱讀與證據萃取 → 組合 Context → 最終回答。

```php
$rag = new PureRAG([
    'model' => 'your-model-name',
    'max_keywords' => 12,
    'max_expanded_keywords' => 24,
    'expanded_keyword_weight' => 0.5,
    'max_results' => 50,
    'candidate_selection' => true,
    'candidate_selection_limit' => 18000,
]);
```

基本關鍵字維持原評分，廣域關鍵字預設使用 50% 權重；重複詞以基本關鍵字計分。廣域關鍵字有助於召回不同措辭的文件，但可能增加無關命中，實際召回率及速度需依資料與模型測試。

預設 deep 模式先以候選文件的標題、摘要、標籤與發文日期進行集中挑選，不傳入正文。提示模型保留可能相關或無法確定的文件；缺少摘要、基本關鍵字僅命中內文、EXPAND 舊引用等情況提供保護。挑選格式無效、不完整、全部排除、截斷或 API 失敗時，該批退回全文閱讀；大型清單依字元上限分批。挑選仍可能誤判，不可將排除結果視為不存在證據或知識庫完整性的證明。

保留原始全文，read_limit 以內一次完整閱讀，超長文件分批且完整遍歷；每批仍採 KEEP/SKIP 證據萃取。quick、all 與純檢索不執行集中挑選。extractEvidence() 維持直接閱讀所有傳入文件的預設行為，可在 options 明確設定 candidate_selection=true 啟用有限候選清單的挑選。

### 向下相容 / Backward compatibility

- 保留既有公開方法、資料庫結構及原始文件，不需重新入庫。
- extractKeywords() 保留基本關鍵字陣列；新增 extractKeywordGroups() 取得兩組關鍵字。search() 回傳額外 expanded_keywords；手動搜尋可透過 options 指定 expanded_keywords。
- 自訂 provider 可能收到兩組關鍵字的聯集，請使用 OR 語意召回授權文件。
- 舊版已簽署對話 Context 更新後需重新檢索。
- 設定 candidate_selection=false 與 max_expanded_keywords=0 可停用兩項新增功能。

No schema migration or re-indexing is required. Deep mode screens metadata conservatively before full-document reading. Invalid selection falls back to reading the batch. The standalone retrieval methods retain their existing interfaces; expanded keywords are exposed separately.

## 檢索演算法 / Retrieval algorithm

| 欄位 / Field | 預設權重 / Default |
|---|---:|
| 標籤完全命中 / Exact tag match | +15 |
| 標題包含 / Title contains | +10 |
| 摘要包含 / Summary contains | +5 |
| 內文包含 / Content contains | +3 |
| 時間獎勵 / Recency bonus | 最高 / Up to +10 |

每個關鍵字在同一欄位只計分一次；廣域關鍵字預設乘以 0.5，時間加分機制不變。**即使標籤、標題及摘要均未命中，只要內文命中仍可成為候選文件。** 先計算基礎分，再依候選文件建立時間加分，最後排序並選取文件組合 Context。

This approach prioritizes metadata while retaining full-content lexical matching. It is not embedding-based semantic search. In deep mode, metadata-based selection precedes full-text reading; in all mode, every supplied document is read. The LLM decides relevance and extracts evidence before the final answer.

```php
$rag = new PureRAG([
    'weights' => [
        'tag' => 15, 'title' => 10, 'summary' => 5, 'content' => 3,
    ],
    'time_bonus' => 10,
    'context_limit' => 24000,
    'history_limit' => 4000,
    'strict' => true,
    'trace' => true,
]);
```

Context 與 history 上限為字元數，非 token 數。預設 strict 模式要求 LLM 依據參考文件作答，但不能保證模型完全遵循指令。權重設為 0 可停用該欄位的計分。

## 主要 API / Public methods

| Method | Purpose |
|---|---|
| initialize() | 初始化 SQLite / Initialize |
| getModels() | 取得模型清單 / List models |
| addDocument(), updateDocument(), deleteDocument() | 文件建檔、更新、刪除 / CRUD |
| getDocument(), listDocuments() | 文件讀取 / Read documents |
| getAttachments() | 查詢附件紀錄 / Read attachment records |
| generateMetadata() | 生成標題、摘要、標籤 / Generate metadata |
| extractKeywords() | 萃取基本關鍵字（舊陣列介面） / Extract core keywords |
| extractKeywordGroups() | 萃取基本及廣域關鍵字 / Extract both keyword groups |
| search(), searchByKeywords(), searchDocuments() | 檢索 / Retrieve |
| getContext(), buildContext() | 依模式組合上下文；buildContext 不呼叫模型 / Assemble context; buildContext is offline |
| extractEvidence() | 對自訂候選文件進行單次閱讀與證據萃取 / Extract evidence from caller-selected documents |
| ask() | 完整 RAG 問答 / RAG question answering |
| chat() | 一般 LLM 對話 / Chat |
| getTrace() | 檢索與呼叫紀錄 / Debug trace |

對話歷史由應用端透過 ask() 的 history 選項傳入。核心不管理登入權限、不負責附件實體檔案存放，也不自動保存聊天紀錄。

## 本機 Demo / Run locally

將 PureRAG.php 和 demo.php 放在同一目錄，在該目錄執行：

```bash
php -S 127.0.0.1:8000
```

開啟 http://127.0.0.1:8000/demo.php ，填寫 Base URL、Key（地端 API 不一定需要）、模型後開始測試。亦可部署至 Apache 或其他 PHP 主機。GitHub Pages 本身無法執行 PHP。

### 公開部署安全 / Public deployment security

Demo 預設允許自訂 API URL，**只適合本機或可信任環境**。對外部署必須先限制伺服器端 API 請求，避免 SSRF；例如 Apache mod_env：

```apache
SetEnv PURERAG_DEMO_PUBLIC 1
SetEnv PURERAG_DEMO_ALLOWED_URLS "https://api.openai.com/v1"
```

允許清單使用精確 HTTPS Base URL，多個網址以逗號分隔。請只允許可信任的公開服務，另設伺服器網路出口限制、HTTPS、速率與容量限制、暫存資料清理，並避免紀錄含金鑰的 POST 本文。現版尚未實作完整公網防濫用及自動清理機制；未設防不可直接對外開放。

## 原有應用程式 / Legacy standalone app

原本的 index.php、dataset.php 與 ragforexe/ 保留，仍是獨立舊版實作，目前尚未重構為使用 SDK。舊版安裝、功能與設定說明請見 [README-legacy.md](README-legacy.md)。舊版無內建登入驗證，勿直接公開部署。

## 自動化測試 / Regression tests

alpha.9 新增 `php PureRAG-alpha9-tests.php`，涵蓋雙層關鍵字、候選挑選、降級、閱讀模式、對話與時間證據。原有測試檔保留：`php tests/reading-test.php` 與 `php tests/conversation-test.php`，不需資料庫、API Key 或網路，透過 mocked transport 測試檢索、格式、資源預算與追問決策。測試只使用合成資料。

## alpha.8 安全與容錯更新 / Security & robustness patch

保留 alpha.7 的檢索權重、時間優先排序、三態決策、閱讀模式與資源上限。修補 Context 簽章、規劃器異常回退、內部參數隔離、未讀狀態及輸出解析；不新增一般查詢階段。HMAC 保護完整性，不提供加密，也不能替代宿主的身分驗證及資料版本管理。

## 開發狀態 / Development status

Alpha 開發版本，公開 API 可能調整。alpha.9 已通過 PHP 語法檢查與 42 項新增模擬測試；尚未驗證真實 LLM、PHP 8.5 或外部 Wiki 插件整合。以下為先前版本驗證紀錄。本次 SDK 主版以 PHP 8.5 為開發目標；實際本機檢查環境為 PHP 8.4.24，核心語法及 55 項模擬 API 斷言通過（13 項閱讀測試、42 項對話與安全容錯測試）。時間感知機制已有 PHP 7.2 相容分支版本的實際公告查詢回報：519 份命中縮減為 5 份候選；此為單一測試案例，非通用效能保證。PHP 8.5 實機、SQLite 及真實 LLM 網路整合仍待獨立驗證。Web Demo 已另行更新為 alpha.4，legacy app 保留原樣；Demo 的瀏覽器與真實 LLM 整合仍需實機驗證。

歡迎回報問題、提供檢索案例與改進建議：[GitHub Issues](https://github.com/ddmmbb-2/Pure-PHP-RAG-Engine/issues)。

## 授權 / License

本專案採用 MIT License，允許自由使用、修改、散布及商業使用，惟須保留原始著作權及授權聲明。詳細條款請見 [LICENSE](LICENSE)。

Licensed under the MIT License. See [LICENSE](LICENSE) for details.


### alpha.8.1 驗證 / Validation

PHP 8.4.24 語法檢查及 8 項新增模擬 transport 斷言通過：TIME 格式重試、時間類別、發文日期、回答 Context、REUSE、NONE、舊格式及錯誤處理。PHP 8.5 實機與真實 LLM 尚未在本次更新中驗證。
