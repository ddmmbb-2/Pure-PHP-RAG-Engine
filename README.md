# Pure PHP RAG Engine

> **數學引擎 / Math Engine alpha.12-math.6 · Web Demo alpha.10**
>
> 目前 main 已採用數學引擎。Alpha.10/11 的舊 adaptive 決策路徑已移除；Quick、Deep、All、API 與 SQLite 結構仍保留。SDK 預設 Deep 以維持整合相容性，Demo 預設 Adaptive。舊 `adaptive_pipeline`、`mathematical_policy` 設定不再切換策略。
>
> **時間加權：** final_score = base_score × (1 + time_bonus / 100 × 2^(-age_days / time_half_life_days))。預設最大加權 10%、半衰期 30 天；無明確區間的「最近」等查詢將時間加權加倍；age_days 相對於最新有日期的詞彙命中文件，未知日期不加分。明確指定日期範圍仍獨立優先，不把匯入日期視為事件日期。適用全部排序模式。
>
> **資訊價值：** 正規化相關性與星圖分數取最大值，佔 65%；文件優先級佔 25%，基礎 10%。少量候選若原始相關分數不到最高分的 15%，仍保留但標記 weak_lexical_ids，不作主要星圖種子。壓縮收益以估計字元節省與資訊損失衡量，核心文件最後壓縮及排除；實際 Prompt 仍由 tokenizer 驗證。上述係數為實驗預設，未經大規模校準。
>
> **Math.3 — 星圖重力與邊際資訊增益：** 詞彙相關性 R 以原始 base_score 除以最高正分正規化，星圖種子強度 R²；實際 LLM KEEP（非保護保留、非失敗回退）享有 0.75 下限。語意排除文件不作種子。既有圖譜連結、路徑衰減、容量與權限保障保留。Trace 新增 seed_strengths。
>
> 資訊增益估計 ΔI = U × (1 − 0.75 × C)，資訊密度 = ΔI / sqrt(文件字元數)。C 以相同來源組與完全相同有效發文時間內的原文逐行重疊位元組估算；部分重疊上限 0.5，只有相同標題及完整正文才算 1。不同日期、未知日期、不同來源不折減；不以標籤相似度推斷重複或事件等價。依增益調整萃取收益與容量不足時的排除順序，核心文件最後處理。容量足夠仍保留全文，不會因公式直接刪除低相關文件。未新增 LLM 呼叫。Trace 新增 coverage、exact_duplicate、information_gain、information_density、drop_order；Demo 提供可展開診斷。
>
> **Math.4 — 模糊星圖（Math.5 起預設啟用）：** `fuzzy_weight => 0.5`（Demo 預設 50%；設 0 可停用）。僅 Adaptive 已命中的種子對 4–32 個純漢字的標籤或標題進行 bigram Jaccard 比對，最低相似度 0.6 且至少兩個非過度常見的共同 bigram。星圖邊權重取精確權重與 fuzzy_weight × Jaccard 的較大值。模糊貢獻只傳播一跳，維持精確實體限制、日期、來源及既有星圖配額；不模糊匹配英數貨號，不額外呼叫 LLM。索引有 50,000 項上限，每個種子有 10,000 次比對/遍歷預算，超出時回退精確星圖。權重 0 不建立模糊索引；若初始檢索零命中則無模糊種子。文字相似不等於語意等價，建議使用正確且一致的專業名詞、產品名稱及標籤。
>
> **Math.5 — 自動時間區間：** 預設啟用，直接以自然語言詢問「本月有哪些獎勵案？」即可。PHP 在候選排序前解析繁體中文相對日期、西元／民國日期與常見區間，優先採用宿主傳入的 `current_time`，否則依 `auto_time_timezone`（預設 Asia/Taipei）計算。日期條件傳至 Query Planner、語意挑選、閱讀與回答，不另外呼叫 LLM。自動保留期內候選與最多三篇跨期補充（仍受候選上限限制）；完全沒有期內命中時退回一般排名。明確指定期間優先，「目前有效」與「目前缺貨狀態」不硬切日期。
>
> **快速測試：** 將 `PureRAG.php`、`demo.php` 放同一目錄，執行 `php -S 127.0.0.1:8000`，開啟 `http://127.0.0.1:8000/demo.php`。可拖曳批次匯入 UTF-8 TXT、MD、Wiki、CSV、TSV、JSON、LOG、HTML、XML，每檔一篇，單檔 5 MiB、每批 500 檔，仍受伺服器限制。AI 可補齊 Metadata；使用檔名作標題可省一次模型呼叫。API 錯誤時停止，不自動重試。
>
> Adaptive 需要 llama.cpp 原生 tokenizer API，不支援時保留 Deep 回退。直接使用 SDK：`reading_mode => 'adaptive'`。本版仍以 PHP 8.5 為目標，不適用於舊 DokuWiki PHP。版本變更使舊簽署的對話 Context 失效，應重新檢索。
>
> 以下原專案說明保留 Alpha.11 的歷史設計資訊；若與上述說明衝突，以本版說明為準。

**讓小型語言模型也能有效利用自己的知識庫。**

單檔 PHP RAG 函式庫，採用 LLM 輔助文件索引、關鍵字擴展、文件語意挑選與全文證據萃取。不需要 Embedding 模型、向量資料庫或 Composer，適合地端 AI、企業內部知識庫及既有 PHP 系統。

*An LLM-assisted, document-centric RAG engine designed for local and smaller language models. No embeddings, vector database, or Composer required.*

**目前版本：** SDK v0.1.0-alpha.12-math.6 · Web Demo v0.1.0-alpha.10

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
    Q["使用者問題"] --> P["PHP 自動解析查詢期間"]
    P --> C["LLM 問題分析"]
    P --> E
    C --> D["基本關鍵字 100% / 廣域關鍵字 50%"]
    B --> E["PHP 加權搜尋、日期優先排序"]
    D --> E
    E --> F["候選文件列表（預設最多 50 篇）"]
    F --> G["LLM 語意挑選：標題、簡介、標籤、日期"]
    G --> H["Adaptive Selection：少量全選、有限退路"]
    H --> S["Adaptive Constellation：語意選文後關聯擴散"]
    S --> T{"完整 Prompt 是否符合 token 預算？"}
    T -->|是| J["整合原文、萃取證據與來源引用"]
    T -->|否| I["依文件重要性萃取，足夠即停止"]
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

PHP 比對標籤、標題、簡介及完整內文，進行加權排序，依問題自動分析日期範圍並優先排序（也接受手動指定），將可能相關的文件交給 LLM。

### 3. 挑選：由 LLM 判斷語意相關性

**這是 PureRAG 最重要的核心。**

將候選文件的標題、簡介、標籤及發文日期集中提供給 LLM，讓模型根據原始問題判斷哪些文件可能包含有用資訊。此時不需要傳入每篇完整正文。

不確定的文件應優先保留，明確無關才排除。挑選格式異常或失敗時，退回逐篇全文閱讀。這能在擴大召回範圍的同時，減少不必要的全文推論。

### 4. 閱讀：優先保留原文，必要時才萃取

在可選的 `adaptive` 模式下，先計算完整 Prompt 的 tokens。所有入選文件能放進上下文時，不執行萃取；超出時先萃取低優先級補充文件，同級才優先處理長文，每篇處理後重新測量，符合容量就停止。單篇超出 extractor 容量才分段，萃取結果由程式合併成一個來源引用。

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

### 自動時間區間 / Automatic time scope

不必先操作日期選擇器。下列皆為一般問題（日期以宿主時間 2026-12-18 為例）：

| 問題 | 自動區間／策略 |
|---|---|
| 本月獎勵案有哪些？ | 2026-12-01 ～ 2026-12-18 |
| 上個月的公告 | 2026-11-01 ～ 2026-11-30 |
| 最近兩週有哪些缺貨品項？ | 2026-12-05 ～ 2026-12-18 |
| 115/12/03 發布的公告 | 2026-12-03 |
| 最近有哪些公告？ | 增加新近文件權重，不強制日期區間 |
| 目前還有哪些有效的制度？ | 保留歷史證據，由原文判斷有效性 |
| 比較上個月與本月公告 | 多區間不任意合成單一硬限制 |

```php
$rag = new PureRAG([
    // ... API 與資料庫設定
    'auto_time_scope' => true,
    'auto_time_timezone' => 'Asia/Taipei',
    'auto_outside_date_limit' => 3,
    'fuzzy_weight' => 0.5,
]);
$result = $rag->ask('本月有哪些獎勵案？');
print_r($result['time_scope']);
```

- 自動時間由 PHP 計算；本週以星期一開始，本月／今年等目前期間計算至今日，最近 N 天包含今日。不修改 PHP 全域時區。
- `current_time` 可由宿主在每次呼叫傳入，例如 `2026-12-18 10:00:00 +08:00`；`preferred_date_range`（含首尾）可覆蓋自然語言區間，`outside_date_limit` 可覆蓋跨期補充數。傳入 `auto_time_scope => false` 可停用，手動期間仍有效。
- 日期是**發文／建立日期的排序偏好**，不是事件日期的硬性證明。宿主應將原始公告發布日映射到 `created_at`，而不是修改日或匯入日。若12月公告表揚11月活動，仍屬於12月發布的公告。舊公告未必代表現在仍有效。
- SDK 的 `ask`、`getContext`、`search`、`searchByKeywords`、`extractEvidence` 回傳 `time_scope`，並保留 `date_priority`（排序時適用）。可讀取來源（auto/manual/inherited/none/disabled）、時間意圖、範圍、期內命中與候選數、跨期候選數、fallback。手動關鍵字 API 不重新解讀關鍵字文字；All 與直接萃取仍讀取供應文件而非按日期截斷。
- 當宿主設定伺服器端 `context_secret`、`context_key` 並提供前一輪簽署的 `conversation_context`，同一主題 REUSE/EXPAND 可繼承期間；切換期間須重新搜尋。跨日、資料／權限範圍變更、舊版或遭竄改 Context 不重用。Demo 仍採歷史訊息重新搜尋，不保存簽署證據狀態。
- Demo 顯示解析出的區間與候選數，手動日期留空即可；單篇新增文件可填原始發文日期，批次匯入仍使用資料庫建立日期（UTC）。時間語句目前以常見繁體中文與明確數字日期為主；日期不明確時不猜造單一期間。

### Math.6 — 穩定性與安全性

本次只強化穩定性，不改動 SQLite 全表掃描、rank 記憶體保留結構、關鍵字評分、N-gram 模糊星圖或閱讀策略。

| 項目 | 預設與行為 |
| --- | --- |
| 時區 | `auto_time_timezone=Asia/Taipei`；日期時間統一轉換後比較。SQLite 新寫入使用明確 UTC offset；舊無時區時間以 `sqlite_naive_timezone=UTC` 解讀，外部 provider 無時區時間以自動時區解讀。日期（YYYY-MM-DD）保持原日。 |
| 容量快取 | `adaptive_capacity_ttl=30` 秒，僅同一 SDK 實例內成功的容量結果；設 0 停用。精確相同的 token 測量在單次操作內快取，最終 Prompt 仍重新測量。失敗時 stats / trace 提供失敗類型。 |
| 最終容量不足 | 優先依原有排除順序移除低優先證據、重新測量並同步引用與簽署狀態；回傳 `adaptive_stats.final_budget_dropped_ids`、`incomplete_evidence`。若問題與歷史本身仍放不下，明確失敗，不默默生成超限回答。 |
| 截斷回答 | `ask()` 增加 `answer_truncated`、`error_code`。已有部分答案可保留；未閉合的思考區塊或空答案回傳空字串及錯誤碼，不丟失檢索來源。呼叫端應檢查旗標，不將截斷或空答案視為完整結果。 |
| 簽署狀態 | `context_ttl_seconds=3600` 秒，簽章包含 `issued_at`，REUSE 不延長期限；逾期、未簽署或舊版狀態不重用。仍須使用伺服器提供的 context key / secret 做權限與資料版本隔離。 |
| HTTP | `http_response_max_bytes=16777216`（16 MiB），接收時限制大小；`http_retries=0` 預設不重試，最多可設定 2 次，僅 429/502/503/504 適用退避並受總 timeout 限制。Trace 顯示 HTTP 狀態、cURL 錯誤碼、嘗試次數與安全的錯誤分類，不記錄上游原始錯誤訊息或金鑰。自訂 transport 需自行提供大小限制和重試。 |

既有資料庫不執行遷移或批次改寫。如果舊系統以台灣時間而不是 UTC 寫入無時區 SQLite 時間，需設定 `sqlite_naive_timezone => 'Asia/Taipei'`；若混用了兩種無時區格式，宿主須先確認歷史資料的實際時區。請勿把匯入時間當作原始發文時間。新增資料拒絕無效日期時間；既有無效日期視為未知。

### 自適應閱讀 / Adaptive mode

既有預設 `deep` 不變。使用支援原生 tokenizer API 的 llama.cpp 時，可在 SDK 設定中啟用：

```php
$rag = new PureRAG([
    'base_url' => 'http://127.0.0.1:8080/v1',
    'model' => 'your-model-name',
    'reading_mode' => 'adaptive',
    'adaptive_context_tokens' => 0, // 自動偵測單一 Slot；正數為容量上限
    'adaptive_answer_tokens' => 2048, // 管理員最低預留；複雜題目策略目標 4096
    'adaptive_pipeline' => true,
    'constellation_enabled' => true,
    'constellation_full_corpus' => false, // 自訂 provider 需明確 opt-in 才以 [] 取得全部授權文章
    'adaptive_safety_tokens' => 512,
    'adaptive_select_all_below' => 10,
    'adaptive_min_per_source' => 3,
]);
```

- 少量命中直接保留合格候選（精確品項至多 3 篇，一般 1–9 篇）；其餘由 LLM 語意挑選，先擴散星圖，再依來源補入合格候選。精確查詢須符合對象或確認的品項識別碼。日期限制仍有效。
- 自訂 provider 或 documents 可提供 `source_group`（例如 `internal`、`external`），每組預設目標保留三篇；不足時只補現有合格候選，精確查詢與選文失敗時限制補入。未指定時視為單一來源 `default`。來源補選可超出原候選上限；設定 0 可停用對應保障。文件 ID 必須全域唯一，宿主應先完成 ACL 過濾。
- 容量來自同一 API 服務的 `/props`、`/slots`，以 `/apply-template`、`/tokenize` 計算完整 Prompt。生成上限 = 單一 Slot 容量 − 實際 Prompt tokens − 安全預留。若無法取得原生容量或初始 tokenizer 資訊，回退既有字元預算的深度閱讀並標記 fallback；並非所有 OpenAI 相容服務都支援這些原生端點。
- `adaptive_stats` 提供原始與最終 Prompt tokens、全文／萃取數、生成上限及截斷診斷；`candidate_selection` 提供少量全選與補選診斷。

不需要變更 SQLite 結構或重建 Metadata。SDK 預設 Deep，Web Demo 預設 Adaptive。


### alpha.11：Adaptive Policy Pipeline

- **Focused Keywords：** 僅在 adaptive 的自動關鍵字流程精簡核心詞（一般 3、複雜 6），降低通用意圖詞影響；保留原雙層關鍵字 API、手動關鍵字與非 adaptive 模式。暫不新增拼字容錯。
- **Adaptive Selection：** 精確查詢、一般與廣泛問題採不同策略；格式錯誤時限制回退數量（3/6/12），正常語意選文不依純文字分數硬砍。
- **Adaptive Constellation：** 使用授權文件標籤建立有限共享標籤圖，語意選文後定向擴散（2/4/8 篇上限，亦受總量與比例約束），排除所有已選 ID，專有品項需符合對象或品項碼。documents / SQLite 使用本次供應的資料；provider 預設只擴散其回傳集合，若可安全提供完整 ACL 語料，啟用 constellation_full_corpus 以 provider([]) 回傳。資料池超限（4000 篇或估計 16 MiB）停用擴散，不影響文字排名。
- **Adaptive Reading：** 優先保留核心全文；同級以較長者優先萃取，避免對短補充文件過早呼叫 LLM。
- **Adaptive Answering：** 依問題類型調整回答詳盡度與生成預留（2048/3072/4096 的目標，不低於管理員明確設定，受容量限制）；歷史公告不直接證明目前狀態。
- **Diagnostics：** evidence_accounting 區分語意排除、範圍排除、容量遺漏及讀取失敗；constellation 與 document_priorities 說明擴散與閱讀優先級。原有回傳欄位保留。
- **相容性：** PHP 8.5 為開發目標，不混入 DokuWiki PHP 7.0 的專用 hydrate、ACL 或資料源命名。原預設 deep 不變。adaptive_pipeline=false 可比較 alpha.10 策略（預設生成預留恢復 4096）；不需資料庫遷移。


### 給 AI Coding Agent

**[PureRAG.php](PureRAG.php) 本身包含完整的 AI / LLM INTEGRATION & MAINTENANCE GUIDE。**

直接把此檔案與現有程式交給 AI，即可依內嵌指南整合 API、資料來源、對話證據重用、日期查詢、錯誤處理及安全機制。詳細參數及方法以原始碼內嵌文件為準。

alpha.11 保留既有公開方法與資料庫結構，無需重新入庫；舊版簽署的 Context 快取需重新檢索，自訂 provider 應以 OR 語意處理兩組關鍵字聯集。

## 線上測試 / Live Demo

**[Try PureRAG Web Demo](https://test2.ddmmbb.org/test/rag/PureRAG-2.php)**

填入自己的 OpenAI-compatible API URL、API Key 與模型，即可建檔、檢索、問答、調整權重並觀察 Debug Trace。API 設定不持久保存，測試知識庫依 Session 隔離。遠端 Demo 的 localhost 指向 Demo 伺服器，而非使用者電腦。請勿上傳機密資料，API Key 會由 Demo 伺服器轉送至指定服務。

本機測試：下載 [demo.php](demo.php) 與 [PureRAG.php](PureRAG.php) 至同一目錄，執行：

```bash
php -S 127.0.0.1:8000
```

開啟 http://127.0.0.1:8000/demo.php。Demo 預設適用本機或可信任環境；公開部署需設定 `PURERAG_DEMO_PUBLIC=1` 與 `PURERAG_DEMO_ALLOWED_URLS` 的可信 HTTPS API 允許清單，另設網路出口、流量及容量限制以防 SSRF 和濫用。不要將資料庫或金鑰置於公開目錄。

## 開發狀態與授權 / Development & License

目前為 Alpha 版本。alpha.9 已有 42 項模擬 transport 測試，可執行 `php PureRAG-alpha9-tests.php`；另保留 [原有測試](tests/) 及 [舊版應用程式說明](README-legacy.md)。alpha.10 新增 `php PureRAG-alpha10-tests.php`，涵蓋模擬原生 tokenizer、少量全選、跨候選上限補選、容量控制與超長文合併。alpha.11 新增 `php PureRAG-alpha11-tests.php` 測試自適應策略、精確查詢、圖譜擴散、閱讀順序及證據計數。Math.5 新增 `php tests/auto-time-test.php`：測試相對時間、民國日期、跨年／閏年、手動優先、跨期候選、兩層關鍵字、對話簽署、各閱讀模式與時區。Math.6 新增 `php tests/stability-test.php` 和 `php tests/http-test.php`，分別涵蓋時區、截斷、簽章、容量與原生本機 HTTP 容錯。原生 HTTP 測試需 PHP CLI、cURL、proc_open。模擬測試不代表真實模型的召回率或答案品質保證。

本專案採用 [MIT License](LICENSE)，歡迎使用、修改與分享，也歡迎透過 [GitHub Issues](https://github.com/ddmmbb-2/Pure-PHP-RAG-Engine/issues) 提供實測案例及建議。
