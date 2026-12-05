<?php
/**
 * tools/ 的載入：共用外掛裡的 Support 類別（日期、條號、雜湊），確保兩邊算法一致。
 */

if ( ! defined( 'UR_LAWS_CLI' ) ) {
	define( 'UR_LAWS_CLI', true );
}

spl_autoload_register(
	function ( $class ) {
		$map = array(
			'UrLaws\\Support\\' => __DIR__ . '/../../plugin/ur-laws/includes/Support/',
			'UrLaws\\Tools\\'   => __DIR__ . '/',
		);
		foreach ( $map as $prefix => $dir ) {
			if ( 0 === strpos( $class, $prefix ) ) {
				$file = $dir . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
				if ( is_readable( $file ) ) {
					require_once $file;
				}
				return;
			}
		}
	}
);
