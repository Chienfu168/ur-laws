<?php
/**
 * 組裝各模組。
 *
 * @package UrLaws
 */

namespace UrLaws;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Plugin {

	/** @var bool */
	private static $booted = false;

	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Installer::maybe_upgrade();

		add_action( 'init', array( __CLASS__, 'on_init' ) );
		add_action( 'rest_api_init', array( '\UrLaws\Rest\Routes', 'register' ) );
		add_action( 'ur_laws_bundle_imported', array( __CLASS__, 'purge_page_cache' ) );

		Updater::register();
		Front\Router::register();
		Front\Sitemap::register();
		Front\Shortcodes::register();

		if ( is_admin() ) {
			Admin\Menu::register();
		}
	}

	public static function on_init() {
		load_plugin_textdomain( 'ur-laws', false, dirname( plugin_basename( UR_LAWS_FILE ) ) . '/languages' );

		// 在 init 註冊（不是 admin_init），讓任何地方寫入設定都會經過驗證：後台、REST、WP-CLI。
		Settings::register();

		// 網址前綴改變或剛啟用時重建網址規則（前台規則在 init 優先序 5 已註冊）。
		if ( get_option( 'ur_laws_flush_rewrite' ) ) {
			delete_option( 'ur_laws_flush_rewrite' );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * 匯入有變動後清頁面快取，避免讀者看到舊條文。
	 * 正式站用 WP Fastest Cache；其他快取外掛可自行接 ur_laws_bundle_imported。
	 */
	public static function purge_page_cache() {
		do_action( 'wpfc_clear_all_cache' ); // WP Fastest Cache 提供的清除動作；沒裝時無作用。
	}

	/**
	 * 資料包的來源日期 → 「法律 2026-11-27、命令 2026-11-27」。
	 *
	 * 也看得懂舊版存的 JSON 字串（可能被截斷）。
	 */
	public static function format_source_date( $raw ) {
		$raw    = (string) $raw;
		$labels = array(
			'moj_law'   => '法律',
			'moj_order' => '命令',
			'taipei'    => '臺北市系統',
		);
		$flat = str_replace( '\\', '', $raw ); // 舊資料是 JSON 字串，斜線被跳脫成 \/
		if ( ! preg_match_all( '#"?(moj_law|moj_order|taipei|法律|命令|臺北市系統)"?\s*[:：]?\s*"?(\d{4})[/-](\d{1,2})[/-](\d{1,2})#u', $flat, $m, PREG_SET_ORDER ) ) {
			return $raw;
		}
		$out = array();
		foreach ( $m as $hit ) {
			$label         = isset( $labels[ $hit[1] ] ) ? $labels[ $hit[1] ] : $hit[1];
			$out[ $label ] = $label . ' ' . sprintf( '%04d-%02d-%02d', $hit[2], $hit[3], $hit[4] );
		}
		return implode( '、', $out );
	}

	/**
	 * 全站統計，後台總覽與 /status 共用。
	 */
	public static function stats() {
		global $wpdb;
		$doc     = Schema::table( 'doc' );
		$version = Schema::table( 'version' );
		$flag    = Schema::table( 'flag' );
		$bundle  = Schema::table( 'bundle' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$docs_by_level = $wpdb->get_results( "SELECT level, COUNT(*) AS n FROM {$doc} GROUP BY level", OBJECT_K );
		$versions      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$version}" );
		$flags_open    = $wpdb->get_results( "SELECT flag, COUNT(*) AS n FROM {$flag} WHERE status = 'open' GROUP BY flag", OBJECT_K );
		$last_bundle   = $wpdb->get_row( "SELECT * FROM {$bundle} WHERE status = 'done' ORDER BY id DESC LIMIT 1" );
		// 來源資料日期只看法務部的資料包（歷史版本補齊的來源是臺北市系統，不代表法規資料多新）
		$last_moj      = $wpdb->get_var( "SELECT source_update_date FROM {$bundle} WHERE status = 'done' AND (source_update_date LIKE '%moj%' OR source_update_date LIKE '%法律%' OR source_update_date LIKE '%命令%') ORDER BY id DESC LIMIT 1" );
		// phpcs:enable

		$levels = array();
		foreach ( $docs_by_level as $level => $row ) {
			$levels[ $level ] = (int) $row->n;
		}
		$flags = array();
		foreach ( $flags_open as $type => $row ) {
			$flags[ $type ] = (int) $row->n;
		}

		$days_since = null;
		if ( $last_bundle ) {
			$days_since = (int) floor( ( time() - strtotime( $last_bundle->uploaded_at . ' UTC' ) ) / DAY_IN_SECONDS );
		}

		return array(
			'docs'               => $levels,
			'docs_total'         => array_sum( $levels ),
			'versions'           => $versions,
			'flags_open'         => $flags,
			'flags_open_total'   => array_sum( $flags ),
			'last_bundle_at'     => $last_bundle ? $last_bundle->uploaded_at : null,
			'source_update_date' => $last_moj ? self::format_source_date( $last_moj ) : null,
			'days_since_update'  => $days_since,
			'stale'              => null === $days_since || $days_since > (int) Settings::get( 'stale_days' ),
			'whitelist_count'    => count( (array) Settings::get( 'whitelist' ) ),
			'plugin_version'     => UR_LAWS_VERSION,
			'db_version'         => get_option( Installer::DB_VERSION_OPTION ),
		);
	}
}
