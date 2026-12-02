<?php
/**
 * 重算待辦（flag）。
 *
 * - dates_unreviewed：現行版本的施行日還沒人工核對
 * - review_stale：核對過的版本內容後來變了（核對時的雜湊 ≠ 現在的雜湊）
 * - basis_amended / basis_deleted：解釋函所解釋的條文，在現行版本已修正／刪除
 *
 * 已被人「略過」(dismissed) 的待辦，只要情況沒變就維持略過；情況消失的待辦標為 resolved。
 *
 * @package UrLaws
 */

namespace UrLaws\Import;

use UrLaws\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FlagCalculator {

	/**
	 * @return array{opened:int, resolved:int}
	 */
	public static function recompute( $bundle_id = null ) {
		global $wpdb;
		$doc  = Schema::table( 'doc' );
		$ver  = Schema::table( 'version' );
		$node = Schema::table( 'node' );
		$rel  = Schema::table( 'relation' );
		$flag = Schema::table( 'flag' );
		$map  = Schema::table( 'article_map' );

		$want = array(); // key => row

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT d.id AS doc_id, d.doc_key, v.id AS version_id, v.version_key, v.valid_from_status FROM {$doc} d JOIN {$ver} v ON v.id = d.current_version_id WHERE d.shape = 'statute' AND v.valid_from_status <> 'reviewed'" );
		foreach ( $rows as $r ) {
			$want[ "dates_unreviewed:version:{$r->version_id}" ] = array(
				'flag'        => 'dates_unreviewed',
				'doc_id'      => (int) $r->doc_id,
				'object_type' => 'version',
				'object_id'   => (int) $r->version_id,
				'detail'      => "{$r->doc_key} 現行版本（{$r->version_key}）的施行日尚未核對",
			);
		}

		$rows = $wpdb->get_results( "SELECT v.id, v.doc_id, v.version_key, d.doc_key FROM {$ver} v JOIN {$doc} d ON d.id = v.doc_id WHERE d.shape = 'statute' AND v.reviewed_hash IS NOT NULL AND v.reviewed_hash <> v.content_hash" );
		foreach ( $rows as $r ) {
			$want[ "review_stale:version:{$r->id}" ] = array(
				'flag'        => 'review_stale',
				'doc_id'      => (int) $r->doc_id,
				'object_type' => 'version',
				'object_id'   => (int) $r->id,
				'detail'      => "{$r->doc_key} 版本 {$r->version_key} 核對後內容又變了，請重新核對",
			);
		}

		// 解釋函依據：釘住版本的條文 vs 現行版本對應條文
		$rows = $wpdb->get_results(
			"SELECT r.id, r.from_doc_id, r.to_doc_id, r.to_no, r.to_version_id, d.current_version_id, d.doc_key, f.doc_key AS from_key
			 FROM {$rel} r JOIN {$doc} d ON d.id = r.to_doc_id JOIN {$doc} f ON f.id = r.from_doc_id
			 WHERE r.rel_type = 'interprets' AND r.to_version_id IS NOT NULL AND r.to_no IS NOT NULL"
		);
		foreach ( $rows as $r ) {
			if ( (int) $r->to_version_id === (int) $r->current_version_id ) {
				continue;
			}
			$old_hash = $wpdb->get_var( $wpdb->prepare( "SELECT content_hash FROM {$node} WHERE version_id = %d AND no = %s AND type = 'article' LIMIT 1", $r->to_version_id, $r->to_no ) );
			// 條號對照：全文修正後的新條號；沒有對照就用同條號
			$map_row = $wpdb->get_row( $wpdb->prepare( "SELECT new_no FROM {$map} WHERE old_version_id = %d AND old_no = %s LIMIT 1", $r->to_version_id, $r->to_no ) );
			$no      = $map_row ? $map_row->new_no : $r->to_no; // 對照表寫「刪除」時 new_no 為 NULL
			$cur    = null === $no ? null : $wpdb->get_row( $wpdb->prepare( "SELECT content_hash, deleted FROM {$node} WHERE version_id = %d AND no = %s AND type = 'article' LIMIT 1", $r->current_version_id, $no ) );

			if ( ! $cur || (int) $cur->deleted ) {
				$type   = 'basis_deleted';
				$detail = "{$r->from_key} 解釋的 {$r->doc_key} 第 {$r->to_no} 條，在現行版本已刪除或找不到";
			} elseif ( $cur->content_hash !== $old_hash ) {
				$type   = 'basis_amended';
				$detail = "{$r->from_key} 解釋的 {$r->doc_key} 第 {$r->to_no} 條" . ( $no !== $r->to_no ? "（現為第 {$no} 條）" : '' ) . '，內容已修正，請注意是否仍適用';
			} else {
				continue;
			}
			$want[ "{$type}:relation:{$r->id}" ] = array(
				'flag'        => $type,
				'doc_id'      => (int) $r->from_doc_id,
				'object_type' => 'relation',
				'object_id'   => (int) $r->id,
				'detail'      => $detail,
			);
		}

		$existing = $wpdb->get_results( "SELECT * FROM {$flag} WHERE flag IN ('dates_unreviewed','review_stale','basis_amended','basis_deleted') AND status <> 'resolved'" );
		// phpcs:enable

		$now      = current_time( 'mysql', true );
		$opened   = 0;
		$resolved = 0;
		$have     = array();
		foreach ( $existing as $e ) {
			$key = "{$e->flag}:{$e->object_type}:{$e->object_id}";
			if ( isset( $want[ $key ] ) ) {
				$have[ $key ] = true;
				if ( $e->detail !== $want[ $key ]['detail'] ) {
					$wpdb->update( $flag, array( 'detail' => $want[ $key ]['detail'], 'updated_at' => $now ), array( 'id' => $e->id ) );
				}
			} else {
				$wpdb->update( $flag, array( 'status' => 'resolved', 'updated_at' => $now ), array( 'id' => $e->id ) );
				$resolved++;
			}
		}
		foreach ( $want as $key => $row ) {
			if ( isset( $have[ $key ] ) ) {
				continue;
			}
			$wpdb->insert(
				$flag,
				$row + array(
					'status'     => 'open',
					'bundle_id'  => $bundle_id,
					'created_at' => $now,
					'updated_at' => $now,
				)
			);
			$opened++;
		}
		return array(
			'opened'   => $opened,
			'resolved' => $resolved,
		);
	}
}
