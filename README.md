# Pure PHP RAG Engine

**Lightweight, single-file RAG SDK for PHP — no Composer, no embeddings, no vector database.**

以純 PHP 實作的輕量檢索增強生成（RAG）函式庫。透過 LLM 萃取關鍵字，再比對標籤、標題、摘要與完整內文，進行加權排序及 Context 組合。適合既有 PHP 系統、內部知識庫及地端 AI 應用。

**目前版本 / Current version:** SDK v0.1.0-alpha.2 · Web Demo v0.1.0-alpha.3

## 線上測試 / Live Demo

**[Try PureRAG Web Demo](https://test2.ddmmbb.org/test/rag/PureRAG-2.php)**

- 直接在網頁填寫 OpenAI-compatible API Base URL、API Key 與模型；可抓取模型清單並測試連線。
- 支援 TXT 或貼上文字建檔、AI 產生標題／摘要／標籤、文件管理、純檢索、完整 RAG 問答及 Debug Trace。
- API 設定僅在當前頁面使用；Demo 不將其寫入 Session、SQLite 或設定檔。重新整理即重設設定。
- 知識庫依 PHP Session 隔離，SQLite 存放於伺服器暫存目錄。不同瀏覽器通常有各自的知識庫；同一 Session 的分頁共用資料。
- Demo 非永久知識庫服務，請只使用非敏感測試資料。API Key 會經由 Demo 伺服器轉送至指定 LLM 服務；請確認信任主機及 API 服務。公開站點可限制允許的 API 網址。

Bring your own OpenAI-compatible endpoint, key and model. Settings are page-scoped; the demo does not persist them. Each PHP session has its own temporary SQLite knowledge base. Do not upload confidential data. A remote demo's localhost points to its server, not your PC.

## 下載 / Download

| File | 用途 / Purpose |
|---|---|
| [PureRAG.php](PureRAG.php) · [Raw](https://raw.githubusercontent.com/ddmmbb-2/Pure-PHP-RAG-Engine/main/PureRAG.php) | 單檔 SDK / Single-file library |
| [demo.php](demo.php) · [Raw](https://raw.githubusercontent.com/ddmmbb-2/Pure-PHP-RAG-Engine/main/demo.php) | Web Demo / 網頁測試介面 |
| [Download ZIP](https://github.com/ddmmbb-2/Pure-PHP-RAG-Engine/archive/refs/heads/main.zip) | 完整專案 / Repository archive |

只需要下載 PureRAG.php 並 require_once 即可整合。不需要安裝框架或 Composer，也不需要向量模型。LLM 呼叫仍需可用的 API 服務。

## 核心特色 / Features

- 單檔、零第三方 PHP 套件依賴 / Single-file, no third-party PHP packages.
- 統一 OpenAI-compatible API：支援符合協定的 OpenAI、Ollama、llama.cpp 等服務 / Unified OpenAI-compatible API.
- SQLite、自訂 PDO 連線、外部文件陣列或自訂 provider / Flexible document sources.
- AI 自動產生文件標題、摘要、標籤，以及查詢關鍵字 / AI metadata and keyword extraction.
- 標籤、標題、摘要、內文加權檢索；不需要 embeddings / Weighted lexical retrieval.
- 可獨立執行純檢索、Context 組合、完整 RAG 問答 / Independent retrieval, context building and answering.
- 可調整權重、上下文長度、時間獎勵；支援檢索流程追蹤與引用 / Configurable scoring, context, trace and references.
- 核心不啟動 PHP Session、不輸出 HTML、不保存對話 / No session or UI side effects; caller-owned history.

## 系統需求 / Requirements

- PHP 7.4+（建議使用仍受安全支援的 PHP 8.x / a supported PHP 8.x release is recommended）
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

## 檢索演算法 / Retrieval algorithm

| 欄位 / Field | 預設權重 / Default |
|---|---:|
| 標籤完全命中 / Exact tag match | +15 |
| 標題包含 / Title contains | +10 |
| 摘要包含 / Summary contains | +5 |
| 內文包含 / Content contains | +3 |
| 時間獎勵 / Recency bonus | 最高 / Up to +10 |

每個關鍵字在同一欄位只計分一次。**即使標籤、標題及摘要均未命中，只要內文命中仍可成為候選文件。** 先計算基礎分，再依候選文件建立時間加分，最後排序並選取文件組合 Context。

This approach prioritizes metadata while retaining full-content lexical matching. It is not embedding-based semantic search; the LLM extracts query keywords and generates the final answer.

```php
$rag = new PureRAG([
    'weights' => [
        'tag' => 15, 'title' => 10, 'summary' => 5, 'content' => 3,
    ],
    'time_bonus' => 10,
    'context_limit' => 6000,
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
| extractKeywords() | 萃取關鍵字 / Extract keywords |
| search(), searchByKeywords(), searchDocuments() | 檢索 / Retrieve |
| getContext(), buildContext() | 組合上下文 / Assemble context |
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

## 開發狀態 / Development status

Alpha 開發版本，公開 API 可能調整。PHP 8.4 語法檢查及 14 項模擬測試已通過；自動化 SQLite 及真實 LLM 網路整合測試仍待補足。

歡迎回報問題、提供檢索案例與改進建議：[GitHub Issues](https://github.com/ddmmbb-2/Pure-PHP-RAG-Engine/issues)。

原有 README 宣告 MIT 授權；目前專案未附獨立 LICENSE 檔案，本次未變更授權。 / The legacy README declares MIT; no standalone LICENSE file is currently present.
