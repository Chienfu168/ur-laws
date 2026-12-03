<?php
/**
 * WordPress 內建網站地圖的 provider（沒有 Yoast 時使用）。
 *
 * @package UrLaws
 */

namespace UrLaws\Front;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( '\WP_Sitemaps_Provider' ) ) {

	class SitemapProvider extends \WP_Sitemaps_Provider {

		public function __construct() {
			$this->name        = 'urlaws';
			$this->object_type = 'urlaws';
		}

		public function get_url_list( $page_num, $object_subtype = '' ) {
			$all   = Sitemap::urls();
			$size  = wp_sitemaps_get_max_urls( $this->object_type );
			$slice = array_slice( $all, ( $page_num - 1 ) * $size, $size );
			return array_map(
				function ( $u ) {
					return array_filter(
						array(
							'loc'     => $u['loc'],
							'lastmod' => $u['lastmod'],
						)
					);
				},
				$slice
			);
		}

		public function get_max_num_pages( $object_subtype = '' ) {
			return max( 1, (int) ceil( count( Sitemap::urls() ) / wp_sitemaps_get_max_urls( $this->object_type ) ) );
		}
	}
}
