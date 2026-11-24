# 都更大全 WordPress 外掛（`plugin/ur-laws/`）

規格見 [../docs/架構與功能規格.md](../docs/架構與功能規格.md)。

## 目前進度

| 里程碑 | 狀態 |
| --- | --- |
| M1 外掛骨架：啟動、建表、權限與角色、設定頁、後台選單、修改紀錄、`/status`、`/whitelist` | ✅ 完成（2026-11-23） |
| M2 匯入：資料包、匯入程式、上傳金鑰、匯入頁、tools 法務部解析、民國日期解析、每週 Actions | ✅ 完成（2026-11-24） |
| 下一步 | M3 歷史版本 |
| M3 歷史版本 | |
| M4 後台編輯 | |
| M5 前台與 API | |
| M6 實測與部署 | |

後台的「法規」「待辦」「解釋函」「條號對照」目前是說明頁，標明會在哪個里程碑完成。

## 安裝

把 `plugin/ur-laws/` 整個資料夾放到 `wp-content/plugins/ur-laws/`，在「外掛」頁啟用。

- 需求：WordPress 6.0 以上、PHP 7.4 以上。不依賴 Composer。
- 啟用時建立 8 張資料表（`wp_ur_laws_*`）、兩個角色（法規編輯、資料上傳）、預設設定。
- **停用不刪資料**。刪除外掛時，只有在「設定 → 進階」勾選了「刪除外掛時同時刪除所有資料」才會刪。

## 權限

| 權限 | 誰有 | 能做什麼 |
| --- | --- | --- |
| `ur_laws_edit` | 管理員、「法規編輯（都更大全）」角色 | 看後台、核對、編輯 |
| `ur_laws_manage` | 管理員 | 設定、匯入、還原 |
| `ur_laws_upload` | 管理員、「資料上傳」角色 | 只能呼叫上傳資料包的 API |

## 本機測試站（開發用）

在雲端開發環境用 MariaDB、Composer 安裝的 WordPress 與 WP-CLI 架測試站，外掛以符號連結掛進去：

```bash
mysqld_safe &
composer require johnpbloch/wordpress-core wp-cli/wp-cli-bundle
php vendor/wp-cli/wp-cli/php/boot-fs.php --path=wordpress core install ...
ln -s /path/to/ur-laws/plugin/ur-laws wordpress/wp-content/plugins/ur-laws
php vendor/wp-cli/wp-cli/php/boot-fs.php --path=wordpress plugin activate ur-laws
php -S 127.0.0.1:8765 -t wordpress
```

M1 驗證過的項目（WordPress 6.9.12 與 **7.1.5（正式站版本）**、PHP 8.3、MariaDB 10.11）：

- 啟用後 8 張表、2 個角色、管理員 3 個權限都建立；重跑建表不報錯
- 設定經驗證才寫入：數字限制範圍、無效 pcode 剔除並提示、無效 Email 保留原值並提示、缺欄位不會清空既有值
- 設定被外部改壞時，讀取仍會轉成正確型別，網站不會出錯
- 每次改設定都寫入修改紀錄（誰、何時、改前改後）
- 停用再啟用，設定與紀錄都保留
- `/wp-json/ur-laws/v1/whitelist` 匿名可讀；`/status` 匿名回 401、管理員回 200
- 瀏覽器實測：8 個後台頁面與 5 個設定分頁都正常，表單儲存成功並顯示訊息，無 JavaScript 錯誤

尚未驗證：MySQL 5.7（正式站）實機測試，測試站用的是 MariaDB 10.11；中文全文搜尋（ngram）只有 MySQL 有，M5 要兩種都測。

![總覽](../docs/screenshots/01-總覽.png)

## M2 驗證過的項目（2026-11-24，WordPress 7.1.5、MariaDB 10.11 設成 MySQL 5.7 的 sql_mode）

- 單元測試 74 項：民國日期（含斷行、無「民國」字樣、115.6.30 寫法、不存在的日期）、條號（含「第五條之一」）、
  沿革切分、施行日推算（中央法規標準法 §13、施行日期由行政院定之、分別施行）、授權依據抽取
- 真實法務部資料（2026-11-13）：30 部法規、725 條、35 個章節全部匯入，數量與來源一致；30 部公布日推算都與異動日一致
- 錯誤金鑰回 401；試算不留任何資料；重複上傳同一包被認出；只上傳有變的法規（網站已是相同版本時不產生資料包）
- 法規修正：新版本成為現行版、舊版迄日自動設為新版施行日前一天、**人工核對過的日期不被覆寫**、待辦自動更新
- 同一版本內容被竄改：整包拒收，**同包已處理的其他法規也回滾**（InnoDB 交易），失敗寫進匯入紀錄
- 後台匯入頁瀏覽器實測：上傳試算、產生金鑰（只顯示一次）、撤銷
- 工作流程的指令實際從法務部下載並執行一次

尚未驗證：GitHub Actions 實際在 GitHub 上執行（需要你設定 Secret 與 Variable）；WP Fastest Cache 清快取（測試站沒有裝）。

![匯入](../docs/screenshots/05-匯入.png)
