<?php
/**
 * 組出每種前台頁面要的資料。樣板只負責顯示。
 *
 * @package UrLaws
 */

namespace UrLaws\Front;

use UrLaws\Model\Laws;
use UrLaws\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Pages {

	/**
	 * @return array|null 頁面資料；null 表示 404
	 */
	public static function build( $type, $key, $vk, $no ) {
		switch ( $type ) {
			case 'index':
				return self::index();
			case 'search':
				return self::search();
			case 'doc':
				return self::doc( (string) $key, $vk ? (string) $vk : null );
			case 'article':
				return self::article( (string) $key, (string) $no, $vk ? (string) $vk : null );
		}
		return null;
	}

	private static function index() {
		$docs   = Laws::docs();
		$groups = array();
		foreach ( $docs as $d ) {
			$group              = 'active' !== $d->status ? 'abolished' : $d->level;
			$groups[ $group ][] = $d;
		}
		return array(
			'template'    => 'index',
			'title'       => '都市更新法規',
			'description' => '都市更新條例、危老條例及相關子法的現行條文與歷次版本，可查任一日期適用的條文。資料來源：全國法規資料庫、臺北市法規查詢系統。',
			'canonical'   => Router::url(),
			'groups'      => $groups,
			'count'       => count( $docs ),
		);
	}

	private static function search() {
		$q = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$q = mb_substr( $q, 0, 60 );
		return array(
			'template'    => 'search',
			'title'       => $q ? "「{$q}」的搜尋結果" : '搜尋法規',
			'description' => '搜尋都市更新相關法規的現行條文。',
			'canonical'   => Router::search_url(),
			'noindex'     => true,
			'q'           => $q,
			'results'     => $q ? Laws::search( $q, 100 ) : array(),
		);
	}

	/**
	 * 全文頁：現行版、指定版本、或 ?date= 指定日期。
	 */
	private static function doc( $key, $vk ) {
		$doc = Laws::doc( $key );
		if ( ! $doc ) {
			// 小寫 pcode 導向大寫
			if ( strtoupper( $key ) !== $key && Laws::doc( strtoupper( $key ) ) ) {
				return array( 'redirect' => Router::doc_url( strtoupper( $key ), $vk ) );
			}
			return null;
		}
		// 網址大小寫不同（資料庫比對不分大小寫）→ 轉到正式網址
		if ( $key !== $doc->doc_key ) {
			return array( 'redirect' => Router::doc_url( $doc->doc_key, $vk ) );
		}
		if ( 'interpretation' === $doc->level ) {
			return self::interpretation( $doc );
		}
		$date = self::date_param();
		$res  = Laws::resolve_version( $doc, $vk, $vk ? null : $date );
		if ( 'no_version' === $res['status'] ) {
			return null;
		}
		$v     = $res['version'];
		$nodes = $v ? Laws::nodes( $v->id ) : array();
		$label = $v ? self::version_label( $v, $doc ) : '';
		$title = $doc->title . ( 'current' !== $res['status'] && $v ? "（{$label}）" : '' );

		return array(
			'template'    => 'doc',
			'title'       => $title,
			'description' => self::doc_description( $doc, $v, $nodes ),
			// 指定日期的頁面 canonical 指向該版本；現行版指向不帶版本的網址
			'canonical'   => $v && 'current' !== $res['status'] && (int) $v->id !== (int) $doc->current_version_id ? Router::doc_url( $doc->doc_key, $v->version_key ) : Router::doc_url( $doc->doc_key ),
			'noindex'     => (bool) $date,
			'doc'         => $doc,
			'status'      => $res['status'],
			'date'        => $date,
			'version'     => $v,
			'versions'    => $res['versions'],
			'is_current'  => $v && (int) $v->id === (int) $doc->current_version_id,
			'dates'       => $v ? Laws::dates( $v ) : null,
			'nodes'       => $nodes,
			'relations'   => Laws::relations( $doc->id ),
		);
	}

	private static function article( $key, $no, $vk ) {
		$doc = Laws::doc( $key );
		$no  = Laws::norm_no( $no );
		if ( ! $doc || null === $no || 'statute' !== $doc->shape ) {
			return null;
		}
		if ( $key !== $doc->doc_key ) {
			return array( 'redirect' => Router::article_url( $doc->doc_key, $no, $vk ) );
		}
		$res = Laws::resolve_version( $doc, $vk, null );
		$v   = $res['version'];
		if ( ! $v ) {
			return null;
		}
		$found = Laws::nodes( $v->id, $no );
		if ( ! $found ) {
			return null;
		}
		$node       = $found[0];
		$is_current = (int) $v->id === (int) $doc->current_version_id;
		$heading    = $node->no_raw ? $node->no_raw : "第 {$no} 條";
		return array(
			'template'        => 'article',
			'title'           => "{$doc->title} {$heading}" . ( $is_current ? '' : '（' . self::version_label( $v, $doc ) . '）' ),
			'description'     => mb_substr( preg_replace( '/\s+/u', '', $node->content ), 0, 120 ),
			'canonical'       => Router::article_url( $doc->doc_key, $no, $is_current ? null : $v->version_key ),
			'doc'             => $doc,
			'version'         => $v,
			'versions'        => $res['versions'],
			'is_current'      => $is_current,
			'dates'           => Laws::dates( $v ),
			'node'            => $node,
			'no'              => $no,
			'history'         => Laws::article_history( $doc, $no, $res['versions'] ),
			'children'        => $is_current ? Laws::children_of_article( $doc->id, $no ) : array(),
			'interpretations' => $is_current ? Laws::interpretations_for( $doc, $no ) : array(),
			'prev_next'       => self::prev_next( $v->id, $node->seq ),
		);
	}

	private static function interpretation( $doc ) {
		$v     = Laws::resolve_version( $doc )['version'];
		$nodes = $v ? Laws::nodes( $v->id ) : array();
		return array(
			'template'    => 'interpretation',
			'title'       => $doc->title,
			'description' => trim( $doc->authority . ' ' . $doc->doc_number . ' ' . $doc->title ),
			'canonical'   => Router::doc_url( $doc->doc_key ),
			'doc'         => $doc,
			'nodes'       => $nodes,
			'targets'     => \UrLaws\Edit\Editor::interprets_refs( (int) $doc->id ),
		);
	}

	// ── 小工具

	private static function date_param() {
		$d = isset( $_GET['date'] ) ? sanitize_text_field( wp_unslash( $_GET['date'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return $d;
		}
		return null;
	}

	public static function version_label( $v, $doc = null ) {
		$d = $v->version_key;
		return sprintf( '%s-%s-%s 版', substr( $d, 0, 4 ), substr( $d, 4, 2 ), substr( $d, 6, 2 ) );
	}

	private static function doc_description( $doc, $v, array $nodes ) {
		$first = '';
		foreach ( $nodes as $n ) {
			if ( 'article' === $n->type ) {
				$first = preg_replace( '/\s+/u', '', $n->content );
				break;
			}
		}
		$count = count(
			array_filter(
				$nodes,
				function ( $n ) {
					return 'article' === $n->type;
				}
			)
		);
		return mb_substr( "{$doc->title}全文 {$count} 條。{$first}", 0, 150 );
	}

	private static function prev_next( $version_id, $seq ) {
		global $wpdb;
		$n    = \UrLaws\Schema::table( 'node' );
		$prev = $wpdb->get_row( $wpdb->prepare( "SELECT no, no_raw FROM {$n} WHERE version_id = %d AND type = 'article' AND seq < %d ORDER BY seq DESC LIMIT 1", $version_id, $seq ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$next = $wpdb->get_row( $wpdb->prepare( "SELECT no, no_raw FROM {$n} WHERE version_id = %d AND type = 'article' AND seq > %d ORDER BY seq ASC LIMIT 1", $version_id, $seq ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array(
			'prev' => $prev,
			'next' => $next,
		);
	}

	/**
	 * 條文顯示：把來源的固定寬度斷行接回去（只改顯示，資料庫保留原文）。
	 *
	 * 一行若不是以句末標點結束、下一行也不是款目開頭（一、（一）1. 等），就視為同一句被硬斷行。
	 *
	 * @return string 已跳脫的 HTML
	 */
	public static function text_html( $text ) {
		$lines = explode( "\n", str_replace( array( "\r\n", "\r" ), "\n", (string) $text ) );
		$out   = array();
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$starts_item = (bool) preg_match( '/^(?:[一二三四五六七八九十百]+[、\s]|[（(][一二三四五六七八九十百0-9]+[）)]|[0-9]+[\.、．]|第[一二三四五六七八九十百0-9]+[款目項])/u', $line );
			if ( $out && ! $starts_item && ! preg_match( '/[。：；！？」』）)]$/u', end( $out ) ) ) {
				$out[ count( $out ) - 1 ] .= $line;
			} else {
				$out[] = $line;
			}
		}
		return implode( '<br>', array_map( 'esc_html', $out ) );
	}

	/**
	 * 搜尋結果摘要：以第一個找到的關鍵字為中心截取，關鍵字加上 <mark>。
	 *
	 * @return string 已跳脫的 HTML
	 */
	public static function excerpt_html( $text, $q, $len = 140 ) {
		$text  = preg_replace( '/\s+/u', '', (string) $text );
		$words = array_values( array_filter( preg_split( '/[\s　]+/u', (string) $q ) ) );
		$pos   = 0;
		foreach ( $words as $w ) {
			$p = mb_strpos( $text, $w );
			if ( false !== $p ) {
				$pos = $p;
				break;
			}
		}
		$start = max( 0, $pos - (int) ( $len / 3 ) );
		$cut   = mb_substr( $text, $start, $len );
		$html  = ( $start > 0 ? '…' : '' ) . esc_html( $cut ) . ( $start + $len < mb_strlen( $text ) ? '…' : '' );
		foreach ( $words as $w ) {
			$html = str_replace( esc_html( $w ), '<mark>' . esc_html( $w ) . '</mark>', $html );
		}
		return $html;
	}

	/**
	 * 日期顯示：已核對直接顯示；未核對加註設定的文字（預設「施行日未經核對」）。
	 */
	public static function date_text( array $dates ) {
		$from = $dates['valid_from'] ? $dates['valid_from'] : '—';
		$out  = '施行日 ' . $from;
		if ( $dates['valid_to'] ) {
			$out .= ' 至 ' . $dates['valid_to'];
		}
		if ( ! $dates['reviewed'] ) {
			$out .= '（' . Settings::get( 'unreviewed_label' ) . '）';
		}
		return $out;
	}
}
