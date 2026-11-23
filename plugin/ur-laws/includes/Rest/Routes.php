<?php
/**
 * REST API：/wp-json/ur-laws/v1
 *
 * M1 只有 /status 與 /whitelist；其餘端點依里程碑加入（見 docs/架構與功能規格.md 第六節）。
 *
 * @package UrLaws
 */

namespace UrLaws\Rest;

use UrLaws\Capabilities;
use UrLaws\Plugin;
use UrLaws\Settings;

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
