import os
import sys
import unittest

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import update_laws as u  # noqa: E402


class CnNumberTest(unittest.TestCase):
    def test_numbers(self):
        for s, n in [('八十七', 87), ('一百零八', 108), ('一百十三', 113), ('十一', 11), ('二十', 20), ('三十一', 31), ('九', 9), ('一百', 100)]:
            self.assertEqual(u.cn_number(s), n, s)
        self.assertEqual(u.cn_number('一百一十三'), 113)
        self.assertEqual(u.cn_number('甲'), -1)


class RocDateTest(unittest.TestCase):
    def test_dates(self):
        self.assertEqual(u.roc_date('13. 中華民國一百十三年十一月十三日總統令修正公布第 65 條'), '2024-11-13')
        self.assertEqual(u.roc_date('中華民國八十七年十一月十一日'), '1998-11-11')
        self.assertEqual(u.roc_date('中華民國一百零八年一月三十日'), '2019-01-30')
        self.assertIsNone(u.roc_date('沒有日期'))
        self.assertIsNone(u.roc_date('中華民國一百十三年二月三十日'))  # 不存在的日期


class HistoriesTest(unittest.TestCase):
    RAW = ('1.中華民國八十七年十一月十一日總統（87）華總（一）義字第 8700232\r\n  460 號令制定公布全文 62 條\r\n'
           '10. 中華民國一百零八年一月三十日總統華總一義字第 10800010381  號\r\n    令修正公布全文 88 條；並自公布日施行\r\n'
           '11. 某次修正（缺日期）')

    def test_split_and_join_wrapped_lines(self):
        h = u.parse_histories(self.RAW)
        self.assertEqual([x['seq'] for x in h], [1, 10, 11])
        self.assertEqual(h[0]['date'], '1998-11-11')
        self.assertIn('8700232460 號令制定公布全文 62 條', h[0]['text'])
        self.assertEqual(h[1]['date'], '2019-01-30')
        self.assertTrue(h[2]['needs_review'])


class EffectiveTest(unittest.TestCase):
    def arts(self, last):
        return [{'type': 'article', 'content': '一'}, {'type': 'article', 'content': last}]

    def test_from_promulgation(self):
        hist = [{'date': '2019-01-30'}, {'date': '2024-11-13'}]
        e = u.resolve_effective({'LawEffectiveDate': '', 'LawEffectiveNote': ''}, hist, self.arts('本條例自公布日施行。'))
        # 中央法規標準法第 13 條：公布日起算至第三日起生效
        self.assertEqual(e['date'], '2024-11-15')
        self.assertFalse(e['needs_review'])

    def test_third_day_crosses_year(self):
        e = u.resolve_effective({'LawEffectiveDate': '', 'LawEffectiveNote': ''}, [{'date': '2024-12-30'}], self.arts('本法自公布日施行。'))
        self.assertEqual(e['date'], '2025-01-01')

    def test_partial_in_last_article_needs_review(self):
        last = '本辦法自中華民國九十八年一月一日施行。本辦法修正條文，除中華民國一百零二年五月三十一日修正發布之第四條，自一百零二年一月一日施行外，自發布日施行。'
        e = u.resolve_effective({'LawEffectiveDate': '', 'LawEffectiveNote': ''}, [{'date': '2018-03-14'}], self.arts(last))
        self.assertEqual(e['date'], '2018-03-16')
        self.assertTrue(e['needs_review'])

    def test_before_standard_act_needs_review(self):
        e = u.resolve_effective({'LawEffectiveDate': '', 'LawEffectiveNote': ''}, [{'date': '1964-09-01'}], self.arts('本法自公布日施行。'))
        self.assertIsNone(e['date'])
        self.assertTrue(e['needs_review'])

    def test_order_uses_fabu(self):
        e = u.resolve_effective({'LawEffectiveDate': '', 'LawEffectiveNote': ''}, [{'date': '2019-05-15'}], self.arts('本細則自發布日施行。'))
        self.assertEqual(e['date'], '2019-05-17')

    def test_partial_effect_needs_review(self):
        e = u.resolve_effective({'LawEffectiveDate': '', 'LawEffectiveNote': '除第 4 條…定自 115.6.30 施行'}, [{'date': '2024-01-01'}], self.arts('自公布日施行'))
        self.assertTrue(e['needs_review'])

    def test_explicit_date(self):
        e = u.resolve_effective({'LawEffectiveDate': '20250113', 'LawEffectiveNote': ''}, [], self.arts('x'))
        self.assertEqual(e['date'], '2025-01-13')
        self.assertFalse(e['needs_review'])

    def test_date_from_history_decree(self):
        hist = [{'date': '2018-02-14', 'text': '中華民國一百零七年二月十四日總統令制定公布全文 34 條；施行日期，由行政院定之中華民國一百零七年七月三十一日行政院院授人組字第 10700473981號令發布定自一百零七年八月一日施行'}]
        e = u.resolve_effective({'LawEffectiveDate': '', 'LawEffectiveNote': ''}, hist, self.arts('本條例施行日期，由行政院定之。'))
        self.assertEqual(e['date'], '2018-08-01')
        self.assertFalse(e['needs_review'])

    def test_date_from_parent_law_note(self):
        hist = [{'date': '2018-07-31', 'text': '中華民國一百零七年七月三十一日內政部令訂定發布全文 8 條；並自國家住宅及都市更新中心設置條例施行之日（一百零七年八月一日）施行'}]
        e = u.resolve_effective({'LawEffectiveDate': '', 'LawEffectiveNote': ''}, hist, self.arts('本準則自本條例施行之日施行。'))
        self.assertEqual(e['date'], '2018-08-01')

    def test_unknown(self):
        e = u.resolve_effective({'LawEffectiveDate': '', 'LawEffectiveNote': ''}, [{'date': '2024-01-01'}], self.arts('本細則施行日期由主管機關定之。'))
        self.assertTrue(e['needs_review'])


class ArticlesTest(unittest.TestCase):
    def test_chapter_and_article_numbers(self):
        a = u.normalize_articles([
            {'ArticleType': 'C', 'ArticleNo': '', 'ArticleContent': '   第 一 章 總則'},
            {'ArticleType': 'A', 'ArticleNo': '第 22-1 條', 'ArticleContent': '甲\r\n乙'},
        ])
        self.assertEqual(a[0], {'type': 'chapter', 'no': '', 'label': '第 一 章 總則', 'content': ''})
        self.assertEqual(a[1]['no'], '22-1')
        self.assertEqual(a[1]['content'], '甲\n乙')


class IndexEntryTest(unittest.TestCase):
    LAW = {'pcode': 'D0070008', 'name': '都市更新條例', 'level': '法律', 'modified_date': '2024-11-13',
           'abolished': False, 'article_count': 2, 'effective': {'date': '2024-11-15'},
           'articles': [{'type': 'article', 'no': '1', 'label': '第 1 條', 'content': '甲'}]}

    def test_group_and_hash(self):
        e = u.index_entry(self.LAW, '都市更新')
        self.assertEqual(e['group'], '都市更新')
        self.assertRegex(e['hash'], r'^[0-9a-f]{16}$')
        self.assertEqual(e['effective_date'], '2024-11-15')

    def test_hash_ignores_key_order_but_tracks_content(self):
        same = dict(reversed(list(self.LAW.items())))
        self.assertEqual(u.law_hash(self.LAW), u.law_hash(same))
        changed = {**self.LAW, 'articles': [{**self.LAW['articles'][0], 'content': '乙'}]}
        self.assertNotEqual(u.law_hash(self.LAW), u.law_hash(changed))

    def test_missing_group(self):
        self.assertEqual(u.index_entry(self.LAW, None)['group'], '未分類')


if __name__ == '__main__':
    unittest.main()
