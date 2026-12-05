<?php
/**
 * 民國日期解析：「中華民國一百十三年十一月十三日」、「九十八年一月一日」、「115.6.30」→ 西元。
 *
 * 外掛與 tools/（GitHub Actions 匯入腳本）共用，所以不能依賴 WordPress。
 *
 * @package UrLaws
 */

namespace UrLaws\Support;

if ( ! defined( 'ABSPATH' ) && ! defined( 'UR_LAWS_CLI' ) ) {
	exit;
}

class RocDate {

	const DIGITS = array(
		'〇' => 0,
		'零' => 0,
		'○' => 0,
		'一' => 1,
		'二' => 2,
		'兩' => 2,
		'三' => 3,
		'四' => 4,
		'五' => 5,
		'六' => 6,
		'七' => 7,
		'八' => 8,
		'九' => 9,
	);

	const NUM = '[〇零○一二三四五六七八九十百0-9０-９]+';

	/**
	 * 中文數字或阿拉伯數字 → 整數。支援到「百」：八十七、一百零八、一百十三、十。
	 * 沒有十、百的多位數視為逐位數字：一〇八 → 108。
	 *
	 * @return int|null
	 */
	public static function cn_to_int( $s ) {
		$s = self::to_halfwidth( preg_replace( '/\s+/u', '', (string) $s ) );
		if ( '' === $s ) {
			return null;
		}
		if ( preg_match( '/^[0-9]+$/', $s ) ) {
			return (int) $s;
		}
		$chars = preg_split( '//u', $s, -1, PREG_SPLIT_NO_EMPTY );

		if ( false === strpos( $s, '十' ) && false === strpos( $s, '百' ) ) {
			$n = 0;
			foreach ( $chars as $ch ) {
				if ( ! isset( self::DIGITS[ $ch ] ) ) {
					return null;
				}
				$n = $n * 10 + self::DIGITS[ $ch ];
			}
			return $n;
		}

		$total = 0;
		$num   = 0;
		foreach ( $chars as $ch ) {
			if ( isset( self::DIGITS[ $ch ] ) ) {
				$num = self::DIGITS[ $ch ];
			} elseif ( '十' === $ch ) {
				$total += ( 0 === $num ? 1 : $num ) * 10;
				$num    = 0;
			} elseif ( '百' === $ch ) {
				$total += ( 0 === $num ? 1 : $num ) * 100;
				$num    = 0;
			} else {
				return null;
			}
		}
		return $total + $num;
	}

	/**
	 * 民國年月日 → 'Y-m-d'；不是合法日期回傳 null。
	 */
	public static function to_iso( $roc_year, $month, $day ) {
		$y = (int) $roc_year + 1911;
		$m = (int) $month;
		$d = (int) $day;
		if ( $roc_year < 1 || ! checkdate( $m, $d, $y ) ) {
			return null;
		}
		return sprintf( '%04d-%02d-%02d', $y, $m, $d );
	}

	/**
	 * 找出文字裡所有民國日期。文字會先去掉所有空白與換行（法務部沿革常在數字中間斷行）。
	 *
	 * @return array<int, array{date:string, text:string, pos:int}> 依出現順序
	 */
	public static function find_all( $text ) {
		$t   = self::to_halfwidth( preg_replace( '/\s+/u', '', (string) $text ) );
		$out = array();
		$n   = self::NUM;

		if ( preg_match_all( "/(?:中華)?(?:民國)?({$n})年({$n})月({$n})日/u", $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m as $hit ) {
				$iso = self::to_iso( self::cn_to_int( $hit[1][0] ), self::cn_to_int( $hit[2][0] ), self::cn_to_int( $hit[3][0] ) );
				if ( $iso ) {
					$out[] = array(
						'date' => $iso,
						'text' => $hit[0][0],
						'pos'  => $hit[0][1],
					);
				}
			}
		}
		// 「115.6.30」這種寫法（生效內容常見）。前後不可緊接數字或小數點，避免誤抓條號。
		if ( preg_match_all( '/(?<![0-9.])([0-9]{2,3})\.([0-9]{1,2})\.([0-9]{1,2})(?![0-9.])/', $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m as $hit ) {
				$iso = self::to_iso( (int) $hit[1][0], (int) $hit[2][0], (int) $hit[3][0] );
				if ( $iso ) {
					$out[] = array(
						'date' => $iso,
						'text' => $hit[0][0],
						'pos'  => $hit[0][1],
					);
				}
			}
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $a['pos'] - $b['pos'];
			}
		);
		return $out;
	}

	/**
	 * 第一個日期，沒有就 null。
	 */
	public static function first( $text ) {
		$all = self::find_all( $text );
		return $all ? $all[0]['date'] : null;
	}

	/**
	 * 'YYYYMMDD' → 'Y-m-d'。
	 */
	public static function from_ymd( $ymd ) {
		$ymd = preg_replace( '/[^0-9]/', '', (string) $ymd );
		if ( 8 !== strlen( $ymd ) ) {
			return null;
		}
		$y = (int) substr( $ymd, 0, 4 );
		$m = (int) substr( $ymd, 4, 2 );
		$d = (int) substr( $ymd, 6, 2 );
		return checkdate( $m, $d, $y ) ? sprintf( '%04d-%02d-%02d', $y, $m, $d ) : null;
	}

	public static function add_days( $iso, $days ) {
		$dt = \DateTimeImmutable::createFromFormat( '!Y-m-d', $iso, new \DateTimeZone( 'UTC' ) );
		return $dt ? $dt->modify( ( $days >= 0 ? '+' : '' ) . (int) $days . ' days' )->format( 'Y-m-d' ) : null;
	}

	private static function to_halfwidth( $s ) {
		return strtr(
			$s,
			array(
				'０' => '0',
				'１' => '1',
				'２' => '2',
				'３' => '3',
				'４' => '4',
				'５' => '5',
				'６' => '6',
				'７' => '7',
				'８' => '8',
				'９' => '9',
				'．' => '.',
			)
		);
	}
}
