<?php
/**
 * 短代碼，讓文章、頁面引用條文：
 *
 *   [ur_laws_search]                              搜尋框
 *   [ur_laws_article key="D0070008" no="65"]      引用一條現行條文（附連結與施行日）
 *   [ur_laws_article key="D0070008" no="22" date="2018-01-01"]  引用某日期適用的條文
 *
 * @package UrLaws
 */

namespace UrLaws\Front;

use UrLaws\Model\Laws;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Shortcodes {

	public static function register() {
		add_shortcode( 'ur_laws_search', array( __CLASS__, 'search' ) );
		add_shortcode( 'ur_laws_article', array( __CLASS__, 'article' ) );
	}

	private static function style() {
		wp_enqueue_style( 'ur-laws-front', UR_LAWS_URL . 'assets/front.css', array(), UR_LAWS_VERSION );
	}

	public static function search() {
		self::style();
		ob_start();
		$ur_q = '';
		echo '<div class="ur-laws-front">';
		include Router::locate( '_search_form' );
		echo '</div>';
		return ob_get_clean();
	}

	public static function article( $atts ) {
		$atts = shortcode_atts(
			array(
				'key'  => '',
				'no'   => '',
				'date' => '',
			),
			$atts,
			'ur_laws_article'
		);
		$doc = Laws::doc( strtoupper( sanitize_text_field( $atts['key'] ) ) );
		$no  = Laws::norm_no( $atts['no'] );
		if ( ! $doc || null === $no ) {
			return current_user_can( 'edit_posts' ) ? '<p><em>[ur_laws_article] 找不到法規或條號：' . esc_html( $atts['key'] . ' ' . $atts['no'] ) . '</em></p>' : '';
		}
		$date = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $atts['date'] ) ? $atts['date'] : null;
		$res  = Laws::resolve_version( $doc, null, $date );
		if ( ! $res['version'] ) {
			return '<p><em>' . esc_html( "{$doc->title} 在 {$date} 的版本本站未收錄。" ) . '</em></p>';
		}
		$node = Laws::nodes( $res['version']->id, $no );
		if ( ! $node ) {
			return '';
		}
		self::style();
		$node       = $node[0];
		$is_current = (int) $res['version']->id === (int) $doc->current_version_id;
		$url        = Router::article_url( $doc->doc_key, $no, $is_current ? null : $res['version']->version_key );
		$label      = $node->no_raw ? $node->no_raw : "第 {$no} 條";
		return '<blockquote class="ur-laws-front ur-laws-quote"><p class="ur-laws-quote-title"><a href="' . esc_url( $url ) . '">' . esc_html( "{$doc->title} {$label}" ) . '</a></p>'
			. '<div class="ur-laws-text">' . Pages::text_html( $node->content ) . '</div>'
			. '<p class="ur-laws-meta">' . esc_html( ( $is_current ? '現行條文' : Pages::version_label( $res['version'] ) ) . '・' . Pages::date_text( Laws::dates( $res['version'] ) ) ) . '</p></blockquote>';
	}
}
