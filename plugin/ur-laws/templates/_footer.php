<?php
/**
 * 每頁底部：官方原文、資料版本、出處、免責聲明。
 *
 * @package UrLaws
 */

use UrLaws\Plugin;
use UrLaws\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ur_stats = Plugin::stats();
?>
<footer class="ur-laws-note">
	<?php if ( ! empty( $ur_official ) ) : ?>
		<p><a href="<?php echo esc_url( $ur_official ); ?>" target="_blank" rel="noopener">查看官方原文（全國法規資料庫）↗</a></p>
	<?php endif; ?>
	<p>
		<?php echo esc_html( Settings::get( 'attribution' ) ); ?>
		<?php if ( $ur_stats['last_bundle_at'] ) : ?>
			本站資料最後更新：<?php echo esc_html( get_date_from_gmt( $ur_stats['last_bundle_at'], 'Y-m-d' ) ); ?>。
		<?php endif; ?>
	</p>
	<p><?php echo esc_html( Settings::get( 'disclaimer' ) ); ?></p>
</footer>
