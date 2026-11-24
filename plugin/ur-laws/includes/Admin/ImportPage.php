<?php
/**
 * 後台「匯入」：手動上傳資料包（可先試算）、匯入紀錄、上傳金鑰管理。
 *
 * @package UrLaws
 */

namespace UrLaws\Admin;

use UrLaws\Capabilities;
use UrLaws\Import\BundleImporter;
use UrLaws\Import\ImportException;
use UrLaws\Schema;
use UrLaws\Settings;
use UrLaws\UploadKey;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ImportPage {

	const STATUS_LABELS = array(
		'done'    => '完成',
		'failed'  => '失敗',
		'dry_run' => '試算',
	);

	public static function register() {
		add_action( 'admin_post_ur_laws_upload_bundle', array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_ur_laws_create_key', array( __CLASS__, 'handle_create_key' ) );
		add_action( 'admin_post_ur_laws_revoke_key', array( __CLASS__, 'handle_revoke_key' ) );
	}

	private static function result_key() {
		return 'ur_laws_import_result_' . get_current_user_id();
	}

	private static function back() {
		wp_safe_redirect( Menu::url( '-import' ) );
		exit;
	}

	public static function handle_upload() {
		if ( ! current_user_can( Capabilities::MANAGE ) ) {
			wp_die( '權限不足。' );
		}
		check_admin_referer( 'ur_laws_upload_bundle' );
		wp_raise_memory_limit( 'admin' );

		$result = array();
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- 檔案內容由 BundleValidator 驗證
		$file = isset( $_FILES['bundle'] ) ? $_FILES['bundle'] : null;
		if ( ! $file || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			$result = array( 'error' => array( '沒有收到檔案，或上傳失敗（錯誤碼 ' . ( $file ? (int) $file['error'] : '-' ) . '）。' ) );
		} elseif ( $file['size'] > (int) Settings::get( 'max_bundle_mb' ) * 1048576 ) {
			$result = array( 'error' => array( '檔案超過設定的大小上限。' ) );
		} else {
			try {
				$result = array(
					'report' => BundleImporter::run(
						file_get_contents( $file['tmp_name'] ),
						array(
							'dry_run'  => ! empty( $_POST['dry_run'] ),
							'filename' => sanitize_file_name( wp_unslash( $file['name'] ) ),
							'source'   => 'admin',
						)
					),
				);
			} catch ( ImportException $e ) {
				$result = array( 'error' => $e->get_errors() );
			}
		}
		// phpcs:enable
		set_transient( self::result_key(), $result, 10 * MINUTE_IN_SECONDS );
		self::back();
	}

	public static function handle_create_key() {
		if ( ! current_user_can( Capabilities::MANAGE ) ) {
			wp_die( '權限不足。' );
		}
		check_admin_referer( 'ur_laws_create_key' );
		$label  = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
		$secret = UploadKey::create( $label );
		set_transient( self::result_key(), array( 'new_key' => $secret ), 10 * MINUTE_IN_SECONDS );
		self::back();
	}

	public static function handle_revoke_key() {
		if ( ! current_user_can( Capabilities::MANAGE ) ) {
			wp_die( '權限不足。' );
		}
		check_admin_referer( 'ur_laws_revoke_key' );
		$id = isset( $_POST['key_id'] ) ? sanitize_text_field( wp_unslash( $_POST['key_id'] ) ) : '';
		UploadKey::revoke( $id );
		set_transient( self::result_key(), array( 'notice' => '已撤銷金鑰。使用這把金鑰的自動化流程會立即失效。' ), 10 * MINUTE_IN_SECONDS );
		self::back();
	}

	public static function render() {
		if ( ! current_user_can( Capabilities::MANAGE ) ) {
			wp_die( '權限不足。' );
		}
		$result = get_transient( self::result_key() );
		delete_transient( self::result_key() );
		?>
		<div class="wrap ur-laws">
			<h1>匯入</h1>

			<?php self::render_result( is_array( $result ) ? $result : array() ); ?>

			<h2>上傳資料包</h2>
			<p class="description">
				平常由 GitHub Actions 每週自動上傳，這裡是手動備用。資料包由 <code>tools/bin/ur-laws build</code> 產生。
				建議先勾「只試算」看會改什麼，確認後再正式匯入。匯入不會覆寫人工核對過的日期。
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="ur-laws-upload">
				<input type="hidden" name="action" value="ur_laws_upload_bundle">
				<?php wp_nonce_field( 'ur_laws_upload_bundle' ); ?>
				<p><input type="file" name="bundle" accept=".json,application/json" required></p>
				<p><label><input type="checkbox" name="dry_run" value="1" checked> 只試算，不寫入</label></p>
				<?php submit_button( '上傳', 'primary', 'submit', false ); ?>
			</form>

			<h2>匯入紀錄</h2>
			<?php self::render_history(); ?>

			<h2 id="upload-keys">上傳金鑰</h2>
			<?php self::render_keys(); ?>
		</div>
		<?php
	}

	private static function render_result( array $r ) {
		if ( ! empty( $r['error'] ) ) {
			echo '<div class="notice notice-error inline"><p><strong>匯入失敗，沒有寫入任何資料。</strong></p><ul class="ur-laws-list">';
			foreach ( (array) $r['error'] as $e ) {
				echo '<li>' . esc_html( $e ) . '</li>';
			}
			echo '</ul></div>';
		}
		if ( ! empty( $r['notice'] ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html( $r['notice'] ) . '</p></div>';
		}
		if ( ! empty( $r['new_key'] ) ) {
			?>
			<div class="notice notice-warning inline">
				<p><strong>新的上傳金鑰（只會顯示這一次，請立刻複製）：</strong></p>
				<p><input type="text" class="large-text code" readonly value="<?php echo esc_attr( $r['new_key'] ); ?>" onfocus="this.select()"></p>
				<p>放到 GitHub repo 的 Settings → Secrets and variables → Actions，名稱 <code>UR_LAWS_KEY</code>。不要貼到其他地方。</p>
			</div>
			<?php
		}
		if ( ! empty( $r['report'] ) ) {
			$rep   = $r['report'];
			$class = 'duplicate' === $rep['status'] ? 'notice-info' : ( $rep['dry_run'] ? 'notice-info' : 'notice-success' );
			$title = 'duplicate' === $rep['status'] ? '這個資料包已經匯入過' : ( $rep['dry_run'] ? '試算結果（沒有寫入）' : '匯入完成' );
			?>
			<div class="notice <?php echo esc_attr( $class ); ?> inline">
				<p><strong><?php echo esc_html( $title ); ?></strong>：資料包 <?php echo esc_html( (string) $rep['docs_total'] ); ?> 部，其中 <?php echo esc_html( (string) $rep['docs_changed'] ); ?> 部有變動。</p>
				<?php if ( $rep['changes'] ) : ?>
					<ul class="ur-laws-list"><?php foreach ( $rep['changes'] as $c ) : ?><li><?php echo esc_html( $c ); ?></li><?php endforeach; ?></ul>
				<?php endif; ?>
				<?php if ( $rep['warnings'] ) : ?>
					<p>注意：</p>
					<ul class="ur-laws-list"><?php foreach ( $rep['warnings'] as $w ) : ?><li><?php echo esc_html( $w ); ?></li><?php endforeach; ?></ul>
				<?php endif; ?>
				<?php if ( $rep['dry_run'] ) : ?>
					<p>確認無誤後，取消勾選「只試算」再上傳一次同一個檔案。</p>
				<?php endif; ?>
			</div>
			<?php
		}
	}

	private static function render_history() {
		global $wpdb;
		$t    = Schema::table( 'bundle' );
		$rows = $wpdb->get_results( "SELECT * FROM {$t} ORDER BY id DESC LIMIT 30" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		?>
		<table class="widefat striped">
			<thead><tr><th>#</th><th>時間</th><th>檔案</th><th>結果</th><th>法規數</th><th>有變動</th><th>上傳者</th><th>訊息</th></tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="8">還沒有匯入紀錄。</td></tr>
			<?php endif; ?>
			<?php foreach ( $rows as $b ) : ?>
				<?php $u = $b->uploaded_by ? get_userdata( (int) $b->uploaded_by ) : null; ?>
				<tr>
					<td><?php echo esc_html( (string) $b->id ); ?></td>
					<td><?php echo esc_html( get_date_from_gmt( $b->uploaded_at, 'Y-m-d H:i' ) ); ?></td>
					<td><code><?php echo esc_html( $b->filename ? $b->filename : '—' ); ?></code></td>
					<td><?php echo esc_html( isset( self::STATUS_LABELS[ $b->status ] ) ? self::STATUS_LABELS[ $b->status ] : $b->status ); ?></td>
					<td><?php echo esc_html( (string) $b->docs_total ); ?></td>
					<td><?php echo esc_html( (string) $b->docs_changed ); ?></td>
					<td><?php echo esc_html( $u ? $u->display_name : '上傳金鑰' ); ?></td>
					<td><?php echo esc_html( $b->error ? mb_substr( $b->error, 0, 120 ) : '' ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	private static function render_keys() {
		$keys = UploadKey::all();
		?>
		<p class="description">
			給 GitHub Actions 上傳資料包用，只能呼叫上傳與查詢版本的 API，不能登入後台。
			正式站的 Wordfence 預設停用「應用程式密碼」，所以建議用這裡的金鑰。金鑰外洩時立刻撤銷再重發一把。
		</p>
		<table class="widefat striped">
			<thead><tr><th>名稱</th><th>金鑰（遮蔽）</th><th>建立</th><th>最後使用</th><th></th></tr></thead>
			<tbody>
			<?php if ( ! $keys ) : ?>
				<tr><td colspan="5">尚未建立金鑰。</td></tr>
			<?php endif; ?>
			<?php foreach ( $keys as $id => $k ) : ?>
				<tr>
					<td><?php echo esc_html( $k['label'] ); ?></td>
					<td><code><?php echo esc_html( $k['hint'] ); ?></code></td>
					<td><?php echo esc_html( get_date_from_gmt( $k['created_at'], 'Y-m-d H:i' ) ); ?></td>
					<td><?php echo esc_html( $k['last_used_at'] ? get_date_from_gmt( $k['last_used_at'], 'Y-m-d H:i' ) : '從未' ); ?></td>
					<td>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('確定撤銷這把金鑰？使用它的自動化流程會立即失效。');">
							<input type="hidden" name="action" value="ur_laws_revoke_key">
							<input type="hidden" name="key_id" value="<?php echo esc_attr( $id ); ?>">
							<?php wp_nonce_field( 'ur_laws_revoke_key' ); ?>
							<button type="submit" class="button button-link-delete">撤銷</button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ur-laws-keyform">
			<input type="hidden" name="action" value="ur_laws_create_key">
			<?php wp_nonce_field( 'ur_laws_create_key' ); ?>
			<label>名稱 <input type="text" name="label" value="GitHub Actions" class="regular-text"></label>
			<?php submit_button( '產生新金鑰', 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}
}
