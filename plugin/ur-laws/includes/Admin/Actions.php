<?php
/**
 * 後台表單送出（admin-post.php）：權限 → nonce → Editor → 提示訊息 → 回原頁。
 *
 * @package UrLaws
 */

namespace UrLaws\Admin;

use UrLaws\Capabilities;
use UrLaws\Edit\EditException;
use UrLaws\Edit\Editor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Actions {

	/** action => [權限, 處理函式] */
	const ACTIONS = array(
		'ur_laws_review_version'      => array( Capabilities::EDIT, 'review_version' ),
		'ur_laws_unreview_version'    => array( Capabilities::EDIT, 'unreview_version' ),
		'ur_laws_doc_status'          => array( Capabilities::EDIT, 'doc_status' ),
		'ur_laws_add_relation'        => array( Capabilities::EDIT, 'add_relation' ),
		'ur_laws_delete_relation'     => array( Capabilities::EDIT, 'delete_relation' ),
		'ur_laws_save_interpretation' => array( Capabilities::EDIT, 'save_interpretation' ),
		'ur_laws_save_article_map'    => array( Capabilities::EDIT, 'save_article_map' ),
		'ur_laws_flag_status'         => array( Capabilities::EDIT, 'flag_status' ),
		'ur_laws_restore'             => array( Capabilities::MANAGE, 'restore' ),
	);

	public static function register() {
		foreach ( array_keys( self::ACTIONS ) as $action ) {
			add_action( 'admin_post_' . $action, array( __CLASS__, 'dispatch' ) );
		}
	}

	public static function dispatch() {
		$action = current_action();
		$action = substr( $action, strlen( 'admin_post_' ) );
		if ( ! isset( self::ACTIONS[ $action ] ) ) {
			wp_die( '未知的操作。' );
		}
		list( $cap, $method ) = self::ACTIONS[ $action ];
		if ( ! current_user_can( $cap ) ) {
			wp_die( '權限不足。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );

		$post     = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- 上面已 check_admin_referer；個別欄位在 Editor 內驗證
		$redirect = isset( $post['_redirect'] ) ? esc_url_raw( $post['_redirect'] ) : '';
		try {
			$result = call_user_func( array( __CLASS__, $method ), $post );
			self::notice( 'success', is_array( $result ) ? $result['message'] : (string) $result );
			if ( is_array( $result ) && ! empty( $result['redirect'] ) ) {
				$redirect = $result['redirect'];
			}
		} catch ( EditException $e ) {
			self::notice( 'error', $e->getMessage(), $post );
		}
		wp_safe_redirect( $redirect ? $redirect : Menu::url() );
		exit;
	}

	// ── 提示訊息（存一次、顯示一次）

	private static function key() {
		return 'ur_laws_notice_' . get_current_user_id();
	}

	public static function notice( $type, $message, array $form = array() ) {
		set_transient(
			self::key(),
			array(
				'type'    => $type,
				'message' => $message,
				'form'    => $form,
			),
			5 * MINUTE_IN_SECONDS
		);
	}

	/**
	 * 顯示並清除提示；回傳失敗時使用者送出的表單內容，讓頁面可以回填。
	 *
	 * @return array
	 */
	public static function render_notice() {
		$n = get_transient( self::key() );
		if ( ! $n ) {
			return array();
		}
		delete_transient( self::key() );
		$class = 'error' === $n['type'] ? 'notice-error' : 'notice-success';
		echo '<div class="notice ' . esc_attr( $class ) . ' inline"><p>' . nl2br( esc_html( $n['message'] ) ) . '</p></div>';
		return 'error' === $n['type'] ? (array) $n['form'] : array();
	}

	// ── 各操作

	private static function review_version( array $p ) {
		Editor::review_version( (int) $p['version_id'], $p );
		return '已核對並儲存。前台會改顯示核對過的日期。';
	}

	private static function unreview_version( array $p ) {
		Editor::unreview_version( (int) $p['version_id'] );
		return '已取消核對，前台改回「未經核對」。';
	}

	private static function doc_status( array $p ) {
		Editor::set_doc_status( (int) $p['doc_id'], (string) $p['status'], isset( $p['status_note'] ) ? $p['status_note'] : '' );
		return 'auto' === $p['status'] ? '狀態改回由匯入決定。' : '狀態已更新（人工設定，匯入不會覆寫）。';
	}

	private static function add_relation( array $p ) {
		Editor::add_relation( $p );
		return '已新增關聯。';
	}

	private static function delete_relation( array $p ) {
		Editor::delete_relation( (int) $p['relation_id'] );
		return '已刪除關聯（可在修改紀錄還原）。';
	}

	private static function save_interpretation( array $p ) {
		$id = Editor::save_interpretation( isset( $p['doc_id'] ) ? (int) $p['doc_id'] : 0, $p );
		return array(
			'message'  => '解釋函已儲存。',
			'redirect' => Menu::url( '-interpretations', array( 'id' => $id ) ),
		);
	}

	private static function save_article_map( array $p ) {
		$csv = isset( $p['csv'] ) ? (string) $p['csv'] : '';
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- 上傳的 CSV 內容由 Editor 逐行驗證
		if ( ! empty( $_FILES['csv_file']['tmp_name'] ) && is_uploaded_file( $_FILES['csv_file']['tmp_name'] ) ) {
			if ( $_FILES['csv_file']['size'] > 1048576 ) {
				throw new EditException( 'CSV 檔超過 1MB。' );
			}
			$csv = file_get_contents( $_FILES['csv_file']['tmp_name'] );
		}
		// phpcs:enable
		$r = Editor::save_article_map( (int) $p['old_version_id'], (int) $p['new_version_id'], $csv );
		return "條號對照已儲存，共 {$r['rows']} 筆。";
	}

	private static function flag_status( array $p ) {
		Editor::set_flag_status( (int) $p['flag_id'], (string) $p['status'] );
		return 'dismissed' === $p['status'] ? '已略過這筆待辦。情況沒變之前不會再出現。' : '已重新開啟。';
	}

	private static function restore( array $p ) {
		Editor::restore( (int) $p['revision_id'] );
		return '已還原。這次還原本身也記在修改紀錄裡。';
	}

	// ── 給頁面用的表單小工具

	public static function form_open( $action, $redirect, $extra = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" ' . $extra . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $extra 為程式內固定字串
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="_redirect" value="' . esc_attr( $redirect ) . '">';
		wp_nonce_field( $action );
	}

	public static function current_url() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		// wp_safe_redirect 會再檢查主機名稱，不會被導到外站。
		return ( $uri && $host ) ? esc_url_raw( set_url_scheme( 'http://' . $host . $uri ) ) : Menu::url();
	}
}
