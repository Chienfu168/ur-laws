<?php
/**
 * 前台網址與頁面。
 *
 *   /laws/                         法規列表
 *   /laws/search/?q=               搜尋
 *   /laws/D0070008/                現行版全文（?date=2018-01-01 查當時適用的版本）
 *   /laws/D0070008/@20100512/      指定版本全文
 *   /laws/D0070008/65/             現行第 65 條（含本條沿革、子法、解釋函）
 *   /laws/D0070008/@20100512/22/   指定版本的某一條
 *
 * 前綴「laws」可在設定改。
 *
 * @package UrLaws
 */

namespace UrLaws\Front;

use UrLaws\Model\Laws;
use UrLaws\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Router {

	const KEY = '([A-Za-z0-9][A-Za-z0-9:_\-]{1,63})';
	const NO  = '([0-9]+(?:-[0-9]+)?)';
	const VK  = '@([0-9]{8})';

	/** @var array|null 本次請求的頁面資料 */
	private static $page = null;

	public static function register() {
		add_action( 'init', array( __CLASS__, 'rewrite' ), 5 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'dispatch' ), 5 );
		add_filter( 'template_include', array( __CLASS__, 'template' ), 99 );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'document_title' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_head', array( __CLASS__, 'head' ), 1 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		// Yoast SEO：標題、描述、canonical、robots 交給我們決定（正式站裝了 Yoast）。
		add_filter( 'wpseo_title', array( __CLASS__, 'yoast_title' ) );
		add_filter( 'wpseo_metadesc', array( __CLASS__, 'yoast_desc' ) );
		add_filter( 'wpseo_canonical', array( __CLASS__, 'yoast_canonical' ) );
		add_filter( 'wpseo_robots', array( __CLASS__, 'yoast_robots' ) );
		add_filter( 'wpseo_opengraph_url', array( __CLASS__, 'yoast_canonical' ) );
		add_filter( 'wpseo_opengraph_title', array( __CLASS__, 'yoast_title' ) );
	}

	public static function base() {
		return trim( (string) Settings::get( 'base_slug' ), '/' );
	}

	public static function rewrite() {
		$b = preg_quote( self::base(), '#' );
		add_rewrite_rule( "^{$b}/?$", 'index.php?ur_laws=index', 'top' );
		add_rewrite_rule( "^{$b}/search/?$", 'index.php?ur_laws=search', 'top' );
		add_rewrite_rule( "^{$b}/" . self::KEY . '/' . self::VK . '/' . self::NO . '/?$', 'index.php?ur_laws=article&ur_laws_doc=$matches[1]&ur_laws_ver=$matches[2]&ur_laws_no=$matches[3]', 'top' );
		add_rewrite_rule( "^{$b}/" . self::KEY . '/' . self::VK . '/?$', 'index.php?ur_laws=doc&ur_laws_doc=$matches[1]&ur_laws_ver=$matches[2]', 'top' );
		add_rewrite_rule( "^{$b}/" . self::KEY . '/' . self::NO . '/?$', 'index.php?ur_laws=article&ur_laws_doc=$matches[1]&ur_laws_no=$matches[2]', 'top' );
		add_rewrite_rule( "^{$b}/" . self::KEY . '/?$', 'index.php?ur_laws=doc&ur_laws_doc=$matches[1]', 'top' );
	}

	public static function query_vars( $vars ) {
		return array_merge( $vars, array( 'ur_laws', 'ur_laws_doc', 'ur_laws_ver', 'ur_laws_no' ) );
	}

	// ── 網址

	public static function url( $path = '' ) {
		return home_url( user_trailingslashit( '/' . self::base() . ( '' !== $path ? '/' . ltrim( $path, '/' ) : '' ) ) );
	}

	public static function doc_url( $key, $vk = null ) {
		return self::url( rawurlencode( $key ) . ( $vk ? '/@' . $vk : '' ) );
	}

	public static function article_url( $key, $no, $vk = null ) {
		return self::url( rawurlencode( $key ) . ( $vk ? '/@' . $vk : '' ) . '/' . rawurlencode( $no ) );
	}

	public static function search_url( $q = '' ) {
		return add_query_arg( $q ? array( 'q' => $q ) : array(), self::url( 'search' ) );
	}

	// ── 請求處理

	public static function is_ours() {
		return null !== self::$page;
	}

	public static function page() {
		return self::$page;
	}

	public static function dispatch() {
		$type = get_query_var( 'ur_laws' );
		if ( ! $type ) {
			return;
		}
		$page = Pages::build( $type, get_query_var( 'ur_laws_doc' ), get_query_var( 'ur_laws_ver' ), get_query_var( 'ur_laws_no' ) );
		if ( ! $page ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}
		if ( ! empty( $page['redirect'] ) ) {
			wp_safe_redirect( $page['redirect'], 301 );
			exit;
		}
		self::$page = $page;
		global $wp_query;
		$wp_query->is_404  = false;
		$wp_query->is_home = false;
		status_header( 200 );
	}

	public static function template( $template ) {
		if ( ! self::$page ) {
			return $template;
		}
		return UR_LAWS_DIR . 'templates/wrapper.php';
	}

	/**
	 * 樣板路徑：佈景的 ur-laws/{name}.php 優先，讓網站可以自訂外觀。
	 */
	public static function locate( $name ) {
		$theme = locate_template( array( 'ur-laws/' . $name . '.php' ) );
		return $theme ? $theme : UR_LAWS_DIR . 'templates/' . $name . '.php';
	}

	public static function assets() {
		if ( self::$page ) {
			wp_enqueue_style( 'ur-laws-front', UR_LAWS_URL . 'assets/front.css', array(), UR_LAWS_VERSION );
		}
	}

	// ── 標題、描述、canonical

	public static function document_title( $title ) {
		return self::$page ? self::$page['title'] . ' – ' . get_bloginfo( 'name' ) : $title;
	}

	public static function yoast_title( $title ) {
		return self::$page ? self::document_title( $title ) : $title;
	}

	public static function yoast_desc( $desc ) {
		return self::$page ? self::$page['description'] : $desc;
	}

	public static function yoast_canonical( $url ) {
		return self::$page ? self::$page['canonical'] : $url;
	}

	public static function yoast_robots( $robots ) {
		return ( self::$page && ! empty( self::$page['noindex'] ) ) ? 'noindex, follow' : $robots;
	}

	/**
	 * 沒有裝 Yoast 時自己輸出 description、canonical。
	 */
	public static function head() {
		if ( ! self::$page || defined( 'WPSEO_VERSION' ) ) {
			return;
		}
		echo '<meta name="description" content="' . esc_attr( self::$page['description'] ) . '">' . "\n";
		echo '<link rel="canonical" href="' . esc_url( self::$page['canonical'] ) . '">' . "\n";
		remove_action( 'wp_head', 'rel_canonical' );
	}

	/**
	 * 搜尋頁、查日期頁不讓搜尋引擎收錄（WordPress 5.7 起的 wp_robots 機制，只會輸出一個 robots 標籤）。
	 */
	public static function robots( $robots ) {
		if ( self::$page && ! empty( self::$page['noindex'] ) ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			unset( $robots['max-image-preview'] );
		}
		return $robots;
	}
}
