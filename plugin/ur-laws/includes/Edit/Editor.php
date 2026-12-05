<?php
/**
 * 後台的所有人工修改都經過這裡：驗證 → 寫入 → 修改紀錄 → 重算版本起迄與待辦。
 *
 * 規則（docs/架構與功能規格.md 第一、三節）：
 * - 只改人工欄位；匯入來的條文、自動關聯唯讀。
 * - 每次修改都寫 revision，changes 存「改前、改後」，供還原。
 * - 刪除只限人工資料（人工關聯、條號對照、尚未被引用的人工解釋函）。
 *
 * @package UrLaws
 */

namespace UrLaws\Edit;

use UrLaws\Import\FlagCalculator;
use UrLaws\Import\Timeline;
use UrLaws\Revisions;
use UrLaws\Schema;
use UrLaws\Support\ArticleNo;
use UrLaws\Support\ContentHash;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Editor {

	/** 版本的人工欄位（還原時只允許動這些） */
	const VERSION_FIELDS = array( 'promulgated', 'valid_from', 'valid_from_status', 'effective_note', 'reviewed_by', 'reviewed_at', 'reviewed_hash' );

	/** 文件的人工欄位 */
	const DOC_FIELDS = array( 'status', 'status_note', 'status_origin', 'title', 'authority', 'doc_number', 'issued', 'source_url', 'retrieved' );

	// ─────────────────────────── 版本核對

	/**
	 * 儲存某一版的核對結果。
	 *
	 * @param int    $version_id
	 * @param array  $in promulgated、valid_from（Y-m-d 或空白）、effective_note、article_effective（「條號=日期」一行一筆）
	 * @return true
	 * @throws EditException
	 */
	public static function review_version( $version_id, array $in ) {
		global $wpdb;
		$vt = Schema::table( 'version' );
		$v  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$vt} WHERE id = %d", $version_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $v ) {
			throw new EditException( '找不到這個版本。' );
		}

		$promulgated = self::date_or_null( isset( $in['promulgated'] ) ? $in['promulgated'] : '', '公布日' );
		$valid_from  = self::date_or_null( isset( $in['valid_from'] ) ? $in['valid_from'] : '', '施行日' );
		if ( ! $valid_from ) {
			throw new EditException( '核對時一定要填施行日。若施行日真的無法確定，請在「施行說明」寫明原因，並先不要按核對。' );
		}
		if ( $promulgated && strcmp( $valid_from, $promulgated ) < 0 ) {
			throw new EditException( '施行日不能早於公布日。' );
		}
		$note = sanitize_textarea_field( isset( $in['effective_note'] ) ? $in['effective_note'] : '' );

		// 分別施行：「條號=日期」
		$article_effective = self::parse_article_effective( isset( $in['article_effective'] ) ? $in['article_effective'] : '', $version_id );

		$new = array(
			'promulgated'       => $promulgated,
			'valid_from'        => $valid_from,
			'valid_from_status' => 'reviewed',
			'effective_note'    => $note,
			'reviewed_by'       => get_current_user_id(),
			'reviewed_at'       => current_time( 'mysql', true ),
			'reviewed_hash'     => $v['content_hash'],
		);
		$old = array_intersect_key( $v, $new );

		$old_ae = self::article_effective_map( $version_id );
		$wpdb->query( 'START TRANSACTION' );
		$wpdb->update( $vt, $new + array( 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $version_id ) );
		self::save_article_effective( $version_id, $article_effective );
		$diff = Revisions::diff( $old, $new );
		unset( $diff['reviewed_at'] );
		if ( $old_ae !== $article_effective ) {
			$diff['article_effective'] = array( $old_ae, $article_effective );
		}
		Revisions::record( 'version', $version_id, 'update', $diff, 'admin' );
		Timeline::recompute( (int) $v['doc_id'] );
		FlagCalculator::recompute();
		$wpdb->query( 'COMMIT' );
		return true;
	}

	/**
	 * 取消核對：回到程式推算值，前台改回「未經核對」。
	 */
	public static function unreview_version( $version_id ) {
		global $wpdb;
		$vt = Schema::table( 'version' );
		$v  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$vt} WHERE id = %d", $version_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $v ) {
			throw new EditException( '找不到這個版本。' );
		}
		$new = array(
			'valid_from_status' => $v['valid_from_parsed'] ? 'parsed' : 'unknown',
			'reviewed_by'       => null,
			'reviewed_at'       => null,
			'reviewed_hash'     => null,
		);
		$old = array_intersect_key( $v, $new );
		$wpdb->update( $vt, $new, array( 'id' => $version_id ) );
		Revisions::record( 'version', $version_id, 'update', Revisions::diff( $old, $new ), 'admin' );
		Timeline::recompute( (int) $v['doc_id'] );
		FlagCalculator::recompute();
		return true;
	}

	/**
	 * @return array<string,string> 條號 => 日期
	 */
	public static function article_effective_map( $version_id ) {
		global $wpdb;
		$nt   = Schema::table( 'node' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT no, effective_from FROM {$nt} WHERE version_id = %d AND effective_from IS NOT NULL ORDER BY seq", $version_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( $rows as $r ) {
			$out[ (string) $r->no ] = $r->effective_from;
		}
		return $out;
	}

	private static function parse_article_effective( $raw, $version_id ) {
		global $wpdb;
		$nt  = Schema::table( 'node' );
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $raw ) as $i => $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( ! preg_match( '/^(?:第\s*)?([0-9]+(?:-[0-9]+)?)\s*(?:條)?\s*[=＝:：]\s*(\d{4}-\d{2}-\d{2})$/u', $line, $m ) ) {
				throw new EditException( '分別施行第 ' . ( $i + 1 ) . ' 行格式不對，請寫成「28=2026-06-30」：' . $line );
			}
			$date   = self::date_or_null( $m[2], '分別施行日期' );
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$nt} WHERE version_id = %d AND type = 'article' AND no = %s", $version_id, $m[1] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! $exists ) {
				throw new EditException( "這一版沒有第 {$m[1]} 條。" );
			}
			$out[ $m[1] ] = $date;
		}
		return $out;
	}

	private static function save_article_effective( $version_id, array $map ) {
		global $wpdb;
		$nt = Schema::table( 'node' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$nt} SET effective_from = NULL WHERE version_id = %d", $version_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $map as $no => $date ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$nt} SET effective_from = %s WHERE version_id = %d AND type = 'article' AND no = %s", $date, $version_id, $no ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}

	// ─────────────────────────── 法規狀態（人工覆寫）

	/**
	 * @param string $status active／abolished／revoked；'auto' 表示交回匯入決定
	 */
	public static function set_doc_status( $doc_id, $status, $note ) {
		global $wpdb;
		$dt  = Schema::table( 'doc' );
		$doc = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$dt} WHERE id = %d", $doc_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $doc ) {
			throw new EditException( '找不到這部法規。' );
		}
		if ( 'auto' === $status ) {
			$new = array( 'status_origin' => 'auto' );
		} else {
			if ( ! in_array( $status, Schema::DOC_STATUSES, true ) ) {
				throw new EditException( '狀態不合法。' );
			}
			$new = array(
				'status'        => $status,
				'status_note'   => sanitize_textarea_field( $note ),
				'status_origin' => 'manual',
			);
		}
		$old = array_intersect_key( $doc, $new );
		$wpdb->update( $dt, $new + array( 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $doc_id ) );
		Revisions::record( 'doc', $doc_id, 'update', Revisions::diff( $old, $new ), 'admin' );
		return true;
	}

	// ─────────────────────────── 人工關聯

	/**
	 * @param array $in rel_type、from（doc_key#條號）、to（doc_key#條號）、note
	 * @return int 關聯 id
	 */
	public static function add_relation( array $in ) {
		global $wpdb;
		$type = isset( $in['rel_type'] ) ? $in['rel_type'] : '';
		if ( ! in_array( $type, array( 'authorizes', 'cites', 'supplements', 'supersedes' ), true ) ) {
			throw new EditException( '關聯類型不合法（解釋關係請在「解釋函」頁設定）。' );
		}
		$from = self::resolve_ref( isset( $in['from'] ) ? $in['from'] : '', '主動方' );
		$to   = self::resolve_ref( isset( $in['to'] ) ? $in['to'] : '', '被動方' );
		if ( $from['doc_id'] === $to['doc_id'] && $from['no'] === $to['no'] ) {
			throw new EditException( '關聯的兩端不能相同。' );
		}
		$row = array(
			'rel_type'        => $type,
			'from_doc_id'     => $from['doc_id'],
			'from_no'         => $from['no'],
			'from_version_id' => $from['version_id'],
			'to_doc_id'       => $to['doc_id'],
			'to_no'           => $to['no'],
			'to_version_id'   => $to['version_id'],
			'origin'          => 'manual',
			'note'            => substr( sanitize_text_field( isset( $in['note'] ) ? $in['note'] : '' ), 0, 255 ),
			'created_by'      => get_current_user_id(),
			'created_at'      => current_time( 'mysql', true ),
		);
		$wpdb->insert( Schema::table( 'relation' ), $row );
		$id = (int) $wpdb->insert_id;
		Revisions::record( 'relation', $id, 'create', self::snapshot( $row, true ), 'admin' );
		FlagCalculator::recompute();
		return $id;
	}

	public static function delete_relation( $id ) {
		global $wpdb;
		$rt  = Schema::table( 'relation' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$rt} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $row ) {
			throw new EditException( '找不到這筆關聯。' );
		}
		if ( 'manual' !== $row['origin'] ) {
			throw new EditException( '自動抽出的關聯由匯入維護，不能在後台刪除。' );
		}
		$wpdb->delete( $rt, array( 'id' => $id ) );
		// 快照保留原 id，還原時照原 id 寫回，其他地方的參照才不會斷。
		Revisions::record( 'relation', $id, 'delete', self::snapshot( $row, false ), 'admin' );
		FlagCalculator::recompute();
		return true;
	}

	/**
	 * 「D0070008#65」「D0070008#65@20190130」「D0070008」→ id。
	 *
	 * @return array{doc_id:int, doc_key:string, no:?string, version_id:?int}
	 */
	public static function resolve_ref( $ref, $label = '參照' ) {
		global $wpdb;
		$ref = strtoupper( trim( preg_replace( '/\s+/u', '', (string) $ref ) ) );
		if ( ! preg_match( '/^([A-Z0-9:_\-]+?)(?:#(?:第)?([0-9]+(?:-[0-9]+)?)(?:條)?)?(?:@([0-9]{8}))?$/u', $ref, $m ) ) {
			throw new EditException( "{$label}格式不對：{$ref}（例：D0070008#65 或 D0070008#65@20190130）" );
		}
		$dt  = Schema::table( 'doc' );
		$doc = $wpdb->get_row( $wpdb->prepare( "SELECT id, current_version_id FROM {$dt} WHERE doc_key = %s", $m[1] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $doc ) {
			throw new EditException( "{$label}的法規 {$m[1]} 不在網站上。" );
		}
		$no         = isset( $m[2] ) && '' !== $m[2] ? $m[2] : null;
		$version_id = null;
		if ( ! empty( $m[3] ) ) {
			$version_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Schema::table( 'version' ) . ' WHERE doc_id = %d AND version_key = %s', $doc->id, $m[3] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( ! $version_id ) {
				throw new EditException( "{$label}：{$m[1]} 沒有 {$m[3]} 這個版本。" );
			}
		}
		if ( $no ) {
			$check_version = $version_id ? $version_id : (int) $doc->current_version_id;
			$exists        = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Schema::table( 'node' ) . " WHERE version_id = %d AND type = 'article' AND no = %s", $check_version, $no ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( ! $exists ) {
				throw new EditException( "{$label}：{$m[1]} " . ( $version_id ? "{$m[3]} 版" : '現行版' ) . "沒有第 {$no} 條。" );
			}
		}
		return array(
			'doc_id'     => (int) $doc->id,
			'doc_key'    => $m[1],
			'no'         => $no,
			'version_id' => $version_id ? $version_id : null,
		);
	}

	// ─────────────────────────── 解釋函

	/**
	 * 新增或修改一件解釋函。
	 *
	 * @param int   $doc_id 0 表示新增
	 * @param array $in doc_number、issued、authority、title、subject（主旨）、body（說明）、
	 *                  interprets（一行一筆 D0070008#51@20241113）、status、status_note、source_url
	 * @return int doc_id
	 */
	public static function save_interpretation( $doc_id, array $in ) {
		global $wpdb;
		$dt  = Schema::table( 'doc' );
		$vt  = Schema::table( 'version' );
		$nt  = Schema::table( 'node' );
		$rt  = Schema::table( 'relation' );
		$now = current_time( 'mysql', true );

		$number = sanitize_text_field( isset( $in['doc_number'] ) ? $in['doc_number'] : '' );
		$issued = self::date_or_null( isset( $in['issued'] ) ? $in['issued'] : '', '發文日期' );
		$title  = sanitize_text_field( isset( $in['title'] ) ? $in['title'] : '' );
		$subj   = sanitize_textarea_field( isset( $in['subject'] ) ? $in['subject'] : '' );
		$body   = sanitize_textarea_field( isset( $in['body'] ) ? $in['body'] : '' );
		$auth   = sanitize_text_field( isset( $in['authority'] ) ? $in['authority'] : '' );
		$status = isset( $in['status'] ) && 'revoked' === $in['status'] ? 'revoked' : 'active';
		foreach ( array( '發文字號' => $number, '發文日期' => $issued, '發文機關' => $auth, '解釋條目' => $title, '主旨' => $subj ) as $label => $val ) {
			if ( ! $val ) {
				throw new EditException( "請填{$label}。" );
			}
		}

		// 解釋條文：一定要釘版本（否則無法判斷修法後是否過時）
		$targets = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) ( isset( $in['interprets'] ) ? $in['interprets'] : '' ) ) as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$ref = self::resolve_ref( $line, '解釋條文' );
			if ( ! $ref['no'] || ! $ref['version_id'] ) {
				throw new EditException( '解釋條文要寫到版本與條號，例如 D0070008#51@20241113：' . trim( $line ) );
			}
			$targets[] = $ref;
		}
		if ( ! $targets ) {
			throw new EditException( '請至少填一條「解釋條文」。' );
		}

		$doc_fields = array(
			'title'       => $title,
			'authority'   => $auth,
			'doc_number'  => $number,
			'issued'      => $issued,
			'status'      => $status,
			'status_note' => sanitize_textarea_field( isset( $in['status_note'] ) ? $in['status_note'] : '' ),
			'source_url'  => esc_url_raw( isset( $in['source_url'] ) ? $in['source_url'] : '' ),
			'retrieved'   => self::date_or_null( isset( $in['retrieved'] ) ? $in['retrieved'] : '', '取得日期' ),
		);
		$nodes = array(
			array(
				'type'    => 'section',
				'no'      => '主旨',
				'content' => $subj,
			),
		);
		if ( '' !== $body ) {
			$nodes[] = array(
				'type'    => 'section',
				'no'      => '說明',
				'content' => $body,
			);
		}
		$hash = ContentHash::version( $nodes );
		$vk   = str_replace( '-', '', $issued );

		$wpdb->query( 'START TRANSACTION' );
		try {
			if ( $doc_id ) {
				$old = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$dt} WHERE id = %d AND level = 'interpretation'", $doc_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( ! $old ) {
					throw new EditException( '找不到這件解釋函。' );
				}
				$wpdb->update( $dt, $doc_fields + array( 'updated_at' => $now ), array( 'id' => $doc_id ) );
				$diff = Revisions::diff( array_intersect_key( $old, $doc_fields ), $doc_fields );
				$ver  = $wpdb->get_row( $wpdb->prepare( "SELECT id, content_hash, version_key FROM {$vt} WHERE id = %d", $old['current_version_id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( $ver->content_hash !== $hash || $ver->version_key !== $vk ) {
					$old_nodes = $wpdb->get_results( $wpdb->prepare( "SELECT no, content FROM {$nt} WHERE version_id = %d ORDER BY seq", $ver->id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					// 解釋函是人工輸入，存檔即視為核對：核對雜湊跟著更新，不會被誤判為「核對過期」。
					$wpdb->update( $vt, array( 'version_key' => $vk, 'content_hash' => $hash, 'reviewed_hash' => $hash, 'reviewed_by' => get_current_user_id(), 'reviewed_at' => $now, 'title' => $title, 'promulgated' => $issued, 'valid_from' => $issued, 'updated_at' => $now ), array( 'id' => $ver->id ) );
					$wpdb->delete( $nt, array( 'version_id' => $ver->id ) );
					self::insert_section_nodes( $ver->id, $nodes );
					$diff['content'] = array( $old_nodes, array_map( function ( $n ) { return array( 'no' => $n['no'], 'content' => $n['content'] ); }, $nodes ) );
				}
				$version_id = (int) $ver->id;
			} else {
				$key = self::interpretation_key( $issued, $number );
				$wpdb->insert(
					$dt,
					$doc_fields + array(
						'doc_key'       => $key,
						'shape'         => 'single',
						'level'         => 'interpretation',
						'jurisdiction'  => sanitize_key( isset( $in['jurisdiction'] ) ? $in['jurisdiction'] : 'central' ),
						'status_origin' => 'manual',
						'source_system' => 'manual',
						'origin'        => 'manual',
						'created_at'    => $now,
						'updated_at'    => $now,
					)
				);
				$doc_id = (int) $wpdb->insert_id;
				$wpdb->insert(
					$vt,
					array(
						'doc_id'            => $doc_id,
						'version_key'       => $vk,
						'origin'            => 'manual',
						'source_system'     => 'manual',
						'title'             => $title,
						'content_hash'      => $hash,
						'promulgated'       => $issued,
						'valid_from'        => $issued,
						'valid_from_status' => 'reviewed',
						'reviewed_by'       => get_current_user_id(),
						'reviewed_at'       => $now,
						'reviewed_hash'     => $hash,
						'created_at'        => $now,
						'updated_at'        => $now,
					)
				);
				$version_id = (int) $wpdb->insert_id;
				self::insert_section_nodes( $version_id, $nodes );
				$wpdb->update( $dt, array( 'current_version_id' => $version_id ), array( 'id' => $doc_id ) );
				$diff = array( 'doc_key' => array( null, $key ) ) + self::snapshot( $doc_fields, true );
			}

			// 解釋關係整批換掉（只動這件函釋自己的 interprets）
			$old_refs = self::interprets_refs( $doc_id );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$rt} WHERE from_doc_id = %d AND rel_type = 'interprets'", $doc_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $targets as $t ) {
				$wpdb->insert(
					$rt,
					array(
						'rel_type'        => 'interprets',
						'from_doc_id'     => $doc_id,
						'from_version_id' => $version_id,
						'to_doc_id'       => $t['doc_id'],
						'to_no'           => $t['no'],
						'to_version_id'   => $t['version_id'],
						'origin'          => 'manual',
						'created_by'      => get_current_user_id(),
						'created_at'      => $now,
					)
				);
			}
			$new_refs = self::interprets_refs( $doc_id );
			if ( $old_refs !== $new_refs ) {
				$diff['interprets'] = array( $old_refs, $new_refs );
			}
			Revisions::record( 'doc', $doc_id, $diff && isset( $diff['doc_key'] ) ? 'create' : 'update', $diff, 'admin' );
			FlagCalculator::recompute();
			$wpdb->query( 'COMMIT' );
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			throw $e;
		}
		return $doc_id;
	}

	/**
	 * 解釋函的 doc_key：int-發文日期-字號數字（字號數字取最長的一串數字）。
	 */
	public static function interpretation_key( $issued, $number ) {
		global $wpdb;
		preg_match_all( '/\d+/', (string) $number, $m );
		$digits = $m[0] ? array_reduce( $m[0], function ( $a, $b ) { return strlen( $b ) > strlen( $a ) ? $b : $a; }, '' ) : '';
		$base   = 'int-' . str_replace( '-', '', $issued ) . ( $digits ? '-' . substr( $digits, -16 ) : '' );
		$key    = $base;
		$i      = 2;
		while ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Schema::table( 'doc' ) . ' WHERE doc_key = %s', $key ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$key = $base . '-' . $i++;
		}
		return $key;
	}

	/**
	 * @return string[] 「D0070008#51@20241113」
	 */
	public static function interprets_refs( $doc_id ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT d.doc_key, r.to_no, v.version_key FROM ' . Schema::table( 'relation' ) . ' r JOIN ' . Schema::table( 'doc' ) . ' d ON d.id = r.to_doc_id LEFT JOIN ' . Schema::table( 'version' ) . " v ON v.id = r.to_version_id WHERE r.from_doc_id = %d AND r.rel_type = 'interprets' ORDER BY r.id", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$doc_id
			)
		);
		return array_map(
			function ( $r ) {
				return $r->doc_key . '#' . $r->to_no . ( $r->version_key ? '@' . $r->version_key : '' );
			},
			$rows
		);
	}

	private static function insert_section_nodes( $version_id, array $nodes ) {
		global $wpdb;
		foreach ( array_values( $nodes ) as $i => $n ) {
			$wpdb->insert(
				Schema::table( 'node' ),
				array(
					'version_id'   => $version_id,
					'seq'          => $i,
					'type'         => 'section',
					'no'           => $n['no'],
					'content'      => ContentHash::normalize_text( $n['content'] ),
					'content_hash' => ContentHash::node( $n ),
				)
			);
		}
	}

	// ─────────────────────────── 條號對照

	/**
	 * 整批取代某兩版之間的條號對照。
	 *
	 * @param string $csv 每行「舊條號,新條號[,類型]」；新條號空白＝刪除、舊條號空白＝新增
	 * @return array{rows:int, warnings:string[]}
	 */
	public static function save_article_map( $old_version_id, $new_version_id, $csv ) {
		global $wpdb;
		$mt = Schema::table( 'article_map' );
		$vt = Schema::table( 'version' );
		$nt = Schema::table( 'node' );
		$a  = $wpdb->get_row( $wpdb->prepare( "SELECT id, doc_id, version_key FROM {$vt} WHERE id = %d", $old_version_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$b  = $wpdb->get_row( $wpdb->prepare( "SELECT id, doc_id, version_key FROM {$vt} WHERE id = %d", $new_version_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $a || ! $b || $a->doc_id !== $b->doc_id ) {
			throw new EditException( '請選同一部法規的兩個版本。' );
		}
		if ( strcmp( $a->version_key, $b->version_key ) >= 0 ) {
			throw new EditException( '「舊版」要早於「新版」。' );
		}
		$exists = function ( $version_id, $no ) use ( $wpdb, $nt ) {
			return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$nt} WHERE version_id = %d AND type = 'article' AND no = %s", $version_id, $no ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		};

		$rows   = array();
		$errors = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $csv ) as $i => $line ) {
			$line = trim( preg_replace( '/^\xEF\xBB\xBF/', '', $line ) );
			if ( '' === $line || 0 === strpos( $line, '#' ) || preg_match( '/^(old|舊)/iu', $line ) ) {
				continue;
			}
			$cols = array_map( 'trim', str_getcsv( $line ) );
			$old  = self::norm_no( isset( $cols[0] ) ? $cols[0] : '' );
			$new  = self::norm_no( isset( $cols[1] ) ? $cols[1] : '' );
			$type = isset( $cols[2] ) && '' !== $cols[2] ? $cols[2] : ( null === $old ? 'added' : ( null === $new ? 'deleted' : 'same' ) );
			$n    = $i + 1;
			if ( null === $old && null === $new ) {
				$errors[] = "第 {$n} 行兩邊都空白";
				continue;
			}
			if ( ! in_array( $type, Schema::MAP_TYPES, true ) ) {
				$errors[] = "第 {$n} 行類型不合法：{$type}";
				continue;
			}
			if ( null !== $old && ! $exists( $a->id, $old ) ) {
				$errors[] = "第 {$n} 行：舊版（{$a->version_key}）沒有第 {$old} 條";
			}
			if ( null !== $new && ! $exists( $b->id, $new ) ) {
				$errors[] = "第 {$n} 行：新版（{$b->version_key}）沒有第 {$new} 條";
			}
			$rows[] = array(
				'old_version_id' => $a->id,
				'old_no'         => $old,
				'new_version_id' => $b->id,
				'new_no'         => $new,
				'map_type'       => $type,
				'origin'         => 'manual',
			);
		}
		if ( $errors ) {
			throw new EditException( implode( "\n", array_slice( $errors, 0, 30 ) ) );
		}

		$before = $wpdb->get_results( $wpdb->prepare( "SELECT old_no, new_no, map_type FROM {$mt} WHERE old_version_id = %d AND new_version_id = %d ORDER BY id", $a->id, $b->id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( 'START TRANSACTION' );
		$wpdb->delete( $mt, array( 'old_version_id' => $a->id, 'new_version_id' => $b->id ) );
		foreach ( $rows as $r ) {
			$wpdb->insert( $mt, $r );
		}
		$after = array_map(
			function ( $r ) {
				return array( 'old_no' => $r['old_no'], 'new_no' => $r['new_no'], 'map_type' => $r['map_type'] );
			},
			$rows
		);
		Revisions::record( 'article_map', (int) $a->id, 'update', array( 'pair' => array( null, array( (int) $a->id, (int) $b->id ) ), 'rows' => array( $before, $after ) ), 'admin' );
		FlagCalculator::recompute();
		$wpdb->query( 'COMMIT' );
		return array(
			'rows'     => count( $rows ),
			'warnings' => array(),
		);
	}

	private static function norm_no( $s ) {
		$s = trim( (string) $s );
		if ( '' === $s ) {
			return null;
		}
		$p = ArticleNo::parse( preg_match( '/^[0-9]+(-[0-9]+)?$/', $s ) ? "第{$s}條" : $s );
		if ( ! $p ) {
			throw new EditException( "條號看不懂：{$s}" );
		}
		return $p['no'];
	}

	// ─────────────────────────── 待辦

	public static function set_flag_status( $flag_id, $status ) {
		global $wpdb;
		if ( ! in_array( $status, array( 'open', 'dismissed' ), true ) ) {
			throw new EditException( '狀態不合法。' );
		}
		$ft  = Schema::table( 'flag' );
		$old = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$ft} WHERE id = %d", $flag_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( null === $old ) {
			throw new EditException( '找不到這筆待辦。' );
		}
		$wpdb->update( $ft, array( 'status' => $status, 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $flag_id ) );
		Revisions::record( 'flag', $flag_id, 'update', array( 'status' => array( $old, $status ) ), 'admin' );
		return true;
	}

	// ─────────────────────────── 還原

	/**
	 * 把一筆修改紀錄還原（套用「改前」的值）。只支援人工資料。
	 */
	public static function restore( $revision_id ) {
		global $wpdb;
		$rev = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'revision' ) . ' WHERE id = %d', $revision_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! $rev ) {
			throw new EditException( '找不到這筆紀錄。' );
		}
		if ( 'bundle' === $rev->source ) {
			throw new EditException( '匯入造成的變更不能在這裡還原（條文以來源為準）。' );
		}
		$changes = json_decode( $rev->changes, true );
		if ( ! is_array( $changes ) ) {
			throw new EditException( '這筆紀錄的內容無法解讀。' );
		}
		$old = array();
		foreach ( $changes as $field => $pair ) {
			$old[ $field ] = is_array( $pair ) && array_key_exists( 0, $pair ) ? $pair[0] : null;
		}

		switch ( $rev->object_type ) {
			case 'version':
				$fields = array_intersect_key( $old, array_flip( self::VERSION_FIELDS ) );
				$table  = Schema::table( 'version' );
				$cur    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $rev->object_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( ! $cur ) {
					throw new EditException( '這個版本已不存在。' );
				}
				if ( $fields ) {
					$wpdb->update( $table, $fields, array( 'id' => $rev->object_id ) );
				}
				if ( array_key_exists( 'article_effective', $old ) ) {
					self::save_article_effective( (int) $rev->object_id, (array) $old['article_effective'] );
				}
				Revisions::record( 'version', (int) $rev->object_id, 'restore', Revisions::diff( array_intersect_key( $cur, $fields ), $fields ) + array( 'restored_revision' => array( null, (int) $revision_id ) ), 'admin' );
				Timeline::recompute( (int) $cur['doc_id'] );
				break;

			case 'doc':
				if ( 'create' === $rev->action ) {
					throw new EditException( '新增法規或解釋函的紀錄不能還原；要撤下解釋函請把狀態改為停止適用。' );
				}
				$fields = array_intersect_key( $old, array_flip( self::DOC_FIELDS ) );
				$table  = Schema::table( 'doc' );
				$cur    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $rev->object_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( ! $cur ) {
					throw new EditException( '這份文件已不存在。' );
				}
				if ( $fields ) {
					$wpdb->update( $table, $fields, array( 'id' => $rev->object_id ) );
				}
				Revisions::record( 'doc', (int) $rev->object_id, 'restore', Revisions::diff( array_intersect_key( $cur, $fields ), $fields ) + array( 'restored_revision' => array( null, (int) $revision_id ) ), 'admin' );
				break;

			case 'relation':
				$table = Schema::table( 'relation' );
				if ( 'create' === $rev->action ) {
					$wpdb->delete( $table, array( 'id' => $rev->object_id, 'origin' => 'manual' ) );
				} elseif ( 'delete' === $rev->action ) {
					$row = array();
					foreach ( $changes as $field => $pair ) {
						$row[ $field ] = $pair[0];
					}
					if ( isset( $row['id'] ) && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE id = %d", $row['id'] ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						throw new EditException( '這筆關聯已經存在，不需要還原。' );
					}
					$wpdb->insert( $table, $row );
				} else {
					throw new EditException( '這種關聯紀錄不能還原。' );
				}
				Revisions::record( 'relation', (int) $rev->object_id, 'restore', array( 'restored_revision' => array( null, (int) $revision_id ) ), 'admin' );
				break;

			case 'article_map':
				$pair = isset( $changes['pair'][1] ) ? $changes['pair'][1] : null;
				if ( ! $pair ) {
					throw new EditException( '這筆條號對照紀錄無法還原。' );
				}
				$table = Schema::table( 'article_map' );
				$wpdb->delete( $table, array( 'old_version_id' => $pair[0], 'new_version_id' => $pair[1] ) );
				foreach ( (array) $changes['rows'][0] as $r ) {
					$wpdb->insert( $table, $r + array( 'old_version_id' => $pair[0], 'new_version_id' => $pair[1], 'origin' => 'manual' ) );
				}
				Revisions::record( 'article_map', (int) $pair[0], 'restore', array( 'restored_revision' => array( null, (int) $revision_id ) ), 'admin' );
				break;

			case 'flag':
				$wpdb->update( Schema::table( 'flag' ), array( 'status' => $old['status'] ), array( 'id' => $rev->object_id ) );
				Revisions::record( 'flag', (int) $rev->object_id, 'restore', array( 'status' => array( null, $old['status'] ) ), 'admin' );
				break;

			default:
				throw new EditException( '這種紀錄不支援還原（設定請直接在設定頁修改）。' );
		}
		FlagCalculator::recompute();
		return true;
	}

	/**
	 * 新增時的 changes：{欄位: [null, 值]}；刪除時：{欄位: [值, null]}。
	 */
	private static function snapshot( array $row, $created ) {
		$out = array();
		foreach ( $row as $k => $v ) {
			$out[ $k ] = $created ? array( null, $v ) : array( $v, null );
		}
		return $out;
	}

	private static function date_or_null( $value, $label ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return null;
		}
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			throw new EditException( "{$label}不是正確的日期（格式 2024-11-15）：{$value}" );
		}
		return $value;
	}
}
