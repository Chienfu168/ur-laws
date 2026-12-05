<?php
/**
 * 刪除外掛時執行。
 *
 * 只有在「設定 → 進階 → 刪除外掛時同時刪除所有資料」勾選時才刪資料表與設定；
 * 否則什麼都不刪，重新安裝後資料還在。
 *
 * @package UrLaws
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

define( 'UR_LAWS_DIR', plugin_dir_path( __FILE__ ) );
require_once UR_LAWS_DIR . 'includes/Autoloader.php';
\UrLaws\Autoloader::register( UR_LAWS_DIR . 'includes/' );

$ur_laws_settings = get_option( \UrLaws\Settings::OPTION, array() );
if ( is_array( $ur_laws_settings ) && ! empty( $ur_laws_settings['delete_on_uninstall'] ) ) {
	\UrLaws\Installer::drop_everything();
}
