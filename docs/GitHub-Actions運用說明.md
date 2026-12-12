# GitHub Actions 運用說明

這份文件說明本 repo 的 GitHub Actions：各自做什麼、怎麼設定、怎麼手動執行、出問題怎麼查。也整理了可以搬到其他專案的做法。

最後更新：2026-12-05（外掛 0.1.3）

---

## 一、總覽

| 名稱（Actions 頁顯示） | 檔案 | 觸發 | 用途 | 需要設定 |
|---|---|---|---|---|
| 法務部每週匯入 | `.github/workflows/moj-weekly.yml` | 每週六 10:17（台灣時間），或手動 | 下載法務部法規，只把有變動的法規打成資料包，上傳到 WordPress 網站 | Secret `UR_LAWS_KEY`、Variable `UR_LAWS_SITE` |
| 臺北市歷史版本補齊 | `.github/workflows/history-backfill.yml` | 只能手動 | 從臺北市法規查詢系統補中央法規的歷史版本，上傳到網站 | 同上 |
| 打包外掛 | `.github/workflows/package-plugin.yml` | 只能手動 | 把 `plugin/ur-laws` 打包成 zip，建立或更新 GitHub Release；網站的線上更新就是讀這裡 | 不用 |
| 更新法規資料 | `.github/workflows/update-laws.yml` | 每月 2 日 11:17（台灣時間），或手動 | Python 版：更新 `data/*.json`（給 ur-promoter-app 用），有修正就開 PR 給人審 | 開 PR 權限（見下方） |

前三個屬於 **WordPress 外掛「都更大全」**，最後一個屬於 **Python JSON 資料（app 用）**。兩套並存，互不影響，見 README。

### 資料怎麼流

```
法務部開放資料 (law.moj.gov.tw/api)
   │  每週六「法務部每週匯入」
   ▼
GitHub Actions：下載 → 比對網站現況 → 只打包有變動的法規 → 上傳
   │  HTTPS + X-UR-Laws-Key
   ▼
WordPress 網站 /wp-json/ur-laws/v1/bundle  ──→  資料表（交易寫入，失敗整包回復）

臺北市法規查詢系統 (laws.gov.taipei)
   │  手動「臺北市歷史版本補齊」
   ▼
GitHub Actions：讀歷次版本 → 只補比網站現行版更舊、且網站上還沒有的 → 上傳（merge: versions_only）

plugin/ur-laws 原始碼
   │  手動「打包外掛」
   ▼
GitHub Release v{版本}（附 ur-laws-{版本}.zip）
   │  網站每 12 小時查 api.github.com/repos/Chienfu168/ur-laws/releases/latest
   ▼
WordPress 後台「外掛」頁顯示「有新版本」→ 一鍵更新
```

---

## 二、第一次設定（裝好外掛之後做一次）

1. **在網站產生上傳金鑰**：WordPress 後台「都更大全 → 匯入 → 上傳金鑰」→ 產生。金鑰只顯示一次，先複製起來。
   - 用金鑰而不是「應用程式密碼」，因為 Wordfence 預設停用應用程式密碼。
   - 金鑰只能上傳資料包與讀取雜湊清單（`/bundle`、`/hashes`），不能登入後台。網站只存金鑰的雜湊。外洩時在同一頁撤銷舊金鑰、產生新的。
2. **在 GitHub 設定**：repo → Settings → Secrets and variables → Actions
   - **Secrets** 分頁 → New repository secret：名稱 `UR_LAWS_KEY`，值貼上金鑰。
   - **Variables** 分頁 → New repository variable：名稱 `UR_LAWS_SITE`，值是網站網址，例如 `https://www.ur-promoter.com`（不要結尾斜線）。
3. **第一次匯入**：Actions → 法務部每週匯入 → Run workflow（不勾任何選項）→ 約 1～2 分鐘。完成後網站「都更大全」總覽會有法規數量與來源資料日期。
4. **補歷史版本**（可選，建議做）：Actions → 臺北市歷史版本補齊 → 先保留勾選「只試算」跑一次看報告 → 沒問題再取消勾選跑一次。

> 沒設定 Secret 或 Variable 時，兩個匯入 workflow 會顯示黃色警告「尚未設定…本次略過」，並以成功結束，不會每週寄失敗通知。

「更新法規資料」要開 PR 的話，需要在 Settings → Actions → General 勾選「Allow GitHub Actions to create and approve pull requests」。

---

## 三、各 workflow 詳細

### 1. 法務部每週匯入（moj-weekly.yml）

**時間**：`cron: "17 2 * * 6"` = 每週六 02:17 UTC = 台灣 10:17。法務部每週五更新資料，所以排在隔天。用 17 分而不是整點，因為 GitHub 整點排程常塞車延遲。

**手動執行的選項**

| 選項 | 預設 | 說明 |
|---|---|---|
| 只試算，不暫存到網站 | 不勾 | 勾了：網站會完整檢查資料包並回報「會新增／更新什麼」，但不暫存、不寫入 |
| 只處理這幾部 | 空白 | pcode 逗號分隔，例如 `D0070008,D0070010`；空白＝網站收錄清單全部。不在收錄清單的會略過並提示 |
| 不比對網站現況，全部重送 | 不勾 | 勾了：不管網站上有沒有，白名單內全部重送。網站資料疑似壞掉、要重建時用 |

**步驟**

1. 檢查設定：沒有 `UR_LAWS_SITE`／`UR_LAWS_KEY` 就略過。
2. 單元測試：`php tools/bin/ur-laws test`（87 項，失敗就停，不會把錯的資料送上去）。
3. 下載法務部資料：`ChLaw.json.zip`、`ChOrder.json.zip`。
4. 產生資料包：從網站讀收錄白名單（`/wp-json/ur-laws/v1/whitelist`）與各法規的內容雜湊（`/hashes`），只打包有變動的。每包最大 2 MB，法律排在命令前面。
5. 上傳到網站（沒有變動就跳過這步）。外掛 0.2.0 起，網站收到後**先暫存、不寫入**，並寄信提醒；管理員到後台「都更大全 → 匯入 → 待確認的更新」看試算結果，勾選要的法規後按「確認匯入」才寫入。
6. 保存原始資料與資料包：放在該次執行頁面下方的 Artifacts，保留 90 天。

**看結果**：點進該次執行 → 「上傳到網站」步驟的紀錄，會列出每一包新增、更新幾部法規、幾個版本，以及警告，結果是 `pending`（已暫存，等網站後台確認匯入）。到網站確認匯入後，「都更大全 → 總覽」的「上次成功匯入」「來源資料日期」才會更新。

**收錄哪些法規**：網站「都更大全 → 設定 → 收錄」依分類勾選。沒勾的不會送；送來但沒確認匯入的，下週會再送一次。

**常見警告**：`D0070189 的授權依據 預算法 T0020001 不在收錄範圍`——正常，預算法不屬都更法規，不收。

### 2. 臺北市歷史版本補齊（history-backfill.yml）

法務部資料**只有現行版本**。臺北市法規查詢系統（laws.gov.taipei）有中央法規的歷次版本全文，這個 workflow 從那裡補。

**手動執行的選項**

| 選項 | 預設 | 說明 |
|---|---|---|
| 只補這些法規 | 空白 | pcode 逗號分隔，例如 `D0070008,D0070001`；空白表示 `data/codes.csv` 裡有臺北市代碼（FL…）的全部法規 |
| 只試算，不寫入網站 | **勾選** | 預設只試算，避免誤寫。確認報告後再取消勾選執行 |

**安全設計**

- 先比對臺北市的現行版與法務部的現行版，**不一致就不補那部法規**（避免兩個來源對不起來）。比對時忽略全形／半形括號等差異。
- 只補「比網站現行版更舊、且網站上還沒有」的版本；資料包標記 `merge: versions_only`，**不會動到現行版**。
- 可以重複執行，已經有的版本不會重複寫入。
- 每個請求間隔 2 秒（`--delay 2`），對臺北市主機友善；不抓 robots.txt 禁止的 LawExport、LawPrint。
- 1970-08-31 以前的版本不套用「自公布日起算第三日施行」（中央法規標準法 §13 公布前）。

**2026-12 試算結果**：10 包、56 個版本（D0070008 12、D0070001 11、D0070025 6、D0070027 6、D0070028 6、D0070010 5、D0070024 3、D0070249 3、J0040041 3、D0070026 1）；16 部現行版與法務部全部一致。實際寫入後，網站「版本總數」會從 30 增加到約 86。

**授權**：臺北市法規資料依「政府網站資料開放宣告」使用，須註明出處；外掛設定的「資料出處」已包含，請勿刪除。

### 3. 打包外掛（package-plugin.yml）

**什麼時候跑**：外掛程式改好、合併到 main 之後。

**步驟**

1. 所有 PHP 檔語法檢查（`php -l`）＋單元測試。
2. 從 `plugin/ur-laws/ur-laws.php` 的 `Version:` 讀版本號，打包成 `ur-laws-{版本}.zip`（zip 裡最上層資料夾是 `ur-laws/`，WordPress 才會當成同一個外掛覆蓋更新）。
3. 建立 Release `v{版本}`；同一版本已有 Release 時只替換附檔（修正後重打包用），不會產生重複 Release。
4. 執行頁面的 Summary 會有下載連結。

**下載位置**：repo 首頁右側 Releases，或 https://github.com/Chienfu168/ur-laws/releases

**發新版的完整流程**

1. 改程式，**同時改兩個地方的版本號**：`ur-laws.php` 標頭的 `Version:` 與 `define( 'UR_LAWS_VERSION', … )`。
2. 合併到 main。
3. Actions → 打包外掛 → Run workflow（分支選 main）。
4. 網站端：最晚 12 小時內「外掛」頁出現「有新版本」；想馬上看到，到「控制台 → 更新」按「再次檢查」（0.1.3 起會一併清掉外掛的版本快取）。

**網站端的線上更新怎麼運作**（`plugin/ur-laws/includes/Updater.php`）

- 外掛標頭有 `Update URI: https://github.com/Chienfu168/ur-laws`，WordPress 不會拿 wordpress.org 上同名外掛來覆蓋。
- 用 `update_plugins_github.com` filter 提供新版本資訊；另外在 `site_transient_update_plugins` 補一次，因為 WordPress 要先成功連上 wordpress.org 才會處理 Update URI。
- 查詢結果快取 12 小時（查不到時快取 1 小時）。存在 site transient `ur_laws_update_info`。
- 清快取的方法：「控制台 → 更新」按「再次檢查」（0.1.3 起）；或「都更大全 → 設定 → 進階」把「從 GitHub 檢查新版本」取消勾選儲存、再勾回儲存；或更新完成後自動清除。
- 「設定 → 進階」那一行會顯示「目前安裝 x.y.z；GitHub 最新 x.y.z」，可以用來判斷問題。

**經驗**：0.1.1 → 0.1.2 時，網站在 0.1.2 打包前就查過，記住「最新是 0.1.1」，所以 12 小時內都不顯示更新（外掛列還是會有「檢視詳細資料」，代表更新機制有在運作）。0.1.3 加上「再次檢查會清快取」解決。

### 4. 更新法規資料（update-laws.yml，Python）

- 每月 2 日 03:17 UTC 執行，下載法務部資料，依 `laws.json` 篩出收錄的法規，寫成 `data/*.json`。
- 法規檔有變動 → 推到 `laws/update` 分支並開（或更新）PR，PR 內文是 `data/review.md`（需要人工確認的項目，例如分別施行的條文）。
- `data/index.json`、`review.md` 每月都會因資料日期變動，不算修正，不會因此開 PR。
- 推到 `ccr-*` 分支時直接把結果提交回該分支，用來測試從 GitHub 機房抓得到資料。
- 施行日規則與外掛一致：「自公布日施行」＝公布日起算第三日（公布日 +2 天），1970-08-31 以前不適用。

---

## 四、共用的設計

| 做法 | 用在哪 | 為什麼 |
|---|---|---|
| `concurrency: group: moj-import`，`cancel-in-progress: false` | 每週匯入、歷史補齊 | 兩個同時寫網站會互相干擾；後來的排隊等，不取消前一個 |
| 「檢查設定」步驟，其餘步驟 `if: steps.cfg.outputs.ready == 'true'` | 每週匯入、歷史補齊 | 沒設定時以警告結束，不會每週寄失敗信 |
| 先跑單元測試再上傳 | 全部 | 程式壞掉時不會把錯誤資料送上網站 |
| 試算（dry run） | 匯入類 | 網站完整驗證但不寫入，先看會改什麼 |
| 網站端整包交易寫入 | 外掛 | 一包裡任何一部失敗，整包回復，不會只寫一半 |
| 內容雜湊（SHA-256）比對 | 每週匯入 | 只送有變動的法規，資料包小，主機負擔小 |
| Artifacts 保存 90 天 | 匯入類 | 出問題時可以下載當次的原始資料與資料包重現 |
| `permissions: contents: read` | 匯入類 | 匯入不需要改 repo，權限給最小 |
| 排程分鐘用 17 | 排程類 | 避開整點塞車 |
| Release 由 workflow 建立 | 打包外掛 | 版本號、檔名、zip 結構固定，不靠手動 |

---

## 五、出問題怎麼查

| 狀況 | 看哪裡／怎麼處理 |
|---|---|
| 黃色警告「尚未設定…本次略過」 | 依「二、第一次設定」設定 Secret 與 Variable |
| 上傳失敗 401／403 | 金鑰錯誤或已撤銷 → 網站產生新金鑰，更新 GitHub Secret `UR_LAWS_KEY`。也檢查 Wordfence 是否封鎖 GitHub 機房 IP（Wordfence → Tools → Live Traffic） |
| 上傳失敗 413 | 資料包超過主機上限 → 「都更大全 → 設定 → 匯入與 API」看 `upload_max_filesize`、`post_max_size` |
| 上傳失敗 5xx 或逾時 | 主機記憶體或執行時間不足；外掛已在匯入時提高記憶體上限，仍失敗時請主機商調高 PHP memory_limit |
| 網站總覽很久沒更新、收到「超過 N 天沒匯入」信 | Actions 頁看「法務部每週匯入」最近幾次是否失敗；GitHub 會在 repo 60 天沒有活動時停用排程，到 Actions 頁重新啟用 |
| 歷史補齊報告某部法規「現行版不一致」 | 臺北市尚未更新到最新版，等幾天再跑；不影響其他法規 |
| 網站沒顯示外掛新版本 | 見「3. 打包外掛」的清快取方法；「設定 → 進階」顯示「查不到」表示主機連不到 api.github.com |
| 單元測試失敗 | 程式有問題，修好再跑；這時不會上傳任何東西 |

**看紀錄**：Actions → 點 workflow → 點某一次執行 → 點 job → 展開步驟。紀錄保留 90 天。

---

## 六、搬到其他專案參考

想在其他專案做「GitHub Actions 定期抓資料 → 推到 WordPress」：

1. WordPress 外掛開一個 REST 端點收 JSON，用自訂 header 帶金鑰驗證（例如 `X-UR-Laws-Key`），金鑰在後台產生、只存 HMAC 雜湊、可撤銷。
2. 端點另外提供「現有資料的雜湊清單」，Actions 端比對後只送有變動的。
3. 寫入用資料庫交易，失敗整包回復；支援試算模式。
4. workflow 套用「四、共用的設計」：設定檢查、測試先行、concurrency、Artifacts、最小權限。
5. 外掛要能線上更新：標頭加 `Update URI`，用 Release 附檔當更新來源，快取查詢結果，並在「再次檢查」時清快取。
