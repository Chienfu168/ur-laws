<?php
/**
 * 資料包驗證：格式、必填欄位、合法值、內容雜湊（用與匯入腳本相同的程式重算）。
 *
 * 任何一項不合格就整包拒收，不做部分匯入。
 *
 * @package UrLaws
 */

namespace UrLaws\Import;

use UrLaws\Schema;
use UrLaws\Support\ContentHash;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BundleValidator {

	const SUPPORTED_FORMATS = array( 1 );

	/**
	 * @return string[] 錯誤訊息；空陣列表示通過
	 */
	public static function validate( $bundle ) {
		$errors = array();
		if ( ! is_array( $bundle ) ) {
			return array( '資料包不是 JSON 物件' );
		}
		if ( ! isset( $bundle['format'] ) || ! in_array( (int) $bundle['format'], self::SUPPORTED_FORMATS, true ) ) {
			$errors[] = '不支援的資料包格式版本：' . ( isset( $bundle['format'] ) ? $bundle['format'] : '（缺）' );
			return $errors;
		}
		if ( ! isset( $bundle['docs'] ) || ! is_array( $bundle['docs'] ) ) {
			return array( '缺少 docs 陣列' );
		}

		$keys = array();
		foreach ( $bundle['docs'] as $i => $doc ) {
			$where = '第 ' . ( $i + 1 ) . ' 份文件';
			if ( ! is_array( $doc ) ) {
				$errors[] = "{$where} 不是物件";
				continue;
			}
			$key = isset( $doc['doc_key'] ) ? (string) $doc['doc_key'] : '';
			if ( ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9:_\-]{1,63}$/', $key ) ) {
				$errors[] = "{$where} 的 doc_key 不合法：{$key}";
				continue;
			}
			$where = $key;
			if ( isset( $keys[ $key ] ) ) {
				$errors[] = "{$where} 在同一個資料包重複出現";
			}
			$keys[ $key ] = true;

			// merge = versions_only：只補版本（例如歷史版本），不動法規本身的欄位；法規必須已存在。
			$versions_only = isset( $doc['merge'] ) && 'versions_only' === $doc['merge'];
			if ( isset( $doc['merge'] ) && ! $versions_only ) {
				$errors[] = "{$where} 的 merge 不合法：{$doc['merge']}";
			}
			if ( ! $versions_only ) {
				foreach ( array( 'title', 'level' ) as $f ) {
					if ( empty( $doc[ $f ] ) || ! is_string( $doc[ $f ] ) ) {
						$errors[] = "{$where} 缺少 {$f}";
					}
				}
				self::check_enum( $errors, $where, 'level', $doc, Schema::LEVELS );
				self::check_enum( $errors, $where, 'shape', $doc, Schema::SHAPES, true );
				self::check_enum( $errors, $where, 'status', $doc, Schema::DOC_STATUSES, true );
			}

			if ( isset( $doc['flags'] ) ) {
				foreach ( (array) $doc['flags'] as $f ) {
					if ( empty( $f['flag'] ) || ! in_array( $f['flag'], Schema::FLAG_TYPES, true ) || empty( $f['detail'] ) || ! is_string( $f['detail'] ) ) {
						$errors[] = "{$where} 有不合法的待辦";
						break;
					}
				}
			}

			if ( empty( $doc['versions'] ) || ! is_array( $doc['versions'] ) ) {
				if ( ! ( $versions_only && ! empty( $doc['flags'] ) ) ) {
					$errors[] = "{$where} 沒有任何版本";
				}
				continue;
			}
			$vkeys = array();
			foreach ( $doc['versions'] as $v ) {
				$vk = isset( $v['version_key'] ) ? (string) $v['version_key'] : '';
				if ( ! preg_match( '/^[0-9]{8}$/', $vk ) ) {
					$errors[] = "{$where} 有版本的 version_key 不是 8 位數日期：{$vk}";
					continue;
				}
				$vw = "{$where} 版本 {$vk}";
				if ( isset( $vkeys[ $vk ] ) ) {
					$errors[] = "{$vw} 重複";
				}
				$vkeys[ $vk ] = true;
				foreach ( array( 'promulgated_parsed', 'valid_from_parsed' ) as $df ) {
					if ( isset( $v[ $df ] ) && null !== $v[ $df ] && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $v[ $df ] ) ) {
						$errors[] = "{$vw} 的 {$df} 不是日期：{$v[ $df ]}";
					}
				}
				self::check_enum( $errors, $vw, 'promulgated_confidence', $v, Schema::CONFIDENCES, true );
				if ( empty( $v['nodes'] ) || ! is_array( $v['nodes'] ) ) {
					$errors[] = "{$vw} 沒有條文";
					continue;
				}
				foreach ( $v['nodes'] as $n ) {
					if ( ! isset( $n['type'] ) || ! in_array( $n['type'], Schema::NODE_TYPES, true ) ) {
						$errors[] = "{$vw} 有不合法的節點類型";
						break;
					}
					if ( ! isset( $n['content'] ) || ! is_string( $n['content'] ) ) {
						$errors[] = "{$vw} 有節點缺少內容";
						break;
					}
				}
				$hash = ContentHash::version( $v['nodes'] );
				if ( ! isset( $v['content_hash'] ) || $hash !== $v['content_hash'] ) {
					$errors[] = "{$vw} 的內容雜湊與條文不符（資料包可能損毀或被修改）";
				}
			}

			if ( isset( $doc['relations'] ) ) {
				foreach ( (array) $doc['relations'] as $r ) {
					if ( empty( $r['rel_type'] ) || ! in_array( $r['rel_type'], Schema::REL_TYPES, true ) || empty( $r['from'] ) ) {
						$errors[] = "{$where} 有不合法的關聯";
						break;
					}
				}
			}
		}
		return $errors;
	}

	private static function check_enum( array &$errors, $where, $field, array $data, array $allowed, $optional = false ) {
		if ( ! isset( $data[ $field ] ) || null === $data[ $field ] ) {
			if ( ! $optional ) {
				$errors[] = "{$where} 缺少 {$field}";
			}
			return;
		}
		if ( ! in_array( $data[ $field ], $allowed, true ) ) {
			$errors[] = "{$where} 的 {$field} 不合法：{$data[ $field ]}";
		}
	}
}
