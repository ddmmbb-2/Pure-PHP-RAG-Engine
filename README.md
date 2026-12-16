# Pure PHP RAG Engine

**讓小型語言模型也能有效利用自己的知識庫。**

單檔 PHP RAG 函式庫，採用 LLM 輔助文件索引、關鍵字擴展、文件語意挑選與全文證據萃取。不需要 Embedding 模型、向量資料庫或 Composer，適合地端 AI、企業內部知識庫及既有 PHP 系統。

*An LLM-assisted, document-centric RAG engine designed for local and smaller language models. No embeddings, vector database, or Composer required.*

**目前版本：** SDK v0.1.0-alpha.10 · Web Demo v0.1.0-alpha.4

**[線上測試 / Live Demo](https://test2.ddmmbb.org/test/rag/PureRAG-2.php)** · [下載 PureRAG.php](https://raw.githubusercontent.com/ddmmbb-2/Pure-PHP-RAG-Engine/main/PureRAG.php) · [完整專案 ZIP](https://github.com/ddmmbb-2/Pure-PHP-RAG-Engine/archive/refs/heads/main.zip)

## 設計理念 / Philosophy

一般使用者能在消費級硬體上運行的模型，往往受到參數規模、上下文容量及推理能力限制。與其要求模型一次理解大量零散資料，不如先整理知識，再將複雜的問答拆解成數個相對簡單的任務。

傳統向量式 RAG 通常從切片中取得相似片段。這種方式有效率，但切片可能遺失前後文、時間順序、條件及例外；相似度高的文字也不一定能回答問題。

PureRAG 採用另一種思路：**以文件為檢索單位，由程式負責快速召回，由 LLM 負責理解相關性，最後才根據原文萃取證據。**

> 搜尋分數只決定哪些文件值得閱讀，而不是哪些文件就是答案。

## 核心流程 / How it works

```mermaid
flowchart TD
    A["文件入庫：AI 標題、簡介、標籤、時間標籤"] --> B["保存索引與完整原文"]
    Q["使用者問題"] --> C["LLM 問題分析"]
    C --> D["基本關鍵字 100% / 廣域關鍵字 50%"]
    B --> E["PHP 加權搜尋與排序"]
    D --> E
    E --> F["候選文件列表（預設最多 50 篇）"]
    F --> G["LLM 語意挑選：標題、簡介、標籤、日期"]
    G --> H["自適應模式：少量全選、分來源補選"]
    H --> T{"完整 Prompt 是否符合 token 預算？"}
    T -->|是| J["整合原文、萃取證據與來源引用"]
    T -->|否| I["逐篇萃取長文，足夠即停止"]
    I --> T
    G -->|既有 deep 模式| L["逐篇閱讀、KEEP / SKIP"]
    L --> J
    J --> K["LLM 最終回答"]
```

### 1. 入庫：先理解文件

可讓 LLM 為文件自動產生標題、簡介及主題標籤，並為明確的完整日期建立時間標籤（yyyyMMdd）。

索引是供搜尋使用的輔助資料，不取代原始文件。即使簡介或標籤遺漏細節，仍可透過正文搜尋找到文件。

### 2. 搜尋：優先提高召回率（Recall）

LLM 將問題轉換為兩組搜尋詞：

| 類型 | 例：「本月有哪些東西叫不到貨？」 | 預設權重 |
|---|---|---:|
| 基本關鍵字 | 缺貨、缺品、斷貨 | 100% |
| 廣域關鍵字 | 暫停供應、停止出貨、到貨延期、恢復供貨 | 50% |

PHP 比對標籤、標題、簡介及完整內文，進行加權排序，必要時優先考慮指定日期範圍，將可能相關的文件交給 LLM。

### 3. 挑選：由 LLM 判斷語意相關性

**這是 PureRAG 最重要的核心。**

將候選文件的標題、簡介、標籤及發文日期集中提供給 LLM，讓模型根據原始問題判斷哪些文件可能包含有用資訊。此時不需要傳入每篇完整正文。

不確定的文件應優先保留，明確無關才排除。挑選格式異常或失敗時，退回逐篇全文閱讀。這能在擴大召回範圍的同時，減少不必要的全文推論。

### 4. 閱讀：優先保留原文，必要時才萃取

在可選的 `adaptive` 模式下，先計算完整 Prompt 的 tokens。所有入選文件能放進上下文時，不執行萃取；超出時優先萃取最長的文件，每篇處理後重新測量，符合容量就停止。單篇超出 extractor 容量才分段，萃取結果由程式合併成一個來源引用。

既有 `deep` 模式仍逐篇閱讀原文，超出字元閱讀上限才分批，並依序遍歷全文。

模型依據目前問題保留相關事實、數字、日期、條件與例外；無關內容則略過。可啟用時間證據保留，區分公告日期、實際事件、預計日期及有效期間。

### 5. 回答：以證據組成上文

將全文或萃取結果組合成 Context，交給 LLM 回答並提供來源引用。原始文件仍可追溯；回答會適度主動補充有文件依據的重要條件、例外及提醒，不要求冗長。

追問時，Query Planner 可判斷沿用既有證據（REUSE）、補充檢索（EXPAND）或重新搜尋（SEARCH）。證據重用須由宿主安全保存並驗證對話範圍。

## 為什麼這樣設計？

- **讓小模型專注於單一任務：** 將搜尋、挑選、閱讀與回答分開，降低單次推論的複雜度。
- **保持文件完整性：** 索引與證據萃取不覆寫原文，避免不必要的切片造成語意及時序斷裂。
- **降低搜尋用語不一致的影響：** 廣域關鍵字補足同義詞、替代措辭與相關狀態。
- **可觀察、可調整：** Debug Trace 顯示關鍵字、排序、挑選結果及閱讀統計，方便找出漏失發生在哪個階段。

這不是要全面取代向量式 RAG，而是為小型至中型、以文件為主的知識庫提供另一種選擇。多階段 LLM 呼叫可能增加延遲，候選上限及模型誤判也可能造成漏失；實際品質與速度取決於資料、模型及設定。

## 使用與整合 / Quick start

需求：PHP 8.5（開發目標）、OpenAI-compatible LLM API（例如 Ollama、llama.cpp 或 OpenAI）。內建 SQLite 需要 PDO_SQLite，內建 HTTP 傳輸需要 cURL，建議啟用 mbstring。

只需將 [PureRAG.php](PureRAG.php) 放入專案：

```php
<?php
require_once __DIR__ . '/PureRAG.php';

$rag = new PureRAG([
    'database' => '/path/to/private/knowledge.db',
    'base_url' => 'http://127.0.0.1:11434/v1',
    'api_key'  => '',
    'model'    => 'your-model-name',
    'trace'    => true,
]);

$rag->initialize();

$rag->addDocument([
    'content'      => '印表機無法列印時，請先檢查電源與連線。',
    'auto_title'   => true,
    'auto_summary' => true,
    'auto_tags'    => true,
]);

$result = $rag->ask('印表機故障怎麼辦？');
echo $result['answer'];
print_r($result['references']);
```

也可直接接入既有資料庫所提供的文件陣列或自訂 provider，不必另建 SQLite 知識庫。宿主應先完成文件存取權限檢查。

| 閱讀模式 | 說明 |
|---|---|
| `quick` | 排序後直接組合原文，適合快速檢索 |
| `deep`（預設） | 雙層關鍵字、LLM 候選挑選、全文證據萃取 |
| `all` | 不限制候選數量，逐篇閱讀所有提供的文件 |
| `adaptive` | llama.cpp token 容量管理、少量全選、分來源補選；原文優先，必要時逐篇萃取 |

主要參數（皆可調整）：基本關鍵字 12 個、廣域關鍵字 24 個、廣域權重 0.5、候選文件 50 篇、單次原文閱讀 18,000 字元、最終 Context 24,000 字元。字元數不等於 token 數。

### 自適應閱讀 / Adaptive mode

既有預設 `deep` 不變。使用支援原生 tokenizer API 的 llama.cpp 時，可在 SDK 設定中啟用：

```php
$rag = new PureRAG([
    'base_url' => 'http://127.0.0.1:8080/v1',
    'model' => 'your-model-name',
    'reading_mode' => 'adaptive',
    'adaptive_context_tokens' => 0, // 自動偵測單一 Slot；正數為容量上限
    'adaptive_answer_tokens' => 4096, // 最低生成預留，不是最高生成限制
    'adaptive_safety_tokens' => 512,
    'adaptive_select_all_below' => 10,
    'adaptive_min_per_source' => 3,
]);
```

- 少於 10 筆實際命中（1–9 筆）時直接保留合格候選；其餘由原有 LLM 語意挑選，再依來源補入高分候選。日期限制仍有效。
- 自訂 provider 或 documents 可提供 `source_group`（例如 `internal`、`external`），每組預設至少保留三篇；不足時只補現有合格候選。未指定時視為單一來源 `default`。來源補選可超出原候選上限；設定 0 可停用對應保障。文件 ID 必須全域唯一，宿主應先完成 ACL 過濾。
- 容量來自同一 API 服務的 `/props`、`/slots`，以 `/apply-template`、`/tokenize` 計算完整 Prompt。生成上限 = 單一 Slot 容量 − 實際 Prompt tokens − 安全預留。若無法取得原生容量或初始 tokenizer 資訊，回退既有字元預算的深度閱讀並標記 fallback；並非所有 OpenAI 相容服務都支援這些原生端點。
- `adaptive_stats` 提供原始與最終 Prompt tokens、全文／萃取數、生成上限及截斷診斷；`candidate_selection` 提供少量全選與補選診斷。

不需要變更 SQLite 結構或重建 Metadata。既有 Web Demo 保留原預設深度閱讀；上述參數目前透過 SDK 使用。

### 給 AI Coding Agent

**[PureRAG.php](PureRAG.php) 本身包含完整的 AI / LLM INTEGRATION & MAINTENANCE GUIDE。**

直接把此檔案與現有程式交給 AI，即可依內嵌指南整合 API、資料來源、對話證據重用、日期查詢、錯誤處理及安全機制。詳細參數及方法以原始碼內嵌文件為準。

alpha.10 保留既有公開方法與資料庫結構，無需重新入庫；舊版簽署的 Context 快取需重新檢索，自訂 provider 應以 OR 語意處理兩組關鍵字聯集。

## 線上測試 / Live Demo

**[Try PureRAG Web Demo](https://test2.ddmmbb.org/test/rag/PureRAG-2.php)**

填入自己的 OpenAI-compatible API URL、API Key 與模型，即可建檔、檢索、問答、調整權重並觀察 Debug Trace。API 設定不持久保存，測試知識庫依 Session 隔離。遠端 Demo 的 localhost 指向 Demo 伺服器，而非使用者電腦。請勿上傳機密資料，API Key 會由 Demo 伺服器轉送至指定服務。

本機測試：下載 [demo.php](demo.php) 與 [PureRAG.php](PureRAG.php) 至同一目錄，執行：

```bash
php -S 127.0.0.1:8000
```

開啟 http://127.0.0.1:8000/demo.php。Demo 預設適用本機或可信任環境；公開部署需設定 `PURERAG_DEMO_PUBLIC=1` 與 `PURERAG_DEMO_ALLOWED_URLS` 的可信 HTTPS API 允許清單，另設網路出口、流量及容量限制以防 SSRF 和濫用。不要將資料庫或金鑰置於公開目錄。

## 開發狀態與授權 / Development & License

目前為 Alpha 版本。alpha.9 已有 42 項模擬 transport 測試，可執行 `php PureRAG-alpha9-tests.php`；另保留 [原有測試](tests/) 及 [舊版應用程式說明](README-legacy.md)。alpha.10 新增 `php PureRAG-alpha10-tests.php`，涵蓋模擬原生 tokenizer、少量全選、跨候選上限補選、容量控制與超長文合併。模擬測試不代表真實模型的召回率或答案品質保證。

本專案採用 [MIT License](LICENSE)，歡迎使用、修改與分享，也歡迎透過 [GitHub Issues](https://github.com/ddmmbb-2/Pure-PHP-RAG-Engine/issues) 提供實測案例及建議。
