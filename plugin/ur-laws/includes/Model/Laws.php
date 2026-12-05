<?php
/**
 * 前台與公開 API 共用的唯讀查詢。
 *
 * 日期顯示規則（docs/架構與功能規格.md 第七節）：
 * - 只把「已核對」的日期當成確定值；未核對時給推算值並標 reviewed=false，前台加註「未經核對」。
 * - 解釋函的「依據已修正」只提醒，不判定失效。
 *
 * @package UrLaws
 */

namespace UrLaws\Model;

use UrLaws\Import\Timeline;
use UrLaws\Schema;
use UrLaws\Settings;
use UrLaws\Support\ArticleNo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Laws {

	const LEVEL_LABELS = array(
		'law'            => '法律',
		'order'          => '法規命令',
		'admin_rule'     => '行政規則',
		'local'          => '地方法規',
		'interpretation' => '解釋函',
	);

	/**
	 * 前台可見的法規（已廢止依設定決定）。
	 *
	 * @return object[]
	 */
	public static function docs( $level = '' ) {
		global $wpdb;
		$d     = Schema::table( 'doc' );
		$v     = Schema::table( 'version' );
		$where = array( "d.shape = 'statute'" );
		$args  = array();
		if ( $level && isset( self::LEVEL_LABELS[ $level ] ) ) {
			$where[] = 'd.level = %s';
			$args[]  = $level;
		}
		if ( ! Settings::get( 'include_abolished' ) ) {
			$where[] = "d.status = 'active'";
		}
		$n   = Schema::table( 'node' );
		$sql = "SELECT d.id, d.doc_key, d.title, d.level, d.status, d.authority, d.current_version_id, cv.version_key, cv.valid_from, cv.valid_from_status, cv.valid_from_parsed, cv.promulgated_parsed,
				(SELECT COUNT(*) FROM {$n} an WHERE an.version_id = d.current_version_id AND an.type = 'article' AND an.deleted = 0) AS articles
			FROM {$d} d LEFT JOIN {$v} cv ON cv.id = d.current_version_id
			WHERE " . implode( ' AND ', $where ) . " ORDER BY d.status = 'active' DESC, d.level = 'law' DESC, d.doc_key";
		return $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function doc( $key ) {
		global $wpdb;
		$doc = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'doc' ) . ' WHERE doc_key = %s', $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! $doc ) {
			return null;
		}
		if ( 'active' !== $doc->status && ! Settings::get( 'include_abolished' ) ) {
			return null;
		}
		return $doc;
	}

	/**
	 * 找出要顯示的版本。
	 *
	 * @param object      $doc
	 * @param string|null $version_key 指定版本
	 * @param string|null $date        指定日期（Y-m-d）
	 * @return array{status:string, version:?object, versions:object[]}
	 *   status：current｜version｜at_date｜before_first｜no_version
	 */
	public static function resolve_version( $doc, $version_key = null, $date = null ) {
		$versions = Versions::for_doc( $doc->doc_key );
		$by_key   = array();
		foreach ( $versions as $v ) {
			$by_key[ $v->version_key ] = $v;
		}
		if ( $version_key ) {
			return array(
				'status'   => isset( $by_key[ $version_key ] ) ? 'version' : 'no_version',
				'version'  => isset( $by_key[ $version_key ] ) ? $by_key[ $version_key ] : null,
				'versions' => $versions,
			);
		}
		if ( $date ) {
			$r = Versions::at( $doc->doc_key, $date );
			return array(
				'status'   => 'found' === $r['status'] ? 'at_date' : 'before_first',
				'version'  => $r['version'],
				'versions' => $versions,
			);
		}
		foreach ( $versions as $v ) {
			if ( (int) $v->id === (int) $doc->current_version_id ) {
				return array(
					'status'   => 'current',
					'version'  => $v,
					'versions' => $versions,
				);
			}
		}
		return array(
			'status'   => 'no_version',
			'version'  => null,
			'versions' => $versions,
		);
	}

	/**
	 * @return object[] 節點（章節與條文），依順序
	 */
	public static function nodes( $version_id, $no = null ) {
		global $wpdb;
		$n = Schema::table( 'node' );
		if ( null !== $no ) {
			return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$n} WHERE version_id = %d AND type = 'article' AND no = %s", $version_id, $no ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$n} WHERE version_id = %d ORDER BY seq", $version_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * 一個版本的日期資訊（顯示用）。
	 *
	 * @return array{promulgated:?string, valid_from:?string, valid_to:?string, reviewed:bool, note:string}
	 */
	public static function dates( $v ) {
		$reviewed = 'reviewed' === $v->valid_from_status;
		return array(
			'promulgated' => $reviewed && $v->promulgated ? $v->promulgated : $v->promulgated_parsed,
			'valid_from'  => Timeline::start_of( $v ),
			'valid_to'    => $v->valid_to,
			'reviewed'    => $reviewed,
			'note'        => (string) $v->effective_note,
		);
	}

	/**
	 * 這部法規的關聯：母法（授權它的條文）、子法（依它訂定的）、其他。
	 *
	 * @return array{parents:object[], children:object[], others:object[]}
	 */
	public static function relations( $doc_id ) {
		global $wpdb;
		$r    = Schema::table( 'relation' );
		$d    = Schema::table( 'doc' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.rel_type, r.from_doc_id, r.to_doc_id, r.from_no, r.to_no, r.note, f.doc_key from_key, f.title from_title, f.status from_status, t.doc_key to_key, t.title to_title, t.status to_status
				 FROM {$r} r JOIN {$d} f ON f.id = r.from_doc_id JOIN {$d} t ON t.id = r.to_doc_id
				 WHERE (r.from_doc_id = %d OR r.to_doc_id = %d) AND r.rel_type <> 'interprets'
				 ORDER BY r.rel_type, r.from_no + 0, f.doc_key", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doc_id,
				$doc_id
			)
		);
		$out = array(
			'parents'  => array(),
			'children' => array(),
			'others'   => array(),
		);
		foreach ( $rows as $x ) {
			if ( 'authorizes' === $x->rel_type && (int) $x->to_doc_id === (int) $doc_id ) {
				$out['parents'][] = $x;
			} elseif ( 'authorizes' === $x->rel_type ) {
				$out['children'][] = $x;
			} else {
				$out['others'][] = $x;
			}
		}
		return $out;
	}

	/**
	 * 依某一條授權訂定的子法（條文頁用）。
	 */
	public static function children_of_article( $doc_id, $no ) {
		global $wpdb;
		$r = Schema::table( 'relation' );
		$d = Schema::table( 'doc' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT t.doc_key, t.title, t.status, r.note FROM {$r} r JOIN {$d} t ON t.id = r.to_doc_id WHERE r.rel_type = 'authorizes' AND r.from_doc_id = %d AND r.from_no = %s ORDER BY t.doc_key", $doc_id, $no ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * 解釋某一條（現行條號）的解釋函。
	 *
	 * 函釋釘的是當時的版本與條號；全文修正後，經「條號對照」換算成現行條號再比對。
	 * 每筆附 caution（依據已修正／已刪除時的提醒文字）。
	 *
	 * @return object[]
	 */
	public static function interpretations_for( $doc, $no ) {
		global $wpdb;
		$r    = Schema::table( 'relation' );
		$d    = Schema::table( 'doc' );
		$m    = Schema::table( 'article_map' );
		$f    = Schema::table( 'flag' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.id rel_id, r.to_no, r.to_version_id, i.id, i.doc_key, i.title, i.doc_number, i.issued, i.authority, i.status, i.status_note, i.source_url,
					(SELECT mm.new_no FROM {$m} mm WHERE mm.old_version_id = r.to_version_id AND mm.old_no = r.to_no LIMIT 1) mapped_no,
					(SELECT COUNT(*) FROM {$m} mm WHERE mm.old_version_id = r.to_version_id AND mm.old_no = r.to_no) has_map,
					(SELECT ff.flag FROM {$f} ff WHERE ff.object_type = 'relation' AND ff.object_id = r.id AND ff.status <> 'resolved' LIMIT 1) caution_flag
				 FROM {$r} r JOIN {$d} i ON i.id = r.from_doc_id
				 WHERE r.rel_type = 'interprets' AND r.to_doc_id = %d
				 ORDER BY i.issued DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doc->id
			)
		);
		$out = array();
		foreach ( $rows as $x ) {
			$current_no = $x->has_map ? $x->mapped_no : $x->to_no;
			if ( (string) $current_no !== (string) $no ) {
				continue;
			}
			$x->caution = '';
			if ( 'basis_amended' === $x->caution_flag ) {
				$x->caution = '本函所依據的條文已修正，請注意是否仍適用。';
			} elseif ( 'basis_deleted' === $x->caution_flag ) {
				$x->caution = '本函所依據的條文已刪除，請注意是否仍適用。';
			}
			$x->interpreted_no = $x->to_no;
			$out[]             = $x;
		}
		return $out;
	}

	/**
	 * 某一條在歷次版本的樣子：只列內容有變的版本（「本條沿革」）。
	 * 全文修正前的舊條號經「條號對照」對回來。
	 *
	 * @return array<int, array{version:object, node:object, old_no:?string}>
	 */
	public static function article_history( $doc, $no, array $versions ) {
		global $wpdb;
		$n    = Schema::table( 'node' );
		$m    = Schema::table( 'article_map' );
		$out  = array();
		$last = null;
		// 由新到舊追：遇到條號對照就換成舊條號
		$cur_no = (string) $no;
		$chain  = array();
		foreach ( array_reverse( $versions ) as $i => $v ) {
			$node = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$n} WHERE version_id = %d AND type = 'article' AND no = %s", $v->id, $cur_no ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$chain[] = array(
				'version' => $v,
				'node'    => $node,
				'no'      => $cur_no,
			);
			// 往前一版時，若有「前一版 → 這一版」的對照，換成舊條號
			$older = $wpdb->get_row( $wpdb->prepare( "SELECT old_no FROM {$m} WHERE new_version_id = %d AND new_no = %s LIMIT 1", $v->id, $cur_no ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $older ) {
				if ( null === $older->old_no ) {
					break; // 這條是全文修正時新增的
				}
				$cur_no = (string) $older->old_no;
			}
		}
		foreach ( array_reverse( $chain ) as $c ) {
			if ( ! $c['node'] ) {
				$last = null;
				continue;
			}
			if ( null === $last || $last !== $c['node']->content_hash ) {
				$out[] = array(
					'version' => $c['version'],
					'node'    => $c['node'],
					'old_no'  => (string) $c['no'] !== (string) $no ? $c['no'] : null,
				);
			}
			$last = $c['node']->content_hash;
		}
		return array_reverse( $out );
	}

	/**
	 * 全文搜尋（現行版）。中文用 LIKE：資料量小（約 3,500 個節點、現行版約 800 條），速度足夠，
	 * 而且 MySQL 與 MariaDB 都能用（MariaDB 沒有 ngram 全文索引）。
	 *
	 * @return object[] 每筆含 doc_key、title、no、content、score
	 */
	public static function search( $q, $limit = 50 ) {
		global $wpdb;
		$words = array_values( array_filter( preg_split( '/[\s　]+/u', trim( (string) $q ) ) ) );
		$words = array_slice( $words, 0, 5 );
		if ( ! $words ) {
			return array();
		}
		$d     = Schema::table( 'doc' );
		$n     = Schema::table( 'node' );
		$where = array( "n.type = 'article'", "d.shape = 'statute'" );
		$args  = array();
		foreach ( $words as $w ) {
			$where[] = '(n.content LIKE %s OR d.title LIKE %s)';
			$like    = '%' . $wpdb->esc_like( $w ) . '%';
			$args[]  = $like;
			$args[]  = $like;
		}
		if ( ! Settings::get( 'include_abolished' ) ) {
			$where[] = "d.status = 'active'";
		}
		$args[] = (int) $limit;
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT d.doc_key, d.title, d.level, d.status, n.no, n.no_raw, n.content FROM {$n} n JOIN {$d} d ON d.current_version_id = n.version_id
				 WHERE " . implode( ' AND ', $where ) . " ORDER BY d.status = 'active' DESC, d.level = 'law' DESC, d.doc_key, n.seq LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$args
			)
		);
		return $rows;
	}

	/**
	 * 條號正規化（網址或 API 參數）：「第 22-1 條」「22之1」「22-1」→ 22-1。
	 */
	public static function norm_no( $raw ) {
		$raw = trim( (string) $raw );
		if ( preg_match( '/^[0-9]+(-[0-9]+)?$/', $raw ) ) {
			return $raw;
		}
		$p = ArticleNo::parse( preg_match( '/^[0-9]+之[0-9]+$/u', $raw ) ? '第' . $raw . '條' : $raw );
		return $p ? $p['no'] : null;
	}
}
