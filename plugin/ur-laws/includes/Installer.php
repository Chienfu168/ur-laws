<?php
/**
 * 啟用、停用、資料表升級。
 *
 * 停用外掛不刪任何資料；刪資料只在 uninstall.php，且要設定裡勾選。
 *
 * @package UrLaws
 */

namespace UrLaws;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Installer {

	const DB_VERSION_OPTION = 'ur_laws_db_version';

	public static function activate() {
		self::install_schema();
		Capabilities::install();
		Settings::ensure_defaults();
		update_option( 'ur_laws_flush_rewrite', 1 );
	}

	public static function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * 每次載入時檢查資料表版本；外掛更新後（不一定會觸發啟用）也能自動升級。
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== UR_LAWS_DB_VERSION ) {
			self::install_schema();
			Capabilities::install();
			Settings::ensure_defaults();
		}
	}

	public static function install_schema() {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( Schema::create_statements() as $sql ) {
			dbDelta( $sql );
		}
		update_option( self::DB_VERSION_OPTION, UR_LAWS_DB_VERSION );
	}

	/**
	 * 只給 uninstall.php 使用。
	 */
	public static function drop_everything() {
		global $wpdb;
		foreach ( Schema::TABLES as $name ) {
			$table = Schema::table( $name );
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		delete_option( self::DB_VERSION_OPTION );
		delete_option( Settings::OPTION );
		delete_option( 'ur_laws_flush_rewrite' );
		Capabilities::uninstall();
	}
}
