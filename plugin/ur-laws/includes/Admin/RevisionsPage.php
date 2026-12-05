<?php
/**
 * 修改紀錄：列表、篩選、還原（只限人工資料；匯入造成的變更以來源為準，不能還原）。
 *
 * @package UrLaws
 */

namespace UrLaws\Admin;

use UrLaws\Capabilities;
use UrLaws\Revisions;
use UrLaws\Schema;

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

	const OBJECT_LABELS = array(
		'doc'         => '法規／解釋函',
		'version'     => '版本核對',
		'relation'    => '關聯',
		'article_map' => '條號對照',
		'flag'        => '待辦',
		'setting'     => '設定',
	);

	const RESTORABLE = array( 'version', 'doc', 'relation', 'article_map', 'flag' );

	public static function render() {
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$paged  = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		$object = isset( $_GET['object'] ) ? sanitize_key( $_GET['object'] ) : '';
		$source = isset( $_GET['source'] ) ? sanitize_key( $_GET['source'] ) : '';
		// phpcs:enable
		$t     = Schema::table( 'revision' );
		$where = array( '1=1' );
		$args  = array();
		if ( isset( self::OBJECT_LABELS[ $object ] ) ) {
			$where[] = 'object_type = %s';
			$args[]  = $object;
		}
		if ( isset( self::SOURCE_LABELS[ $source ] ) ) {
			$where[] = 'source = %s';
			$args[]  = $source;
		}
		$w     = implode( ' AND ', $where );
		$total = (int) $wpdb->get_var( $args ? $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE {$w}", $args ) : "SELECT COUNT(*) FROM {$t} WHERE {$w}" ); // phpcs:ignore WordPress.DB.PreparedSQL
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$w} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $args, array( self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$pages = (int) ceil( $total / self::PER_PAGE );
		$can   = current_user_can( Capabilities::MANAGE );
		$here  = Actions::current_url();
		?>
		<div class="wrap ur-laws">
			<h1>修改紀錄</h1>
			<?php Actions::render_notice(); ?>
			<p class="description">所有人工修改與匯入造成的變更。共 <?php echo esc_html( (string) $total ); ?> 筆。<?php echo $can ? '人工修改可以「還原」成改前的值；還原本身也會留下紀錄。' : '還原需要管理員權限。'; ?></p>
			<form method="get" class="ur-laws-filter">
				<input type="hidden" name="page" value="ur-laws-revisions">
				<select name="object"><option value="">全部對象</option><?php foreach ( self::OBJECT_LABELS as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $object, $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select>
				<select name="source"><option value="">全部來源</option><?php foreach ( self::SOURCE_LABELS as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $source, $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select>
				<?php submit_button( '篩選', 'secondary', '', false ); ?>
			</form>

			<table class="widefat striped ur-laws-revisions">
				<thead><tr><th>時間</th><th>使用者</th><th>來源</th><th>動作</th><th>對象</th><th>變更</th><th></th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="7">還沒有紀錄。</td></tr>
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
						<td><?php echo esc_html( ( isset( self::OBJECT_LABELS[ $r->object_type ] ) ? self::OBJECT_LABELS[ $r->object_type ] : $r->object_type ) . ( $r->object_id ? ' #' . $r->object_id : '' ) ); ?></td>
						<td><?php self::render_changes( is_array( $changes ) ? $changes : array() ); ?></td>
						<td>
							<?php if ( $can && 'bundle' !== $r->source && 'restore' !== $r->action && in_array( $r->object_type, self::RESTORABLE, true ) && ! ( 'doc' === $r->object_type && 'create' === $r->action ) ) : ?>
								<?php Actions::form_open( 'ur_laws_restore', $here, 'onsubmit="return confirm(\'確定還原成這筆修改之前的值？\');"' ); ?>
									<input type="hidden" name="revision_id" value="<?php echo esc_attr( (string) $r->id ); ?>">
									<button class="button button-small">還原</button>
								</form>
							<?php endif; ?>
						</td>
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
