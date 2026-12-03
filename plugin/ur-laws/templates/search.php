<?php
/**
 * 搜尋結果。
 *
 * @package UrLaws
 */

use UrLaws\Front\Router;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ur_page = Router::page();
$ur_q    = $ur_page['q'];
$ur_mark = function ( $text ) use ( $ur_q ) {
	$text = esc_html( mb_strlen( $text ) > 160 ? mb_substr( $text, 0, 160 ) . '…' : $text );
	foreach ( array_filter( preg_split( '/[\s　]+/u', $ur_q ) ) as $w ) {
		$text = str_replace( esc_html( $w ), '<mark>' . esc_html( $w ) . '</mark>', $text );
	}
	return $text;
};
?>
<div class="ur-laws-wrap">
	<nav class="ur-laws-crumbs"><a href="<?php echo esc_url( Router::url() ); ?>">都市更新法規</a> › 搜尋</nav>
	<h1><?php echo esc_html( $ur_page['title'] ); ?></h1>
	<?php include Router::locate( '_search_form' ); ?>

	<?php if ( '' !== $ur_q ) : ?>
		<p class="ur-laws-meta">找到 <?php echo esc_html( (string) count( $ur_page['results'] ) ); ?> 條（只搜尋現行條文；多個關鍵字以空白分隔，條文需全部包含）。</p>
		<ol class="ur-laws-results">
			<?php foreach ( $ur_page['results'] as $ur_r ) : ?>
				<li>
					<a href="<?php echo esc_url( Router::article_url( $ur_r->doc_key, $ur_r->no ) ); ?>"><strong><?php echo esc_html( $ur_r->title ); ?> <?php echo esc_html( $ur_r->no_raw ? $ur_r->no_raw : '第 ' . $ur_r->no . ' 條' ); ?></strong></a>
					<?php if ( 'active' !== $ur_r->status ) : ?><span class="ur-laws-badge">已廢止</span><?php endif; ?>
					<p><?php echo $ur_mark( preg_replace( '/\s+/u', '', $ur_r->content ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 $ur_mark 內跳脫 ?></p>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php if ( ! $ur_page['results'] ) : ?><p>沒有符合的條文。可以試試較短或不同的關鍵字。</p><?php endif; ?>
	<?php endif; ?>
	<?php include Router::locate( '_footer' ); ?>
</div>
