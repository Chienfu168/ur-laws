<?php
/**
 * 法規全文（現行版、指定版本、或某日期適用的版本）。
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
$ur_dates    = $ur_page['dates'];
$ur_date     = $ur_page['date'];
$ur_official = $ur_doc->source_url;
$ur_vk_link  = $ur_page['is_current'] ? null : ( $ur_v ? $ur_v->version_key : null );
$ur_first    = $ur_page['versions'] ? $ur_page['versions'][0] : null;
$ur_headings = array_filter(
	$ur_page['nodes'],
	function ( $n ) {
		return 'heading' === $n->type;
	}
);
?>
<div class="ur-laws-wrap">
	<nav class="ur-laws-crumbs"><a href="<?php echo esc_url( Router::url() ); ?>">都市更新法規</a> › <?php echo esc_html( $ur_doc->title ); ?></nav>
	<header class="ur-laws-head">
		<h1><?php echo esc_html( $ur_doc->title ); ?></h1>
		<p class="ur-laws-meta">
			<?php echo esc_html( ( isset( Laws::LEVEL_LABELS[ $ur_doc->level ] ) ? Laws::LEVEL_LABELS[ $ur_doc->level ] : '' ) . '・' . $ur_doc->authority ); ?>
			<?php if ( 'active' !== $ur_doc->status ) : ?><span class="ur-laws-badge">已廢止</span><?php endif; ?>
		</p>
	</header>

	<div class="ur-laws-version <?php echo $ur_page['is_current'] ? 'is-current' : 'is-old'; ?>">
		<?php if ( 'before_first' === $ur_page['status'] ) : ?>
			<p><strong><?php echo esc_html( $ur_date ); ?> 這個日期的版本本站未收錄。</strong>
			<?php if ( $ur_first && $ur_first->start ) : ?>本站收錄的最早版本自 <?php echo esc_html( $ur_first->start ); ?> 起施行。<?php endif; ?></p>
		<?php else : ?>
			<?php if ( 'at_date' === $ur_page['status'] ) : ?>
				<p><strong><?php echo esc_html( $ur_date ); ?> 適用的是 <?php echo esc_html( Pages::version_label( $ur_v ) ); ?></strong></p>
			<?php elseif ( ! $ur_page['is_current'] ) : ?>
				<p><strong>這是舊版本（<?php echo esc_html( Pages::version_label( $ur_v ) ); ?>），不是現行條文。</strong> <a href="<?php echo esc_url( Router::doc_url( $ur_doc->doc_key ) ); ?>">看現行版 →</a></p>
			<?php else : ?>
				<p><strong>現行版</strong>（<?php echo esc_html( Pages::version_label( $ur_v ) ); ?>）</p>
			<?php endif; ?>
			<p class="ur-laws-meta"><?php echo esc_html( Pages::date_text( $ur_dates ) ); ?><?php echo $ur_dates['note'] ? '・' . esc_html( $ur_dates['note'] ) : ''; ?></p>
		<?php endif; ?>

		<div class="ur-laws-tools">
			<form method="get" action="<?php echo esc_url( Router::doc_url( $ur_doc->doc_key ) ); ?>">
				<label>查某日期適用的條文 <input type="date" name="date" value="<?php echo esc_attr( (string) $ur_date ); ?>" required></label>
				<button type="submit">查詢</button>
			</form>
			<?php if ( count( $ur_page['versions'] ) > 1 ) : ?>
				<details class="ur-laws-versions">
					<summary>歷次版本（<?php echo esc_html( (string) count( $ur_page['versions'] ) ); ?>）</summary>
					<ol reversed>
						<?php foreach ( array_reverse( $ur_page['versions'] ) as $ur_x ) : ?>
							<?php $ur_xd = Laws::dates( $ur_x ); ?>
							<li class="<?php echo $ur_v && (int) $ur_x->id === (int) $ur_v->id ? 'is-shown' : ''; ?>">
								<a href="<?php echo esc_url( (int) $ur_x->id === (int) $ur_doc->current_version_id ? Router::doc_url( $ur_doc->doc_key ) : Router::doc_url( $ur_doc->doc_key, $ur_x->version_key ) ); ?>"><?php echo esc_html( Pages::version_label( $ur_x ) ); ?></a>
								<span class="ur-laws-meta"><?php echo esc_html( Pages::date_text( $ur_xd ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ol>
				</details>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( $ur_v ) : ?>
		<?php if ( count( $ur_headings ) > 1 ) : ?>
			<details class="ur-laws-toc">
				<summary>章節目錄</summary>
				<ul>
					<?php foreach ( $ur_headings as $ur_h ) : ?>
						<li class="lv<?php echo esc_attr( (string) (int) $ur_h->heading_level ); ?>"><a href="#h-<?php echo esc_attr( (string) $ur_h->seq ); ?>"><?php echo esc_html( preg_replace( '/\s+/u', ' ', $ur_h->content ) ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</details>
		<?php endif; ?>

		<div class="ur-laws-body">
			<?php foreach ( $ur_page['nodes'] as $ur_n ) : ?>
				<?php if ( 'heading' === $ur_n->type ) : ?>
					<h2 class="ur-laws-heading lv<?php echo esc_attr( (string) (int) $ur_n->heading_level ); ?>" id="h-<?php echo esc_attr( (string) $ur_n->seq ); ?>"><?php echo esc_html( preg_replace( '/\s+/u', ' ', $ur_n->content ) ); ?></h2>
				<?php elseif ( 'article' === $ur_n->type ) : ?>
					<?php $ur_not_yet = $ur_date && $ur_n->effective_from && strcmp( $ur_n->effective_from, $ur_date ) > 0; ?>
					<article class="ur-laws-article<?php echo $ur_n->deleted ? ' is-deleted' : ''; ?><?php echo $ur_not_yet ? ' is-not-yet' : ''; ?>" id="a-<?php echo esc_attr( (string) $ur_n->no ); ?>">
						<h3><a href="<?php echo esc_url( Router::article_url( $ur_doc->doc_key, $ur_n->no, $ur_vk_link ) ); ?>"><?php echo esc_html( $ur_n->no_raw ? $ur_n->no_raw : '第 ' . $ur_n->no . ' 條' ); ?></a></h3>
						<?php if ( $ur_n->effective_from ) : ?>
							<p class="ur-laws-flag">本條自 <?php echo esc_html( $ur_n->effective_from ); ?> 施行<?php echo $ur_not_yet ? '（' . esc_html( $ur_date ) . ' 時尚未施行，當時適用前一版的規定）' : ''; ?></p>
						<?php endif; ?>
						<div class="ur-laws-text"><?php echo Pages::text_html( $ur_n->content ); ?></div>
					</article>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php $ur_rel = $ur_page['relations']; ?>
	<?php if ( $ur_rel['parents'] || $ur_rel['children'] || $ur_rel['others'] ) : ?>
		<section class="ur-laws-related">
			<?php if ( $ur_rel['parents'] ) : ?>
				<h2>授權依據</h2>
				<ul>
					<?php foreach ( $ur_rel['parents'] as $ur_r ) : ?>
						<li><a href="<?php echo esc_url( $ur_r->from_no ? Router::article_url( $ur_r->from_key, $ur_r->from_no ) : Router::doc_url( $ur_r->from_key ) ); ?>"><?php echo esc_html( $ur_r->from_title . ( $ur_r->from_no ? " 第 {$ur_r->from_no} 條" : '' ) ); ?></a><?php echo $ur_r->note ? ' ' . esc_html( $ur_r->note ) : ''; ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( $ur_rel['children'] ) : ?>
				<h2>依本法訂定的法規</h2>
				<ul>
					<?php foreach ( $ur_rel['children'] as $ur_r ) : ?>
						<li><a href="<?php echo esc_url( Router::doc_url( $ur_r->to_key ) ); ?>"><?php echo esc_html( $ur_r->to_title ); ?></a><?php echo 'active' !== $ur_r->to_status ? ' <span class="ur-laws-badge">已廢止</span>' : ''; ?> <span class="ur-laws-meta">（依第 <?php echo esc_html( (string) $ur_r->from_no ); ?> 條<?php echo esc_html( $ur_r->note ); ?>）</span></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( $ur_rel['others'] ) : ?>
				<h2>其他相關</h2>
				<ul>
					<?php foreach ( $ur_rel['others'] as $ur_r ) : ?>
						<?php $ur_other_is_from = (int) $ur_r->to_doc_id === (int) $ur_doc->id; ?>
						<li><a href="<?php echo esc_url( Router::doc_url( $ur_other_is_from ? $ur_r->from_key : $ur_r->to_key ) ); ?>"><?php echo esc_html( $ur_other_is_from ? $ur_r->from_title : $ur_r->to_title ); ?></a><?php echo $ur_r->note ? ' <span class="ur-laws-meta">' . esc_html( $ur_r->note ) . '</span>' : ''; ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<?php include Router::locate( '_footer' ); ?>
</div>
