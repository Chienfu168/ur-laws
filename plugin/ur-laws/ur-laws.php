<?php
/**
 * Plugin Name:       都更大全
 * Plugin URI:        https://github.com/chienfu168/ur-laws
 * Description:       都市更新相關法規的收錄、版本與查閱：中央法規現行版與歷史版本、母子法對照、後台核對與修改紀錄。
 * Version:           0.2.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Update URI:        https://github.com/Chienfu168/ur-laws
 * Text Domain:       ur-laws
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 *
 * @package UrLaws
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'UR_LAWS_VERSION', '0.2.0' );
define( 'UR_LAWS_DB_VERSION', '1' );
define( 'UR_LAWS_FILE', __FILE__ );
define( 'UR_LAWS_DIR', plugin_dir_path( __FILE__ ) );
define( 'UR_LAWS_URL', plugin_dir_url( __FILE__ ) );

require_once UR_LAWS_DIR . 'includes/Autoloader.php';
\UrLaws\Autoloader::register( UR_LAWS_DIR . 'includes/' );

register_activation_hook( __FILE__, array( '\UrLaws\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\UrLaws\Installer', 'deactivate' ) );

add_action( 'plugins_loaded', array( '\UrLaws\Plugin', 'boot' ) );
