<?php
/**
 * 版本查詢。
 *
 * @package UrLaws
 */

namespace UrLaws\Model;

use UrLaws\Import\Timeline;
use UrLaws\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Versions {

	/**
	 * 一部法規的所有版本（由舊到新），附上實際採用的起日與它的可信度。
	 *
	 * @return object[] 每筆加上 start（採用的起日）、start_status（reviewed／parsed／unknown）
	 */
	public static function for_doc( $doc_key ) {
		global $wpdb;
		$d    = Schema::table( 'doc' );
		$v    = Schema::table( 'version' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT v.* FROM {$v} v JOIN {$d} d ON d.id = v.doc_id WHERE d.doc_key = %s ORDER BY v.version_key ASC", $doc_key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $rows as $r ) {
			$r->start        = Timeline::start_of( $r );
			$r->start_status = 'reviewed' === $r->valid_from_status ? 'reviewed' : ( $r->valid_from_parsed ? 'parsed' : ( $r->start ? 'promulgated_only' : 'unknown' ) );
		}
		return $rows;
	}

	/**
	 * 某日期適用的版本。
	 *
	 * @param string $doc_key
	 * @param string $date Y-m-d
	 * @return array{status:string, version:?object}
	 *   status：found；before_first（早於收錄的最早版本，「此期間版本未收錄」）；not_found（沒有這部法規）
	 */
	public static function at( $doc_key, $date ) {
		$versions = self::for_doc( $doc_key );
		if ( ! $versions ) {
			return array(
				'status'  => 'not_found',
				'version' => null,
			);
		}
		$hit = null;
		foreach ( $versions as $v ) {
			if ( $v->start && strcmp( $v->start, $date ) <= 0 && ( null === $v->valid_to || strcmp( $date, $v->valid_to ) <= 0 ) ) {
				$hit = $v;
			}
		}
		if ( $hit ) {
			return array(
				'status'  => 'found',
				'version' => $hit,
			);
		}
		return array(
			'status'  => 'before_first',
			'version' => null,
		);
	}
}
