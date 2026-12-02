<?php
/**
 * 後台「待辦」：系統算出來需要人處理的事，一鍵跳到處理的地方。
 *
 * @package UrLaws
 */

namespace UrLaws\Admin;

use UrLaws\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ReviewPage {

	const STATUS = array(
		'open'      => '待處理',
		'dismissed' => '已略過',
		'resolved'  => '已解決',
	);

	public static function render() {
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$type   = isset( $_GET['type'] ) ? sanitize_key( $_GET['type'] ) : '';
		$status = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : 'open';
		// phpcs:enable
		if ( ! isset( self::STATUS[ $status ] ) ) {
			$status = 'open';
		}
		$f     = Schema::table( 'flag' );
		$d     = Schema::table( 'doc' );
		$v     = Schema::table( 'version' );
		$where = array( 'f.status = %s' );
		$args  = array( $status );
		if ( in_array( $type, Schema::FLAG_TYPES, true ) ) {
			$where[] = 'f.flag = %s';
			$args[]  = $type;
		}
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT f.*, d.doc_key, d.title, d.level, v.version_key FROM {$f} f LEFT JOIN {$d} d ON d.id = f.doc_id
				 LEFT JOIN {$v} v ON f.object_type = 'version' AND v.id = f.object_id
				 WHERE " . implode( ' AND ', $where ) . ' ORDER BY f.flag, d.level = %s DESC, d.doc_key LIMIT 500', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( $args, array( 'law' ) )
			)
		);
		$counts = $wpdb->get_results( $wpdb->prepare( "SELECT flag, COUNT(*) n FROM {$f} WHERE status = %s GROUP BY flag", $status ), OBJECT_K ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$here   = Actions::current_url();
		?>
		<div class="wrap ur-laws">
			<h1>待辦</h1>
			<?php Actions::render_notice(); ?>
			<p class="description">系統每次匯入或修改後自動重算。處理完（例如核對了日期）就會自動消失；確定不需要處理的可以「略過」，情況沒變之前不會再出現。</p>

			<ul class="subsubsub">
				<?php foreach ( self::STATUS as $k => $l ) : ?>
					<li><a href="<?php echo esc_url( Menu::url( '-review', array( 'status' => $k ) ) ); ?>" class="<?php echo $k === $status ? 'current' : ''; ?>"><?php echo esc_html( $l ); ?></a> | </li>
				<?php endforeach; ?>
			</ul>
			<br class="clear">
			<p>
				<a href="<?php echo esc_url( Menu::url( '-review', array( 'status' => $status ) ) ); ?>" class="button <?php echo '' === $type ? 'button-primary' : ''; ?>">全部</a>
				<?php foreach ( DashboardPage::FLAG_LABELS as $k => $l ) : ?>
					<a href="<?php echo esc_url( Menu::url( '-review', array( 'status' => $status, 'type' => $k ) ) ); ?>" class="button <?php echo $k === $type ? 'button-primary' : ''; ?>"><?php echo esc_html( $l ); ?>（<?php echo esc_html( (string) ( isset( $counts[ $k ] ) ? $counts[ $k ]->n : 0 ) ); ?>）</a>
				<?php endforeach; ?>
			</p>

			<table class="widefat striped ur-laws-table">
				<thead><tr><th>類型</th><th>法規</th><th>說明</th><th>發現時間</th><th></th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?><tr><td colspan="5">沒有<?php echo esc_html( self::STATUS[ $status ] ); ?>的待辦。</td></tr><?php endif; ?>
				<?php foreach ( $rows as $r ) : ?>
					<tr>
						<td><?php echo esc_html( isset( DashboardPage::FLAG_LABELS[ $r->flag ] ) ? DashboardPage::FLAG_LABELS[ $r->flag ] : $r->flag ); ?></td>
						<td class="ur-laws-wrap"><?php echo esc_html( $r->title ? $r->title : '—' ); ?> <code><?php echo esc_html( (string) $r->doc_key ); ?></code></td>
						<td class="ur-laws-wrap"><?php echo esc_html( (string) $r->detail ); ?></td>
						<td><?php echo esc_html( get_date_from_gmt( $r->created_at, 'Y-m-d' ) ); ?></td>
						<td class="ur-laws-actions">
							<?php $go = self::target_url( $r ); ?>
							<?php if ( $go && 'resolved' !== $r->status ) : ?><a class="button button-small button-primary" href="<?php echo esc_url( $go ); ?>">處理</a><?php endif; ?>
							<?php if ( 'resolved' !== $r->status ) : ?>
								<?php Actions::form_open( 'ur_laws_flag_status', $here, 'class="ur-laws-inline-form"' ); ?>
									<input type="hidden" name="flag_id" value="<?php echo esc_attr( (string) $r->id ); ?>">
									<input type="hidden" name="status" value="<?php echo 'open' === $r->status ? 'dismissed' : 'open'; ?>">
									<button class="button button-small"><?php echo 'open' === $r->status ? '略過' : '重新開啟'; ?></button>
								</form>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	private static function target_url( $r ) {
		if ( ! $r->doc_key ) {
			return '';
		}
		if ( 'interpretation' === $r->level ) {
			return Menu::url( '-interpretations', array( 'key' => $r->doc_key ) );
		}
		if ( $r->version_key ) {
			return Menu::url( '-laws', array( 'doc' => $r->doc_key, 'v' => $r->version_key ) );
		}
		return Menu::url( '-laws', array( 'doc' => $r->doc_key ) );
	}
}
