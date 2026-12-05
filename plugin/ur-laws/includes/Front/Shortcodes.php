<?php
/**
 * 短代碼，讓文章、頁面引用條文：
 *
 *   [ur_laws_search]                              搜尋框
 *   [ur_laws_list]                                法規清單（法律、法規命令、已廢止）
 *   [ur_laws_list level="law" search="no"]        只列法律、不顯示搜尋框
 *   [ur_laws_doc key="D0070008"]                  一部法規的現行全文（附章節目錄）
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
		add_shortcode( 'ur_laws_list', array( __CLASS__, 'law_list' ) );
		add_shortcode( 'ur_laws_doc', array( __CLASS__, 'doc' ) );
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

	/**
	 * 法規清單。屬性：level（law／order，空白＝全部）、search（yes／no）、abolished（yes／no）。
	 */
	public static function law_list( $atts ) {
		$atts = shortcode_atts(
			array(
				'level'     => '',
				'search'    => 'yes',
				'abolished' => 'yes',
			),
			$atts,
			'ur_laws_list'
		);
		self::style();
		$groups = array(
			'law'       => '法律',
			'order'     => '法規命令',
			'abolished' => '已廢止',
		);
		$items  = array();
		foreach ( Laws::docs( in_array( $atts['level'], array( 'law', 'order' ), true ) ? $atts['level'] : '' ) as $d ) {
			$g = 'active' !== $d->status ? 'abolished' : $d->level;
			if ( 'abolished' === $g && 'no' === $atts['abolished'] ) {
				continue;
			}
			$items[ $g ][] = $d;
		}
		ob_start();
		echo '<div class="ur-laws-front ur-laws-embed">';
		if ( 'no' !== $atts['search'] ) {
			$ur_q = '';
			include Router::locate( '_search_form' );
		}
		if ( ! $items ) {
			echo '<p>' . esc_html( '目前還沒有法規資料。' ) . '</p>';
		}
		foreach ( $groups as $key => $label ) {
			if ( empty( $items[ $key ] ) ) {
				continue;
			}
			echo '<section class="ur-laws-group"><h2>' . esc_html( $label ) . '</h2><ul class="ur-laws-list">';
			foreach ( $items[ $key ] as $d ) {
				$date = $d->version_key ? substr( $d->version_key, 0, 4 ) . '-' . substr( $d->version_key, 4, 2 ) . '-' . substr( $d->version_key, 6, 2 ) . ' 修正' : '';
				echo '<li><a href="' . esc_url( Router::doc_url( $d->doc_key ) ) . '">' . esc_html( $d->title ) . '</a> <span class="ur-laws-meta">' . esc_html( $date ) . '</span></li>';
			}
			echo '</ul></section>';
		}
		echo '</div>';
		return ob_get_clean();
	}

	/**
	 * 一部法規的現行全文。屬性：key（pcode，必填）、toc（yes／no，章節目錄）。
	 */
	public static function doc( $atts ) {
		$atts = shortcode_atts(
			array(
				'key' => '',
				'toc' => 'yes',
			),
			$atts,
			'ur_laws_doc'
		);
		$doc = Laws::doc( strtoupper( sanitize_text_field( $atts['key'] ) ) );
		if ( ! $doc || 'statute' !== $doc->shape ) {
			return current_user_can( 'edit_posts' ) ? '<p><em>[ur_laws_doc] 找不到法規：' . esc_html( $atts['key'] ) . '</em></p>' : '';
		}
		$res = Laws::resolve_version( $doc );
		if ( ! $res['version'] ) {
			return '';
		}
		self::style();
		$v     = $res['version'];
		$nodes = Laws::nodes( $v->id );
		$uid   = 'ur-' . strtolower( $doc->doc_key );
		ob_start();
		echo '<div class="ur-laws-front ur-laws-embed">';
		echo '<p class="ur-laws-meta">' . esc_html( '現行條文（' . Pages::version_label( $v ) . '）・' . Pages::date_text( Laws::dates( $v ) ) ) . '・<a href="' . esc_url( Router::doc_url( $doc->doc_key ) ) . '">' . esc_html( '歷次版本與查日期' ) . '</a></p>';
		$headings = array_filter(
			$nodes,
			function ( $n ) {
				return 'heading' === $n->type;
			}
		);
		if ( 'no' !== $atts['toc'] && count( $headings ) > 1 ) {
			echo '<details class="ur-laws-toc"><summary>章節目錄</summary><ul>';
			foreach ( $headings as $h ) {
				echo '<li class="lv' . esc_attr( (string) (int) $h->heading_level ) . '"><a href="#' . esc_attr( $uid . '-h' . $h->seq ) . '">' . esc_html( preg_replace( '/\s+/u', ' ', $h->content ) ) . '</a></li>';
			}
			echo '</ul></details>';
		}
		echo '<div class="ur-laws-body">';
		foreach ( $nodes as $n ) {
			if ( 'heading' === $n->type ) {
				echo '<h2 class="ur-laws-heading lv' . esc_attr( (string) (int) $n->heading_level ) . '" id="' . esc_attr( $uid . '-h' . $n->seq ) . '">' . esc_html( preg_replace( '/\s+/u', ' ', $n->content ) ) . '</h2>';
			} elseif ( 'article' === $n->type ) {
				echo '<article class="ur-laws-article' . ( $n->deleted ? ' is-deleted' : '' ) . '"><h3><a href="' . esc_url( Router::article_url( $doc->doc_key, $n->no ) ) . '">' . esc_html( $n->no_raw ? $n->no_raw : '第 ' . $n->no . ' 條' ) . '</a></h3>';
				if ( $n->effective_from ) {
					echo '<p class="ur-laws-flag">' . esc_html( '本條自 ' . $n->effective_from . ' 施行' ) . '</p>';
				}
				echo '<div class="ur-laws-text">' . Pages::text_html( $n->content ) . '</div></article>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text_html 已跳脫
			}
		}
		echo '</div><p class="ur-laws-meta">' . esc_html( \UrLaws\Settings::get( 'attribution' ) . ' ' . \UrLaws\Settings::get( 'disclaimer' ) ) . '</p></div>';
		return ob_get_clean();
	}
}
