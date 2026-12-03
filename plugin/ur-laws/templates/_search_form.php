<?php
/**
 * 搜尋框。
 *
 * @package UrLaws
 */

use UrLaws\Front\Router;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<form class="ur-laws-search" role="search" method="get" action="<?php echo esc_url( Router::url( 'search' ) ); ?>">
	<label class="screen-reader-text" for="ur-laws-q">搜尋法規條文</label>
	<input type="search" id="ur-laws-q" name="q" value="<?php echo esc_attr( isset( $ur_q ) ? $ur_q : '' ); ?>" placeholder="搜尋條文，例如：容積獎勵、同意比例" maxlength="60">
	<button type="submit">搜尋</button>
</form>
