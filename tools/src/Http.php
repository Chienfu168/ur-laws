<?php
/**
 * 極簡 HTTP（用 PHP 內建 stream，不需要 curl 擴充）。
 */

namespace UrLaws\Tools;

class Http {

	/**
	 * @return array{status:int, body:string, headers:array}
	 */
	public static function request( $method, $url, array $headers = array(), $body = null, $timeout = 120 ) {
		$lines = array( 'User-Agent: ur-laws-tools/1.0' );
		foreach ( $headers as $k => $v ) {
			$lines[] = $k . ': ' . $v;
		}
		$opts = array(
			'http' => array(
				'method'        => $method,
				'header'        => implode( "\r\n", $lines ),
				'ignore_errors' => true,
				'timeout'       => $timeout,
			),
		);
		if ( null !== $body ) {
			$opts['http']['content'] = $body;
		}
		$proxy = getenv( 'HTTPS_PROXY' ) ?: getenv( 'https_proxy' );
		if ( $proxy && 0 === strpos( $url, 'https://' ) ) {
			$opts['http']['proxy']           = preg_replace( '#^https?://#', 'tcp://', $proxy );
			$opts['http']['request_fulluri'] = true;
		}
		$ca = getenv( 'SSL_CERT_FILE' );
		if ( $ca ) {
			$opts['ssl'] = array( 'cafile' => $ca );
		}
		$res = @file_get_contents( $url, false, stream_context_create( $opts ) );
		$hdr = isset( $http_response_header ) ? $http_response_header : array();
		$status = 0;
		foreach ( $hdr as $h ) {
			if ( preg_match( '#^HTTP/\S+\s+(\d{3})#', $h, $m ) ) {
				$status = (int) $m[1];
			}
		}
		if ( false === $res && 0 === $status ) {
			$err = error_get_last();
			throw new \RuntimeException( "連線失敗：{$url}（" . ( $err ? $err['message'] : '未知錯誤' ) . '）' );
		}
		return array(
			'status'  => $status,
			'body'    => (string) $res,
			'headers' => $hdr,
		);
	}

	public static function download( $url, $dest ) {
		$r = self::request( 'GET', $url, array(), null, 600 );
		if ( 200 !== $r['status'] ) {
			throw new \RuntimeException( "下載失敗 HTTP {$r['status']}：{$url}" );
		}
		file_put_contents( $dest, $r['body'] );
		return strlen( $r['body'] );
	}
}
