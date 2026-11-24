<?php
/**
 * 法務部 OpenAPI 資料 → 資料包（bundle）。
 *
 * 資料包格式見 docs/資料包格式.md。
 */

namespace UrLaws\Tools;

use UrLaws\Support\ArticleNo;
use UrLaws\Support\ContentHash;
use UrLaws\Support\MojHistory;
use UrLaws\Support\RocDate;

class BundleBuilder {

	const FORMAT = 1;

	/**
	 * 讀法務部的 ChLaw.json / ChOrder.json（可直接給 .zip）。
	 *
	 * @return array{update_date:string, laws:array}
	 */
	public static function load_moj( $path ) {
		if ( ! is_readable( $path ) ) {
			throw new \RuntimeException( "讀不到檔案：{$path}" );
		}
		if ( preg_match( '/\.zip$/i', $path ) ) {
			$zip = new \ZipArchive();
			if ( true !== $zip->open( $path ) ) {
				throw new \RuntimeException( "無法開啟 zip：{$path}" );
			}
			$json = null;
			for ( $i = 0; $i < $zip->numFiles; $i++ ) {
				$name = $zip->getNameIndex( $i );
				if ( preg_match( '/\.json$/i', $name ) ) {
					$json = $zip->getFromIndex( $i );
					break;
				}
			}
			$zip->close();
			if ( null === $json ) {
				throw new \RuntimeException( "zip 裡沒有 json：{$path}" );
			}
		} else {
			$json = file_get_contents( $path );
		}
		$json = preg_replace( '/^\xEF\xBB\xBF/', '', $json );
		$data = json_decode( $json, true );
		unset( $json );
		if ( ! is_array( $data ) || ! isset( $data['Laws'] ) ) {
			throw new \RuntimeException( "不是法務部 OpenAPI 的格式：{$path}" );
		}
		return array(
			'update_date' => isset( $data['UpdateDate'] ) ? (string) $data['UpdateDate'] : '',
			'laws'        => $data['Laws'],
		);
	}

	public static function pcode( array $law ) {
		return preg_match( '/pcode=([A-Za-z0-9]+)/i', isset( $law['LawURL'] ) ? $law['LawURL'] : '', $m ) ? strtoupper( $m[1] ) : null;
	}

	/**
	 * 一部法務部法規 → 資料包裡的一份文件。
	 *
	 * @param array $law         法務部 JSON 的一部法規
	 * @param string $update_date 檔案的 UpdateDate
	 * @param array $name_map    法規名稱 → pcode（用來把授權依據轉成 pcode；沒有就保留名稱）
	 */
	public static function doc_from_moj( array $law, $update_date, array $name_map = array() ) {
		$pcode = self::pcode( $law );
		$nodes = array();
		$seq   = 0;
		foreach ( (array) $law['LawArticles'] as $a ) {
			$type    = isset( $a['ArticleType'] ) ? $a['ArticleType'] : '';
			$content = ContentHash::normalize_text( isset( $a['ArticleContent'] ) ? $a['ArticleContent'] : '' );
			if ( 'C' === $type ) {
				$nodes[] = array(
					'seq'           => $seq++,
					'type'          => 'heading',
					'heading_level' => ArticleNo::heading_level( $content ),
					'content'       => $content,
				);
			} elseif ( 'A' === $type ) {
				$parsed  = ArticleNo::parse( isset( $a['ArticleNo'] ) ? $a['ArticleNo'] : '' );
				$nodes[] = array(
					'seq'     => $seq++,
					'type'    => 'article',
					'unit'    => $parsed ? $parsed['unit'] : '條',
					'no'      => $parsed ? $parsed['no'] : null,
					'no_raw'  => preg_replace( '/\s+/u', ' ', trim( (string) $a['ArticleNo'] ) ),
					'content' => $content,
					'deleted' => preg_match( '/^[（(]?刪除[）)]?。?$/u', $content ) ? 1 : 0,
				);
			}
		}

		$dates    = MojHistory::infer( $law );
		$category = (string) ( isset( $law['LawCategory'] ) ? $law['LawCategory'] : '' );
		$parts    = preg_split( '/[＞>]/u', $category );
		$abolish  = trim( (string) ( isset( $law['LawAbandonNote'] ) ? $law['LawAbandonNote'] : '' ) );

		return array(
			'doc_key'       => $pcode,
			'shape'         => 'statute',
			'level'         => '法律' === ( isset( $law['LawLevel'] ) ? $law['LawLevel'] : '' ) ? 'law' : 'order',
			'jurisdiction'  => 'central',
			'authority'     => isset( $parts[1] ) ? trim( $parts[1] ) : '',
			'title'         => trim( (string) $law['LawName'] ),
			'category'      => $category,
			'status'        => '' !== $abolish ? 'abolished' : 'active',
			'status_note'   => '' !== $abolish ? $abolish : '',
			'source_system' => 'moj',
			'source_url'    => 'https://law.moj.gov.tw/LawClass/LawAll.aspx?pcode=' . $pcode,
			'versions'      => array(
				array(
					'version_key'            => preg_replace( '/[^0-9]/', '', (string) $law['LawModifiedDate'] ),
					'origin'                 => 'auto',
					'source_system'          => 'moj',
					'title'                  => trim( (string) $law['LawName'] ),
					'content_hash'           => ContentHash::version( $nodes ),
					'promulgated_parsed'     => $dates['promulgated'],
					'promulgated_confidence' => $dates['promulgated_confidence'],
					'valid_from_parsed'      => $dates['valid_from'],
					'source_update_date'     => $update_date,
					'raw'                    => array(
						'histories'        => (string) $law['LawHistories'],
						'modified_date'    => (string) $law['LawModifiedDate'],
						'effective_date'   => (string) $law['LawEffectiveDate'],
						'effective_note'   => (string) $law['LawEffectiveNote'],
						'foreword'         => (string) ( isset( $law['LawForeword'] ) ? $law['LawForeword'] : '' ),
						'attachments'      => isset( $law['LawAttachements'] ) ? (array) $law['LawAttachements'] : array(),
						'valid_from_basis' => $dates['valid_from_basis'],
						'partial'          => $dates['partial'],
					),
					'nodes'                  => $nodes,
				),
			),
			'relations'     => self::authorized_by( $nodes, $name_map ),
		);
	}

	/**
	 * 從前兩條的「本辦法依○○條例第○條第○項及△△法第○條規定訂定之」產生 authorizes 關聯（母法 → 本法）。
	 *
	 * 只看含「訂定」的句子，從「依」到「訂定」之間逐一找「第○條」；
	 * 每個條號前面的文字就是它的母法名稱，空白或「本條例」「同條例」表示沿用前一個母法。
	 */
	public static function authorized_by( array $nodes, array $name_map ) {
		$num  = RocDate::NUM;
		$rels = array();
		$seen = array();
		$scan = 0;
		foreach ( $nodes as $n ) {
			if ( 'article' !== $n['type'] ) {
				continue;
			}
			if ( ++$scan > 2 ) {
				break;
			}
			$text = preg_replace( '/\s+/u', '', $n['content'] );
			foreach ( explode( '。', $text ) as $sentence ) {
				$from_pos = mb_strpos( $sentence, '依' );
				$to_pos   = mb_strpos( $sentence, '訂定' );
				if ( false === $from_pos || false === $to_pos || $to_pos < $from_pos ) {
					continue;
				}
				$segment = mb_substr( $sentence, $from_pos + 1, $to_pos - $from_pos - 1 );
				if ( ! preg_match_all( "/第({$num})條(?:之({$num}))?((?:第{$num}項)?(?:第{$num}款)?)/u", $segment, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
					continue;
				}
				$cursor = 0;
				$parent = null;
				foreach ( $mm as $m ) {
					$prefix = substr( $segment, $cursor, $m[0][1] - $cursor );
					$cursor = $m[0][1] + strlen( $m[0][0] );
					$name   = self::clean_law_name( $prefix );
					if ( '' !== $name && ! in_array( $name, array( '本條例', '同條例', '該條例', '本法', '同法', '該法' ), true ) ) {
						$parent = $name;
					}
					if ( null === $parent ) {
						continue;
					}
					$no = (string) RocDate::cn_to_int( $m[1][0] );
					if ( isset( $m[2][0] ) && '' !== $m[2][0] ) {
						$no .= '-' . RocDate::cn_to_int( $m[2][0] );
					}
					$key  = isset( $name_map[ $parent ] ) ? $name_map[ $parent ] : $parent;
					$from = $key . '#' . $no;
					if ( isset( $seen[ $from ] ) ) {
						continue;
					}
					$seen[ $from ] = true;
					$rels[]        = array(
						'rel_type' => 'authorizes',
						'from'     => $from,
						'note'     => isset( $m[3][0] ) ? $m[3][0] : '',
					);
				}
			}
		}
		return $rels;
	}

	/**
	 * 「（以下簡稱本條例）」等括號說明去掉；開頭的「及」「、」「與」去掉。
	 */
	private static function clean_law_name( $prefix ) {
		$name = preg_replace( '/（[^）]*）|\([^)]*\)/u', '', $prefix );
		// 「規定，設置中央都市更新基金，並依預算法」→ 只取最後一個「依」或標點之後
		$parts = preg_split( '/[，；：]|依/u', $name );
		$name  = (string) end( $parts );
		$name = preg_replace( '/^(?:及|與|暨|、|，|或)+/u', '', $name );
		$name = preg_replace( '/(?:規定)$/u', '', $name );
		return trim( $name );
	}

	/**
	 * 組資料包。
	 *
	 * @param array $docs        doc_from_moj 的結果
	 * @param array $source_info 例如 array('moj_law' => '2026/11/13', 'moj_order' => ...)
	 */
	public static function bundle( array $docs, array $source_info, $git_commit = '' ) {
		return array(
			'format'      => self::FORMAT,
			'generator'   => 'ur-laws-tools',
			'built_at'    => gmdate( 'c' ),
			'git_commit'  => (string) $git_commit,
			'source'      => $source_info,
			'docs'        => array_values( $docs ),
		);
	}

	/**
	 * 從兩個資料集挑出白名單法規，轉成 docs。
	 *
	 * @param string[] $whitelist
	 * @param array    $hashes   網站上現有的 doc_key => array(version_key => content_hash)；相同的略過
	 * @return array{docs:array, missing:string[], skipped:string[], source:array}
	 */
	public static function from_moj_files( $law_path, $order_path, array $whitelist, array $hashes = array(), $include_abolished = true ) {
		$want     = array_fill_keys( array_map( 'strtoupper', $whitelist ), true );
		$docs     = array();
		$skipped  = array();
		$source   = array();
		$name_map = array();
		$picked   = array();

		foreach ( array( 'moj_law' => $law_path, 'moj_order' => $order_path ) as $key => $path ) {
			if ( ! $path ) {
				continue;
			}
			$data            = self::load_moj( $path );
			$source[ $key ]  = $data['update_date'];
			foreach ( $data['laws'] as $law ) {
				$pc = self::pcode( $law );
				if ( ! $pc ) {
					continue;
				}
				$name_map[ trim( $law['LawName'] ) ] = $pc;
				if ( isset( $want[ $pc ] ) ) {
					$picked[ $pc ] = array( $law, $data['update_date'] );
				}
			}
			unset( $data );
		}

		foreach ( $picked as $pc => $pair ) {
			$doc = self::doc_from_moj( $pair[0], $pair[1], $name_map );
			if ( ! $include_abolished && 'abolished' === $doc['status'] ) {
				$skipped[] = $pc . '（已廢止，設定為不收）';
				continue;
			}
			$v = $doc['versions'][0];
			if ( isset( $hashes[ $pc ][ $v['version_key'] ] ) && $hashes[ $pc ][ $v['version_key'] ] === $v['content_hash'] ) {
				$skipped[] = $pc;
				continue;
			}
			$docs[] = $doc;
		}

		return array(
			'docs'    => $docs,
			'missing' => array_values( array_diff( array_keys( $want ), array_keys( $picked ) ) ),
			'skipped' => $skipped,
			'source'  => $source,
		);
	}
}
