<?php
/**
 * REST API：/wp-json/ur-laws/v1
 *
 * 管理：/status、/bundle、/hashes；公開查詢：/whitelist、/docs、/doc/{key}、/article/{key}/{no}?date=、/search?q=
 * （見 docs/架構與功能規格.md 第六節）。公開端點可在設定關閉。
 *
 * @package UrLaws
 */

namespace UrLaws\Rest;

use UrLaws\Capabilities;
use UrLaws\Import\BundleImporter;
use UrLaws\Import\Staging;
use UrLaws\Import\ImportException;
use UrLaws\Plugin;
use UrLaws\Schema;
use UrLaws\Settings;
use UrLaws\UploadKey;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Routes {

	const NS = 'ur-laws/v1';

	public static function register() {
		register_rest_route(
			self::NS,
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'status' ),
				'permission_callback' => function () {
					return current_user_can( Capabilities::MANAGE );
				},
			)
		);

		register_rest_route(
			self::NS,
			'/bundle',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'bundle' ),
				'permission_callback' => array( __CLASS__, 'can_upload' ),
				'args'                => array(
					'dry_run' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/hashes',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'hashes' ),
				'permission_callback' => array( __CLASS__, 'can_upload' ),
			)
		);

		$public = array( __CLASS__, 'public_allowed' );
		register_rest_route(
			self::NS,
			'/docs',
			array(
				'methods'             => 'GET',
				'callback'            => array( '\UrLaws\Rest\PublicApi', 'docs' ),
				'permission_callback' => $public,
			)
		);
		register_rest_route(
			self::NS,
			'/doc/(?P<key>[A-Za-z0-9][A-Za-z0-9:_\-]{1,63})',
			array(
				'methods'             => 'GET',
				'callback'            => array( '\UrLaws\Rest\PublicApi', 'doc' ),
				'permission_callback' => $public,
			)
		);
		register_rest_route(
			self::NS,
			'/article/(?P<key>[A-Za-z0-9][A-Za-z0-9:_\-]{1,63})/(?P<no>[0-9]+(?:-[0-9]+)?)',
			array(
				'methods'             => 'GET',
				'callback'            => array( '\UrLaws\Rest\PublicApi', 'article' ),
				'permission_callback' => $public,
				'args'                => array(
					'date' => array(
						'type'    => 'string',
						'pattern' => '^\\d{4}-\\d{2}-\\d{2}$',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( '\UrLaws\Rest\PublicApi', 'search' ),
				'permission_callback' => $public,
				'args'                => array(
					'q' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/whitelist',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'whitelist' ),
				'permission_callback' => array( __CLASS__, 'public_allowed' ),
			)
		);
	}

	/**
	 * 公開端點：設定裡關閉公開 API 時，只有登入且有編輯權限的人能用。
	 */
	public static function public_allowed() {
		if ( Settings::get( 'public_api' ) ) {
			return true;
		}
		return current_user_can( Capabilities::EDIT ) || current_user_can( Capabilities::UPLOAD );
	}

	/**
	 * 上傳權限：登入且有 ur_laws_upload（含應用程式密碼），或帶有效的上傳金鑰。
	 */
	public static function can_upload( $request ) {
		if ( current_user_can( Capabilities::UPLOAD ) ) {
			return true;
		}
		if ( UploadKey::verify( $request->get_header( UploadKey::HEADER ) ) ) {
			return true;
		}
		return new \WP_Error( 'ur_laws_forbidden', '需要上傳權限：請使用上傳金鑰（' . UploadKey::HEADER . '）或有上傳權限的帳號。', array( 'status' => 401 ) );
	}

	public static function bundle( \WP_REST_Request $request ) {
		// 正式站 WP_MEMORY_LIMIT 只有 40M；拉到後台的上限（WP_MAX_MEMORY_LIMIT）。
		wp_raise_memory_limit( 'admin' );

		$body  = $request->get_body();
		$limit = (int) Settings::get( 'max_bundle_mb' ) * 1048576;
		if ( strlen( $body ) > $limit ) {
			return new \WP_Error( 'ur_laws_too_large', sprintf( '資料包 %.1f MB 超過設定上限 %d MB。', strlen( $body ) / 1048576, Settings::get( 'max_bundle_mb' ) ), array( 'status' => 413 ) );
		}
		$filename = (string) $request->get_header( 'X-UR-Laws-Filename' );
		try {
			if ( $request->get_param( 'dry_run' ) ) {
				$report = BundleImporter::run(
					$body,
					array(
						'dry_run'  => true,
						'filename' => $filename,
						'source'   => 'api',
					)
				);
			} else {
				// 0.2.0：API 上傳一律先暫存，管理員在後台確認後才寫入。
				$report = Staging::stage( $body, $filename );
			}
		} catch ( ImportException $e ) {
			return new \WP_Error( 'ur_laws_import_failed', $e->getMessage(), array( 'status' => 422, 'errors' => $e->get_errors() ) );
		}
		return rest_ensure_response( $report );
	}

	/**
	 * 網站上每部法規各版本的雜湊，讓匯入腳本只上傳有變的。
	 */
	public static function hashes() {
		global $wpdb;
		$d    = Schema::table( 'doc' );
		$v    = Schema::table( 'version' );
		$rows = $wpdb->get_results( "SELECT d.doc_key, v.version_key, v.content_hash FROM {$v} v JOIN {$d} d ON d.id = v.doc_id" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( $rows as $r ) {
			$out[ $r->doc_key ][ $r->version_key ] = $r->content_hash;
		}
		return rest_ensure_response( array( 'hashes' => (object) $out ) );
	}

	public static function status() {
		return rest_ensure_response( Plugin::stats() );
	}

	public static function whitelist() {
		return rest_ensure_response(
			array(
				'pcodes'            => array_values( (array) Settings::get( 'whitelist' ) ),
				'include_abolished' => (bool) Settings::get( 'include_abolished' ),
			)
		);
	}
}
