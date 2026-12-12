<?php
/**
 * 設定頁（分頁）。每個分頁各自送出，Settings::sanitize 只更新該分頁的欄位。
 *
 * @package UrLaws
 */

namespace UrLaws\Admin;

use UrLaws\Capabilities;
use UrLaws\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SettingsPage {

	const TABS = array(
		'usage'      => '使用說明',
		'general'    => '一般',
		'collection' => '收錄',
		'import'     => '匯入與 API',
		'alerts'     => '提醒與備份',
		'advanced'   => '進階',
	);

	public static function render() {
		if ( ! current_user_can( Capabilities::MANAGE ) ) {
			wp_die( esc_html__( '你沒有權限檢視這個頁面。', 'ur-laws' ) );
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'usage'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( self::TABS[ $tab ] ) ) {
			$tab = 'usage';
		}
		$s    = Settings::all();
		$name = Settings::OPTION;
		?>
		<div class="wrap ur-laws">
			<h1>設定</h1>
			<?php
			// 自訂的頂層選單頁不會自動顯示「設定已儲存」，要自己呼叫；不帶參數才會包含 WordPress 的成功訊息。
			settings_errors();
			?>

			<nav class="nav-tab-wrapper">
				<?php foreach ( self::TABS as $key => $label ) : ?>
					<a href="<?php echo esc_url( Menu::url( '-settings', array( 'tab' => $key ) ) ); ?>" class="nav-tab <?php echo $key === $tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php if ( 'usage' === $tab ) : ?>
				<?php UsageHelp::render(); ?>
			<?php else : ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'ur_laws_settings_group' ); ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[_tab]" value="<?php echo esc_attr( $tab ); ?>">
				<table class="form-table" role="presentation">
					<?php call_user_func( array( __CLASS__, 'tab_' . $tab ), $s, $name ); ?>
				</table>
				<?php submit_button( '儲存設定' ); ?>
			</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * 勾選畫面顯示的法規名稱：已匯入的用資料庫名稱，其餘用 Settings::KNOWN_NAMES。
	 *
	 * @param array $groups Settings::whitelist_groups() 的結果
	 * @return array<string, string>
	 */
	private static function doc_names( array $groups ) {
		global $wpdb;
		$names = Settings::KNOWN_NAMES;
		$codes = array();
		foreach ( $groups as $codes_in ) {
			$codes = array_merge( $codes, array_keys( $codes_in ) );
		}
		if ( $codes ) {
			$t     = \UrLaws\Schema::table( 'doc' );
			$place = implode( ',', array_fill( 0, count( $codes ), '%s' ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT doc_key, title FROM {$t} WHERE doc_key IN ($place)", $codes ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( (array) $rows as $r ) {
				$names[ $r->doc_key ] = $r->title;
			}
		}
		return $names;
	}

	private static function tab_general( $s, $name ) {
		self::text( $name, 'base_slug', '前台網址前綴', $s['base_slug'], '法規頁的網址會是 ' . home_url( '/' . $s['base_slug'] . '/D0070008/' ) . '。修改後會自動重建網址規則。' );
		self::text( $name, 'unreviewed_label', '未核對日期的顯示文字', $s['unreviewed_label'], '公布日、施行日還沒人工核對時，前台顯示這段文字，不顯示程式解析的日期。' );
		self::textarea( $name, 'disclaimer', '免責聲明', $s['disclaimer'], '顯示在每一頁。' );
		self::textarea( $name, 'attribution', '資料出處', $s['attribution'], '臺北市法規查詢系統的開放授權要求註明出處，請勿刪除。' );
	}

	private static function tab_collection( $s, $name ) {
		$wl     = (array) $s['whitelist'];
		$groups = Settings::whitelist_groups( $wl );
		$names  = self::doc_names( $groups );
		$extra  = isset( $groups['其他'] ) ? array_keys( $groups['其他'] ) : array();
		unset( $groups['其他'] );
		?>
		<tr>
			<th scope="row">收錄的法規</th>
			<td>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[whitelist_ui]" value="checkbox">
				<p class="description" style="margin-top:0">勾選要收錄、每週更新的法規。GitHub Actions 每週會從 <code>/wp-json/ur-laws/v1/whitelist</code> 讀這份清單，只送勾選而且有修正的法規；送來後先放在「匯入」頁等你確認。目前 <?php echo esc_html( (string) count( $wl ) ); ?> 部。</p>
				<?php foreach ( $groups as $g => $codes ) : ?>
					<fieldset class="ur-laws-wl-group" style="border:1px solid #dcdcde;padding:6px 10px;margin:8px 0">
						<legend><strong><?php echo esc_html( $g ); ?></strong>
							<button type="button" class="button-link" onclick="this.closest('fieldset').querySelectorAll('input[type=checkbox]').forEach(function(c){c.checked=true;});">全選</button>／<button type="button" class="button-link" onclick="this.closest('fieldset').querySelectorAll('input[type=checkbox]').forEach(function(c){c.checked=false;});">全不選</button>
						</legend>
						<?php foreach ( $codes as $code => $on ) : ?>
							<label style="display:inline-block;margin:2px 14px 2px 0"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[whitelist_pcodes][]" value="<?php echo esc_attr( $code ); ?>" <?php checked( $on ); ?>> <?php echo esc_html( isset( $names[ $code ] ) ? $names[ $code ] : $code ); ?> <code style="font-size:11px"><?php echo esc_html( $code ); ?></code></label>
						<?php endforeach; ?>
					</fieldset>
				<?php endforeach; ?>
				<details <?php echo $extra ? 'open' : ''; ?>>
					<summary>其他 pcode（不在上面清單的法規）</summary>
					<textarea name="<?php echo esc_attr( $name ); ?>[whitelist_extra]" rows="4" class="large-text code"><?php echo esc_textarea( Settings::whitelist_text( $extra ) ); ?></textarea>
					<p class="description">一行一個法務部 pcode（例如 D0070008），<code>#</code> 後面可寫註解。</p>
				</details>
			</td>
		</tr>
		<?php
		self::checkbox( $name, 'include_abolished', '收錄已廢止法規', $s['include_abolished'], '舊案與爭議案件仍會引用。前台會標示「已廢止」。' );
	}

	private static function tab_import( $s, $name ) {
		self::checkbox( $name, 'public_api', '開放公開查詢 API', $s['public_api'], '關閉後，只有登入且有權限的帳號能呼叫查詢 API（ur-calc、AI 助理若未登入會無法使用）。' );
		self::number( $name, 'max_bundle_mb', '資料包大小上限（MB）', $s['max_bundle_mb'], 1, 200, '也受主機 upload_max_filesize、post_max_size 限制。目前主機：upload_max_filesize = ' . ini_get( 'upload_max_filesize' ) . '，post_max_size = ' . ini_get( 'post_max_size' ) . '。' );
		$uploaders = get_users(
			array(
				'capability' => Capabilities::UPLOAD,
				'fields'     => array( 'display_name', 'user_login' ),
			)
		);
		?>
		<tr>
			<th scope="row">可上傳資料包的帳號</th>
			<td>
				<?php if ( $uploaders ) : ?>
					<ul>
					<?php foreach ( $uploaders as $u ) : ?>
						<li><?php echo esc_html( $u->display_name . '（' . $u->user_login . '）' ); ?></li>
					<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<p>（無）</p>
				<?php endif; ?>
				<p class="description">建議另建一個角色為「資料上傳（都更大全，給自動化帳號）」的帳號，在該帳號的個人資料頁產生「應用程式密碼」，放進 GitHub Secrets。不要用管理員帳號。</p>
			</td>
		</tr>
		<?php
	}

	private static function tab_alerts( $s, $name ) {
		self::number( $name, 'stale_days', '超過幾天沒匯入就提醒', $s['stale_days'], 1, 365, '法務部每週更新，建議 14 天。' );
		self::text( $name, 'alert_email', '提醒寄送的 Email', $s['alert_email'], '空白表示寄給網站管理員（' . get_option( 'admin_email' ) . '）。', 'email' );
		self::number( $name, 'backup_keep', '網站上保留幾份每日匯出', $s['backup_keep'], 1, 365, '完整備份由 GitHub Actions 每日拉到 repo。' );
	}

	private static function tab_advanced( $s, $name ) {
		$latest = \UrLaws\Updater::latest();
		self::checkbox( $name, 'check_updates', '從 GitHub 檢查新版本', $s['check_updates'], '每 12 小時查一次 GitHub Releases，有新版本時在「外掛」頁顯示更新，可一鍵更新。目前安裝 ' . UR_LAWS_VERSION . '；GitHub 最新 ' . ( $latest ? $latest['version'] : '（查不到，可能主機無法連線到 GitHub）' ) . '。' );
		self::checkbox( $name, 'delete_on_uninstall', '刪除外掛時同時刪除所有資料', $s['delete_on_uninstall'], '<strong>危險</strong>：勾選後在「外掛」頁刪除本外掛，會刪掉所有資料表（法規、版本、核對紀錄、解釋函、修改紀錄）與設定，無法復原。停用外掛不受影響。', true );
		self::checkbox( $name, 'debug_log', '除錯紀錄', $s['debug_log'], '把匯入細節寫進 PHP 錯誤紀錄。' );
	}

	// ── 欄位輸出 ──

	private static function text( $name, $key, $label, $value, $help = '', $type = 'text' ) {
		$id = 'ur-laws-' . $key;
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input type="<?php echo esc_attr( $type ); ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" class="regular-text">
				<?php if ( $help ) : ?><p class="description"><?php echo esc_html( $help ); ?></p><?php endif; ?>
			</td>
		</tr>
		<?php
	}

	private static function textarea( $name, $key, $label, $value, $help = '' ) {
		$id = 'ur-laws-' . $key;
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name . '[' . $key . ']' ); ?>" rows="3" class="large-text"><?php echo esc_textarea( (string) $value ); ?></textarea>
				<?php if ( $help ) : ?><p class="description"><?php echo esc_html( $help ); ?></p><?php endif; ?>
			</td>
		</tr>
		<?php
	}

	private static function number( $name, $key, $label, $value, $min, $max, $help = '' ) {
		$id = 'ur-laws-' . $key;
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input type="number" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" min="<?php echo esc_attr( (string) $min ); ?>" max="<?php echo esc_attr( (string) $max ); ?>" class="small-text">
				<?php if ( $help ) : ?><p class="description"><?php echo esc_html( $help ); ?></p><?php endif; ?>
			</td>
		</tr>
		<?php
	}

	private static function checkbox( $name, $key, $label, $value, $help = '', $help_is_html = false ) {
		$id = 'ur-laws-' . $key;
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td>
				<label for="<?php echo esc_attr( $id ); ?>">
					<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name . '[' . $key . ']' ); ?>" value="1" <?php checked( (int) $value, 1 ); ?>>
					啟用
				</label>
				<?php if ( $help ) : ?>
					<p class="description"><?php echo $help_is_html ? wp_kses( $help, array( 'strong' => array() ) ) : esc_html( $help ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}
}
