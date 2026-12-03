<?php
/**
 * 法規列表。
 *
 * @package UrLaws
 */

use UrLaws\Front\Pages;
use UrLaws\Front\Router;
use UrLaws\Model\Laws;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ur_page   = Router::page();
$ur_labels = array(
	'law'       => '法律',
	'order'     => '法規命令',
	'abolished' => '已廢止',
);
?>
<div class="ur-laws-wrap">
	<header class="ur-laws-head">
		<h1>都市更新法規</h1>
		<p class="ur-laws-lead">收錄 <?php echo esc_html( (string) $ur_page['count'] ); ?> 部法規的現行條文與歷次版本，可查任一日期適用的條文。</p>
		<?php include Router::locate( '_search_form' ); ?>
	</header>

	<?php foreach ( $ur_labels as $ur_key => $ur_label ) : ?>
		<?php
		if ( empty( $ur_page['groups'][ $ur_key ] ) ) {
			continue;
		}
		?>
		<section class="ur-laws-group">
			<h2><?php echo esc_html( $ur_label ); ?></h2>
			<ul class="ur-laws-list">
				<?php foreach ( $ur_page['groups'][ $ur_key ] as $ur_d ) : ?>
					<li>
						<a href="<?php echo esc_url( Router::doc_url( $ur_d->doc_key ) ); ?>"><?php echo esc_html( $ur_d->title ); ?></a>
						<?php if ( $ur_d->version_key ) : ?>
							<span class="ur-laws-meta"><?php echo esc_html( substr( $ur_d->version_key, 0, 4 ) . '-' . substr( $ur_d->version_key, 4, 2 ) . '-' . substr( $ur_d->version_key, 6, 2 ) ); ?> 修正</span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endforeach; ?>

	<?php include Router::locate( '_footer' ); ?>
</div>
