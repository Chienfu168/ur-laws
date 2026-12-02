<?php
/**
 * 後台「解釋函」：列表與編輯。
 *
 * 解釋函的資料目前由人工輸入（國土署「都市更新法規」網站的 518 件，待取得同意後可整批匯入）。
 * 每件一定要指定「解釋哪一版的哪一條」，系統才能在修法後提醒「依據條文已修正」。
 *
 * @package UrLaws
 */

namespace UrLaws\Admin;

use UrLaws\Edit\Editor;
use UrLaws\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class InterpretationsPage {

	public static function render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$id  = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		$new = isset( $_GET['new'] );
		// phpcs:enable
		if ( $key && ! $id ) {
			global $wpdb;
			$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Schema::table( 'doc' ) . " WHERE doc_key = %s AND level = 'interpretation'", $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		echo '<div class="wrap ur-laws">';
		$form = Actions::render_notice();
		if ( $id || $new ) {
			self::render_edit( $id, $form );
		} else {
			self::render_list();
		}
		echo '</div>';
	}

	private static function render_list() {
		global $wpdb;
		$d    = Schema::table( 'doc' );
		$f    = Schema::table( 'flag' );
		$rows = $wpdb->get_results( "SELECT d.*, (SELECT COUNT(*) FROM {$f} ff WHERE ff.doc_id = d.id AND ff.status = 'open') AS flags FROM {$d} d WHERE d.level = 'interpretation' ORDER BY d.issued DESC, d.id DESC LIMIT 500" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		?>
		<h1 class="wp-heading-inline">解釋函</h1>
		<a href="<?php echo esc_url( Menu::url( '-interpretations', array( 'new' => 1 ) ) ); ?>" class="page-title-action">新增解釋函</a>
		<hr class="wp-header-end">
		<p class="description">每件都要指定解釋的條文與版本。所解釋的條文修正或刪除時，系統會自動列入「待辦」並在前台提醒「請注意是否仍適用」——系統只提醒，不判定失效。</p>
		<table class="widefat striped ur-laws-table">
			<thead><tr><th>發文日期</th><th>機關</th><th>字號</th><th>解釋條目</th><th>解釋條文</th><th>狀態</th><th>待辦</th></tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?><tr><td colspan="7">還沒有解釋函。按「新增解釋函」開始輸入。</td></tr><?php endif; ?>
			<?php foreach ( $rows as $r ) : ?>
				<tr>
					<td><?php echo esc_html( (string) $r->issued ); ?></td>
					<td><?php echo esc_html( $r->authority ); ?></td>
					<td class="ur-laws-wrap"><?php echo esc_html( (string) $r->doc_number ); ?></td>
					<td class="ur-laws-wrap"><a href="<?php echo esc_url( Menu::url( '-interpretations', array( 'id' => $r->id ) ) ); ?>"><strong><?php echo esc_html( $r->title ); ?></strong></a></td>
					<td><?php echo esc_html( implode( '、', Editor::interprets_refs( (int) $r->id ) ) ); ?></td>
					<td><?php echo 'revoked' === $r->status ? '<span class="ur-laws-badge muted">停止適用</span>' : '<span class="ur-laws-badge ok">有效</span>'; ?></td>
					<td><?php echo $r->flags ? '<span class="ur-laws-badge warn">' . esc_html( (string) $r->flags ) . '</span>' : '—'; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	private static function render_edit( $id, array $form ) {
		global $wpdb;
		$doc     = null;
		$subject = '';
		$body    = '';
		if ( $id ) {
			$doc = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'doc' ) . " WHERE id = %d AND level = 'interpretation'", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( ! $doc ) {
				echo '<h1>解釋函</h1><p>找不到這件解釋函。</p>';
				return;
			}
			$nodes = $wpdb->get_results( $wpdb->prepare( 'SELECT no, content FROM ' . Schema::table( 'node' ) . ' WHERE version_id = %d ORDER BY seq', $doc->current_version_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			foreach ( $nodes as $n ) {
				if ( '主旨' === $n->no ) {
					$subject = $n->content;
				} elseif ( '說明' === $n->no ) {
					$body = $n->content;
				}
			}
			$flags = $wpdb->get_col( $wpdb->prepare( 'SELECT detail FROM ' . Schema::table( 'flag' ) . " WHERE doc_id = %d AND status = 'open'", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		$val = function ( $field, $fallback = '' ) use ( $form, $doc ) {
			if ( isset( $form[ $field ] ) ) {
				return (string) $form[ $field ];
			}
			if ( $doc && isset( $doc->$field ) ) {
				return (string) $doc->$field;
			}
			return $fallback;
		};
		$refs = $doc ? implode( "\n", Editor::interprets_refs( (int) $doc->id ) ) : '';
		$here = $doc ? Menu::url( '-interpretations', array( 'id' => $doc->id ) ) : Menu::url( '-interpretations', array( 'new' => 1 ) );
		?>
		<p><a href="<?php echo esc_url( Menu::url( '-interpretations' ) ); ?>">← 解釋函列表</a></p>
		<h1><?php echo $doc ? esc_html( $doc->title ) : '新增解釋函'; ?></h1>
		<?php if ( $doc ) : ?><p><code><?php echo esc_html( $doc->doc_key ); ?></code></p><?php endif; ?>
		<?php if ( ! empty( $flags ) ) : ?>
			<div class="notice notice-warning inline"><?php foreach ( $flags as $fl ) : ?><p><?php echo esc_html( $fl ); ?></p><?php endforeach; ?></div>
		<?php endif; ?>

		<?php Actions::form_open( 'ur_laws_save_interpretation', $here ); ?>
			<input type="hidden" name="doc_id" value="<?php echo esc_attr( $doc ? (string) $doc->id : '0' ); ?>">
			<table class="form-table" role="presentation">
				<tr><th><label for="i-authority">發文機關</label></th><td><input id="i-authority" type="text" name="authority" class="regular-text" required value="<?php echo esc_attr( $val( 'authority', '內政部' ) ); ?>"><p class="description">保留原機關名稱（例如「內政部營建署」，不要改成國土管理署）。</p></td></tr>
				<tr><th><label for="i-number">發文字號</label></th><td><input id="i-number" type="text" name="doc_number" class="regular-text" required value="<?php echo esc_attr( $val( 'doc_number' ) ); ?>" placeholder="國署更字第1151165496號"></td></tr>
				<tr><th><label for="i-issued">發文日期</label></th><td><input id="i-issued" type="date" name="issued" required value="<?php echo esc_attr( $val( 'issued' ) ); ?>"></td></tr>
				<tr><th><label for="i-title">解釋條目</label></th><td><input id="i-title" type="text" name="title" class="large-text" required value="<?php echo esc_attr( $val( 'title' ) ); ?>" placeholder="一句話說明在解釋什麼"></td></tr>
				<tr><th><label for="i-subject">主旨</label></th><td><textarea id="i-subject" name="subject" rows="3" class="large-text" required><?php echo esc_textarea( isset( $form['subject'] ) ? $form['subject'] : $subject ); ?></textarea></td></tr>
				<tr><th><label for="i-body">說明</label></th><td><textarea id="i-body" name="body" rows="10" class="large-text"><?php echo esc_textarea( isset( $form['body'] ) ? $form['body'] : $body ); ?></textarea><p class="description">照公文原文輸入。請勿貼上第三方網站自行撰寫的摘要（可能有著作權）。</p></td></tr>
				<tr><th><label for="i-refs">解釋條文</label></th><td>
					<textarea id="i-refs" name="interprets" rows="3" class="large-text code" required placeholder="D0070008#51@20241113"><?php echo esc_textarea( isset( $form['interprets'] ) ? $form['interprets'] : $refs ); ?></textarea>
					<p class="description">一行一條，寫成「pcode#條號@版本日期」，版本是這件函釋<strong>當時</strong>解釋的那一版（可到「法規」頁查各版日期）。例：<code>D0070008#51@20241113</code>。</p>
				</td></tr>
				<tr><th>狀態</th><td>
					<label><input type="radio" name="status" value="active" <?php checked( $val( 'status', 'active' ), 'active' ); ?>> 有效</label>
					<label><input type="radio" name="status" value="revoked" <?php checked( $val( 'status', 'active' ), 'revoked' ); ?>> 停止適用</label>
					<p><input type="text" name="status_note" class="large-text" value="<?php echo esc_attr( $val( 'status_note' ) ); ?>" placeholder="停止適用的依據（公告文號或取代它的新函）"></p>
				</td></tr>
				<tr><th><label for="i-url">來源網址</label></th><td><input id="i-url" type="url" name="source_url" class="large-text" value="<?php echo esc_attr( $val( 'source_url' ) ); ?>" placeholder="政府網站上的原文網址"></td></tr>
				<tr><th><label for="i-retrieved">取得日期</label></th><td><input id="i-retrieved" type="date" name="retrieved" value="<?php echo esc_attr( $val( 'retrieved', current_time( 'Y-m-d' ) ) ); ?>"></td></tr>
			</table>
			<?php submit_button( $doc ? '儲存' : '新增' ); ?>
		</form>
		<?php
	}
}
