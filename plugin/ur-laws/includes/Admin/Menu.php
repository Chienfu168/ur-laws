<?php
/**
 * 後台選單「都更大全」。
 *
 * @package UrLaws
 */

namespace UrLaws\Admin;

use UrLaws\Capabilities;
use UrLaws\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Menu {

	const SLUG = 'ur-laws';

	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'add_pages' ) );
		ImportPage::register();
		Actions::register();
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function add_pages() {
		add_menu_page(
			'都更大全',
			'都更大全',
			Capabilities::EDIT,
			self::SLUG,
			array( '\UrLaws\Admin\DashboardPage', 'render' ),
			'dashicons-book-alt',
			58
		);

		$pages = array(
			// slug 後綴, 標題, 權限, 呼叫
			array( '', '總覽', Capabilities::EDIT, array( '\UrLaws\Admin\DashboardPage', 'render' ) ),
			array( '-laws', '法規', Capabilities::EDIT, array( '\UrLaws\Admin\LawsPage', 'render' ) ),
			array( '-review', '待辦', Capabilities::EDIT, array( '\UrLaws\Admin\ReviewPage', 'render' ) ),
			array( '-interpretations', '解釋函', Capabilities::EDIT, array( '\UrLaws\Admin\InterpretationsPage', 'render' ) ),
			array( '-article-map', '條號對照', Capabilities::EDIT, array( '\UrLaws\Admin\ArticleMapPage', 'render' ) ),
			array( '-import', '匯入', Capabilities::MANAGE, array( '\UrLaws\Admin\ImportPage', 'render' ) ),
			array( '-revisions', '修改紀錄', Capabilities::EDIT, array( '\UrLaws\Admin\RevisionsPage', 'render' ) ),
			array( '-settings', '設定', Capabilities::MANAGE, array( '\UrLaws\Admin\SettingsPage', 'render' ) ),
		);

		foreach ( $pages as $p ) {
			add_submenu_page( self::SLUG, $p[1] . ' ‹ 都更大全', $p[1], $p[2], self::SLUG . $p[0], $p[3] );
		}
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'ur-laws-admin', UR_LAWS_URL . 'assets/admin.css', array(), UR_LAWS_VERSION );
	}

	/**
	 * 後台頁面網址。
	 */
	public static function url( $suffix = '', array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG . $suffix ), $args ), admin_url( 'admin.php' ) );
	}
}
