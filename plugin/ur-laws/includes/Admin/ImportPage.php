<?php
/**
 * 後台「匯入」：待確認的資料包（0.2.0，勾選後確認匯入）、手動上傳資料包（可先試算）、匯入紀錄、上傳金鑰管理。
 *
 * @package UrLaws
 */

namespace UrLaws\Admin;

use UrLaws\Capabilities;
use UrLaws\Import\BundleImporter;
use UrLaws\Import\ImportException;
use UrLaws\Import\Staging;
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
		add_action( 'admin_post_ur_laws_apply_pending', array( __CLASS__, 'handle_apply_pending' ) );
		add_action( 'admin_post_ur_laws_discard_pending', array( __CLASS__, 'handle_discard_pending' ) );
	}

	public static function handle_apply_pending() {
		if ( ! current_user_can( Capabilities::MANAGE ) ) {
			wp_die( '權限不足。' );
		}
		check_admin_referer( 'ur_laws_apply_pending' );
		wp_raise_memory_limit( 'admin' );
		$keys = array();
		foreach ( isset( $_POST['docs'] ) ? (array) wp_unslash( $_POST['docs'] ) : array() as $k ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- 下一行逐筆檢查格式
			$k = (string) $k;
			if ( preg_match( '/^[A-Za-z0-9][A-Za-z0-9:_\-]{1,63}$/', $k ) ) {
				$keys[] = $k;
			}
		}
		if ( ! $keys ) {
			set_transient( self::result_key(), array( 'error' => array( '沒有勾選任何法規。要放棄這批更新請按「全部捨棄」。' ) ), 10 * MINUTE_IN_SECONDS );
			self::back();
		}
		$r = Staging::apply( $keys );
		set_transient( self::result_key(), array( 'applied' => $r ), 10 * MINUTE_IN_SECONDS );
		self::back();
	}

	public static function handle_discard_pending() {
		if ( ! current_user_can( Capabilities::MANAGE ) ) {
			wp_die( '權限不足。' );
		}
		check_admin_referer( 'ur_laws_discard_pending' );
		Staging::discard();
		set_transient( self::result_key(), array( 'notice' => '已捨棄全部待確認的資料包。網站上仍是舊版的法規，下次每週更新會再送來。' ), 10 * MINUTE_IN_SECONDS );
		self::back();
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

			<h2 id="pending">待確認的更新</h2>
			<?php self::render_pending(); ?>

			<h2>上傳資料包</h2>
			<p class="description">
				平常由 GitHub Actions 每週自動上傳，送來後先放在上面「待確認的更新」，確認才寫入。這裡是手動備用，上傳後直接處理。資料包由 <code>tools/bin/ur-laws build</code> 產生。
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
		if ( ! empty( $r['applied'] ) ) {
			$a       = $r['applied'];
			$changed = 0;
			$total   = 0;
			foreach ( $a['reports'] as $rep ) {
				$total   += (int) $rep['docs_total'];
				$changed += (int) $rep['docs_changed'];
			}
			if ( $a['errors'] ) {
				echo '<div class="notice notice-error inline"><p><strong>有資料包匯入失敗，那幾份沒有寫入、仍留在待確認：</strong></p><ul class="ur-laws-list">';
				foreach ( $a['errors'] as $e ) {
					echo '<li>' . esc_html( $e ) . '</li>';
				}
				echo '</ul></div>';
			}
			if ( $a['reports'] ) {
				echo '<div class="notice notice-success inline"><p><strong>已確認匯入</strong>：' . esc_html( (string) $total ) . ' 部，其中 ' . esc_html( (string) $changed ) . ' 部有變動。</p>';
				echo '<ul class="ur-laws-list">';
				foreach ( $a['reports'] as $rep ) {
					foreach ( array_merge( (array) $rep['changes'], (array) $rep['warnings'] ) as $c ) {
						echo '<li>' . esc_html( $c ) . '</li>';
					}
				}
				echo '</ul></div>';
			}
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

	private static function render_pending() {
		$pending = Staging::all();
		if ( ! $pending ) {
			echo '<p class="description">目前沒有待確認的更新。GitHub Actions 每週六送來的法規資料會先放在這裡，看過、勾選後按「確認匯入」才寫入。</p>';
			return;
		}
		// 同一部法規出現在多份時，以最新收到的為準（跟 Staging::pick_sources 一致）
		$latest = array();
		foreach ( $pending as $p ) {
			foreach ( (array) $p['docs'] as $d ) {
				$latest[ $d['key'] ] = array( 'doc' => $d, 'pkg' => $p );
			}
		}
		$titles = self::current_titles( array_keys( $latest ) );
		$level  = array( 'law' => '法律', 'order' => '命令' );
		?>
		<p class="description">
			每週法規更新送來 <?php echo esc_html( (string) count( $latest ) ); ?> 部法規的資料（<?php echo esc_html( (string) count( $pending ) ); ?> 份資料包，最新一份收到於
			<?php echo esc_html( get_date_from_gmt( end( $pending )['received_at'], 'Y-m-d H:i' ) ); ?>）。下面是收到時試算的結果，<strong>還沒寫入</strong>。
			勾選要的法規後按「確認匯入」；沒勾的網站上維持舊版，下次每週更新會再送來。不想再收到的法規，請到「設定 → 收錄」取消勾選。
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="ur-laws-pending-form">
			<input type="hidden" name="action" value="ur_laws_apply_pending">
			<?php wp_nonce_field( 'ur_laws_apply_pending' ); ?>
			<p>
				<button type="button" class="button-link" onclick="document.querySelectorAll('#ur-laws-pending-form input[name=&quot;docs[]&quot;]').forEach(function(c){c.checked=true;});">全選</button>
				／
				<button type="button" class="button-link" onclick="document.querySelectorAll('#ur-laws-pending-form input[name=&quot;docs[]&quot;]').forEach(function(c){c.checked=false;});">全不選</button>
			</p>
			<table class="widefat striped">
				<thead><tr><th style="width:2em"></th><th>法規</th><th>帶來的版本</th><th>確認匯入後會發生的事</th></tr></thead>
				<tbody>
				<?php foreach ( $latest as $key => $x ) : ?>
					<?php
					$d     = $x['doc'];
					$title = '' !== $d['title'] ? $d['title'] : ( isset( $titles[ $key ] ) ? $titles[ $key ] : '' );
					$label = $d['versions_only'] ? '補歷史版本' : ( isset( $level[ $d['level'] ] ) ? $level[ $d['level'] ] : $d['level'] );
					?>
					<tr>
						<td><input type="checkbox" name="docs[]" value="<?php echo esc_attr( $key ); ?>" id="ur-laws-doc-<?php echo esc_attr( $key ); ?>" <?php checked( (bool) $d['changes'] ); ?>></td>
						<td><label for="ur-laws-doc-<?php echo esc_attr( $key ); ?>"><strong><?php echo esc_html( $title ? $title : $key ); ?></strong></label><br><code><?php echo esc_html( $key ); ?></code> <?php echo esc_html( $label ); ?></td>
						<td><?php echo esc_html( implode( '、', $d['versions'] ) ); ?></td>
						<td>
							<?php if ( $d['changes'] ) : ?>
								<ul class="ur-laws-list"><?php foreach ( $d['changes'] as $c ) : ?><li><?php echo esc_html( $c ); ?></li><?php endforeach; ?></ul>
								<?php if ( $d['more'] ) : ?><p class="description">另有 <?php echo esc_html( (string) $d['more'] ); ?> 項。</p><?php endif; ?>
							<?php else : ?>
								<span class="description">沒有變動（網站上已是相同內容）</span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php
			$warnings = array();
			foreach ( $pending as $p ) {
				$warnings = array_merge( $warnings, (array) $p['warnings'] );
			}
			$warnings = array_unique( $warnings );
			?>
			<?php if ( $warnings ) : ?>
				<p>試算時的提醒：</p>
				<ul class="ur-laws-list"><?php foreach ( $warnings as $w ) : ?><li><?php echo esc_html( $w ); ?></li><?php endforeach; ?></ul>
			<?php endif; ?>
			<p class="description">預設勾選有變動的法規。匯入不會覆寫人工核對過的日期。</p>
			<?php submit_button( '確認匯入勾選的法規', 'primary', 'submit', false, array( 'onclick' => "return confirm('確定要匯入勾選的法規嗎？');" ) ); ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px" onsubmit="return confirm('確定捨棄全部待確認的資料包？網站上會維持舊版，下次每週更新會再送來。');">
			<input type="hidden" name="action" value="ur_laws_discard_pending">
			<?php wp_nonce_field( 'ur_laws_discard_pending' ); ?>
			<button type="submit" class="button button-link-delete">全部捨棄</button>
		</form>
		<?php
	}

	/**
	 * 網站上現有的法規名稱（只補版本的資料包沒有名稱時用）。
	 *
	 * @param string[] $keys
	 * @return array<string, string>
	 */
	private static function current_titles( array $keys ) {
		global $wpdb;
		if ( ! $keys ) {
			return array();
		}
		$t     = Schema::table( 'doc' );
		$place = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT doc_key, title FROM {$t} WHERE doc_key IN ($place)", $keys ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r->doc_key ] = $r->title;
		}
		return $out;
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
