<?php
/**
 * 權限與角色。
 *
 * - ur_laws_edit   法規編輯：核對日期、編輯解釋函與關聯、看修改紀錄
 * - ur_laws_manage 管理：設定、匯入、還原
 * - ur_laws_upload 只能呼叫上傳資料包的 API（給 GitHub Actions 專用帳號）
 *
 * @package UrLaws
 */

namespace UrLaws;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Capabilities {

	const EDIT   = 'ur_laws_edit';
	const MANAGE = 'ur_laws_manage';
	const UPLOAD = 'ur_laws_upload';

	const ROLE_EDITOR   = 'ur_laws_editor';
	const ROLE_UPLOADER = 'ur_laws_uploader';

	public static function install() {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( self::EDIT );
			$admin->add_cap( self::MANAGE );
			$admin->add_cap( self::UPLOAD );
		}

		if ( ! get_role( self::ROLE_EDITOR ) ) {
			add_role(
				self::ROLE_EDITOR,
				'法規編輯（都更大全）',
				array(
					'read'     => true,
					self::EDIT => true,
				)
			);
		}

		if ( ! get_role( self::ROLE_UPLOADER ) ) {
			add_role(
				self::ROLE_UPLOADER,
				'資料上傳（都更大全，給自動化帳號）',
				array(
					'read'       => true,
					self::UPLOAD => true,
				)
			);
		}
	}

	public static function uninstall() {
		foreach ( wp_roles()->role_objects as $role ) {
			$role->remove_cap( self::EDIT );
			$role->remove_cap( self::MANAGE );
			$role->remove_cap( self::UPLOAD );
		}
		remove_role( self::ROLE_EDITOR );
		remove_role( self::ROLE_UPLOADER );
	}
}
