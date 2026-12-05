<?php
/**
 * 後台總覽。
 *
 * @package UrLaws
 */

namespace UrLaws\Admin;

use UrLaws\Plugin;
use UrLaws\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DashboardPage {

	const LEVEL_LABELS = array(
		'law'            => '法律',
		'order'          => '法規命令',
		'admin_rule'     => '行政規則',
		'local'          => '地方法規',
		'interpretation' => '解釋函',
		'judgment'       => '判決',
	);

	const FLAG_LABELS = array(
		'dates_unreviewed' => '施行日未核對',
		'review_stale'     => '核對過期（法規又修正了）',
		'basis_amended'    => '函釋依據條文已修正',
		'basis_deleted'    => '函釋依據條文已刪除',
		'history_mismatch' => '歷史版本來源不一致',
	);

	public static function render() {
		$s = Plugin::stats();
		?>
		<div class="wrap ur-laws">
			<h1>都更大全</h1>

			<?php if ( null === $s['last_bundle_at'] ) : ?>
				<div class="notice notice-info inline"><p>還沒有匯入任何資料。第一次匯入在「匯入」頁上傳資料包，或由 GitHub Actions 自動上傳。</p></div>
			<?php elseif ( $s['stale'] ) : ?>
				<div class="notice notice-warning inline"><p>
					已經 <?php echo esc_html( (string) $s['days_since_update'] ); ?> 天沒有成功匯入（設定的提醒門檻是 <?php echo esc_html( (string) Settings::get( 'stale_days' ) ); ?> 天）。請檢查 GitHub Actions。
				</p></div>
			<?php endif; ?>

			<div class="ur-laws-cards">
				<div class="ur-laws-card">
					<h2>資料</h2>
					<table class="widefat striped">
						<tbody>
						<?php foreach ( self::LEVEL_LABELS as $key => $label ) : ?>
							<tr><th><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( (string) ( isset( $s['docs'][ $key ] ) ? $s['docs'][ $key ] : 0 ) ); ?></td></tr>
						<?php endforeach; ?>
							<tr><th>版本總數</th><td><?php echo esc_html( (string) $s['versions'] ); ?></td></tr>
							<tr><th>收錄白名單</th><td><?php echo esc_html( (string) $s['whitelist_count'] ); ?> 部</td></tr>
						</tbody>
					</table>
				</div>

				<div class="ur-laws-card">
					<h2>匯入</h2>
					<table class="widefat striped">
						<tbody>
							<tr><th>上次成功匯入</th><td><?php echo esc_html( $s['last_bundle_at'] ? get_date_from_gmt( $s['last_bundle_at'], 'Y-m-d H:i' ) : '—' ); ?></td></tr>
							<tr><th>來源資料日期</th><td><?php echo esc_html( $s['source_update_date'] ? $s['source_update_date'] : '—' ); ?></td></tr>
							<tr><th>距今</th><td><?php echo esc_html( null === $s['days_since_update'] ? '—' : $s['days_since_update'] . ' 天' ); ?></td></tr>
						</tbody>
					</table>
				</div>

				<div class="ur-laws-card">
					<h2>待辦</h2>
					<table class="widefat striped">
						<tbody>
						<?php foreach ( self::FLAG_LABELS as $key => $label ) : ?>
							<tr><th><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( (string) ( isset( $s['flags_open'][ $key ] ) ? $s['flags_open'][ $key ] : 0 ) ); ?></td></tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<p><a href="<?php echo esc_url( Menu::url( '-review' ) ); ?>">前往待辦 →</a></p>
				</div>
			</div>

			<p><a href="<?php echo esc_url( Menu::url( '-settings', array( 'tab' => 'usage' ) ) ); ?>">短代碼與頁面怎麼用？看使用說明 →</a></p>
			<p class="description">外掛版本 <?php echo esc_html( $s['plugin_version'] ); ?>・資料表版本 <?php echo esc_html( (string) $s['db_version'] ); ?></p>
		</div>
		<?php
	}
}
