<?php
/**
 * 簡易 PSR-4 載入器：UrLaws\Admin\MenuPage → includes/Admin/MenuPage.php
 *
 * 不用 Composer，讓共用主機部署只需上傳資料夾。
 *
 * @package UrLaws
 */

namespace UrLaws;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autoloader {

	/** @var string */
	private static $base_dir = '';

	public static function register( $base_dir ) {
		self::$base_dir = rtrim( $base_dir, '/\\' ) . '/';
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	public static function load( $class ) {
		$prefix = __NAMESPACE__ . '\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$relative = substr( $class, strlen( $prefix ) );
		$file     = self::$base_dir . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
