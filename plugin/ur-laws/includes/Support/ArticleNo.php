<?php
/**
 * 條號與章節標題的正規化。
 *
 * 「第 22-1 條」→ 22-1；「第三點」→ 3；「第 一 章 總則」→ 層級 2。
 *
 * @package UrLaws
 */

namespace UrLaws\Support;

if ( ! defined( 'ABSPATH' ) && ! defined( 'UR_LAWS_CLI' ) ) {
	exit;
}

class ArticleNo {

	/**
	 * @return array{no:string, unit:string}|null
	 */
	public static function parse( $raw ) {
		$s = preg_replace( '/\s+/u', '', (string) $raw );
		$num = '([0-9〇零一二三四五六七八九十百]+)';
		if ( preg_match( "/^第{$num}(條|點)之{$num}$/u", $s, $alt ) ) {
			// 「第五條之一」→ 統一成「第5-1條」的結構
			$m = array( $s, $alt[1], $alt[3], $alt[2] );
		} elseif ( ! preg_match( "/^第{$num}(?:[-之]{$num})?(條|點)$/u", $s, $m ) ) {
			return null;
		}
		$main = RocDate::cn_to_int( $m[1] );
		if ( null === $main ) {
			return null;
		}
		$no = (string) $main;
		if ( isset( $m[2] ) && '' !== $m[2] ) {
			$sub = RocDate::cn_to_int( $m[2] );
			if ( null === $sub ) {
				return null;
			}
			$no .= '-' . $sub;
		}
		return array(
			'no'   => $no,
			'unit' => $m[3],
		);
	}

	/**
	 * 章節標題的層級：編 1、章 2、節 3、款 4、目 5；認不出來給 2。
	 */
	public static function heading_level( $text ) {
		$s = preg_replace( '/\s+/u', '', (string) $text );
		if ( preg_match( '/^第[0-9〇零一二三四五六七八九十百]+(編|章|節|款|目)/u', $s, $m ) ) {
			$levels = array(
				'編' => 1,
				'章' => 2,
				'節' => 3,
				'款' => 4,
				'目' => 5,
			);
			return $levels[ $m[1] ];
		}
		return 2;
	}

	/**
	 * 條號排序用的比較：22 < 22-1 < 23。
	 */
	public static function compare( $a, $b ) {
		$pa = array_map( 'intval', explode( '-', (string) $a ) );
		$pb = array_map( 'intval', explode( '-', (string) $b ) );
		for ( $i = 0; $i < max( count( $pa ), count( $pb ) ); $i++ ) {
			$x = isset( $pa[ $i ] ) ? $pa[ $i ] : -1;
			$y = isset( $pb[ $i ] ) ? $pb[ $i ] : -1;
			if ( $x !== $y ) {
				return $x < $y ? -1 : 1;
			}
		}
		return 0;
	}
}
