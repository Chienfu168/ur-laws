<?php
/**
 * 匯入失敗（可能有多條錯誤訊息）。
 *
 * @package UrLaws
 */

namespace UrLaws\Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ImportException extends \RuntimeException {

	/** @var string[] */
	private $errors;

	public function __construct( array $errors ) {
		$this->errors = array_values( $errors );
		parent::__construct( implode( "\n", $this->errors ) );
	}

	/** @return string[] */
	public function get_errors() {
		return $this->errors;
	}
}
