<?php
/**
 * 重算一部法規各版本的施行迄日（valid_to）與現行版本。
 *
 * 每版的起日：人工核對的 valid_from 優先，其次是解析值，再其次是公布日解析值。
 * 迄日 = 下一版起日的前一天。最後一版迄日為空（現行）。
 *
 * @package UrLaws
 */

namespace UrLaws\Import;

use UrLaws\Schema;
use UrLaws\Support\RocDate;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Timeline {

	public static function start_of( $v ) {
		if ( 'reviewed' === $v->valid_from_status && $v->valid_from ) {
			return $v->valid_from;
		}
		if ( $v->valid_from_parsed ) {
			return $v->valid_from_parsed;
		}
		return $v->promulgated_parsed ? $v->promulgated_parsed : null;
	}

	public static function recompute( $doc_id ) {
		global $wpdb;
		$vt       = Schema::table( 'version' );
		$versions = $wpdb->get_results( $wpdb->prepare( "SELECT id, version_key, valid_from, valid_from_status, valid_from_parsed, promulgated_parsed, valid_to FROM {$vt} WHERE doc_id = %d ORDER BY version_key ASC", $doc_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count    = count( $versions );
		for ( $i = 0; $i < $count; $i++ ) {
			$next_start = $i + 1 < $count ? self::start_of( $versions[ $i + 1 ] ) : null;
			$valid_to   = $next_start ? RocDate::add_days( $next_start, -1 ) : null;
			if ( $valid_to !== $versions[ $i ]->valid_to ) {
				$wpdb->update( $vt, array( 'valid_to' => $valid_to ), array( 'id' => $versions[ $i ]->id ), array( '%s' ), array( '%d' ) );
			}
		}
		$current = $count ? $versions[ $count - 1 ]->id : null;
		$wpdb->update( Schema::table( 'doc' ), array( 'current_version_id' => $current ), array( 'id' => $doc_id ), array( '%d' ), array( '%d' ) );
	}
}
