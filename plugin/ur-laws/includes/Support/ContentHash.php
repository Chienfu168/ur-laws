<?php
/**
 * 版本內容雜湊與節點正規化。
 *
 * 匯入腳本產生資料包時算一次，外掛收到時再用同一份程式重算比對，
 * 確保「內容有沒有變」兩邊的判斷完全一致。
 *
 * @package UrLaws
 */

namespace UrLaws\Support;

if ( ! defined( 'ABSPATH' ) && ! defined( 'UR_LAWS_CLI' ) ) {
	exit;
}

class ContentHash {

	/**
	 * 正規化條文文字：統一換行、去掉每行行首行尾空白、去掉首尾空行。
	 * 行內的全形空白保留（法規裡有時有意義）。
	 */
	public static function normalize_text( $text ) {
		$text  = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
		$lines = array_map(
			function ( $line ) {
				return preg_replace( '/^[ \t]+|[ \t]+$/u', '', $line );
			},
			explode( "\n", $text )
		);
		return trim( implode( "\n", $lines ), "\n" );
	}

	/**
	 * 一個版本的雜湊：只看會影響條文內容的欄位。
	 *
	 * @param array $nodes 每個元素含 type、no、heading_level、content、deleted、effective_from
	 */
	public static function version( array $nodes ) {
		$canon = array();
		foreach ( $nodes as $n ) {
			$canon[] = array(
				isset( $n['type'] ) ? (string) $n['type'] : '',
				isset( $n['no'] ) ? (string) $n['no'] : '',
				isset( $n['heading_level'] ) ? (int) $n['heading_level'] : 0,
				self::normalize_text( isset( $n['content'] ) ? $n['content'] : '' ),
				empty( $n['deleted'] ) ? 0 : 1,
			);
		}
		return hash( 'sha256', json_encode( $canon, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}

	public static function node( array $n ) {
		return self::version( array( $n ) );
	}
}
