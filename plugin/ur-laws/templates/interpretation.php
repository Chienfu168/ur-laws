<?php
/**
 * 解釋函。
 *
 * @package UrLaws
 */

use UrLaws\Front\Pages;
use UrLaws\Front\Router;
use UrLaws\Model\Laws;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ur_page = Router::page();
$ur_doc  = $ur_page['doc'];
?>
<div class="ur-laws-wrap">
	<nav class="ur-laws-crumbs"><a href="<?php echo esc_url( Router::url() ); ?>">都市更新法規</a> › 解釋函</nav>
	<header class="ur-laws-head">
		<h1><?php echo esc_html( $ur_doc->title ); ?></h1>
		<p class="ur-laws-meta"><?php echo esc_html( $ur_doc->authority . '　' . $ur_doc->issued . '　' . $ur_doc->doc_number ); ?></p>
		<?php if ( 'revoked' === $ur_doc->status ) : ?>
			<p class="ur-laws-caution">本函已停止適用。<?php echo esc_html( (string) $ur_doc->status_note ); ?></p>
		<?php endif; ?>
	</header>
	<?php foreach ( $ur_page['nodes'] as $ur_n ) : ?>
		<section class="ur-laws-interp-part">
			<h2><?php echo esc_html( $ur_n->no ); ?></h2>
			<div class="ur-laws-text"><?php echo Pages::text_html( $ur_n->content ); ?></div>
		</section>
	<?php endforeach; ?>
	<?php if ( $ur_page['targets'] ) : ?>
		<section class="ur-laws-related">
			<h2>解釋的條文</h2>
			<ul>
				<?php foreach ( $ur_page['targets'] as $ur_t ) : ?>
					<?php
					preg_match( '/^([^#]+)#([^@]+)(?:@(\d{8}))?$/', $ur_t, $ur_m );
					$ur_target = $ur_m ? Laws::doc( $ur_m[1] ) : null;
					?>
					<?php if ( $ur_target ) : ?>
						<li><a href="<?php echo esc_url( Router::article_url( $ur_target->doc_key, $ur_m[2], ! empty( $ur_m[3] ) ? $ur_m[3] : null ) ); ?>"><?php echo esc_html( $ur_target->title . ' 第 ' . $ur_m[2] . ' 條' ); ?></a><?php echo ! empty( $ur_m[3] ) ? ' <span class="ur-laws-meta">（' . esc_html( substr( $ur_m[3], 0, 4 ) . '-' . substr( $ur_m[3], 4, 2 ) . '-' . substr( $ur_m[3], 6, 2 ) ) . ' 版）</span>' : ''; ?></li>
					<?php endif; ?>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>
	<?php $ur_official = $ur_doc->source_url; ?>
	<footer class="ur-laws-note">
		<?php if ( $ur_official ) : ?><p><a href="<?php echo esc_url( $ur_official ); ?>" target="_blank" rel="noopener">原文出處 ↗</a></p><?php endif; ?>
		<p><?php echo esc_html( \UrLaws\Settings::get( 'disclaimer' ) ); ?></p>
	</footer>
</div>
