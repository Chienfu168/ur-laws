<?php
/**
 * 單元測試（不依賴 PHPUnit，GitHub Actions 與本機都能直接跑）：
 *   php tools/tests/run.php
 *
 * 有任何失敗時以 exit code 1 結束。
 */

define( 'UR_LAWS_CLI', true );
require __DIR__ . '/../src/bootstrap.php';

use UrLaws\Support\ArticleNo;
use UrLaws\Support\ContentHash;
use UrLaws\Support\MojHistory;
use UrLaws\Support\RocDate;
use UrLaws\Tools\BundleBuilder;

$GLOBALS['fails'] = 0;
$GLOBALS['count'] = 0;

function eq( $expected, $actual, $label ) {
	$GLOBALS['count']++;
	if ( $expected !== $actual ) {
		$GLOBALS['fails']++;
		fwrite( STDERR, "✗ {$label}\n  期望：" . var_export( $expected, true ) . "\n  實際：" . var_export( $actual, true ) . "\n" );
	}
}

// ── 中文數字
foreach ( array(
	'八十七'   => 87,
	'一百零八'  => 108,
	'一百十三'  => 113,
	'一百一十三' => 113,
	'十'     => 10,
	'十一'    => 11,
	'二十'    => 20,
	'九十九'   => 99,
	'一〇八'   => 108,
	'113'   => 113,
	'１１３'   => 113,
	'三十'    => 30,
) as $in => $out ) {
	eq( $out, RocDate::cn_to_int( $in ), "cn_to_int({$in})" );
}
eq( null, RocDate::cn_to_int( '甲' ), 'cn_to_int 非數字' );

// ── 民國日期
eq( '2024-11-13', RocDate::first( '中華民國一百十三年十一月十三日總統華總一義字第11300104921號令' ), '一百十三年' );
eq( '1998-11-11', RocDate::first( "1.中華民國八十七年十一月十一日總統（87）華總" ), '八十七年' );
eq( '2019-01-30', RocDate::first( "中華民國一百零八年一\r\n  月三十日總統" ), '日期中間斷行' );
eq( '2015-07-01', RocDate::first( '除第 13 條第 1 項及第 14 條條文自一百零四年七月一日施行外' ), '無「民國」字樣' );
eq( '2026-06-30', RocDate::first( '第28、29條定自115.6.30施行' ), '115.6.30 寫法' );
eq( null, RocDate::first( '第 22.1 條' ), '條號不是日期' );
eq( null, RocDate::first( '中華民國一百十三年二月三十日' ), '不存在的日期' );
eq( 2, count( RocDate::find_all( '自九十八年一月一日施行；一百零二年五月三十一日修正' ) ), '一段文字兩個日期' );
eq( '2024-11-15', RocDate::add_days( '2024-11-13', 2 ), '加兩天' );
eq( '2025-01-01', RocDate::add_days( '2024-12-30', 2 ), '加兩天跨年' );
eq( '2024-11-13', RocDate::from_ymd( '20241113' ), 'YYYYMMDD' );
eq( null, RocDate::from_ymd( '' ), 'YYYYMMDD 空白' );

// ── 條號
eq( array( 'no' => '22-1', 'unit' => '條' ), ArticleNo::parse( '第 22-1 條' ), '第 22-1 條' );
eq( array( 'no' => '88', 'unit' => '條' ), ArticleNo::parse( '第 88 條' ), '第 88 條' );
eq( array( 'no' => '3', 'unit' => '點' ), ArticleNo::parse( '第三點' ), '第三點' );
eq( array( 'no' => '5-1', 'unit' => '條' ), ArticleNo::parse( '第五條之一' ), '第五條之一' );
eq( array( 'no' => '22-1', 'unit' => '條' ), ArticleNo::parse( '第二十二條之一' ), '第二十二條之一' );
eq( null, ArticleNo::parse( '附則' ), '非條號' );
eq( 2, ArticleNo::heading_level( '   第 一 章 總則' ), '章' );
eq( 3, ArticleNo::heading_level( '第二節 權利變換' ), '節' );
eq( 1, ArticleNo::heading_level( '第一編 總則' ), '編' );
eq( -1, ArticleNo::compare( '22', '22-1' ), '22 < 22-1' );
eq( -1, ArticleNo::compare( '22-1', '23' ), '22-1 < 23' );
eq( 1, ArticleNo::compare( '100', '99' ), '100 > 99' );

// ── 雜湊：空白差異不影響、內容差異會影響
$a = array( array( 'type' => 'article', 'no' => '1', 'content' => "第一行\r\n  第二行  " ) );
$b = array( array( 'type' => 'article', 'no' => '1', 'content' => "第一行\n第二行" ) );
$c = array( array( 'type' => 'article', 'no' => '1', 'content' => "第一行\n第二行。" ) );
eq( ContentHash::version( $a ), ContentHash::version( $b ), '換行與行首空白不影響雜湊' );
eq( false, ContentHash::version( $a ) === ContentHash::version( $c ), '內容不同雜湊不同' );

// ── 沿革：都市更新條例（真實格式，節錄）
$urban = array(
	'LawModifiedDate'  => '20241113',
	'LawEffectiveDate' => '',
	'LawEffectiveNote' => '',
	'LawHistories'     => "1.中華民國八十七年十一月十一日總統（87）華總（一）義字第 8700232\r\n  460 號令制定公布全文 62 條\r\n10.中華民國一百零八年一月三十日總統華總一義字第 10800010381  號\r\n    令修正公布全文 88 條；並自公布日施行\r\n13.中華民國一百十三年十一月十三日總統華總一義字第 11300104921  \r\n    號令修正公布第 65 條條文",
	'LawArticles'      => array(
		array( 'ArticleType' => 'A', 'ArticleNo' => '第 88 條', 'ArticleContent' => '本條例自公布日施行。' ),
	),
);
eq( 3, count( MojHistory::entries( $urban['LawHistories'] ) ), '沿革切成 3 筆' );
eq( 10, MojHistory::entries( $urban['LawHistories'] )[1]['n'], '第二筆編號 10' );
$r = MojHistory::infer( $urban );
eq( '2024-11-13', $r['promulgated'], '都更條例公布日' );
eq( 'high', $r['promulgated_confidence'], '公布日與異動日一致 → high' );
eq( '2024-11-15', $r['valid_from'], '自公布日施行 → 第三日（中央法規標準法 §13）' );
eq( 'article_from_promulgation', $r['valid_from_basis'], '依最後一條推算' );

// 最後一筆沿革自己寫了「並自公布日施行」
$r = MojHistory::infer(
	array(
		'LawModifiedDate' => '20190130',
		'LawHistories'    => "1.中華民國一百零八年一月三十日總統令修正公布全文 88 條；並自公布日施行",
		'LawArticles'     => array(),
	)
);
eq( '2019-02-01', $r['valid_from'], '沿革寫自公布日施行' );
eq( 'history_from_promulgation', $r['valid_from_basis'], '依沿革推算' );

// 施行日期由行政院定之 → 無法推算
$r = MojHistory::infer(
	array(
		'LawModifiedDate' => '20180214',
		'LawHistories'    => "1.中華民國一百零七年二月十四日總統華總一義字第10700015991號令制定公布全文34條",
		'LawArticles'     => array( array( 'ArticleType' => 'A', 'ArticleContent' => '本條例施行日期，由行政院定之。' ) ),
	)
);
eq( null, $r['valid_from'], '施行日期由行政院定之 → null' );
eq( 'unknown', $r['valid_from_basis'], '施行日期由行政院定之 → unknown' );

// 分別施行
$r = MojHistory::infer(
	array(
		'LawModifiedDate' => '20140110',
		'LawHistories'    => "5.中華民國一百零三年一月十日內政部台內營字第 1020813738 號令修正\r\n  發布第 13、16 條條文；刪除第 14 條條文；除第 13 條第 1  項及第\r\n  14  條條文自一百零四年七月一日施行外，自發布日施行",
		'LawArticles'     => array(),
	)
);
eq( true, $r['partial'], '分別施行被認出' );
eq( '2014-01-12', $r['valid_from'], '分別施行：其餘條文自發布日（第三日）' );
eq( 'history_from_promulgation+partial', $r['valid_from_basis'], '分別施行標記' );

// 公布日與異動日不一致 → low
$r = MojHistory::infer(
	array(
		'LawModifiedDate' => '20200101',
		'LawHistories'    => "1.中華民國一百零八年一月三十日總統令",
		'LawArticles'     => array(),
	)
);
eq( 'low', $r['promulgated_confidence'], '日期不一致 → low' );

// 沒有沿革 → fail，但給異動日當參考
$r = MojHistory::infer( array( 'LawModifiedDate' => '20200101', 'LawHistories' => '' ) );
eq( 'fail', $r['promulgated_confidence'], '沒有沿革 → fail' );

// 子法「自○○條例施行之日（日期）施行」
$r = MojHistory::infer(
	array(
		'LawModifiedDate' => '20180731',
		'LawHistories'    => "1.中華民國一百零七年七月三十一日內政部台內營字第 1070811249 號令訂定\r\n  發布全文 9 條；並自國家住宅及都市更新中心設置條例施行之日（一\r\n  百零七年八月一日）施行",
		'LawArticles'     => array( array( 'ArticleType' => 'A', 'ArticleContent' => '本辦法自本條例施行之日施行。' ) ),
	)
);
eq( '2018-08-01', $r['valid_from'], '子法隨母法施行日' );

// 中央法規標準法（59.8.31）之前的版本不套用「第三日」規則
$r = MojHistory::infer(
	array(
		'LawModifiedDate' => '19640901',
		'LawHistories'    => "1.中華民國五十三年九月一日總統令修正公布全文",
		'LawArticles'     => array( array( 'ArticleType' => 'A', 'ArticleContent' => '本法自公布日施行。' ) ),
	)
);
eq( null, $r['valid_from'], '民國 59 年前的版本不推算施行日' );
eq( 'pre_standard_act', $r['valid_from_basis'], '民國 59 年前的版本標記' );

// ── BundleBuilder：法務部一部法規 → 資料包的 doc
$law = array(
	'LawLevel'         => '法律',
	'LawName'          => '都市更新條例',
	'LawURL'           => 'https://law.moj.gov.tw/LawClass/LawAll.aspx?pcode=D0070008',
	'LawCategory'      => '行政＞內政部＞國土管理目',
	'LawModifiedDate'  => '20241113',
	'LawEffectiveDate' => '',
	'LawEffectiveNote' => '',
	'LawAbandonNote'   => '',
	'LawAttachements'  => array(),
	'LawHistories'     => $urban['LawHistories'],
	'LawForeword'      => '',
	'LawArticles'      => array(
		array( 'ArticleType' => 'C', 'ArticleNo' => '', 'ArticleContent' => '   第 一 章 總則' ),
		array( 'ArticleType' => 'A', 'ArticleNo' => '第 1 條', 'ArticleContent' => '為促進都市土地有計畫之再開發利用。' ),
		array( 'ArticleType' => 'A', 'ArticleNo' => '第 2 條', 'ArticleContent' => '（刪除）' ),
		array( 'ArticleType' => 'A', 'ArticleNo' => '第 88 條', 'ArticleContent' => '本條例自公布日施行。' ),
	),
);
$doc = BundleBuilder::doc_from_moj( $law, '2026/11/13' );
eq( 'D0070008', $doc['doc_key'], 'doc_key' );
eq( 'law', $doc['level'], 'level' );
eq( '內政部', $doc['authority'], '主管機關取自類別' );
eq( 'active', $doc['status'], '現行' );
eq( '20241113', $doc['versions'][0]['version_key'], 'version_key' );
eq( 4, count( $doc['versions'][0]['nodes'] ), '節點數' );
eq( 'heading', $doc['versions'][0]['nodes'][0]['type'], '章節節點' );
eq( '第 一 章 總則', $doc['versions'][0]['nodes'][0]['content'], '章節內容去掉前導空白' );
eq( 1, $doc['versions'][0]['nodes'][2]['deleted'], '（刪除）條文' );
eq( ContentHash::version( $doc['versions'][0]['nodes'] ), $doc['versions'][0]['content_hash'], '雜湊一致' );
eq( '2024-11-15', $doc['versions'][0]['valid_from_parsed'], '版本施行日解析值' );

$law['LawLevel']       = '命令';
$law['LawAbandonNote'] = '廢';
$law['LawURL']         = 'https://law.moj.gov.tw/LawClass/LawAll.aspx?pcode=D0000056';
$law['LawArticles']    = array( array( 'ArticleType' => 'A', 'ArticleNo' => '第 1 條', 'ArticleContent' => '本辦法依都市更新條例第六十五條第三項規定訂定之。' ) );
$doc = BundleBuilder::doc_from_moj( $law, '2026/11/13' );
eq( 'order', $doc['level'], '命令 → order' );
eq( 'abolished', $doc['status'], '廢止註記 → abolished' );
eq( array( array( 'rel_type' => 'authorizes', 'from' => '都市更新條例#65', 'note' => '第三項' ) ), $doc['relations'], '授權依據：依都市更新條例第六十五條第三項' );

$law['LawArticles'] = array( array( 'ArticleType' => 'A', 'ArticleNo' => '第 1 條', 'ArticleContent' => '本細則依都市更新條例（以下簡稱本條例）第八十七條規定訂定之。' ) );
$doc = BundleBuilder::doc_from_moj( $law, '2026/11/13' );
eq( '都市更新條例#87', $doc['relations'][0]['from'], '授權依據含括號說明' );


// 多個授權依據、「本條例」沿用前一個母法、跨法律
$rels = BundleBuilder::authorized_by(
	array( array( 'type' => 'article', 'content' => '本辦法依都市更新條例（以下簡稱本條例）第四十八條第二項及第六十條第二項規定訂定之。' ) ),
	array( '都市更新條例' => 'D0070008' )
);
eq( array( 'D0070008#48', 'D0070008#60' ), array_column( $rels, 'from' ), '同一母法兩個條文' );
$rels = BundleBuilder::authorized_by(
	array( array( 'type' => 'article', 'content' => '本辦法依都市更新條例第十八條第三項及預算法第二十一條規定訂定之。' ) ),
	array( '都市更新條例' => 'D0070008', '預算法' => 'T0020001' )
);
eq( array( 'D0070008#18', 'T0020001#21' ), array_column( $rels, 'from' ), '兩部母法' );
$rels = BundleBuilder::authorized_by(
	array( array( 'type' => 'article', 'content' => '本辦法依都市危險及老舊建築物加速重建條例第五條之一第二項規定訂定之。' ) ),
	array( '都市危險及老舊建築物加速重建條例' => 'D0070249' )
);
eq( array( 'D0070249#5-1' ), array_column( $rels, 'from' ), '名稱含「及」、條號之一' );
$rels = BundleBuilder::authorized_by(
	array(
		array( 'type' => 'article', 'content' => '本辦法依都市更新條例第七十條規定訂定之。' ),
		array( 'type' => 'article', 'content' => '依本條例第五條規定劃定之地區，適用本辦法。' ),
	),
	array( '都市更新條例' => 'D0070008' )
);
eq( array( 'D0070008#70' ), array_column( $rels, 'from' ), '不是「訂定」的句子不算授權' );

$rels = BundleBuilder::authorized_by(
	array( array( 'type' => 'article', 'content' => '本辦法依都市更新條例第十八條第一項規定，設置中央都市更新基金，並依預算法第二十一條規定訂定之。' ) ),
	array( '都市更新條例' => 'D0070008', '預算法' => 'T0020001' )
);
eq( array( 'D0070008#18', 'T0020001#21' ), array_column( $rels, 'from' ), '母法名稱前夾了一段句子' );

// ── 臺北市法規系統：頁面解析（離線樣本）與跨來源比對
use UrLaws\Tools\TaipeiSource;
$fixture = file_get_contents( __DIR__ . '/fixtures/taipei-articles.html' );
$page    = TaipeiSource::parse_articles( $fixture, 'fixture' );
eq( '都市更新條例', $page['title'], '臺北市頁面：法規名稱' );
eq( true, $page['not_current'], '臺北市頁面：非現行版本' );
eq( 4, count( $page['articles'] ), '臺北市頁面：章節＋條文數' );
eq( 'C', $page['articles'][0]['ArticleType'], '臺北市頁面：第一個是章節' );
eq( '第 22-1 條', $page['articles'][2]['ArticleNo'], '臺北市頁面：條號' );
$tn = TaipeiSource::nodes( $page['articles'] );
eq( '22-1', $tn[2]['no'], '臺北市頁面：條號正規化' );
eq( 1, $tn[3]['deleted'], '臺北市頁面：刪除條文' );
$hist = TaipeiSource::parse_versions( file_get_contents( __DIR__ . '/fixtures/taipei-history.html' ) );
eq( array( '19981111', '20030129', '20241113' ), array_column( $hist, 'ymd' ), '臺北市歷史沿革：版本日期' );
eq( array(), TaipeiSource::diff_loose(
	array( array( 'type' => 'article', 'no' => '2', 'content' => '在縣(市)為縣(市)政府。' ) ),
	array( array( 'type' => 'article', 'no' => '2', 'content' => "在縣（市）為\n縣（市）政府。" ) )
), '半形全形括號與換行不算不同' );
eq( array( '2' ), TaipeiSource::diff_loose(
	array( array( 'type' => 'article', 'no' => '2', 'content' => '在縣（市）為縣（市）政府。' ) ),
	array( array( 'type' => 'article', 'no' => '2', 'content' => '在縣（市）為縣政府。' ) )
), '文字真的不同要抓出來' );

printf( "%d 項測試，%d 項失敗\n", $GLOBALS['count'], $GLOBALS['fails'] );
exit( $GLOBALS['fails'] ? 1 : 0 );
