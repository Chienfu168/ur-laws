<?php
/**
 * 公開查詢 API（給都更試算、AI 助理等使用）。
 *
 * 每個條文回應都附：版本、施行起迄、日期是否經人工核對（reviewed）、本站網址、官方原文網址、資料出處。
 * 呼叫端引用時應保留 reviewed=false 的提示，不要把推算日期當成確定值。
 *
 * @package UrLaws
 */

namespace UrLaws\Rest;

use UrLaws\Front\Router;
use UrLaws\Model\Laws;
use UrLaws\Model\Versions;
use UrLaws\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PublicApi {

	private static function meta() {
		return array(
			'attribution' => Settings::get( 'attribution' ),
			'disclaimer'  => Settings::get( 'disclaimer' ),
		);
	}

	private static function version_out( $v ) {
		$d = Laws::dates( $v );
		return array(
			'version_key' => $v->version_key,
			'source'      => $v->source_system,
			'promulgated' => $d['promulgated'],
			'valid_from'  => $d['valid_from'],
			'valid_to'    => $d['valid_to'],
			'reviewed'    => $d['reviewed'],
			'note'        => $d['note'],
		);
	}

	public static function docs( \WP_REST_Request $request ) {
		$out = array();
		foreach ( Laws::docs( (string) $request->get_param( 'level' ) ) as $d ) {
			$out[] = array(
				'key'            => $d->doc_key,
				'title'          => $d->title,
				'level'          => $d->level,
				'status'         => $d->status,
				'current'        => $d->version_key,
				'url'            => Router::doc_url( $d->doc_key ),
				'official_url'   => 0 === strpos( $d->doc_key, 'int-' ) ? null : 'https://law.moj.gov.tw/LawClass/LawAll.aspx?pcode=' . rawurlencode( $d->doc_key ),
			);
		}
		return rest_ensure_response( array( 'docs' => $out ) + self::meta() );
	}

	public static function doc( \WP_REST_Request $request ) {
		$doc = Laws::doc( (string) $request['key'] );
		if ( ! $doc ) {
			return new \WP_Error( 'ur_laws_not_found', '找不到這部法規。', array( 'status' => 404 ) );
		}
		$rel = Laws::relations( $doc->id );
		return rest_ensure_response(
			array(
				'key'          => $doc->doc_key,
				'title'        => $doc->title,
				'level'        => $doc->level,
				'status'       => $doc->status,
				'authority'    => $doc->authority,
				'url'          => Router::doc_url( $doc->doc_key ),
				'official_url' => $doc->source_url,
				'versions'     => array_map( array( __CLASS__, 'version_out' ), array_reverse( Versions::for_doc( $doc->doc_key ) ) ),
				'authorized_by' => array_map(
					function ( $r ) {
						return array( 'key' => $r->from_key, 'title' => $r->from_title, 'no' => $r->from_no );
					},
					$rel['parents']
				),
				'children'     => array_map(
					function ( $r ) {
						return array( 'key' => $r->to_key, 'title' => $r->to_title, 'by_no' => $r->from_no, 'status' => $r->to_status );
					},
					$rel['children']
				),
			) + self::meta()
		);
	}

	public static function article( \WP_REST_Request $request ) {
		$doc = Laws::doc( (string) $request['key'] );
		$no  = Laws::norm_no( (string) $request['no'] );
		if ( ! $doc || null === $no ) {
			return new \WP_Error( 'ur_laws_not_found', '找不到這部法規。', array( 'status' => 404 ) );
		}
		$date = $request->get_param( 'date' );
		if ( $date && ! checkdate( (int) substr( $date, 5, 2 ), (int) substr( $date, 8, 2 ), (int) substr( $date, 0, 4 ) ) ) {
			return new \WP_Error( 'ur_laws_bad_date', '日期不正確。', array( 'status' => 400 ) );
		}
		$res = Laws::resolve_version( $doc, null, $date ? $date : null );
		if ( 'before_first' === $res['status'] ) {
			$first = $res['versions'] ? $res['versions'][0] : null;
			return new \WP_Error(
				'ur_laws_not_collected',
				$date . ' 這個日期的版本本站未收錄。',
				array(
					'status'         => 404,
					'earliest_start' => $first ? $first->start : null,
				)
			);
		}
		$v    = $res['version'];
		$node = $v ? Laws::nodes( $v->id, $no ) : array();
		if ( ! $node ) {
			return new \WP_Error( 'ur_laws_not_found', "這一版沒有第 {$no} 條。", array( 'status' => 404 ) );
		}
		$node       = $node[0];
		$is_current = (int) $v->id === (int) $doc->current_version_id;
		$not_yet    = $date && $node->effective_from && strcmp( $node->effective_from, $date ) > 0;
		$interps    = array();
		if ( $is_current ) {
			foreach ( Laws::interpretations_for( $doc, $no ) as $i ) {
				$interps[] = array(
					'key'      => $i->doc_key,
					'title'    => $i->title,
					'number'   => $i->doc_number,
					'issued'   => $i->issued,
					'status'   => $i->status,
					'caution'  => $i->caution,
					'url'      => Router::doc_url( $i->doc_key ),
				);
			}
		}
		return rest_ensure_response(
			array(
				'key'             => $doc->doc_key,
				'title'           => $doc->title,
				'no'              => $no,
				'label'           => $node->no_raw ? $node->no_raw : "第 {$no} 條",
				'content'         => $node->content,
				'deleted'         => (bool) $node->deleted,
				'effective_from'  => $node->effective_from,
				'not_yet_effective_on_date' => $not_yet,
				'date'            => $date ? $date : null,
				'is_current'      => $is_current,
				'version'         => self::version_out( $v ),
				'url'             => Router::article_url( $doc->doc_key, $no, $is_current ? null : $v->version_key ),
				'official_url'    => $doc->source_url,
				'children'        => $is_current ? array_map(
					function ( $c ) {
						return array( 'key' => $c->doc_key, 'title' => $c->title, 'status' => $c->status );
					},
					Laws::children_of_article( $doc->id, $no )
				) : array(),
				'interpretations' => $interps,
			) + self::meta()
		);
	}

	public static function search( \WP_REST_Request $request ) {
		$q   = mb_substr( sanitize_text_field( (string) $request->get_param( 'q' ) ), 0, 60 );
		$out = array();
		foreach ( Laws::search( $q, 50 ) as $r ) {
			$out[] = array(
				'key'     => $r->doc_key,
				'title'   => $r->title,
				'no'      => $r->no,
				'label'   => $r->no_raw,
				'excerpt' => mb_substr( preg_replace( '/\s+/u', '', $r->content ), 0, 120 ),
				'url'     => Router::article_url( $r->doc_key, $r->no ),
			);
		}
		return rest_ensure_response( array( 'q' => $q, 'results' => $out ) + self::meta() );
	}
}
