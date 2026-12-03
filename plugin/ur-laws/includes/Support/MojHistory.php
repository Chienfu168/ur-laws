<?php
/**
 * 從法務部資料推算公布日與施行日（解析值，要人工核對）。
 *
 * 依據：中央法規標準法第 13 條「法規明定自公布或發布日施行者，
 * 自公布或發布之日起算至第三日起發生效力」——所以「自公布日施行」的施行日是公布日 +2 天。
 *
 * @package UrLaws
 */

namespace UrLaws\Support;

if ( ! defined( 'ABSPATH' ) && ! defined( 'UR_LAWS_CLI' ) ) {
	exit;
}

class MojHistory {

	/** 中央法規標準法公布日 */
	const STANDARD_ACT_DATE = '1970-08-31';

	/**
	 * 沿革文字切成各筆。
	 *
	 * @return array<int, array{n:int, text:string}>
	 */
	public static function entries( $histories ) {
		$s = str_replace( array( "\r\n", "\r" ), "\n", (string) $histories );
		// 每筆以行首的「數字.」開頭。
		$parts   = preg_split( '/(?:^|\n)[ \t]*([0-9]{1,3})[ \t]*[\.．、]/u', $s, -1, PREG_SPLIT_DELIM_CAPTURE );
		$entries = array();
		for ( $i = 1; $i + 1 < count( $parts ); $i += 2 ) {
			$text = preg_replace( '/\s+/u', '', $parts[ $i + 1 ] );
			if ( '' !== $text ) {
				$entries[] = array(
					'n'    => (int) $parts[ $i ],
					'text' => $text,
				);
			}
		}
		return $entries;
	}

	/**
	 * 推算現行版本的日期。
	 *
	 * @param array $law 法務部 JSON 的一部法規（LawHistories、LawModifiedDate、LawEffectiveDate、LawEffectiveNote、LawArticles）
	 * @return array{
	 *   promulgated:?string, promulgated_confidence:string,
	 *   valid_from:?string, valid_from_basis:string, partial:bool, last_entry:string
	 * }
	 */
	public static function infer( array $law ) {
		$entries  = self::entries( isset( $law['LawHistories'] ) ? $law['LawHistories'] : '' );
		$last     = $entries ? $entries[ count( $entries ) - 1 ]['text'] : '';
		$modified = RocDate::from_ymd( isset( $law['LawModifiedDate'] ) ? $law['LawModifiedDate'] : '' );

		// ── 公布（發布）日：最後一筆沿革的第一個日期，與「法規異動日期」交叉比對。
		$promulgated = $last ? RocDate::first( $last ) : null;
		if ( null === $promulgated ) {
			$confidence  = 'fail';
			$promulgated = $modified; // 至少給個參考值，但標 fail。
		} elseif ( $modified && $promulgated === $modified ) {
			$confidence = 'high';
		} else {
			$confidence = 'low';
		}

		// ── 施行日
		$note      = trim( (string) ( isset( $law['LawEffectiveNote'] ) ? $law['LawEffectiveNote'] : '' ) );
		$eff_field = RocDate::from_ymd( isset( $law['LawEffectiveDate'] ) ? $law['LawEffectiveDate'] : '' );
		$partial   = '' !== $note || (bool) preg_match( '/除.{0,80}(施行|生效).{0,10}外/u', $last );

		$valid_from = null;
		$basis      = 'unknown';

		// 1. 最後一筆沿革寫明「自○年○月○日施行」
		if ( preg_match( '/自((?:中華)?(?:民國)?' . RocDate::NUM . '年' . RocDate::NUM . '月' . RocDate::NUM . '日)(?:起)?施行/u', $last, $m ) && ! $partial ) {
			$valid_from = RocDate::first( $m[1] );
			$basis      = 'history_explicit_date';
		}
		// 1b. 「並自○○條例施行之日（一百零七年八月一日）施行」：子法跟著母法施行
		if ( null === $valid_from && ! $partial && preg_match( '/施行之日[（(]((?:中華)?(?:民國)?' . RocDate::NUM . '年' . RocDate::NUM . '月' . RocDate::NUM . '日)[）)]施行/u', $last, $m ) ) {
			$valid_from = RocDate::first( $m[1] );
			$basis      = 'history_explicit_date';
		}
		// 2. 法務部「生效日期」欄位（99991231 表示未定）
		if ( null === $valid_from && $eff_field && '9999-12-31' !== $eff_field ) {
			$valid_from = $eff_field;
			$basis      = 'moj_effective_date';
		}
		// 3. 最後一筆沿革寫「自公布日施行」「自發布日施行」
		if ( null === $valid_from && $promulgated && preg_match( '/自(公布|發布)(之)?日施行/u', $last ) ) {
			$valid_from = RocDate::add_days( $promulgated, 2 );
			$basis      = 'history_from_promulgation';
		}
		// 4. 最後一條規定「本○自公布（發布）日施行」，且沒有分別施行
		if ( null === $valid_from && $promulgated ) {
			$last_article = self::last_article_text( $law );
			if ( preg_match( '/^本\S{1,4}自(公布|發布)(之)?日施行。?$/u', $last_article ) ) {
				$valid_from = RocDate::add_days( $promulgated, 2 );
				$basis      = 'article_from_promulgation';
			}
		}

		// 「公布日起算第三日」是中央法規標準法第 13 條（民國 59 年 8 月 31 日公布）的規定，
		// 更早的版本不能套用，改為不推算、留待人工核對。
		if ( $promulgated && strcmp( $promulgated, self::STANDARD_ACT_DATE ) < 0 && in_array( $basis, array( 'history_from_promulgation', 'article_from_promulgation' ), true ) ) {
			$valid_from = null;
			$basis      = 'pre_standard_act';
		}

		if ( $partial ) {
			$basis .= '+partial';
		}

		return array(
			'promulgated'            => $promulgated,
			'promulgated_confidence' => $confidence,
			'valid_from'             => $valid_from,
			'valid_from_basis'       => $basis,
			'partial'                => $partial,
			'last_entry'             => $last,
		);
	}

	private static function last_article_text( array $law ) {
		$articles = isset( $law['LawArticles'] ) ? (array) $law['LawArticles'] : array();
		for ( $i = count( $articles ) - 1; $i >= 0; $i-- ) {
			if ( isset( $articles[ $i ]['ArticleType'] ) && 'A' === $articles[ $i ]['ArticleType'] ) {
				return preg_replace( '/\s+/u', '', (string) $articles[ $i ]['ArticleContent'] );
			}
		}
		return '';
	}
}
