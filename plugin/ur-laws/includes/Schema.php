<?php
/**
 * 資料表定義。
 *
 * 規則（見 docs/架構與功能規格.md 第三節）：
 * - 類型欄位一律 VARCHAR，合法值由 Schema 常數與程式驗證把關，不用 ENUM。
 * - 版本以 version_key（來源給的異動日 YYYYMMDD，不會被人工修改）識別；
 *   施行日 valid_from 是人工核對值，可以改，所以不能當識別碼。
 * - 人工欄位與自動欄位分開，匯入只寫自動欄位。
 *
 * @package UrLaws
 */

namespace UrLaws;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Schema {

	const TABLES = array( 'doc', 'version', 'node', 'relation', 'article_map', 'flag', 'bundle', 'revision' );

	const SHAPES         = array( 'statute', 'single' );
	const LEVELS         = array( 'law', 'order', 'admin_rule', 'local', 'interpretation', 'judgment' );
	const DOC_STATUSES   = array( 'active', 'abolished', 'revoked' );
	const ORIGINS        = array( 'auto', 'manual' );
	const NODE_TYPES     = array( 'heading', 'article', 'section', 'attachment' );
	const DATE_STATUSES  = array( 'reviewed', 'parsed', 'unknown' );
	const CONFIDENCES    = array( 'high', 'low', 'fail' );
	const REL_TYPES      = array( 'authorizes', 'interprets', 'cites', 'supersedes', 'supplements' );
	const MAP_TYPES      = array( 'same', 'split', 'merge', 'deleted', 'added' );
	const FLAG_TYPES     = array( 'dates_unreviewed', 'review_stale', 'basis_amended', 'basis_deleted', 'history_mismatch' );
	const FLAG_STATUSES  = array( 'open', 'dismissed', 'resolved' );
	const BUNDLE_STATUSES = array( 'done', 'failed', 'dry_run' );
	const REV_ACTIONS    = array( 'create', 'update', 'delete', 'restore' );
	const REV_SOURCES    = array( 'admin', 'bundle', 'api', 'system' );

	/**
	 * 完整資料表名稱，例如 wp_ur_laws_doc。
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'ur_laws_' . $name;
	}

	/**
	 * dbDelta 用的 CREATE TABLE 敘述。
	 * 注意 dbDelta 的格式要求：每個欄位一行、PRIMARY KEY 後兩個空白、用 KEY 不用 INDEX。
	 *
	 * @return string[]
	 */
	public static function create_statements() {
		global $wpdb;
		$c = $wpdb->get_charset_collate();
		$t = array();
		foreach ( self::TABLES as $name ) {
			$t[ $name ] = self::table( $name );
		}

		return array(
			"CREATE TABLE {$t['doc']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  doc_key varchar(64) NOT NULL,
  shape varchar(32) NOT NULL DEFAULT 'statute',
  level varchar(32) NOT NULL,
  jurisdiction varchar(32) NOT NULL DEFAULT 'central',
  authority varchar(128) NOT NULL DEFAULT '',
  title varchar(255) NOT NULL,
  doc_number varchar(128) NULL,
  issued date NULL,
  status varchar(32) NOT NULL DEFAULT 'active',
  status_note text NULL,
  status_origin varchar(16) NOT NULL DEFAULT 'auto',
  category varchar(255) NOT NULL DEFAULT '',
  source_system varchar(32) NOT NULL DEFAULT '',
  source_url varchar(512) NOT NULL DEFAULT '',
  retrieved date NULL,
  origin varchar(16) NOT NULL DEFAULT 'auto',
  current_version_id bigint(20) unsigned NULL,
  first_seen_bundle_id bigint(20) unsigned NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY doc_key (doc_key),
  KEY level_status (level,status),
  KEY jurisdiction (jurisdiction)
) $c;",

			"CREATE TABLE {$t['version']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  doc_id bigint(20) unsigned NOT NULL,
  version_key varchar(16) NOT NULL,
  origin varchar(16) NOT NULL DEFAULT 'auto',
  source_system varchar(32) NOT NULL DEFAULT '',
  title varchar(255) NOT NULL DEFAULT '',
  content_hash char(64) NOT NULL DEFAULT '',
  promulgated_parsed date NULL,
  promulgated_confidence varchar(8) NULL,
  valid_from_parsed date NULL,
  promulgated date NULL,
  valid_from date NULL,
  valid_from_status varchar(16) NOT NULL DEFAULT 'unknown',
  valid_to date NULL,
  effective_note text NULL,
  reviewed_by bigint(20) unsigned NULL,
  reviewed_at datetime NULL,
  reviewed_hash char(64) NULL,
  raw longtext NULL,
  source_update_date varchar(32) NOT NULL DEFAULT '',
  bundle_id bigint(20) unsigned NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY doc_version (doc_id,version_key),
  KEY doc_valid (doc_id,valid_from)
) $c;",

			"CREATE TABLE {$t['node']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  version_id bigint(20) unsigned NOT NULL,
  seq int(11) NOT NULL,
  type varchar(16) NOT NULL,
  unit varchar(8) NULL,
  no varchar(16) NULL,
  no_raw varchar(32) NULL,
  heading_level tinyint(4) NULL,
  content mediumtext NOT NULL,
  deleted tinyint(1) NOT NULL DEFAULT 0,
  effective_from date NULL,
  content_hash char(64) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY version_seq (version_id,seq),
  KEY version_no (version_id,no)
) $c;",

			"CREATE TABLE {$t['relation']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  rel_type varchar(32) NOT NULL,
  from_doc_id bigint(20) unsigned NOT NULL,
  from_no varchar(16) NULL,
  from_version_id bigint(20) unsigned NULL,
  to_doc_id bigint(20) unsigned NOT NULL,
  to_no varchar(16) NULL,
  to_version_id bigint(20) unsigned NULL,
  origin varchar(16) NOT NULL DEFAULT 'auto',
  note varchar(255) NOT NULL DEFAULT '',
  created_by bigint(20) unsigned NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY from_doc (from_doc_id,rel_type),
  KEY to_doc (to_doc_id,rel_type),
  KEY origin (origin)
) $c;",

			"CREATE TABLE {$t['article_map']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  old_version_id bigint(20) unsigned NOT NULL,
  old_no varchar(16) NULL,
  new_version_id bigint(20) unsigned NOT NULL,
  new_no varchar(16) NULL,
  map_type varchar(16) NOT NULL,
  origin varchar(16) NOT NULL DEFAULT 'manual',
  note varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY old_ver (old_version_id,old_no),
  KEY new_ver (new_version_id,new_no)
) $c;",

			"CREATE TABLE {$t['flag']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  flag varchar(32) NOT NULL,
  doc_id bigint(20) unsigned NULL,
  object_type varchar(32) NOT NULL DEFAULT '',
  object_id bigint(20) unsigned NULL,
  detail text NULL,
  status varchar(16) NOT NULL DEFAULT 'open',
  bundle_id bigint(20) unsigned NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY status_flag (status,flag),
  KEY doc_id (doc_id)
) $c;",

			"CREATE TABLE {$t['bundle']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  filename varchar(255) NOT NULL DEFAULT '',
  file_hash char(64) NOT NULL,
  format int(11) NOT NULL DEFAULT 1,
  source_update_date varchar(64) NOT NULL DEFAULT '',
  built_at datetime NULL,
  git_commit varchar(40) NOT NULL DEFAULT '',
  docs_total int(11) NOT NULL DEFAULT 0,
  docs_changed int(11) NOT NULL DEFAULT 0,
  status varchar(16) NOT NULL,
  error text NULL,
  uploaded_by bigint(20) unsigned NULL,
  uploaded_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY file_hash (file_hash),
  KEY uploaded_at (uploaded_at)
) $c;",

			"CREATE TABLE {$t['revision']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  object_type varchar(32) NOT NULL,
  object_id bigint(20) unsigned NOT NULL,
  action varchar(16) NOT NULL,
  changes longtext NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  source varchar(16) NOT NULL DEFAULT 'admin',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY object (object_type,object_id),
  KEY created_at (created_at)
) $c;",
		);
	}
}
