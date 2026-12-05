<?php
/**
 * 線上更新：從 GitHub Releases 取得新版本，讓 WordPress 後台像一般外掛一樣顯示「有新版本可用」並一鍵更新。
 *
 * - 每 12 小時查一次 https://api.github.com/repos/Chienfu168/ur-laws/releases/latest（公開 repo，不需要金鑰）
 * - Release 的標籤是 v{版本}，附檔是 ur-laws-{版本}.zip（由「打包外掛」workflow 產生）
 * - 外掛標頭的 Update URI 指向 GitHub，WordPress 就不會拿 wordpress.org 上同名的外掛來覆蓋
 * - 查不到（主機擋對外連線、GitHub 暫時故障）時什麼都不做，1 小時後再試，不影響網站
 * - 設定 → 進階 可以關閉
 *
 * @package UrLaws
 */

namespace UrLaws;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Updater {

	const REPO      = 'Chienfu168/ur-laws';
	const SLUG      = 'ur-laws';
	const TRANSIENT = 'ur_laws_update_info';

	public static function register() {
		if ( ! Settings::get( 'check_updates' ) ) {
			return;
		}
		// WordPress 5.8 起：外掛標頭有 Update URI 時，用 update_plugins_{主機名稱} 提供更新資訊
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'update_info' ), 10, 4 );
		// 備援：WordPress 要先成功連上 wordpress.org 才會處理 Update URI；連不上時（防火牆擋住等）
		// 直接把本外掛的更新資訊補進更新清單，確保仍會顯示「有新版本」。
		add_filter( 'site_transient_update_plugins', array( __CLASS__, 'inject' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_details' ), 20, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'clear_cache' ), 10, 0 );
		// 在「控制台 → 更新」按「再次檢查」時，連同本外掛的快取一起清掉，馬上看到 GitHub 上的新版本
		add_action( 'load-update-core.php', array( __CLASS__, 'maybe_force_check' ) );
	}

	public static function maybe_force_check() {
		if ( isset( $_GET['force-check'] ) && current_user_can( 'update_plugins' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			self::clear_cache();
		}
	}

	public static function api_url() {
		/**
		 * 測試用：改成其他網址（例如本機的假 Release）。
		 */
		return apply_filters( 'ur_laws_update_api', 'https://api.github.com/repos/' . self::REPO . '/releases/latest' );
	}

	public static function clear_cache() {
		delete_site_transient( self::TRANSIENT );
	}

	/**
	 * 最新 Release 的資訊（有快取）。
	 *
	 * @param bool $force 不用快取
	 * @return array|null {version, package, url, notes, published}
	 */
	public static function latest( $force = false ) {
		$cached = $force ? false : get_site_transient( self::TRANSIENT );
		if ( is_array( $cached ) ) {
			return empty( $cached['version'] ) ? null : $cached;
		}
		$res = wp_remote_get(
			self::api_url(),
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'ur-laws-wordpress-plugin',
				),
			)
		);
		$info = null;
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$data = json_decode( wp_remote_retrieve_body( $res ), true );
			if ( is_array( $data ) && ! empty( $data['tag_name'] ) && empty( $data['draft'] ) && empty( $data['prerelease'] ) ) {
				$package = '';
				foreach ( isset( $data['assets'] ) ? (array) $data['assets'] : array() as $asset ) {
					if ( isset( $asset['name'], $asset['browser_download_url'] ) && preg_match( '/^ur-laws-[0-9][0-9A-Za-z.\-]*\.zip$/', $asset['name'] ) ) {
						$package = $asset['browser_download_url'];
						break;
					}
				}
				$version = ltrim( (string) $data['tag_name'], 'vV' );
				if ( $package && preg_match( '/^\d+\.\d+(\.\d+)?/', $version ) ) {
					$info = array(
						'version'   => $version,
						'package'   => esc_url_raw( $package ),
						'url'       => esc_url_raw( isset( $data['html_url'] ) ? $data['html_url'] : 'https://github.com/' . self::REPO ),
						'notes'     => isset( $data['body'] ) ? (string) $data['body'] : '',
						'published' => isset( $data['published_at'] ) ? (string) $data['published_at'] : '',
					);
				}
			}
		}
		// 成功快取 12 小時；失敗快取 1 小時，避免每次載入後台都去連
		set_site_transient( self::TRANSIENT, $info ? $info : array( 'version' => '' ), $info ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $info;
	}

	/**
	 * update_plugins_github.com：回傳本外掛的更新資訊。
	 */
	public static function update_info( $update, $plugin_data, $plugin_file, $locales ) {
		if ( plugin_basename( UR_LAWS_FILE ) !== $plugin_file ) {
			return $update; // Update URI 也是 github.com 的其他外掛，不歸我們管
		}
		$info = self::latest();
		if ( ! $info ) {
			return $update;
		}
		return array(
			'slug'         => self::SLUG,
			'version'      => $info['version'],
			'url'          => $info['url'],
			'package'      => $info['package'],
			'requires'     => '6.0',
			'requires_php' => '7.4',
		);
	}

	/**
	 * 把本外掛的更新資訊補進 update_plugins 暫存（已有就不動）。
	 */
	public static function inject( $transient ) {
		$file = plugin_basename( UR_LAWS_FILE );
		if ( ! is_object( $transient ) ) {
			return $transient;
		}
		if ( isset( $transient->response[ $file ] ) || isset( $transient->no_update[ $file ] ) ) {
			return $transient;
		}
		$info = self::latest();
		if ( ! $info ) {
			return $transient;
		}
		$item = (object) array(
			'id'           => 'github.com/' . self::REPO,
			'slug'         => self::SLUG,
			'plugin'       => $file,
			'new_version'  => $info['version'],
			'url'          => $info['url'],
			'package'      => $info['package'],
			'requires'     => '6.0',
			'requires_php' => '7.4',
		);
		if ( version_compare( $info['version'], UR_LAWS_VERSION, '>' ) ) {
			if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
				$transient->response = array();
			}
			$transient->response[ $file ] = $item;
		} else {
			if ( ! isset( $transient->no_update ) || ! is_array( $transient->no_update ) ) {
				$transient->no_update = array();
			}
			$transient->no_update[ $file ] = $item; // 讓「啟用自動更新」的選項出現
		}
		return $transient;
	}

	/**
	 * 「檢視詳細資料」視窗。
	 */
	public static function plugin_details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! isset( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}
		$info = self::latest();
		$data = get_plugin_data( UR_LAWS_FILE, false, false );
		$notes = $info && '' !== trim( $info['notes'] ) ? $info['notes'] : '（這一版沒有更新說明）';
		return (object) array(
			'name'          => $data['Name'],
			'slug'          => self::SLUG,
			'version'       => $info ? $info['version'] : UR_LAWS_VERSION,
			'author'        => $data['Author'] ? $data['Author'] : '都更大全',
			'homepage'      => 'https://github.com/' . self::REPO,
			'requires'      => '6.0',
			'requires_php'  => '7.4',
			'last_updated'  => $info ? $info['published'] : '',
			'download_link' => $info ? $info['package'] : '',
			'sections'      => array(
				'description' => '<p>' . esc_html( $data['Description'] ) . '</p>',
				'changelog'   => '<h4>' . esc_html( $info ? $info['version'] : UR_LAWS_VERSION ) . '</h4>' . wpautop( esc_html( $notes ) ),
			),
		);
	}
}
