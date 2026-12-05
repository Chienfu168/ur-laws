<?php
/**
 * 匯入資料包。
 *
 * 規則（docs/架構與功能規格.md）：
 * - 整包在一個資料庫交易裡；任何錯誤整包回滾。試算（dry run）也是真的跑一遍再回滾，所以報告完全準確。
 * - 只寫自動欄位，**永遠不覆寫人工資料**（核對的日期、人工狀態、人工關聯）。
 * - 同一法規同一版本（version_key）內容只能有一種；雜湊不同代表資料有問題，整包拒收。
 * - 版本、文件永不刪除。
 * - 關聯「屬於陳述它的那份文件」：子法第一條說「依某法第幾條訂定」，所以 authorizes 關聯
 *   在每次匯入該子法時整批更新；其他文件的關聯不受影響（資料包可以只含有變動的法規）。
 *
 * @package UrLaws
 */

namespace UrLaws\Import;

use UrLaws\Revisions;
use UrLaws\Schema;
use UrLaws\Support\ContentHash;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BundleImporter {

	/** @var array 本次匯入的變動說明 */
	private $changes = array();

	/** @var array 警告（不影響匯入） */
	private $warnings = array();

	/** @var int */
	private $changed_docs = 0;

	/**
	 * @param string $raw_json 原始資料包內容
	 * @param array  $args     dry_run(bool)、filename、source(admin|api)
	 * @return array 報告
	 * @throws ImportException 驗證失敗或資料衝突
	 */
	public static function run( $raw_json, array $args = array() ) {
		$self = new self();
		return $self->import( $raw_json, $args );
	}

	private function import( $raw_json, array $args ) {
		global $wpdb;
		$dry_run  = ! empty( $args['dry_run'] );
		$filename = isset( $args['filename'] ) ? sanitize_file_name( $args['filename'] ) : '';
		$source   = isset( $args['source'] ) ? $args['source'] : 'api';

		$file_hash = hash( 'sha256', $raw_json );
		$bundle    = json_decode( $raw_json, true );
		if ( null === $bundle ) {
			throw new ImportException( array( '不是合法的 JSON：' . json_last_error_msg() ) );
		}
		$errors = BundleValidator::validate( $bundle );
		if ( $errors ) {
			throw new ImportException( $errors );
		}

		$bt = Schema::table( 'bundle' );
		if ( ! $dry_run ) {
			$dup = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$bt} WHERE file_hash = %s AND status = 'done' LIMIT 1", $file_hash ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $dup ) {
				return $this->report( 'duplicate', $bundle, $dry_run, (int) $dup, array( '這個資料包之前已經匯入過（#' . $dup . '），沒有任何變動。' ) );
			}
		}

		$wpdb->query( 'START TRANSACTION' );
		try {
			$now = current_time( 'mysql', true );
			$wpdb->insert(
				$bt,
				array(
					'filename'           => $filename,
					'file_hash'          => $file_hash,
					'format'             => (int) $bundle['format'],
					'source_update_date' => substr( \UrLaws\Plugin::format_source_date( wp_json_encode( isset( $bundle['source'] ) ? $bundle['source'] : array(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ), 0, 64 ),
					'built_at'           => isset( $bundle['built_at'] ) ? gmdate( 'Y-m-d H:i:s', strtotime( $bundle['built_at'] ) ) : null,
					'git_commit'         => isset( $bundle['git_commit'] ) ? substr( (string) $bundle['git_commit'], 0, 40 ) : '',
					'docs_total'         => count( $bundle['docs'] ),
					'status'             => $dry_run ? 'dry_run' : 'done',
					'uploaded_by'        => get_current_user_id(),
					'uploaded_at'        => $now,
				)
			);
			$bundle_id = (int) $wpdb->insert_id;
			if ( ! $bundle_id ) {
				throw new ImportException( array( '寫入匯入紀錄失敗：' . $wpdb->last_error ) );
			}

			foreach ( $bundle['docs'] as $doc ) {
				$this->import_doc( $doc, $bundle_id, $now );
			}
			// 關聯在全部文件寫完後才處理，母法和子法在同一包時也找得到彼此。
			foreach ( $bundle['docs'] as $doc ) {
				$this->import_relations( $doc, $now );
			}

			FlagCalculator::recompute( $bundle_id );

			$wpdb->update( $bt, array( 'docs_changed' => $this->changed_docs ), array( 'id' => $bundle_id ) );

			if ( $wpdb->last_error ) {
				throw new ImportException( array( '資料庫錯誤：' . $wpdb->last_error ) );
			}

			if ( $dry_run ) {
				$wpdb->query( 'ROLLBACK' );
				$bundle_id = 0;
			} else {
				$wpdb->query( 'COMMIT' );
			}
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			if ( ! $dry_run ) {
				$this->record_failure( $file_hash, $filename, $bundle, $e );
			}
			if ( $e instanceof ImportException ) {
				throw $e;
			}
			throw new ImportException( array( '匯入失敗：' . $e->getMessage() ) );
		}

		$report = $this->report( $dry_run ? 'dry_run' : 'done', $bundle, $dry_run, $bundle_id );
		if ( ! $dry_run && $this->changed_docs > 0 ) {
			/**
			 * 匯入成功且有變動後觸發。
			 *
			 * @param array $report
			 */
			do_action( 'ur_laws_bundle_imported', $report );
		}
		return $report;
	}

	private function report( $status, array $bundle, $dry_run, $bundle_id, array $extra = array() ) {
		return array(
			'status'       => $status,
			'dry_run'      => (bool) $dry_run,
			'bundle_id'    => $bundle_id,
			'docs_total'   => count( $bundle['docs'] ),
			'docs_changed' => $this->changed_docs,
			'changes'      => array_merge( $extra, $this->changes ),
			'warnings'     => $this->warnings,
		);
	}

	private function record_failure( $file_hash, $filename, array $bundle, \Throwable $e ) {
		global $wpdb;
		$msg = $e instanceof ImportException ? implode( "\n", $e->get_errors() ) : $e->getMessage();
		$wpdb->insert(
			Schema::table( 'bundle' ),
			array(
				'filename'    => $filename,
				'file_hash'   => $file_hash,
				'format'      => isset( $bundle['format'] ) ? (int) $bundle['format'] : 0,
				'docs_total'  => isset( $bundle['docs'] ) ? count( (array) $bundle['docs'] ) : 0,
				'status'      => 'failed',
				'error'       => $msg,
				'uploaded_by' => get_current_user_id(),
				'uploaded_at' => current_time( 'mysql', true ),
			)
		);
	}

	private function import_doc( array $d, $bundle_id, $now ) {
		global $wpdb;
		$dt  = Schema::table( 'doc' );
		$key = $d['doc_key'];

		if ( isset( $d['merge'] ) && 'versions_only' === $d['merge'] ) {
			$this->import_versions_only( $d, $bundle_id, $now );
			return;
		}

		$auto = array(
			'shape'         => isset( $d['shape'] ) ? $d['shape'] : 'statute',
			'level'         => $d['level'],
			'jurisdiction'  => isset( $d['jurisdiction'] ) ? $d['jurisdiction'] : 'central',
			'authority'     => isset( $d['authority'] ) ? (string) $d['authority'] : '',
			'title'         => $d['title'],
			'category'      => isset( $d['category'] ) ? (string) $d['category'] : '',
			'source_system' => isset( $d['source_system'] ) ? (string) $d['source_system'] : '',
			'source_url'    => isset( $d['source_url'] ) ? esc_url_raw( $d['source_url'] ) : '',
		);
		$status      = isset( $d['status'] ) ? $d['status'] : 'active';
		$status_note = isset( $d['status_note'] ) ? (string) $d['status_note'] : '';

		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$dt} WHERE doc_key = %s", $key ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$doc_changed = false;

		if ( ! $existing ) {
			$wpdb->insert(
				$dt,
				$auto + array(
					'doc_key'              => $key,
					'status'               => $status,
					'status_note'          => $status_note,
					'status_origin'        => 'auto',
					'origin'               => 'auto',
					'first_seen_bundle_id' => $bundle_id,
					'created_at'           => $now,
					'updated_at'           => $now,
				)
			);
			$doc_id = (int) $wpdb->insert_id;
			Revisions::record( 'doc', $doc_id, 'create', array( 'doc_key' => array( null, $key ), 'title' => array( null, $d['title'] ) ), 'bundle' );
			$this->changes[] = "新增法規 {$key} {$d['title']}";
			$doc_changed     = true;
		} else {
			$doc_id = (int) $existing['id'];
			$update = $auto;
			// 狀態被人工改過就不動
			if ( 'auto' === $existing['status_origin'] ) {
				$update['status']      = $status;
				$update['status_note'] = $status_note;
			}
			$before = array_intersect_key( $existing, $update );
			$diff   = Revisions::diff( $before, $update );
			if ( $diff ) {
				$wpdb->update( $dt, $update + array( 'updated_at' => $now ), array( 'id' => $doc_id ) );
				Revisions::record( 'doc', $doc_id, 'update', $diff, 'bundle' );
				foreach ( $diff as $field => $pair ) {
					if ( 'status' === $field ) {
						$this->changes[] = "{$key} 狀態：{$pair[0]} → {$pair[1]}";
					} elseif ( 'title' === $field ) {
						$this->changes[] = "{$key} 名稱：{$pair[0]} → {$pair[1]}";
					}
				}
				$doc_changed = true;
			}
		}

		foreach ( $d['versions'] as $v ) {
			if ( $this->import_version( $doc_id, $key, $v, $bundle_id, $now ) ) {
				$doc_changed = true;
			}
		}
		Timeline::recompute( $doc_id );

		if ( $doc_changed ) {
			$this->changed_docs++;
		}
	}

	/**
	 * 只補版本（歷史版本補齊）：法規本身的欄位一律不動。
	 */
	private function import_versions_only( array $d, $bundle_id, $now ) {
		global $wpdb;
		$key    = $d['doc_key'];
		$doc_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Schema::table( 'doc' ) . ' WHERE doc_key = %s', $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! $doc_id ) {
			throw new ImportException( array( "{$key} 還不在網站上，不能只補版本。請先匯入法務部現行版。" ) );
		}
		$changed = false;
		foreach ( isset( $d['versions'] ) ? (array) $d['versions'] : array() as $v ) {
			if ( $this->import_version( $doc_id, $key, $v, $bundle_id, $now ) ) {
				$changed = true;
			}
		}
		Timeline::recompute( $doc_id );

		foreach ( isset( $d['flags'] ) ? (array) $d['flags'] : array() as $f ) {
			$ft     = Schema::table( 'flag' );
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$ft} WHERE doc_id = %d AND flag = %s AND detail = %s AND status <> 'resolved'", $doc_id, $f['flag'], $f['detail'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! $exists ) {
				$wpdb->insert(
					$ft,
					array(
						'flag'        => $f['flag'],
						'doc_id'      => $doc_id,
						'object_type' => 'doc',
						'object_id'   => $doc_id,
						'detail'      => $f['detail'],
						'status'      => 'open',
						'bundle_id'   => $bundle_id,
						'created_at'  => $now,
						'updated_at'  => $now,
					)
				);
				$this->warnings[] = "{$key}：{$f['detail']}";
				$changed          = true;
			}
		}
		if ( $changed ) {
			$this->changed_docs++;
		}
	}

	/**
	 * @return bool 是否新增了版本
	 */
	private function import_version( $doc_id, $key, array $v, $bundle_id, $now ) {
		global $wpdb;
		$vt = Schema::table( 'version' );
		$vk = $v['version_key'];

		$parsed = array(
			'promulgated_parsed'     => isset( $v['promulgated_parsed'] ) ? $v['promulgated_parsed'] : null,
			'promulgated_confidence' => isset( $v['promulgated_confidence'] ) ? $v['promulgated_confidence'] : null,
			'valid_from_parsed'      => isset( $v['valid_from_parsed'] ) ? $v['valid_from_parsed'] : null,
			'raw'                    => wp_json_encode( isset( $v['raw'] ) ? $v['raw'] : array(), JSON_UNESCAPED_UNICODE ),
			'source_update_date'     => isset( $v['source_update_date'] ) ? substr( (string) $v['source_update_date'], 0, 32 ) : '',
		);

		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id, content_hash, valid_from_status FROM {$vt} WHERE doc_id = %d AND version_key = %s", $doc_id, $vk ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( $existing ) {
			if ( $existing->content_hash !== $v['content_hash'] ) {
				throw new ImportException(
					array( "{$key} 版本 {$vk} 已存在，但這次的條文內容不同。同一版本內容不該改變，請人工確認來源資料，整包未匯入。" )
				);
			}
			// 內容相同：只更新解析值與原始資料（人工核對欄位不動）
			$data = $parsed;
			if ( 'reviewed' !== $existing->valid_from_status ) {
				$data['valid_from_status'] = $parsed['valid_from_parsed'] ? 'parsed' : 'unknown';
			}
			$wpdb->update( $vt, $data + array( 'updated_at' => $now ), array( 'id' => $existing->id ) );
			return false;
		}

		$wpdb->insert(
			$vt,
			$parsed + array(
				'doc_id'            => $doc_id,
				'version_key'       => $vk,
				'origin'            => isset( $v['origin'] ) && 'manual' === $v['origin'] ? 'manual' : 'auto',
				'source_system'     => isset( $v['source_system'] ) ? (string) $v['source_system'] : '',
				'title'             => isset( $v['title'] ) ? (string) $v['title'] : '',
				'content_hash'      => $v['content_hash'],
				'valid_from_status' => $parsed['valid_from_parsed'] ? 'parsed' : 'unknown',
				'bundle_id'         => $bundle_id,
				'created_at'        => $now,
				'updated_at'        => $now,
			)
		);
		$version_id = (int) $wpdb->insert_id;
		if ( ! $version_id ) {
			throw new ImportException( array( "{$key} 版本 {$vk} 寫入失敗：" . $wpdb->last_error ) );
		}
		$articles = $this->insert_nodes( $version_id, $v['nodes'] );

		Revisions::record( 'version', $version_id, 'create', array( 'doc_key' => array( null, $key ), 'version_key' => array( null, $vk ), 'articles' => array( null, $articles ) ), 'bundle' );
		$this->changes[] = "{$key} 新增版本 {$vk}（{$articles} 條）" . ( $parsed['valid_from_parsed'] ? '' : '，施行日無法自動推算' );
		return true;
	}

	/**
	 * 批次寫入節點（每批 100 筆，減少往返）。
	 *
	 * @return int 條文數
	 */
	private function insert_nodes( $version_id, array $nodes ) {
		global $wpdb;
		$nt       = Schema::table( 'node' );
		$rows     = array();
		$articles = 0;
		foreach ( array_values( $nodes ) as $i => $n ) {
			$content = ContentHash::normalize_text( $n['content'] );
			if ( 'article' === $n['type'] ) {
				$articles++;
			}
			$rows[] = $wpdb->prepare(
				'(%d, %d, %s, %s, %s, %s, %d, %s, %d, %s)',
				$version_id,
				isset( $n['seq'] ) ? (int) $n['seq'] : $i,
				$n['type'],
				isset( $n['unit'] ) ? (string) $n['unit'] : '',
				isset( $n['no'] ) ? (string) $n['no'] : '',
				isset( $n['no_raw'] ) ? (string) $n['no_raw'] : '',
				isset( $n['heading_level'] ) ? (int) $n['heading_level'] : 0,
				$content,
				empty( $n['deleted'] ) ? 0 : 1,
				ContentHash::node( $n )
			);
		}
		foreach ( array_chunk( $rows, 100 ) as $chunk ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 每一列都已用 prepare 處理
			$ok = $wpdb->query( "INSERT INTO {$nt} (version_id, seq, type, unit, no, no_raw, heading_level, content, deleted, content_hash) VALUES " . implode( ',', $chunk ) );
			if ( false === $ok ) {
				throw new ImportException( array( '條文寫入失敗：' . $wpdb->last_error ) );
			}
		}
		// 空字串轉回 NULL（prepare 不能直接帶 NULL）
		$wpdb->query( $wpdb->prepare( "UPDATE {$nt} SET unit = NULLIF(unit, ''), no = NULLIF(no, ''), no_raw = NULLIF(no_raw, ''), heading_level = NULLIF(heading_level, 0) WHERE version_id = %d", $version_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $articles;
	}

	private function import_relations( array $d, $now ) {
		global $wpdb;
		if ( ! isset( $d['relations'] ) ) {
			return;
		}
		$rt     = Schema::table( 'relation' );
		$dt     = Schema::table( 'doc' );
		$doc_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$dt} WHERE doc_key = %s", $d['doc_key'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// 只換掉這份文件自己陳述的自動關聯（to = 本文件）。人工關聯不動。
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$rt} WHERE to_doc_id = %d AND origin = 'auto'", $doc_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		foreach ( (array) $d['relations'] as $r ) {
			list( $from_key, $from_no ) = array_pad( explode( '#', (string) $r['from'], 2 ), 2, null );
			$from_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$dt} WHERE doc_key = %s", $from_key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! $from_id ) {
				$this->warnings[] = "{$d['doc_key']} 的授權依據 {$from_key}" . ( $from_no ? " 第 {$from_no} 條" : '' ) . ' 不在收錄範圍，未建立關聯';
				continue;
			}
			$wpdb->insert(
				$rt,
				array(
					'rel_type'    => $r['rel_type'],
					'from_doc_id' => $from_id,
					'from_no'     => $from_no,
					'to_doc_id'   => $doc_id,
					'origin'      => 'auto',
					'note'        => isset( $r['note'] ) ? substr( (string) $r['note'], 0, 255 ) : '',
					'created_at'  => $now,
				)
			);
		}
	}
}
