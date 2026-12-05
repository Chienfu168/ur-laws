<?php
/**
 * 修改紀錄：誰、何時、改了哪個欄位。
 *
 * 所有人工修改（後台、設定）與匯入造成的變更都經過這裡。
 *
 * @package UrLaws
 */

namespace UrLaws;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Revisions {

	/**
	 * @param string $object_type doc、version、node、relation、article_map、setting…
	 * @param int    $object_id
	 * @param string $action      create、update、delete、restore
	 * @param array  $changes     {欄位: [改前, 改後]}
	 * @param string $source      admin、bundle、api、system
	 * @return int|false 紀錄 id
	 */
	public static function record( $object_type, $object_id, $action, array $changes, $source = 'admin' ) {
		global $wpdb;
		if ( 'update' === $action && empty( $changes ) ) {
			return false;
		}
		$ok = $wpdb->insert(
			Schema::table( 'revision' ),
			array(
				'object_type' => substr( (string) $object_type, 0, 32 ),
				'object_id'   => (int) $object_id,
				'action'      => in_array( $action, Schema::REV_ACTIONS, true ) ? $action : 'update',
				'changes'     => wp_json_encode( $changes, JSON_UNESCAPED_UNICODE ),
				'user_id'     => get_current_user_id(),
				'source'      => in_array( $source, Schema::REV_SOURCES, true ) ? $source : 'system',
				'created_at'  => current_time( 'mysql', true ),
			),
			array( '%s', '%d', '%s', '%s', '%d', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * 比較兩個陣列，回傳有變的欄位。
	 *
	 * @return array {欄位: [改前, 改後]}
	 */
	public static function diff( array $before, array $after ) {
		$changes = array();
		$keys    = array_unique( array_merge( array_keys( $before ), array_keys( $after ) ) );
		foreach ( $keys as $key ) {
			$old = array_key_exists( $key, $before ) ? $before[ $key ] : null;
			$new = array_key_exists( $key, $after ) ? $after[ $key ] : null;
			if ( $old !== $new ) {
				$changes[ $key ] = array( $old, $new );
			}
		}
		return $changes;
	}

	/**
	 * 最近的紀錄（後台列表用）。
	 */
	public static function latest( $limit = 50, $offset = 0 ) {
		global $wpdb;
		$table = Schema::table( 'revision' );
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", (int) $limit, (int) $offset ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	public static function count() {
		global $wpdb;
		$table = Schema::table( 'revision' );
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
