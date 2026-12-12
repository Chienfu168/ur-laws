<?php
/**
 * 外掛設定：預設值、讀取、驗證。
 *
 * 全部存在單一 option（ur_laws_settings）裡，避免散落一堆 option。
 *
 * @package UrLaws
 */

namespace UrLaws;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Settings {

	const OPTION = 'ur_laws_settings';

	/**
	 * 預設收錄白名單（docs/收錄白名單.md 的建議收錄，2026-11-22 從法務部資料核對）。
	 */
	const DEFAULT_WHITELIST = array(
		'D0070008', 'D0070249', 'D0070266', 'D0070001',
		'D0070010', 'D0070025', 'D0070027', 'D0070024', 'D0070026', 'D0000236',
		'D0070282', 'D0070281', 'D0070283', 'D0070284', 'D0070285', 'D0070298',
		'D0070189', 'J0040041',
		'D0070256', 'D0070258', 'D0070259', 'D0070257', 'D0000214', 'G0370025',
		'D0070028', 'D0070271',
		'D0000056', 'D0070193', 'G0400086', 'G0400087',
	);

	/**
	 * 已知 pcode 的法規名稱，只用來在設定頁顯示註解；實際名稱以匯入資料為準。
	 */
	const KNOWN_NAMES = array(
		'D0070008' => '都市更新條例',
		'D0070249' => '都市危險及老舊建築物加速重建條例',
		'D0070266' => '國家住宅及都市更新中心設置條例',
		'D0070001' => '都市計畫法',
		'D0070010' => '都市更新條例施行細則',
		'D0070025' => '都市更新權利變換實施辦法',
		'D0070027' => '都市更新建築容積獎勵辦法',
		'D0070024' => '都市更新會設立管理及解散辦法',
		'D0070026' => '都市更新事業接管辦法',
		'D0000236' => '各級都市更新及爭議處理審議會設置辦法',
		'D0070282' => '都市更新事業實施者公開評選辦法',
		'D0070281' => '都市更新公開評選申請及審核程序異議申訴處理規則',
		'D0070283' => '公開評選都市更新事業實施者評選會組織辦法',
		'D0070284' => '各級都市更新公開評選申訴審議會組織辦法',
		'D0070285' => '都市更新公開評選申訴審議收費辦法',
		'D0070298' => '都市更新耐震能力不足建築物而有明顯危害公共安全認定辦法',
		'D0070189' => '中央都市更新基金收支保管及運用辦法',
		'J0040041' => '都市更新事業機構投資抵減辦法',
		'D0070256' => '危老條例施行細則',
		'D0070258' => '都市危險及老舊建築物建築容積獎勵辦法',
		'D0070259' => '都市危險及老舊建築物結構安全性能評估辦法',
		'D0070257' => '中央主管機關補助結構安全性能評估費用辦法',
		'D0000214' => '結構安全性能評估結果異議鑑定小組設置辦法',
		'G0370025' => '國有房地參與危老重建作業辦法',
		'D0070028' => '都市計畫容積移轉實施辦法',
		'D0070271' => '國家住宅及都市更新中心公有不動產管理使用收益辦法',
		'D0000056' => '都市更新審議委員會組織準則（已廢止）',
		'D0070193' => '中央都市更新基金補助辦理自行實施更新辦法（已廢止）',
		'G0400086' => '都市更新投資信託公司設置監督及管理辦法（已廢止）',
		'G0400087' => '都市更新投資信託基金募集運用及管理辦法（已廢止）',
		'D0070268' => '國家住宅及都市更新中心董事長董事監事遴聘辦法',
		'D0070269' => '國家住宅及都市更新中心董事監事利益迴避準則',
		'D0070270' => '國家住宅及都市更新中心績效評鑑辦法',
		'D0070272' => '國家住宅及都市更新中心申請戶籍及土地登記資料辦法',
		'D0070029' => '古蹟歷史建築紀念建築土地容積移轉辦法',
		'D0070274' => '考古遺址土地容積移轉辦法',
	);

	/**
	 * 設定頁勾選畫面的分組（0.2.0）。分類跟 ur-laws 的 laws.json 一致，另加已廢止與容積移轉的相關辦法。
	 * 不在這裡的 pcode 歸到「其他」。
	 */
	const GROUPS = array(
		'都市更新'           => array( 'D0070008', 'D0070010', 'D0070024', 'D0070025', 'D0070026', 'D0070027', 'D0000236', 'D0070298', 'D0070189', 'J0040041' ),
		'公開評選'           => array( 'D0070281', 'D0070282', 'D0070283', 'D0070284', 'D0070285' ),
		'危老重建'           => array( 'D0070249', 'D0070256', 'D0070258', 'D0070259', 'D0070257', 'D0000214', 'G0370025' ),
		'都市計畫與容積移轉'      => array( 'D0070001', 'D0070028', 'D0070029', 'D0070274' ),
		'國家住宅及都市更新中心'    => array( 'D0070266', 'D0070268', 'D0070269', 'D0070270', 'D0070271', 'D0070272' ),
		'已廢止'            => array( 'D0000056', 'D0070193', 'G0400086', 'G0400087' ),
	);

	/**
	 * 勾選畫面的資料（純函式）：[分類 => [pcode => 是否收錄]]。白名單裡不在任何分類的放「其他」。
	 *
	 * @param string[] $whitelist
	 * @return array<string, array<string, bool>>
	 */
	public static function whitelist_groups( array $whitelist ) {
		$out   = array();
		$known = array();
		foreach ( self::GROUPS as $g => $codes ) {
			foreach ( $codes as $c ) {
				$out[ $g ][ $c ] = in_array( $c, $whitelist, true );
				$known[ $c ]     = true;
			}
		}
		foreach ( $whitelist as $c ) {
			if ( ! isset( $known[ $c ] ) ) {
				$out['其他'][ $c ] = true;
			}
		}
		return $out;
	}

	/**
	 * 勾選畫面送出的白名單（純函式）：勾選的 pcode ＋「其他 pcode」文字框，去重、保留順序。
	 *
	 * @param array      $checked
	 * @param string     $extra_raw
	 * @param array|null $invalid 輸出：格式不對的項目。
	 * @return string[]
	 */
	public static function whitelist_from_form( array $checked, $extra_raw, &$invalid = null ) {
		$codes = array();
		$bad   = array();
		foreach ( $checked as $c ) {
			$c = strtoupper( trim( (string) $c ) );
			if ( preg_match( '/^[A-Z][0-9]{7}$/', $c ) ) {
				$codes[ $c ] = true;
			} else {
				$bad[] = $c;
			}
		}
		foreach ( self::parse_whitelist( (string) $extra_raw, $extra_bad ) as $c ) {
			$codes[ $c ] = true;
		}
		$invalid = array_merge( $bad, $extra_bad );
		return array_keys( $codes );
	}

	/**
	 * 設定頁顯示用：每行「pcode  # 名稱」。名稱優先取資料庫裡已匯入的。
	 */
	public static function whitelist_text( array $codes ) {
		global $wpdb;
		$names = self::KNOWN_NAMES;
		if ( $codes ) {
			$table = Schema::table( 'doc' );
			$place = implode( ',', array_fill( 0, count( $codes ), '%s' ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT doc_key, title FROM {$table} WHERE doc_key IN ($place)", $codes ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( (array) $rows as $row ) {
				$names[ $row->doc_key ] = $row->title;
			}
		}
		$lines = array();
		foreach ( $codes as $code ) {
			$lines[] = isset( $names[ $code ] ) ? $code . '  # ' . $names[ $code ] : $code;
		}
		return implode( "\n", $lines );
	}

	public static function defaults() {
		return array(
			// 一般
			'base_slug'           => 'laws',
			'unreviewed_label'    => '施行日未經核對',
			'disclaimer'          => '本站提供法規查閱，不提供法律意見。條文內容以政府公報及主管機關公布者為準。',
			'attribution'         => '法規資料來源：全國法規資料庫、臺北市法規查詢系統。',
			// 收錄
			'whitelist'           => self::DEFAULT_WHITELIST,
			'include_abolished'   => 1,
			// 匯入與 API
			'public_api'          => 1,
			'max_bundle_mb'       => 20,
			// 提醒
			'stale_days'          => 14,
			'alert_email'         => '',
			// 備份
			'backup_keep'         => 30,
			// 進階
			'check_updates'       => 1,
			'delete_on_uninstall' => 0,
			'debug_log'           => 0,
		);
	}

	public static function ensure_defaults() {
		$current = get_option( self::OPTION, null );
		if ( ! is_array( $current ) ) {
			add_option( self::OPTION, self::defaults(), '', false );
			return;
		}
		// 新版本加了新設定時補上預設值，不動既有值。
		$merged = array_merge( self::defaults(), $current );
		if ( $merged !== $current ) {
			update_option( self::OPTION, $merged, false );
		}
	}

	public static function register() {
		register_setting(
			'ur_laws_settings_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * 讀取全部設定。即使資料庫裡的值被外部改壞，也強制轉成正確型別，
	 * 不讓一個壞值讓整個網站出錯。
	 */
	public static function all() {
		$value    = get_option( self::OPTION, array() );
		$defaults = self::defaults();
		$merged   = array_merge( $defaults, is_array( $value ) ? $value : array() );
		unset( $merged['_tab'] );

		foreach ( $defaults as $key => $default ) {
			if ( is_array( $default ) ) {
				if ( ! is_array( $merged[ $key ] ) ) {
					$merged[ $key ] = self::parse_whitelist( (string) $merged[ $key ] );
				}
			} elseif ( is_int( $default ) ) {
				$merged[ $key ] = (int) $merged[ $key ];
			} else {
				$merged[ $key ] = (string) $merged[ $key ];
			}
		}
		return $merged;
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * 給 register_setting 的 sanitize_callback。
	 * 表單是分頁送出的，只更新該分頁帶來的欄位，其他保留。
	 *
	 * @param mixed $input
	 * @return array
	 */
	public static function sanitize( $input ) {
		$old = self::all();
		if ( ! is_array( $input ) ) {
			return $old;
		}
		$out = $old;
		$tab = isset( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : '';

		if ( 'general' === $tab ) {
			$slug = isset( $input['base_slug'] ) ? sanitize_title( $input['base_slug'] ) : $old['base_slug'];
			if ( '' === $slug ) {
				add_settings_error( self::OPTION, 'base_slug', '網址前綴不可空白，已保留原值。' );
			} else {
				if ( $slug !== $old['base_slug'] ) {
					update_option( 'ur_laws_flush_rewrite', 1 );
				}
				$out['base_slug'] = $slug;
			}
			// 只更新有送來的欄位，避免缺欄位的請求把既有內容清空。
			if ( isset( $input['unreviewed_label'] ) ) {
				$out['unreviewed_label'] = sanitize_text_field( $input['unreviewed_label'] );
			}
			if ( isset( $input['disclaimer'] ) ) {
				$out['disclaimer'] = sanitize_textarea_field( $input['disclaimer'] );
			}
			if ( isset( $input['attribution'] ) ) {
				$out['attribution'] = sanitize_textarea_field( $input['attribution'] );
			}
		}

		if ( 'collection' === $tab ) {
			if ( isset( $input['whitelist_ui'] ) && 'checkbox' === $input['whitelist_ui'] ) {
				// 0.2.0 勾選畫面：勾選的 pcode ＋ 其他 pcode 文字框
				$codes = self::whitelist_from_form(
					isset( $input['whitelist_pcodes'] ) ? (array) $input['whitelist_pcodes'] : array(),
					isset( $input['whitelist_extra'] ) ? (string) $input['whitelist_extra'] : '',
					$invalid
				);
			} else {
				$raw   = isset( $input['whitelist'] ) ? (string) $input['whitelist'] : '';
				$codes = self::parse_whitelist( $raw, $invalid );
			}
			if ( $invalid ) {
				add_settings_error(
					self::OPTION,
					'whitelist',
					'以下不是有效的 pcode，已略過：' . esc_html( implode( '、', $invalid ) )
				);
			}
			$out['whitelist']         = $codes;
			$out['include_abolished'] = empty( $input['include_abolished'] ) ? 0 : 1;
		}

		if ( 'import' === $tab ) {
			$out['public_api']    = empty( $input['public_api'] ) ? 0 : 1;
			$out['max_bundle_mb'] = max( 1, min( 200, (int) ( isset( $input['max_bundle_mb'] ) ? $input['max_bundle_mb'] : 20 ) ) );
		}

		if ( 'alerts' === $tab ) {
			$out['stale_days'] = max( 1, min( 365, (int) ( isset( $input['stale_days'] ) ? $input['stale_days'] : 14 ) ) );
			if ( isset( $input['alert_email'] ) ) {
				$raw_email = trim( (string) $input['alert_email'] );
				if ( '' === $raw_email ) {
					$out['alert_email'] = '';
				} elseif ( is_email( $raw_email ) ) {
					$out['alert_email'] = sanitize_email( $raw_email );
				} else {
					add_settings_error( self::OPTION, 'alert_email', 'Email 格式不正確，已保留原值。' );
				}
			}
			$out['backup_keep'] = max( 1, min( 365, (int) ( isset( $input['backup_keep'] ) ? $input['backup_keep'] : 30 ) ) );
		}

		if ( 'advanced' === $tab ) {
			$out['check_updates']       = empty( $input['check_updates'] ) ? 0 : 1;
			$out['delete_on_uninstall'] = empty( $input['delete_on_uninstall'] ) ? 0 : 1;
			if ( $out['check_updates'] !== $old['check_updates'] ) {
				Updater::clear_cache();
			}
			$out['debug_log']           = empty( $input['debug_log'] ) ? 0 : 1;
		}

		if ( $out !== $old ) {
			Revisions::record( 'setting', 0, 'update', Revisions::diff( $old, $out ), 'admin' );
		}

		return $out;
	}

	/**
	 * 白名單文字：一行一個 pcode，# 後面是註解。
	 *
	 * @param string     $raw
	 * @param array|null $invalid 輸出：格式不對的項目。
	 * @return string[]
	 */
	public static function parse_whitelist( $raw, &$invalid = null ) {
		$invalid = array();
		$codes   = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$line = trim( preg_replace( '/#.*/', '', $line ) );
			if ( '' === $line ) {
				continue;
			}
			$code = strtoupper( $line );
			if ( preg_match( '/^[A-Z][0-9]{7}$/', $code ) ) {
				$codes[ $code ] = true;
			} else {
				$invalid[] = $line;
			}
		}
		return array_keys( $codes );
	}
}
