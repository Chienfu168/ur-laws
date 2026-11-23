<?php
/**
 * 修改紀錄列表（M1：唯讀列表；還原功能在 M4）。
 *
 * @package UrLaws
 */

namespace UrLaws\Admin;

use UrLaws\Revisions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RevisionsPage {

	const PER_PAGE = 50;

	const SOURCE_LABELS = array(
		'admin'  => '後台',
		'bundle' => '匯入',
		'api'    => 'API',
		'system' => '系統',
	);

	const ACTION_LABELS = array(
		'create'  => '新增',
		'update'  => '修改',
		'delete'  => '刪除',
		'restore' => '還原',
	);

	public static function render() {
		$paged = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$total = Revisions::count();
		$rows  = Revisions::latest( self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE );
		$pages = (int) ceil( $total / self::PER_PAGE );
		?>
		<div class="wrap ur-laws">
			<h1>修改紀錄</h1>
			<p class="description">所有人工修改與匯入造成的變更。共 <?php echo esc_html( (string) $total ); ?> 筆。</p>

			<table class="widefat striped ur-laws-revisions">
				<thead><tr><th>時間</th><th>使用者</th><th>來源</th><th>動作</th><th>對象</th><th>變更</th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="6">還沒有紀錄。</td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $r ) : ?>
					<?php
					$user    = $r->user_id ? get_userdata( (int) $r->user_id ) : null;
					$changes = json_decode( $r->changes, true );
					?>
					<tr>
						<td><?php echo esc_html( get_date_from_gmt( $r->created_at, 'Y-m-d H:i' ) ); ?></td>
						<td><?php echo esc_html( $user ? $user->display_name : '系統' ); ?></td>
						<td><?php echo esc_html( isset( self::SOURCE_LABELS[ $r->source ] ) ? self::SOURCE_LABELS[ $r->source ] : $r->source ); ?></td>
						<td><?php echo esc_html( isset( self::ACTION_LABELS[ $r->action ] ) ? self::ACTION_LABELS[ $r->action ] : $r->action ); ?></td>
						<td><?php echo esc_html( $r->object_type . ( $r->object_id ? ' #' . $r->object_id : '' ) ); ?></td>
						<td><?php self::render_changes( is_array( $changes ) ? $changes : array() ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( $pages > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'format'  => '',
								'current' => $paged,
								'total'   => $pages,
							)
						)
					);
					?>
				</div></div>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function render_changes( array $changes ) {
		if ( ! $changes ) {
			echo '—';
			return;
		}
		echo '<ul class="ur-laws-changes">';
		foreach ( $changes as $field => $pair ) {
			$old = is_array( $pair ) && array_key_exists( 0, $pair ) ? $pair[0] : null;
			$new = is_array( $pair ) && array_key_exists( 1, $pair ) ? $pair[1] : $pair;
			printf(
				'<li><code>%s</code>：%s → %s</li>',
				esc_html( (string) $field ),
				esc_html( self::short( $old ) ),
				esc_html( self::short( $new ) )
			);
		}
		echo '</ul>';
	}

	private static function short( $value ) {
		if ( null === $value ) {
			return '（無）';
		}
		$text = is_scalar( $value ) ? (string) $value : wp_json_encode( $value, JSON_UNESCAPED_UNICODE );
		return mb_strlen( $text ) > 80 ? mb_substr( $text, 0, 80 ) . '…' : $text;
	}
}
