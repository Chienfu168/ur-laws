<?php
/**
 * 後台修改的驗證錯誤（訊息直接顯示給使用者）。
 *
 * @package UrLaws
 */

namespace UrLaws\Edit;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EditException extends \RuntimeException {
}
