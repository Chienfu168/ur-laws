<?php
/**
 * 待確認的資料包（0.2.0）。
 *
 * GitHub Actions 透過 API 上傳的資料包不再直接寫入，而是：
 *   1. 收到時先試算（BundleImporter dry run，驗證失敗照舊整包拒收），把原始內容與每部法規的試算結果暫存起來；
 *   2. 後台「匯入」頁列出待確認的法規與會發生的變動，管理員勾選要的；
 *   3. 按「確認匯入」才把勾選的法規從原資料包挑出來正式匯入。
 *
 * 暫存放在 options（autoload = no）：清單 ur_laws_pending，原始內容 ur_laws_pending_raw_<sha256>。
 * 同一部法規出現在多份待確認資料包時以最新收到的為準；新的資料包涵蓋了舊資料包的全部法規時，舊的直接取代。
 * 確認匯入後清空待確認清單；沒勾的法規網站上仍是舊版，下次每週更新會再送來。
 *
 * 前半段是純函式（不碰 WordPress，tools/tests 可直接測），後半段是存取與匯入。
 *
 * @package UrLaws
 */

namespace UrLaws\Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Staging {

	const OPTION     = 'ur_laws_pending';
	const RAW_PREFIX = 'ur_laws_pending_raw_';
	const MAX        = 20;
	const MAX_CHANGES_PER_DOC = 40;

	// ------------------------------------------------------------------ 純函式

	/**
	 * 試算報告的變動訊息依法規分組。訊息裡含 doc_key 的歸到那部法規（長的 key 先比，避免前綴誤判），其餘放在 ''。
	 *
	 * @param string[] $changes
	 * @param string[] $keys
	 * @return array<string, string[]>
	 */
	public static function group_changes( array $changes, array $keys ) {
		usort(
			$keys,
			function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		$out = array();
		foreach ( $changes as $msg ) {
			$hit = '';
			foreach ( $keys as $k ) {
				if ( preg_match( '/(^|[\s（(])' . preg_quote( $k, '/' ) . '($|[\s）)：，#])/u', (string) $msg ) ) {
					$hit = $k;
					break;
				}
			}
			$out[ $hit ][] = (string) $msg;
		}
		return $out;
	}

	/**
	 * 每部法規的摘要：key、名稱、只補版本與否、帶來的版本、試算的變動。
	 *
	 * @param array $bundle 已驗證的資料包
	 * @param array $report BundleImporter 的試算報告
	 * @return array[]
	 */
	public static function doc_summaries( array $bundle, array $report ) {
		$keys    = array();
		foreach ( $bundle['docs'] as $d ) {
			$keys[] = (string) $d['doc_key'];
		}
		$grouped = self::group_changes( isset( $report['changes'] ) ? (array) $report['changes'] : array(), $keys );
		$out     = array();
		foreach ( $bundle['docs'] as $d ) {
			$k        = (string) $d['doc_key'];
			$versions = array();
			foreach ( isset( $d['versions'] ) ? (array) $d['versions'] : array() as $vk => $v ) {
				$versions[] = is_array( $v ) && isset( $v['version_key'] ) ? (string) $v['version_key'] : (string) $vk;
			}
			$changes = isset( $grouped[ $k ] ) ? $grouped[ $k ] : array();
			$out[]   = array(
				'key'           => $k,
				'title'         => isset( $d['title'] ) ? (string) $d['title'] : '',
				'level'         => isset( $d['level'] ) ? (string) $d['level'] : '',
				'versions_only' => isset( $d['merge'] ) && 'versions_only' === $d['merge'],
				'versions'      => $versions,
				'changes'       => array_slice( $changes, 0, self::MAX_CHANGES_PER_DOC ),
				'more'          => max( 0, count( $changes ) - self::MAX_CHANGES_PER_DOC ),
			);
		}
		return $out;
	}

	/**
	 * 新收到的資料包涵蓋了舊的全部法規時，舊的算被取代。
	 *
	 * @param string[] $old_keys
	 * @param string[] $new_keys
	 */
	public static function superseded( array $old_keys, array $new_keys ) {
		return ! array_diff( $old_keys, $new_keys );
	}

	/**
	 * 勾選的法規各從哪一份資料包匯入：同一部出現在多份時取最新收到的。
	 *
	 * @param array    $pending  待確認清單（舊 → 新），每筆有 id 與 docs[].key
	 * @param string[] $selected
	 * @return array<string, string[]> 資料包 id => 要匯入的 key（依清單順序）
	 */
	public static function pick_sources( array $pending, array $selected ) {
		$from = array();
		foreach ( $pending as $p ) {
			foreach ( (array) $p['docs'] as $d ) {
				if ( in_array( $d['key'], $selected, true ) ) {
					$from[ $d['key'] ] = $p['id'];
				}
			}
		}
		$out = array();
		foreach ( $pending as $p ) {
			foreach ( (array) $p['docs'] as $d ) {
				if ( isset( $from[ $d['key'] ] ) && $from[ $d['key'] ] === $p['id'] ) {
					$out[ $p['id'] ][] = $d['key'];
				}
			}
		}
		return $out;
	}

	/**
	 * 只留下指定法規的資料包（其他欄位不動）。
	 *
	 * @param array    $bundle
	 * @param string[] $keys
	 */
	public static function filter_bundle( array $bundle, array $keys ) {
		$bundle['docs'] = array_values(
			array_filter(
				$bundle['docs'],
				function ( $d ) use ( $keys ) {
					return in_array( (string) $d['doc_key'], $keys, true );
				}
			)
		);
		return $bundle;
	}

	// ------------------------------------------------------------------ 存取

	/** @return array[] 待確認清單（舊 → 新） */
	public static function all() {
		$v = get_option( self::OPTION, array() );
		return is_array( $v ) ? array_values( $v ) : array();
	}

	public static function count_docs() {
		$keys = array();
		foreach ( self::all() as $p ) {
			foreach ( (array) $p['docs'] as $d ) {
				$keys[ $d['key'] ] = true;
			}
		}
		return count( $keys );
	}

	private static function save( array $list ) {
		update_option( self::OPTION, array_values( $list ), false );
	}

	private static function raw( $id ) {
		$v = get_option( self::RAW_PREFIX . $id, null );
		return is_string( $v ) ? $v : null;
	}

	private static function drop( $id ) {
		delete_option( self::RAW_PREFIX . $id );
	}

	/**
	 * 暫存一份 API 上傳的資料包。先試算：驗證失敗會丟出 ImportException（整包拒收，跟以前一樣）。
	 *
	 * @param string $raw_json
	 * @param string $filename
	 * @return array 給 API 回應的報告（status = pending）
	 * @throws ImportException
	 */
	public static function stage( $raw_json, $filename ) {
		$report = BundleImporter::run(
			$raw_json,
			array(
				'dry_run'  => true,
				'filename' => $filename,
				'source'   => 'api',
			)
		);
		$bundle = json_decode( $raw_json, true );
		$id     = hash( 'sha256', $raw_json );
		$docs   = self::doc_summaries( $bundle, $report );
		$keys   = array_column( $docs, 'key' );

		$list = array();
		foreach ( self::all() as $p ) {
			if ( $p['id'] === $id ) {
				continue;   // 同一份重送：換成這次的
			}
			if ( self::superseded( array_column( (array) $p['docs'], 'key' ), $keys ) ) {
				self::drop( $p['id'] );
				continue;
			}
			$list[] = $p;
		}
		update_option( self::RAW_PREFIX . $id, $raw_json, false );
		$list[] = array(
			'id'          => $id,
			'filename'    => sanitize_file_name( $filename ),
			'received_at' => current_time( 'mysql', true ),
			'built_at'    => isset( $bundle['built_at'] ) ? (string) $bundle['built_at'] : '',
			'source'      => isset( $bundle['source'] ) ? $bundle['source'] : array(),
			'docs'        => $docs,
			'warnings'    => array_slice( (array) $report['warnings'], 0, 50 ),
		);
		while ( count( $list ) > self::MAX ) {
			$old = array_shift( $list );
			self::drop( $old['id'] );
		}
		self::save( $list );
		self::notify( count( $list ) );

		$report['status']  = 'pending';
		$report['dry_run'] = false;
		$report['changes'] = array_merge( array( '已暫存，等網站後台「都更大全 → 匯入」確認後才會寫入。' ), (array) $report['changes'] );
		return $report;
	}

	/**
	 * 確認匯入勾選的法規。全部成功就清空待確認清單；有失敗的保留那幾份，讓管理員看原因後再處理。
	 *
	 * @param string[] $selected
	 * @return array ['reports' => [...], 'errors' => [...]]
	 */
	public static function apply( array $selected ) {
		$pending = self::all();
		$plan    = self::pick_sources( $pending, $selected );
		$reports = array();
		$errors  = array();
		$failed  = array();
		foreach ( $pending as $p ) {
			if ( empty( $plan[ $p['id'] ] ) ) {
				continue;
			}
			$raw = self::raw( $p['id'] );
			if ( null === $raw ) {
				$errors[]           = $p['filename'] . '：暫存內容不見了，請等下次每週更新重新送來。';
				$failed[ $p['id'] ] = true;
				continue;
			}
			$filtered = self::filter_bundle( json_decode( $raw, true ), $plan[ $p['id'] ] );
			try {
				$reports[] = BundleImporter::run(
					wp_json_encode( $filtered, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
					array(
						'filename' => $p['filename'] . '（確認匯入 ' . count( $plan[ $p['id'] ] ) . ' 部）',
						'source'   => 'admin',
					)
				);
			} catch ( ImportException $e ) {
				$errors             = array_merge( $errors, array_map( function ( $m ) use ( $p ) { return $p['filename'] . '：' . $m; }, $e->get_errors() ) );
				$failed[ $p['id'] ] = true;
			}
		}
		$keep = array();
		foreach ( $pending as $p ) {
			if ( isset( $failed[ $p['id'] ] ) ) {
				$keep[] = $p;
			} else {
				self::drop( $p['id'] );
			}
		}
		self::save( $keep );
		return array( 'reports' => $reports, 'errors' => $errors );
	}

	/** 捨棄全部待確認的資料包。 */
	public static function discard() {
		foreach ( self::all() as $p ) {
			self::drop( $p['id'] );
		}
		self::save( array() );
	}

	/** 有新的待確認資料包時寄信提醒（12 小時內最多一封）。 */
	private static function notify( $count ) {
		if ( get_transient( 'ur_laws_pending_mailed' ) ) {
			return;
		}
		$to = \UrLaws\Settings::get( 'alert_email' );
		$to = $to ? $to : get_option( 'admin_email' );
		if ( ! $to ) {
			return;
		}
		$url = admin_url( 'admin.php?page=ur-laws-import' );
		wp_mail(
			$to,
			'[都更大全] 有法規更新等你確認匯入',
			"每週法規更新送來了新的資料（目前 {$count} 份待確認）。\n\n請到網站後台「都更大全 → 匯入」看會改什麼，勾選要的法規後按「確認匯入」才會寫入：\n{$url}\n"
		);
		set_transient( 'ur_laws_pending_mailed', 1, 12 * HOUR_IN_SECONDS );
	}
}
