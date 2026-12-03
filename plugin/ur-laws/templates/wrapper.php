<?php
/**
 * 前台外框：傳統佈景（例如正式站的 Sydney）用 get_header()／get_footer()；
 * 區塊佈景用佈景的 header／footer 樣板組件。內容由各頁樣板輸出。
 *
 * 佈景可放 ur-laws/{index|search|doc|article|interpretation}.php 覆寫內容樣板。
 *
 * @package UrLaws
 */

use UrLaws\Front\Router;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ur_page = Router::page();
$ur_tpl  = Router::locate( $ur_page['template'] );

if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) :
	// 區塊佈景：先把頁首、內容、頁尾算好，再輸出 <head>。
	// 區塊（例如導覽列）在算的時候才登記需要的腳本與模組，wp_head() 要在那之後才印得出來。
	ob_start();
	block_template_part( 'header' );
	$ur_header = ob_get_clean();
	ob_start();
	include $ur_tpl;
	$ur_main = ob_get_clean();
	ob_start();
	block_template_part( 'footer' );
	$ur_footer = ob_get_clean();
	?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'ur-laws-page' ); ?>>
	<?php wp_body_open(); ?>
<div class="wp-site-blocks">
	<?php
	echo $ur_header; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 佈景的區塊輸出
	?>
	<main class="ur-laws-front" id="ur-laws-main">
	<?php
	echo $ur_main; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 樣板內已逐項跳脫
	?>
	</main>
	<?php
	echo $ur_footer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 佈景的區塊輸出
	?>
</div>
	<?php wp_footer(); ?>
</body>
</html>
	<?php
else :
	get_header();
	?>
	<main class="ur-laws-front" id="ur-laws-main"><?php include $ur_tpl; ?></main>
	<?php
	get_footer();
endif;
