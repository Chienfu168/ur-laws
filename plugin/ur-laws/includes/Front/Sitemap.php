<?php
/**
 * 網站地圖：法規列表、每部法規的現行全文、每一條現行條文。
 *
 * 正式站裝了 Yoast SEO，Yoast 會關掉 WordPress 內建網站地圖，所以：
 * - 有 Yoast：註冊 ur-laws-sitemap.xml 並加進 Yoast 的 sitemap_index.xml
 * - 沒有 Yoast：註冊 WordPress 內建網站地圖的 provider（wp-sitemap-urlaws-1.xml）
 *
 * @package UrLaws
 */

namespace UrLaws\Front;

use UrLaws\Model\Laws;
use UrLaws\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sitemap {

	public static function register() {
		add_action( 'init', array( __CLASS__, 'init' ), 20 );
	}

	public static function init() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			add_filter( 'wpseo_sitemap_index', array( __CLASS__, 'yoast_index' ) );
			global $wpseo_sitemaps;
			if ( $wpseo_sitemaps && method_exists( $wpseo_sitemaps, 'register_sitemap' ) ) {
				$wpseo_sitemaps->register_sitemap( 'ur-laws', array( __CLASS__, 'yoast_build' ) );
			}
			return;
		}
		if ( function_exists( 'wp_register_sitemap_provider' ) ) {
			wp_register_sitemap_provider( 'urlaws', new SitemapProvider() );
		}
	}

	/**
	 * @return array<int, array{loc:string, lastmod:?string}>
	 */
	public static function urls() {
		global $wpdb;
		$out   = array(
			array(
				'loc'     => Router::url(),
				'lastmod' => null,
			),
		);
		$n     = Schema::table( 'node' );
		foreach ( Laws::docs() as $d ) {
			$lastmod = $d->version_key ? substr( $d->version_key, 0, 4 ) . '-' . substr( $d->version_key, 4, 2 ) . '-' . substr( $d->version_key, 6, 2 ) : null;
			$out[]   = array(
				'loc'     => Router::doc_url( $d->doc_key ),
				'lastmod' => $lastmod,
			);
			if ( 'active' !== $d->status || ! $d->current_version_id ) {
				continue;
			}
			$nos = $wpdb->get_col( $wpdb->prepare( "SELECT no FROM {$n} WHERE version_id = %d AND type = 'article' AND deleted = 0 ORDER BY seq", $d->current_version_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $nos as $no ) {
				$out[] = array(
					'loc'     => Router::article_url( $d->doc_key, $no ),
					'lastmod' => $lastmod,
				);
			}
		}
		return $out;
	}

	public static function yoast_index( $index ) {
		$url = home_url( '/ur-laws-sitemap.xml' );
		return $index . '<sitemap><loc>' . esc_url( $url ) . '</loc><lastmod>' . esc_html( gmdate( 'c' ) ) . "</lastmod></sitemap>\n";
	}

	public static function yoast_build() {
		global $wpseo_sitemaps;
		$xml = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( self::urls() as $u ) {
			$xml .= '<url><loc>' . esc_url( $u['loc'] ) . '</loc>' . ( $u['lastmod'] ? '<lastmod>' . esc_html( $u['lastmod'] ) . '</lastmod>' : '' ) . "</url>\n";
		}
		$xml .= '</urlset>';
		$wpseo_sitemaps->set_sitemap( $xml );
	}
}
