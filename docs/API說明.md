# 都更大全 API 說明（給都更試算、AI 助理串接）

網址：`https://www.fudawang.com/wp-json/ur-laws/v1/…`。公開查詢不需要登入（可在後台「設定 → 匯入與 API」關閉）。

## 引用規則（重要）

- 每個條文回應都有 `version.reviewed`。**`false` 表示施行日是程式推算、尚未人工核對**，引用時請保留這個提示，不要寫成確定值。
- 每個回應都附 `attribution`（資料出處）與 `disclaimer`（免責聲明）。臺北市法規查詢系統的開放授權要求註明出處，請一併顯示。
- 解釋函的 `caution` 不為空時，代表它解釋的條文後來修正或刪除了，請把提醒一起顯示。系統只提醒，不判定失效。
- 連結請用回應裡的 `url`（本站）或 `official_url`（全國法規資料庫），不要自己組網址。

## 端點

### `GET /article/{pcode}/{條號}` — 一條條文

| 參數 | 說明 |
| --- | --- |
| `{條號}` | `65`、`22-1` |
| `date`（選填） | `2018-01-01`：回傳那一天適用的版本。不給就是現行版 |

```json
{
  "key": "D0070008", "title": "都市更新條例", "no": "22", "label": "第 22 條",
  "content": "實施者擬定或變更都市更新事業計畫報核時……",
  "date": "2018-01-01", "is_current": false,
  "effective_from": null, "not_yet_effective_on_date": false,
  "version": { "version_key": "20100512", "source": "taipei", "promulgated": "2010-05-12",
               "valid_from": "2010-05-14", "valid_to": "2019-01-31", "reviewed": false, "note": "" },
  "url": "https://www.fudawang.com/laws/D0070008/@20100512/22/",
  "official_url": "https://law.moj.gov.tw/LawClass/LawAll.aspx?pcode=D0070008",
  "children": [], "interpretations": [],
  "attribution": "…", "disclaimer": "…"
}
```

- 現行版才會附 `children`（依本條訂定的子法）與 `interpretations`（解釋函，含 `caution`）。
- 日期早於收錄的最早版本：HTTP 404，`code` 為 `ur_laws_not_collected`，`data.earliest_start` 是最早收錄版本的施行日。
- 條號不存在：HTTP 404 `ur_laws_not_found`。

### `GET /doc/{pcode}` — 一部法規

名稱、位階、狀態、`versions`（由新到舊，每版含施行起迄與 `reviewed`）、`authorized_by`（授權依據）、`children`（依本法訂定的法規）。

### `GET /docs` — 法規列表

可加 `level=law` 或 `level=order`。

### `GET /search?q=` — 搜尋現行條文

多個關鍵字以空白分隔，條文需全部包含。最多 50 筆，每筆含 `key`、`no`、`label`、`excerpt`、`url`。

## 前台網址

| 網址 | 內容 |
| --- | --- |
| `/laws/` | 法規列表 |
| `/laws/D0070008/` | 現行版全文 |
| `/laws/D0070008/?date=2018-01-01` | 那一天適用的版本 |
| `/laws/D0070008/@20100512/` | 指定版本 |
| `/laws/D0070008/65/` | 現行第 65 條（本條沿革、子法、解釋函） |
| `/laws/search/?q=容積獎勵` | 搜尋 |

## 短代碼（放在 WordPress 一般頁面或文章裡）

| 短代碼 | 效果 |
| --- | --- |
| `[ur_laws_page]` | **完整「都更法規」頁**：說明、搜尋框（結果顯示在同一頁，附條文摘要）、分組清單（每部附最新修正日期與條數）、資料來源與收錄範圍說明。夾在 `[ur_laws_page]…[/ur_laws_page]` 中間的內容顯示在最下方，可放延伸閱讀連結。屬性：`title`、`intro`、`level`、`abolished="no"`、`notes="no"` |
| `[ur_laws_list]` | 法規清單（法律、法規命令、已廢止）加搜尋框 |
| `[ur_laws_list level="law" search="no" abolished="no"]` | 只列法律、不顯示搜尋框、不列已廢止 |
| `[ur_laws_doc key="D0070008"]` | 一部法規的現行全文（附章節目錄；`toc="no"` 不顯示目錄） |
| `[ur_laws_article key="D0070008" no="65"]` | 引用一條現行條文（可加 `date="2018-01-01"` 引用當時的條文） |
| `[ur_laws_search]` | 只有搜尋框 |
