<?php
/**
 * 單一條文：內容、本條沿革、依本條訂定的法規、解釋函。
 *
 * @package UrLaws
 */

use UrLaws\Front\Pages;
use UrLaws\Front\Router;
use UrLaws\Model\Laws;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ur_page     = Router::page();
$ur_doc      = $ur_page['doc'];
$ur_v        = $ur_page['version'];
$ur_n        = $ur_page['node'];
$ur_official = $ur_doc->source_url;
$ur_vk_link  = $ur_page['is_current'] ? null : $ur_v->version_key;
$ur_label    = $ur_n->no_raw ? $ur_n->no_raw : '第 ' . $ur_page['no'] . ' 條';
?>
<div class="ur-laws-wrap">
	<nav class="ur-laws-crumbs"><a href="<?php echo esc_url( Router::url() ); ?>">都市更新法規</a> › <a href="<?php echo esc_url( Router::doc_url( $ur_doc->doc_key, $ur_vk_link ) ); ?>"><?php echo esc_html( $ur_doc->title ); ?></a> › <?php echo esc_html( $ur_label ); ?></nav>
	<header class="ur-laws-head">
		<h1><?php echo esc_html( $ur_doc->title ); ?> <?php echo esc_html( $ur_label ); ?></h1>
	</header>

	<div class="ur-laws-version <?php echo $ur_page['is_current'] ? 'is-current' : 'is-old'; ?>">
		<?php if ( ! $ur_page['is_current'] ) : ?>
			<p><strong>這是舊版本（<?php echo esc_html( Pages::version_label( $ur_v ) ); ?>）的條文。</strong></p>
		<?php else : ?>
			<p><strong>現行條文</strong>（<?php echo esc_html( Pages::version_label( $ur_v ) ); ?>）</p>
		<?php endif; ?>
		<p class="ur-laws-meta"><?php echo esc_html( Pages::date_text( $ur_page['dates'] ) ); ?></p>
	</div>

	<article class="ur-laws-article is-single<?php echo $ur_n->deleted ? ' is-deleted' : ''; ?>">
		<?php if ( $ur_n->effective_from ) : ?><p class="ur-laws-flag">本條自 <?php echo esc_html( $ur_n->effective_from ); ?> 施行</p><?php endif; ?>
		<div class="ur-laws-text"><?php echo Pages::text_html( $ur_n->content ); ?></div>
	</article>

	<nav class="ur-laws-pager">
		<?php if ( $ur_page['prev_next']['prev'] ) : ?><a href="<?php echo esc_url( Router::article_url( $ur_doc->doc_key, $ur_page['prev_next']['prev']->no, $ur_vk_link ) ); ?>">← <?php echo esc_html( $ur_page['prev_next']['prev']->no_raw ); ?></a><?php endif; ?>
		<a href="<?php echo esc_url( Router::doc_url( $ur_doc->doc_key, $ur_vk_link ) . '#a-' . $ur_page['no'] ); ?>">全文</a>
		<?php if ( $ur_page['prev_next']['next'] ) : ?><a href="<?php echo esc_url( Router::article_url( $ur_doc->doc_key, $ur_page['prev_next']['next']->no, $ur_vk_link ) ); ?>"><?php echo esc_html( $ur_page['prev_next']['next']->no_raw ); ?> →</a><?php endif; ?>
	</nav>

	<?php if ( $ur_page['children'] ) : ?>
		<section class="ur-laws-related">
			<h2>依本條訂定的法規</h2>
			<ul>
				<?php foreach ( $ur_page['children'] as $ur_c ) : ?>
					<li><a href="<?php echo esc_url( Router::doc_url( $ur_c->doc_key ) ); ?>"><?php echo esc_html( $ur_c->title ); ?></a><?php echo 'active' !== $ur_c->status ? ' <span class="ur-laws-badge">已廢止</span>' : ''; ?><?php echo $ur_c->note ? ' <span class="ur-laws-meta">（' . esc_html( $ur_c->note ) . '）</span>' : ''; ?></li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>

	<?php if ( $ur_page['interpretations'] ) : ?>
		<section class="ur-laws-related">
			<h2>相關解釋函</h2>
			<ul class="ur-laws-interps">
				<?php foreach ( $ur_page['interpretations'] as $ur_i ) : ?>
					<li>
						<a href="<?php echo esc_url( Router::doc_url( $ur_i->doc_key ) ); ?>"><?php echo esc_html( $ur_i->title ); ?></a>
						<span class="ur-laws-meta"><?php echo esc_html( $ur_i->authority . ' ' . $ur_i->issued . ' ' . $ur_i->doc_number ); ?></span>
						<?php if ( 'revoked' === $ur_i->status ) : ?><span class="ur-laws-badge">停止適用</span><?php endif; ?>
						<?php if ( (string) $ur_i->interpreted_no !== (string) $ur_page['no'] ) : ?><span class="ur-laws-meta">（當時為第 <?php echo esc_html( $ur_i->interpreted_no ); ?> 條）</span><?php endif; ?>
						<?php if ( $ur_i->caution ) : ?><p class="ur-laws-caution"><?php echo esc_html( $ur_i->caution ); ?></p><?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>

	<?php if ( count( $ur_page['history'] ) > 1 ) : ?>
		<section class="ur-laws-related">
			<h2>本條沿革</h2>
			<p class="ur-laws-meta">只列出本條內容有變動的版本。</p>
			<?php foreach ( $ur_page['history'] as $ur_h ) : ?>
				<?php $ur_hd = Laws::dates( $ur_h['version'] ); ?>
				<details class="ur-laws-hist" <?php echo (int) $ur_h['version']->id === (int) $ur_v->id ? 'open' : ''; ?>>
					<summary><?php echo esc_html( Pages::version_label( $ur_h['version'] ) ); ?><?php echo $ur_h['old_no'] ? '（當時為第 ' . esc_html( $ur_h['old_no'] ) . ' 條）' : ''; ?> <span class="ur-laws-meta"><?php echo esc_html( Pages::date_text( $ur_hd ) ); ?></span></summary>
					<div class="ur-laws-text"><?php echo Pages::text_html( $ur_h['node']->content ); ?></div>
				</details>
			<?php endforeach; ?>
		</section>
	<?php endif; ?>

	<?php include Router::locate( '_footer' ); ?>
</div>
