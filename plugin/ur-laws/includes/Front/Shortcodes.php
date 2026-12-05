<?php
/**
 * 短代碼，讓文章、頁面引用條文：
 *
 *   [ur_laws_search]                              搜尋框
 *   [ur_laws_page]                                完整「都更法規」頁：說明、搜尋（結果顯示在同一頁）、分組清單、資料來源與收錄範圍說明
 *   [ur_laws_page]…延伸閱讀的連結…[/ur_laws_page]  夾在中間的內容顯示在最下方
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
		add_shortcode( 'ur_laws_page', array( __CLASS__, 'law_page' ) );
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
		ob_start();
		echo '<div class="ur-laws-front ur-laws-embed">';
		if ( 'no' !== $atts['search'] ) {
			$ur_q = '';
			include Router::locate( '_search_form' );
		}
		self::render_groups( $atts['level'], 'no' !== $atts['abolished'] );
		echo '</div>';
		return ob_get_clean();
	}

	/**
	 * 完整「都更法規」頁。屬性：title、intro、level、abolished、notes（yes／no）。
	 * 搜尋用網址參數 lq，結果顯示在同一頁。
	 */
	public static function law_page( $atts, $content = '' ) {
		$atts = shortcode_atts(
			array(
				'title'     => '',
				'intro'     => '都市更新、危老重建相關的法律與命令全文，可以依條號閱讀，也可以用關鍵字搜尋條文。',
				'level'     => '',
				'abolished' => 'yes',
				'notes'     => 'yes',
			),
			$atts,
			'ur_laws_page'
		);
		self::style();
		$q    = isset( $_GET['lq'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_GET['lq'] ) ), 0, 60 ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$here = remove_query_arg( 'lq' );
		ob_start();
		echo '<div class="ur-laws-front ur-laws-embed ur-laws-portal">';
		if ( '' !== $atts['title'] ) {
			echo '<h2 class="ur-laws-portal-title">' . esc_html( $atts['title'] ) . '</h2>';
		}
		if ( '' !== $atts['intro'] ) {
			echo '<p class="ur-laws-lead">' . esc_html( $atts['intro'] ) . '</p>';
		}
		?>
		<form class="ur-laws-searchcard" role="search" method="get" action="<?php echo esc_url( $here ); ?>">
			<label for="ur-laws-lq">搜尋條文</label>
			<div class="ur-laws-search">
				<input type="search" id="ur-laws-lq" name="lq" value="<?php echo esc_attr( $q ); ?>" placeholder="例如：同意比率、權利變換、容積獎勵（多個關鍵字用空白分開）" maxlength="60">
				<button type="submit">搜尋</button>
			</div>
		</form>
		<?php
		if ( '' !== $q ) {
			$results = Laws::search( $q, 100 );
			echo '<p class="ur-laws-result-count">「' . esc_html( $q ) . '」找到 ' . esc_html( (string) count( $results ) ) . ( count( $results ) >= 100 ? '+' : '' ) . ' 條　<a href="' . esc_url( $here ) . '">清除搜尋</a></p>';
			if ( $results ) {
				echo '<ul class="ur-laws-cards ur-laws-results">';
				foreach ( $results as $r ) {
					$label = $r->no_raw ? $r->no_raw : '第 ' . $r->no . ' 條';
					echo '<li><a href="' . esc_url( Router::article_url( $r->doc_key, $r->no ) ) . '"><strong>' . esc_html( $r->title . ' ' . $label ) . '</strong></a>'
						. ( 'active' !== $r->status ? ' <span class="ur-laws-badge">已廢止</span>' : '' )
						. '<p>' . self::excerpt( $r->content, $q ) . '</p></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- excerpt_html 已跳脫
				}
				echo '</ul>';
			} else {
				echo '<p>沒有符合的條文。可以試試較短或不同的關鍵字。</p>';
			}
		} else {
			self::render_groups( $atts['level'], 'no' !== $atts['abolished'] );
		}
		if ( 'no' !== $atts['notes'] ) {
			$stats = \UrLaws\Plugin::stats();
			echo '<div class="ur-laws-note">';
			echo '<p>' . esc_html( \UrLaws\Settings::get( 'attribution' ) ) . ( $stats['source_update_date'] ? '資料日期：' . esc_html( $stats['source_update_date'] ) . '，每週更新。' : '' ) . '條文以全國法規資料庫公告為準。</p>';
			echo '<p>只收錄中央的法律與命令；行政規則、解釋函令與各縣市自治條例不在其中，實務上常需一併查閱。' . esc_html( \UrLaws\Settings::get( 'disclaimer' ) ) . '</p>';
			echo '</div>';
		}
		if ( '' !== trim( (string) $content ) ) {
			echo '<div class="ur-laws-extra">' . wp_kses_post( do_shortcode( $content ) ) . '</div>';
		}
		echo '</div>';
		return ob_get_clean();
	}

	private static function excerpt( $text, $q ) {
		return Pages::excerpt_html( $text, $q );
	}

	/**
	 * 分組清單：「法律（4 部）」，每部附「最新修正 日期・N 條」。
	 */
	private static function render_groups( $level, $show_abolished ) {
		$groups = array(
			'law'       => '法律',
			'order'     => '法規命令',
			'abolished' => '已廢止',
		);
		$items  = array();
		foreach ( Laws::docs( in_array( $level, array( 'law', 'order' ), true ) ? $level : '' ) as $d ) {
			$g = 'active' !== $d->status ? 'abolished' : $d->level;
			if ( 'abolished' === $g && ! $show_abolished ) {
				continue;
			}
			$items[ $g ][] = $d;
		}
		if ( ! $items ) {
			echo '<p>' . esc_html( '目前還沒有法規資料。' ) . '</p>';
			return;
		}
		foreach ( $groups as $key => $label ) {
			if ( empty( $items[ $key ] ) ) {
				continue;
			}
			echo '<section class="ur-laws-group"><h3>' . esc_html( $label ) . '（' . esc_html( (string) count( $items[ $key ] ) ) . ' 部）</h3><ul class="ur-laws-cards">';
			foreach ( $items[ $key ] as $d ) {
				$date = $d->version_key ? substr( $d->version_key, 0, 4 ) . '-' . substr( $d->version_key, 4, 2 ) . '-' . substr( $d->version_key, 6, 2 ) : '';
				$meta = ( 'abolished' === $key ? '已廢止' : '最新修正 ' . $date ) . '・' . (int) $d->articles . ' 條';
				echo '<li><a href="' . esc_url( Router::doc_url( $d->doc_key ) ) . '"><strong>' . esc_html( $d->title ) . '</strong><span class="ur-laws-meta">' . esc_html( $meta ) . '</span></a></li>';
			}
			echo '</ul></section>';
		}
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
