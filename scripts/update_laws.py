#!/usr/bin/env python3
"""
下載全國法規資料庫的開放資料，篩出收錄清單（laws.json）裡的法規，
每部法規輸出一個正規化的 JSON 檔到 data/。

資料來源：全國法規資料庫 OpenAPI（https://law.moj.gov.tw/api/swagger）
  中文法規（法律）：https://law.moj.gov.tw/api/ch/law/json   約 6MB ZIP、26MB JSON
  中文命令        ：https://law.moj.gov.tw/api/ch/order/json 約 26MB ZIP、113MB JSON
授權：政府資料開放授權條款第 1 版；法律與命令依著作權法第 9 條不得為著作權標的。

為什麼不用 data.gov.tw 登記的 sendlaw.moj.gov.tw：從國外機房連線會在 TLS 交握時被重置
（2026-11 實測），law.moj.gov.tw 的 OpenAPI 則正常。兩者內容相同。

輸出檔刻意不放任何每次都會變的欄位（下載時間等），這樣只有法規真的修正時 git 才會有差異，
每月的自動更新也才不會每次都開一個空的 PR。下載時間與資料日期放在 data/index.json。

index.json 每部法規附 group（laws.json 的分類，後台勾選更新用）與 hash（該法規 JSON 內容的指紋，
內容沒變 hash 就不變），使用端不必下載全部檔案就知道哪幾部有變。

用法：
  python scripts/update_laws.py                 # 從網路下載
  python scripts/update_laws.py --cache DIR      # 用已下載的 ZIP（測試或離線用）
  python scripts/update_laws.py --reindex        # 不下載，只依 data/*.json 與 laws.json 重算 index 的 group、hash
"""
import argparse
import hashlib
import io
import json
import os
import re
import sys
import urllib.request
import zipfile
from datetime import datetime, timezone

SOURCES = {
    'law':   ('https://law.moj.gov.tw/api/ch/law/json', 'ChLaw.json'),
    'order': ('https://law.moj.gov.tw/api/ch/order/json', 'ChOrder.json'),
}

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))

# ---------------------------------------------------------------- 民國國字日期

_DIGITS = {'〇': 0, '零': 0, '○': 0, '一': 1, '二': 2, '三': 3, '四': 4, '五': 5, '六': 6, '七': 7, '八': 8, '九': 9}


def cn_number(s: str) -> int:
    """國字數字轉整數，支援到「百」：八十七、一百零八、一百十三、二十、十一、三十一。不認得回 -1。"""
    if not s:
        return -1
    total, cur = 0, 0
    for ch in s:
        if ch in _DIGITS:
            cur = _DIGITS[ch]
        elif ch == '十':
            total += (cur or 1) * 10
            cur = 0
        elif ch == '百':
            total += (cur or 1) * 100
            cur = 0
        else:
            return -1
    return total + cur


_ROC_DATE = re.compile(r'中華民國([〇零○一二三四五六七八九十百]+)年([〇零○一二三四五六七八九十]+)月([〇零○一二三四五六七八九十]+)日')


def roc_date(text: str):
    """在文字裡找第一個「中華民國○年○月○日」，轉成 YYYY-MM-DD；找不到或不合理回 None。"""
    m = _ROC_DATE.search(text or '')
    if not m:
        return None
    y, mo, d = (cn_number(g) for g in m.groups())
    if y <= 0 or not 1 <= mo <= 12 or not 1 <= d <= 31:
        return None
    try:
        return datetime(y + 1911, mo, d).strftime('%Y-%m-%d')
    except ValueError:
        return None


# ---------------------------------------------------------------- 沿革與施行

def _flat(text: str) -> str:
    """把資料裡為了排版而折的行接回來（折行處常夾著空白）。"""
    return re.sub(r'\s*\r?\n\s*', '', text or '').strip()


def parse_histories(raw: str) -> list:
    """沿革內容「1.中華民國…\\r\\n  …」切成一筆一筆，每筆帶西元日期；日期解析不出來的標 needs_review。"""
    items = []
    for m in re.finditer(r'(?:^|\n)\s*(\d+)\.\s*(.*?)(?=\n\s*\d+\.|\Z)', (raw or '').replace('\r\n', '\n'), re.S):
        text = _flat(m.group(2))
        date = roc_date(text)
        items.append({'seq': int(m.group(1)), 'date': date, 'text': text, 'needs_review': date is None})
    return items


STANDARD_ACT_DATE = '1970-08-31'  # 中央法規標準法公布日


def add_days(iso: str, days: int) -> str:
    from datetime import date, timedelta
    return (date.fromisoformat(iso) + timedelta(days=days)).isoformat()


def resolve_effective(law: dict, histories: list, articles: list) -> dict:
    """
    判斷施行日期。資料的「生效日期」多半空白，空白通常代表自公布日施行，要看最後一條條文確認。
    部分條文分別施行的只寫在「生效內容」的自由文字裡，無法可靠解析，一律交人工審核。
    """
    eff = (law.get('LawEffectiveDate') or '').strip()
    note = _flat(law.get('LawEffectiveNote') or '')
    latest = next((h['date'] for h in reversed(histories) if h['date']), None)
    if eff:
        date = f'{eff[0:4]}-{eff[4:6]}-{eff[6:8]}' if re.fullmatch(r'\d{8}', eff) else None
        return {'date': date, 'basis': '資料的生效日期欄位', 'note': note, 'needs_review': date is None or bool(note)}
    last = next((a['content'] for a in reversed(articles) if a['type'] == 'article'), '')
    if note:
        return {'date': None, 'basis': '生效內容（自由文字，需人工判讀）', 'note': note, 'needs_review': True}
    # 法律用「公布」、命令用「發布」；施行日期指現行條文開始施行的日子，所以取最近一次。
    # 中央法規標準法第 13 條：「法規明定自公布或發布日施行者，自公布或發布之日起算至第三日起發生效力」，
    # 所以是公布日 +2 天（與 WordPress 外掛 plugin/ur-laws/includes/Support/MojHistory.php 一致）。
    # 該法 59 年 8 月 31 日公布，更早的版本不能套用，交人工審核。
    if re.search(r'自(公布|發布)(之)?日施行', last) and latest:
        if latest < STANDARD_ACT_DATE:
            return {'date': None, 'basis': f'最後一條「自公布／發布日施行」，但公布日 {latest} 早於中央法規標準法（1970-08-31），不能套用第三日規則', 'note': '', 'needs_review': True}
        # 「除第○條自○年○月○日施行外，自發布日施行」是分別施行，日期只適用其餘條文，交人工確認
        partial = bool(re.search(r'除.{0,80}施行.{0,10}外', _flat(last)))
        return {'date': add_days(latest, 2), 'basis': f'最後一條「自公布／發布日施行」：公布（發布）日 {latest} 起算第三日（中央法規標準法第 13 條）' + ('；另有分別施行的條文' if partial else ''), 'note': _flat(last)[:200] if partial else '', 'needs_review': partial}
    # 「施行日期由行政院定之」這類法規，沿革裡常寫著實際日期：
    #   「…行政院…令發布定自一百零七年八月一日施行」（母法）
    #   「…並自○○條例施行之日（一百零七年八月一日）施行」（子法）
    # 取最早一筆沿革裡的這個日期（法規最初的施行日）。
    for h in histories:
        m = re.search(r'(?:定自|施行之日（)(?:中華民國)?([〇零○一二三四五六七八九十百]+年[〇零○一二三四五六七八九十]+月[〇零○一二三四五六七八九十]+日)', h.get('text', ''))
        d = roc_date('中華民國' + m.group(1)) if m else None
        if d:
            return {'date': d, 'basis': '沿革記載的施行日期（行政院令或母法施行日）', 'note': '', 'needs_review': False}
    return {'date': None, 'basis': '無法自動判斷', 'note': _flat(last)[:200], 'needs_review': True}


# ---------------------------------------------------------------- 條文

def normalize_articles(raw: list) -> list:
    out = []
    for a in raw or []:
        content = (a.get('ArticleContent') or '').replace('\r\n', '\n').strip()
        if a.get('ArticleType') == 'C':
            out.append({'type': 'chapter', 'no': '', 'label': re.sub(r'\s+', ' ', content), 'content': ''})
            continue
        label = re.sub(r'\s+', ' ', (a.get('ArticleNo') or '').strip())
        m = re.search(r'第\s*([\d]+(?:-\d+)?)\s*條', label)
        out.append({'type': 'article', 'no': m.group(1) if m else '', 'label': label, 'content': content})
    return out


def normalize_law(law: dict, dataset: str) -> dict:
    pcode = re.search(r'pcode=(\w+)', law.get('LawURL') or '').group(1)
    articles = normalize_articles(law.get('LawArticles'))
    histories = parse_histories(law.get('LawHistories'))
    mod = (law.get('LawModifiedDate') or '').strip()
    return {
        'pcode': pcode,
        'name': law.get('LawName'),
        'level': law.get('LawLevel'),
        'dataset': dataset,
        'category': law.get('LawCategory'),
        'url': law.get('LawURL'),
        'english_name': law.get('EngLawName') or '',
        'modified_date': f'{mod[0:4]}-{mod[4:6]}-{mod[6:8]}' if re.fullmatch(r'\d{8}', mod) else None,
        'abolished': bool((law.get('LawAbandonNote') or '').strip()),
        'abandon_note': (law.get('LawAbandonNote') or '').strip(),
        'effective': resolve_effective(law, histories, articles),
        'histories': histories,
        'foreword': (law.get('LawForeword') or '').replace('\r\n', '\n').strip(),
        'attachments': [{'name': x.get('FileName'), 'url': x.get('FileURL')} for x in (law.get('LawAttachements') or [])],
        'article_count': sum(1 for a in articles if a['type'] == 'article'),
        'articles': articles,
    }


# ---------------------------------------------------------------- 下載與輸出

def load_dataset(dataset: str, cache: str = None) -> dict:
    url, inner = SOURCES[dataset]
    if cache:
        with open(os.path.join(cache, f'{dataset}.zip'), 'rb') as f:
            blob = f.read()
    else:
        req = urllib.request.Request(url, headers={'User-Agent': 'ur-laws-updater (+https://github.com/Chienfu168/ur-laws)'})
        with urllib.request.urlopen(req, timeout=600) as r:
            blob = r.read()
    with zipfile.ZipFile(io.BytesIO(blob)) as z:
        with z.open(inner) as f:
            return json.loads(f.read().decode('utf-8-sig'))


def roc_update_date(s: str):
    """資料檔的 UpdateDate 形如「2026/11/20 上午 12:00:00」，只取日期。"""
    m = re.match(r'(\d{4})/(\d{1,2})/(\d{1,2})', s or '')
    return f'{m.group(1)}-{int(m.group(2)):02d}-{int(m.group(3)):02d}' if m else None


def write_json(path: str, obj) -> None:
    with open(path, 'w', encoding='utf-8', newline='\n') as f:
        json.dump(obj, f, ensure_ascii=False, indent=1)
        f.write('\n')


def law_hash(n: dict) -> str:
    """一部法規 JSON 內容的指紋（前 16 碼 sha256）。鍵排序後計算，跟檔案縮排無關。"""
    blob = json.dumps(n, ensure_ascii=False, sort_keys=True, separators=(',', ':')).encode('utf-8')
    return hashlib.sha256(blob).hexdigest()[:16]


def index_entry(n: dict, group: str) -> dict:
    """index.json 裡一部法規的摘要。"""
    return ({k: n[k] for k in ('pcode', 'name', 'level', 'modified_date', 'abolished', 'article_count')}
            | {'effective_date': n['effective']['date'], 'group': group or '未分類', 'hash': law_hash(n)})


def load_list(path: str):
    """讀收錄清單，回傳 (法規清單, 分類順序)。"""
    with open(path, encoding='utf-8') as f:
        d = json.load(f)
    groups = list(d.get('groups') or [])
    for w in d['laws']:
        g = w.get('group') or '未分類'
        if g not in groups:
            groups.append(g)
    return d['laws'], groups


def reindex(out: str, list_path: str) -> int:
    """不連網：依現有 data/*.json 重算 index.json 的 laws（group、hash），保留下載時間與資料日期。"""
    wanted, groups = load_list(list_path)
    group_of = {w['pcode']: w.get('group') for w in wanted}
    path = os.path.join(out, 'index.json')
    with open(path, encoding='utf-8') as f:
        index = json.load(f)
    laws = []
    for w in wanted:
        fp = os.path.join(out, f"{w['pcode']}.json")
        if not os.path.exists(fp):
            print(f"找不到 {fp}，略過", file=sys.stderr)
            continue
        with open(fp, encoding='utf-8') as f:
            laws.append(index_entry(json.load(f), group_of.get(w['pcode'])))
    index['groups'] = groups
    index['laws'] = sorted(laws, key=lambda x: x['pcode'])
    write_json(path, index)
    print(f'已重算 index.json：{len(laws)} 部，分類 {len(groups)} 個。')
    return 0


def main(argv=None) -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument('--out', default=os.path.join(ROOT, 'data'))
    ap.add_argument('--list', default=os.path.join(ROOT, 'laws.json'))
    ap.add_argument('--cache', help='改用此目錄下的 law.zip／order.zip，不連網')
    ap.add_argument('--reindex', action='store_true', help='不下載，只重算 index.json 的 group、hash')
    args = ap.parse_args(argv)

    if args.reindex:
        return reindex(args.out, args.list)

    wanted, groups = load_list(args.list)
    group_of = {w['pcode']: w.get('group') for w in wanted}
    by_set = {}
    for w in wanted:
        by_set.setdefault(w['dataset'], set()).add(w['pcode'])

    os.makedirs(args.out, exist_ok=True)
    index = {'source': 'https://law.moj.gov.tw/api', 'license': '政府資料開放授權條款第 1 版',
             'fetched_at': datetime.now(timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ'), 'datasets': {},
             'groups': groups, 'laws': []}
    review, missing = [], []

    for dataset, pcodes in sorted(by_set.items()):
        data = load_dataset(dataset, args.cache)
        index['datasets'][dataset] = {'update_date': roc_update_date(data.get('UpdateDate')), 'total': len(data.get('Laws', []))}
        found = set()
        for law in data.get('Laws', []):
            m = re.search(r'pcode=(\w+)', law.get('LawURL') or '')
            if not m or m.group(1) not in pcodes:
                continue
            n = normalize_law(law, dataset)
            found.add(n['pcode'])
            write_json(os.path.join(args.out, f"{n['pcode']}.json"), n)
            index['laws'].append(index_entry(n, group_of.get(n['pcode'])))
            for h in n['histories']:
                if h['needs_review']:
                    review.append(f"- {n['name']}（{n['pcode']}）沿革第 {h['seq']} 筆：日期解析不出來——{h['text'][:80]}")
            if n['effective']['needs_review']:
                review.append(f"- {n['name']}（{n['pcode']}）施行日期需人工確認：{n['effective']['basis']}；{n['effective']['note'][:120]}")
        missing += [f'- {p}（{dataset}）' for p in sorted(pcodes - found)]

    index['laws'].sort(key=lambda x: x['pcode'])
    write_json(os.path.join(args.out, 'index.json'), index)

    lines = ['# 法規資料更新摘要', '',
             f"資料日期：法律 {index['datasets'].get('law', {}).get('update_date', '—')}、命令 {index['datasets'].get('order', {}).get('update_date', '—')}",
             f"收錄 {len(index['laws'])} 部。", '']
    lines += ['## 需要人工確認', ''] + (review or ['（無）']) + ['']
    if missing:
        lines += ['## 收錄清單裡找不到的法規（可能已改代碼或刪除）', ''] + missing + ['']
    with open(os.path.join(args.out, 'review.md'), 'w', encoding='utf-8', newline='\n') as f:
        f.write('\n'.join(lines))
    print('\n'.join(lines))
    return 1 if missing else 0


if __name__ == '__main__':
    sys.exit(main())
