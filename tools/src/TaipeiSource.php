<?php
/**
 * 臺北市法規查詢系統（laws.gov.taipei）：讀中央法規的歷次版本。
 *
 * 只用 robots.txt 允許的頁面（LawInformation、LawArticleContent），不碰 LawExport、LawPrint。
 * 每次請求之間停頓，不打擾對方主機。
 * 授權：臺北市政府法務局「政府網站資料開放宣告」，可重製利用，須註明出處。
 */

namespace UrLaws\Tools;

use UrLaws\Support\ArticleNo;
use UrLaws\Support\ContentHash;
use UrLaws\Support\MojHistory;
use UrLaws\Support\RocDate;

class TaipeiSource {

	const BASE = 'https://laws.gov.taipei';

	/** @var float 兩次請求之間的秒數 */
	private $delay;

	/** @var string|null 快取目錄（重跑時不重抓） */
	private $cache;

	/** @var float */
	private $last = 0.0;

	public function __construct( $delay = 2.0, $cache_dir = null ) {
		$this->delay = (float) $delay;
		$this->cache = $cache_dir;
		if ( $cache_dir && ! is_dir( $cache_dir ) ) {
			mkdir( $cache_dir, 0777, true );
		}
	}

	private function get( $path ) {
		$file = $this->cache ? $this->cache . '/' . preg_replace( '/[^A-Za-z0-9]+/', '_', $path ) . '.html' : null;
		if ( $file && is_readable( $file ) ) {
			return file_get_contents( $file );
		}
		$wait = $this->delay - ( microtime( true ) - $this->last );
		if ( $wait > 0 ) {
			usleep( (int) ( $wait * 1e6 ) );
		}
		$r          = Http::request( 'GET', self::BASE . $path );
		$this->last = microtime( true );
		if ( 200 !== $r['status'] ) {
			throw new \RuntimeException( "臺北市法規系統回應 HTTP {$r['status']}：{$path}" );
		}
		if ( $file ) {
			file_put_contents( $file, $r['body'] );
		}
		return $r['body'];
	}

	/**
	 * 歷次版本清單（由舊到新）。
	 *
	 * @return array<int, array{date:string, ymd:string, text:string, n:int}>
	 */
	public function versions( $fl ) {
		return self::parse_versions( $this->get( '/Law/LawSearch/LawInformation/' . rawurlencode( $fl ) ), $fl );
	}

	/**
	 * 解析「歷史沿革」頁。
	 */
	public static function parse_versions( $html, $fl = '' ) {
		$text = self::html_text( $html );
		// 沿革每筆形如「13.\n中華民國113年11月13日總統…令修正公布第65條條文」
		if ( ! preg_match_all( '/^\s*(\d{1,3})\.\s*\n\s*(中華民國[^\n]+)/mu', $text, $m, PREG_SET_ORDER ) ) {
			throw new \RuntimeException( "{$fl} 的歷史沿革頁找不到版本清單" );
		}
		$out = array();
		foreach ( $m as $hit ) {
			$date = RocDate::first( $hit[2] );
			if ( ! $date ) {
				continue;
			}
			$out[] = array(
				'n'    => (int) $hit[1],
				'date' => $date,
				'ymd'  => str_replace( '-', '', $date ),
				'text' => trim( $hit[2] ),
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $a['n'] - $b['n'];
			}
		);
		return $out;
	}

	/**
	 * 某一版的全部條文（法務部 LawArticles 的格式，方便沿用同一套轉換程式）。
	 *
	 * @return array{title:string, articles:array, not_current:bool}
	 */
	public function articles( $fl, $ymd = null ) {
		// 現行版不能帶 date 參數（會回錯誤頁），要用不帶參數的網址。
		$path = '/Law/LawSearch/LawArticleContent/' . rawurlencode( $fl ) . ( $ymd ? '?date=' . rawurlencode( $ymd ) : '' );
		$html = $this->get( $path );
		if ( false !== strpos( $html, '<title>錯誤訊息' ) ) {
			throw new \RuntimeException( "臺北市法規系統回應錯誤頁：{$path}" );
		}
		return self::parse_articles( $html, $fl . ' ' . ( $ymd ? $ymd : '現行' ) );
	}

	/**
	 * 解析「所有條文」頁。
	 *
	 * @return array{title:string, articles:array, not_current:bool}
	 */
	public static function parse_articles( $html, $label = '' ) {
		$doc  = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8">' . $html );
		libxml_clear_errors();
		$xp = new \DOMXPath( $doc );

		$items = $xp->query( "//ul[contains(concat(' ', normalize-space(@class), ' '), ' law-content ')]/li" );
		if ( ! $items || 0 === $items->length ) {
			throw new \RuntimeException( "{$label} 的條文頁找不到條文" );
		}
		$articles = array();
		foreach ( $items as $li ) {
			$class = (string) $li->getAttribute( 'class' );
			if ( preg_match( '/\bchapter-\d+\b/', $class ) ) {
				$articles[] = array(
					'ArticleType'    => 'C',
					'ArticleNo'      => '',
					'ArticleContent' => trim( $li->textContent ),
				);
				continue;
			}
			$no   = $xp->query( ".//div[contains(@class,'col-no')]", $li )->item( 0 );
			$body = $xp->query( ".//div[contains(@class,'law-articlepre')]", $li )->item( 0 );
			if ( ! $no || ! $body ) {
				continue;
			}
			$articles[] = array(
				'ArticleType'    => 'A',
				'ArticleNo'      => trim( $no->textContent ),
				'ArticleContent' => rtrim( $body->textContent ),
			);
		}

		$text = self::html_text( $html );
		$title = preg_match( '/名[\s　]*稱[\s　]*\n\s*([^\n]+)/u', $text, $t ) ? trim( $t[1] ) : '';
		return array(
			'title'       => $title,
			'articles'    => $articles,
			'not_current' => false !== mb_strpos( $text, '非現行版本' ),
		);
	}

	/**
	 * 一部法規的歷史版本 → 資料包的 versions。
	 *
	 * 只送「比網站現行版更舊」且網站上還沒有的版本；新版一律由法務部提供，
	 * 避免兩個來源的排版差異造成同一版本雜湊不同。
	 * 臺北市的現行版另外回傳（latest），只用來和法務部現行版比對內容。
	 *
	 * @param string   $fl         臺北市代碼
	 * @param string[] $skip_keys  網站上已有的 version_key
	 * @param string   $before_key 只送 version_key 小於這個值的版本（網站或法務部的現行版）
	 * @param callable $log
	 * @return array{versions:array, latest:?array, listed:int}
	 */
	public function history_versions( $fl, array $skip_keys, $before_key, callable $log ) {
		$list     = $this->versions( $fl );
		$versions = array();
		$latest   = null;
		$all_hist = array();
		$last_i   = count( $list ) - 1;
		foreach ( $list as $i => $v ) {
			$all_hist[] = $v['n'] . '.' . $v['text'];
			$is_latest  = ( $last_i === $i );
			$wanted     = ! in_array( $v['ymd'], $skip_keys, true ) && strcmp( $v['ymd'], (string) $before_key ) < 0;
			if ( ! $wanted && ! $is_latest ) {
				continue;
			}
			$page = $this->articles( $fl, $is_latest ? null : $v['ymd'] );
			if ( $is_latest === $page['not_current'] ) {
				throw new \RuntimeException( "{$fl} {$v['ymd']} 的「現行／非現行」標示與版本清單不符，臺北市系統的資料可能正在更新，請稍後再試" );
			}
			$ver = self::version_from_page( $fl, $v, $page, $all_hist, $is_latest );
			if ( $is_latest ) {
				$latest = $ver;
			}
			if ( $wanted ) {
				$log( sprintf( '  %s 第 %d 版 %s：%d 條', $fl, $v['n'], $v['ymd'], self::count_articles( $ver['nodes'] ) ) );
				$versions[] = $ver;
			}
		}
		return array(
			'versions' => $versions,
			'latest'   => $latest,
			'listed'   => count( $list ),
		);
	}

	public static function version_from_page( $fl, array $v, array $page, array $hist_so_far, $is_latest = false ) {
		$nodes = self::nodes( $page['articles'] );
		$dates = MojHistory::infer(
			array(
				'LawHistories'    => implode( "\n", $hist_so_far ),
				'LawModifiedDate' => $v['ymd'],
				'LawArticles'     => $page['articles'],
			)
		);
		return array(
			'version_key'            => $v['ymd'],
			'origin'                 => 'auto',
			'source_system'          => 'taipei',
			'title'                  => $page['title'],
			'content_hash'           => ContentHash::version( $nodes ),
			'promulgated_parsed'     => $dates['promulgated'],
			'promulgated_confidence' => $dates['promulgated_confidence'],
			'valid_from_parsed'      => $dates['valid_from'],
			'source_update_date'     => gmdate( 'Y-m-d' ),
			'raw'                    => array(
				'source'           => 'laws.gov.taipei',
				'fl'               => $fl,
				'url'              => self::BASE . '/Law/LawSearch/LawArticleContent/' . $fl . ( $is_latest ? '' : '?date=' . $v['ymd'] ),
				'history_entry'    => $v['text'],
				'valid_from_basis' => $dates['valid_from_basis'],
				'partial'          => $dates['partial'],
			),
			'nodes'                  => $nodes,
		);
	}

	public static function count_articles( array $nodes ) {
		return count(
			array_filter(
				$nodes,
				function ( $n ) {
					return 'article' === $n['type'];
				}
			)
		);
	}

	/**
	 * 與 BundleBuilder 相同的節點轉換。
	 */
	public static function nodes( array $articles ) {
		$nodes = array();
		$seq   = 0;
		foreach ( $articles as $a ) {
			$content = ContentHash::normalize_text( $a['ArticleContent'] );
			if ( 'C' === $a['ArticleType'] ) {
				$nodes[] = array(
					'seq'           => $seq++,
					'type'          => 'heading',
					'heading_level' => ArticleNo::heading_level( $content ),
					'content'       => $content,
				);
			} else {
				$parsed  = ArticleNo::parse( $a['ArticleNo'] );
				$nodes[] = array(
					'seq'     => $seq++,
					'type'    => 'article',
					'unit'    => $parsed ? $parsed['unit'] : '條',
					'no'      => $parsed ? $parsed['no'] : null,
					'no_raw'  => preg_replace( '/\s+/u', ' ', trim( $a['ArticleNo'] ) ),
					'content' => $content,
					'deleted' => preg_match( '/^[（(]?刪除[）)]?。?$/u', $content ) ? 1 : 0,
				);
			}
		}
		return $nodes;
	}

	/**
	 * 去掉空白後比較兩版條文是否相同（兩個來源的排版可能略有不同）。
	 *
	 * @return string[] 不同的條號
	 */
	public static function diff_loose( array $a_nodes, array $b_nodes ) {
		$key = function ( array $nodes ) {
			$out = array();
			foreach ( $nodes as $n ) {
				if ( 'article' === $n['type'] ) {
					$out[ (string) $n['no'] ] = self::loose_text( $n['content'] );
				}
			}
			return $out;
		};
		$a    = $key( $a_nodes );
		$b    = $key( $b_nodes );
		$diff = array();
		foreach ( array_unique( array_merge( array_keys( $a ), array_keys( $b ) ) ) as $no ) {
			if ( ! isset( $a[ $no ], $b[ $no ] ) || $a[ $no ] !== $b[ $no ] ) {
				$diff[] = (string) $no;
			}
		}
		return $diff;
	}

	/**
	 * 比對用的寬鬆文字：去空白，半形與全形標點視為相同（「縣(市)」＝「縣（市）」）。
	 * 只用在比對，儲存的條文仍保留來源原樣。
	 */
	public static function loose_text( $text ) {
		$t = preg_replace( '/\s+/u', '', (string) $text );
		return strtr(
			$t,
			array(
				'(' => '（',
				')' => '）',
				':' => '：',
				'︰' => '：',
				';' => '；',
				',' => '，',
				'?' => '？',
				'!' => '！',
			)
		);
	}

	private static function html_text( $html ) {
		$t = preg_replace( '#<(script|style)\b.*?</\1>#is', '', $html );
		$t = preg_replace( '#<br\s*/?>|</(div|li|p|tr|h\d)>#i', "\n", $t );
		$t = html_entity_decode( strip_tags( $t ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return preg_replace( "/[ \t]+/u", ' ', $t );
	}
}
