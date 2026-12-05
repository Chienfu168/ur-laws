<?php
/**
 * 上傳金鑰：給 GitHub Actions 上傳資料包用，不需要 WordPress 帳號密碼。
 *
 * 為什麼不只用「應用程式密碼」：正式站的 Wordfence 預設會停用應用程式密碼。
 * 金鑰只能呼叫 /bundle 與 /hashes，不能做其他事；可隨時撤銷。
 * 資料庫只存雜湊，明文只在產生當下顯示一次。
 *
 * @package UrLaws
 */

namespace UrLaws;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UploadKey {

	const OPTION = 'ur_laws_upload_keys';
	const HEADER = 'X-UR-Laws-Key';
	const PREFIX = 'urlk_';

	public static function all() {
		$keys = get_option( self::OPTION, array() );
		return is_array( $keys ) ? $keys : array();
	}

	private static function hash( $key ) {
		return hash_hmac( 'sha256', $key, wp_salt( 'auth' ) );
	}

	/**
	 * 產生一把新金鑰。
	 *
	 * @return string 明文金鑰（只會出現這一次）
	 */
	public static function create( $label ) {
		$secret = self::PREFIX . wp_generate_password( 40, false, false );
		$keys   = self::all();
		$id     = wp_generate_uuid4();
		$keys[ $id ] = array(
			'label'        => sanitize_text_field( $label ? $label : 'GitHub Actions' ),
			'hash'         => self::hash( $secret ),
			'hint'         => substr( $secret, 0, 9 ) . '…' . substr( $secret, -4 ),
			'created_at'   => current_time( 'mysql', true ),
			'created_by'   => get_current_user_id(),
			'last_used_at' => null,
		);
		update_option( self::OPTION, $keys, false );
		Revisions::record( 'setting', 0, 'create', array( 'upload_key' => array( null, $keys[ $id ]['label'] . '（' . $keys[ $id ]['hint'] . '）' ) ), 'admin' );
		return $secret;
	}

	public static function revoke( $id ) {
		$keys = self::all();
		if ( ! isset( $keys[ $id ] ) ) {
			return false;
		}
		$label = $keys[ $id ]['label'] . '（' . $keys[ $id ]['hint'] . '）';
		unset( $keys[ $id ] );
		update_option( self::OPTION, $keys, false );
		Revisions::record( 'setting', 0, 'delete', array( 'upload_key' => array( $label, null ) ), 'admin' );
		return true;
	}

	/**
	 * 驗證請求帶的金鑰；成功時記錄最後使用時間。
	 */
	public static function verify( $key ) {
		$key = trim( (string) $key );
		if ( '' === $key || 0 !== strpos( $key, self::PREFIX ) ) {
			return false;
		}
		$hash = self::hash( $key );
		$keys = self::all();
		foreach ( $keys as $id => $k ) {
			if ( hash_equals( $k['hash'], $hash ) ) {
				$keys[ $id ]['last_used_at'] = current_time( 'mysql', true );
				update_option( self::OPTION, $keys, false );
				return true;
			}
		}
		return false;
	}
}
