<?php
/**
 * 後台「法規」：列表 → 單一法規（版本時間軸、狀態、母子法）→ 單一版本（條文、核對日期）。
 *
 * @package UrLaws
 */

namespace UrLaws\Admin;

use UrLaws\Edit\Editor;
use UrLaws\Model\Versions;
use UrLaws\Schema;
use UrLaws\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LawsPage {

	const LEVELS = array(
		'law'   => '法律',
		'order' => '命令',
	);

	const STATUS = array(
		'active'    => '現行',
		'abolished' => '已廢止',
		'revoked'   => '停止適用',
	);

	const START_STATUS = array(
		'reviewed'         => '已核對',
		'parsed'           => '推算',
		'promulgated_only' => '僅公布日',
		'unknown'          => '無法推算',
	);

	const BASIS = array(
		'history_explicit_date'     => '沿革寫明施行日期',
		'moj_effective_date'        => '法務部「生效日期」欄位',
		'history_from_promulgation' => '沿革「自公布（發布）日施行」→ 第三日',
		'article_from_promulgation' => '末條「自公布（發布）日施行」→ 第三日',
		'pre_standard_act'          => '中央法規標準法（59 年）前的版本，不套用第三日規則',
		'unknown'                   => '無法推算',
	);

	const REL_TYPES = array(
		'authorizes'  => '授權',
		'cites'       => '引用',
		'supplements' => '補充',
		'supersedes'  => '取代',
		'interprets'  => '解釋',
	);

	public static function render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- 只讀取篩選參數
		$key = isset( $_GET['doc'] ) ? sanitize_text_field( wp_unslash( $_GET['doc'] ) ) : '';
		$ver = isset( $_GET['v'] ) ? preg_replace( '/[^0-9]/', '', wp_unslash( $_GET['v'] ) ) : '';
		// phpcs:enable
		echo '<div class="wrap ur-laws">';
		$form = Actions::render_notice();
		if ( $key && $ver ) {
			self::render_version( $key, $ver, $form );
		} elseif ( $key ) {
			self::render_doc( $key, $form );
		} else {
			self::render_list();
		}
		echo '</div>';
	}

	// ─────────────────────────── 列表

	private static function render_list() {
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$level  = isset( $_GET['level'] ) ? sanitize_key( $_GET['level'] ) : '';
		$filter = isset( $_GET['filter'] ) ? sanitize_key( $_GET['filter'] ) : '';
		$q      = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
		// phpcs:enable
		$d     = Schema::table( 'doc' );
		$v     = Schema::table( 'version' );
		$f     = Schema::table( 'flag' );
		$where = array( "d.shape = 'statute'" );
		$args  = array();
		if ( isset( self::LEVELS[ $level ] ) ) {
			$where[] = 'd.level = %s';
			$args[]  = $level;
		}
		if ( '' !== $q ) {
			$where[] = '(d.title LIKE %s OR d.doc_key LIKE %s)';
			$args[]  = '%' . $wpdb->esc_like( $q ) . '%';
			$args[]  = '%' . $wpdb->esc_like( $q ) . '%';
		}
		if ( 'unreviewed' === $filter ) {
			$where[] = "cv.valid_from_status <> 'reviewed'";
		} elseif ( 'flagged' === $filter ) {
			$where[] = "EXISTS (SELECT 1 FROM {$f} ff WHERE ff.doc_id = d.id AND ff.status = 'open')";
		} elseif ( 'abolished' === $filter ) {
			$where[] = "d.status <> 'active'";
		}
		$sql = "SELECT d.*, cv.version_key, cv.valid_from_status, cv.valid_from, cv.valid_from_parsed,
				(SELECT COUNT(*) FROM {$v} vv WHERE vv.doc_id = d.id) AS versions,
				(SELECT COUNT(*) FROM {$f} ff WHERE ff.doc_id = d.id AND ff.status = 'open') AS flags
			FROM {$d} d LEFT JOIN {$v} cv ON cv.id = d.current_version_id
			WHERE " . implode( ' AND ', $where ) . ' ORDER BY d.level = %s DESC, d.status = %s DESC, d.doc_key';
		$args[] = 'law';
		$args[] = 'active';
		$rows   = $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$base   = Menu::url( '-laws' );
		?>
		<h1>法規</h1>
		<p class="description">條文來自匯入（法務部、臺北市法規查詢系統），後台唯讀。這裡核對公布日與施行日、設定狀態與關聯。</p>
		<form method="get" class="ur-laws-filter">
			<input type="hidden" name="page" value="ur-laws-laws">
			<select name="level"><option value="">全部位階</option>
				<?php foreach ( self::LEVELS as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $level, $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?>
			</select>
			<select name="filter">
				<option value="">全部</option>
				<option value="unreviewed" <?php selected( $filter, 'unreviewed' ); ?>>現行版施行日未核對</option>
				<option value="flagged" <?php selected( $filter, 'flagged' ); ?>>有待辦</option>
				<option value="abolished" <?php selected( $filter, 'abolished' ); ?>>已廢止／停止適用</option>
			</select>
			<input type="search" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="名稱或 pcode">
			<?php submit_button( '篩選', 'secondary', '', false ); ?>
		</form>
		<table class="widefat striped ur-laws-table">
			<thead><tr><th>pcode</th><th>名稱</th><th>位階</th><th>狀態</th><th>現行版</th><th>施行日</th><th>版本數</th><th>待辦</th></tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?><tr><td colspan="8">沒有符合的法規。</td></tr><?php endif; ?>
			<?php foreach ( $rows as $r ) : ?>
				<?php $url = add_query_arg( 'doc', $r->doc_key, $base ); ?>
				<tr>
					<td><code><?php echo esc_html( $r->doc_key ); ?></code></td>
					<td class="ur-laws-wrap"><a href="<?php echo esc_url( $url ); ?>"><strong><?php echo esc_html( $r->title ); ?></strong></a></td>
					<td><?php echo esc_html( isset( self::LEVELS[ $r->level ] ) ? self::LEVELS[ $r->level ] : $r->level ); ?></td>
					<td><?php self::status_badge( $r->status, $r->status_origin ); ?></td>
					<td><?php echo esc_html( $r->version_key ? self::ymd( $r->version_key ) : '—' ); ?></td>
					<td><?php self::date_cell( $r->valid_from_status, $r->valid_from, $r->valid_from_parsed ); ?></td>
					<td><?php echo esc_html( (string) $r->versions ); ?></td>
					<td><?php echo $r->flags ? '<span class="ur-laws-badge warn">' . esc_html( (string) $r->flags ) . '</span>' : '—'; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description">共 <?php echo esc_html( (string) count( $rows ) ); ?> 部。</p>
		<?php
	}

	// ─────────────────────────── 單一法規

	private static function render_doc( $key, array $form ) {
		global $wpdb;
		$d   = Schema::table( 'doc' );
		$doc = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$d} WHERE doc_key = %s", $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $doc || 'statute' !== $doc->shape ) {
			echo '<h1>法規</h1><p>找不到這部法規。</p>';
			return;
		}
		$versions = Versions::for_doc( $key );
		$back     = Menu::url( '-laws' );
		$here     = add_query_arg( 'doc', $key, $back );
		?>
		<p><a href="<?php echo esc_url( $back ); ?>">← 法規列表</a></p>
		<h1><?php echo esc_html( $doc->title ); ?> <code class="ur-laws-key"><?php echo esc_html( $doc->doc_key ); ?></code></h1>
		<p>
			<?php self::status_badge( $doc->status, $doc->status_origin ); ?>
			<?php echo esc_html( ( isset( self::LEVELS[ $doc->level ] ) ? self::LEVELS[ $doc->level ] : $doc->level ) . '・' . $doc->authority ); ?>・
			<a href="<?php echo esc_url( $doc->source_url ); ?>" target="_blank" rel="noopener">全國法規資料庫原文</a>
		</p>

		<h2>版本時間軸</h2>
		<p class="description">施行起日以「已核對」的值為準；未核對時用程式推算值，前台會標示「<?php echo esc_html( Settings::get( 'unreviewed_label' ) ); ?>」。迄日是下一版起日的前一天。</p>
		<table class="widefat striped ur-laws-table">
			<thead><tr><th>版本</th><th>來源</th><th>公布日</th><th>施行起日</th><th>迄日</th><th>條數</th><th>核對</th><th></th></tr></thead>
			<tbody>
			<?php foreach ( array_reverse( $versions ) as $v ) : ?>
				<?php
				$is_current = (int) $v->id === (int) $doc->current_version_id;
				$articles   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Schema::table( 'node' ) . " WHERE version_id = %d AND type = 'article'", $v->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				?>
				<tr class="<?php echo $is_current ? 'ur-laws-current' : ''; ?>">
					<td><strong><?php echo esc_html( self::ymd( $v->version_key ) ); ?></strong><?php echo $is_current ? ' <span class="ur-laws-badge ok">現行</span>' : ''; ?></td>
					<td><?php echo esc_html( 'moj' === $v->source_system ? '法務部' : ( 'taipei' === $v->source_system ? '臺北市系統' : $v->source_system ) ); ?></td>
					<td><?php echo esc_html( $v->promulgated ? $v->promulgated : ( $v->promulgated_parsed ? $v->promulgated_parsed . '（推算）' : '—' ) ); ?></td>
					<td><?php self::date_cell( $v->valid_from_status, $v->valid_from, $v->valid_from_parsed, $v->start ); ?></td>
					<td><?php echo esc_html( $v->valid_to ? $v->valid_to : ( $is_current ? '（現行）' : '—' ) ); ?></td>
					<td><?php echo esc_html( (string) $articles ); ?></td>
					<td><?php echo 'reviewed' === $v->valid_from_status ? '<span class="ur-laws-badge ok">已核對</span>' : '<span class="ur-laws-badge warn">待核對</span>'; ?></td>
					<td><a class="button button-small" href="<?php echo esc_url( add_query_arg( 'v', $v->version_key, $here ) ); ?>">條文／核對</a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $versions && $versions[0]->start ) : ?>
			<p class="description">最早收錄的版本自 <?php echo esc_html( $versions[0]->start ); ?> 起；更早的期間前台顯示「此期間版本未收錄」。</p>
		<?php endif; ?>

		<h2>狀態</h2>
		<?php Actions::form_open( 'ur_laws_doc_status', $here, 'class="ur-laws-inline-form"' ); ?>
			<input type="hidden" name="doc_id" value="<?php echo esc_attr( (string) $doc->id ); ?>">
			<select name="status">
				<?php foreach ( self::STATUS as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $doc->status, $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?>
				<option value="auto">交回匯入決定</option>
			</select>
			<input type="text" name="status_note" class="regular-text" value="<?php echo esc_attr( (string) $doc->status_note ); ?>" placeholder="說明（例如廢止令文號）">
			<?php submit_button( '更新狀態', 'secondary', '', false ); ?>
			<p class="description">目前狀態由<?php echo 'manual' === $doc->status_origin ? '<strong>人工設定</strong>，匯入不會覆寫' : '匯入（法務部廢止註記）決定'; ?>。</p>
		</form>

		<?php self::render_relations( $doc, $here, $form ); ?>
		<?php
	}

	private static function render_relations( $doc, $here, array $form ) {
		global $wpdb;
		$r    = Schema::table( 'relation' );
		$d    = Schema::table( 'doc' );
		$v    = Schema::table( 'version' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.*, f.doc_key AS from_key, f.title AS from_title, t.doc_key AS to_key, t.title AS to_title, tv.version_key AS to_vk
				 FROM {$r} r JOIN {$d} f ON f.id = r.from_doc_id JOIN {$d} t ON t.id = r.to_doc_id LEFT JOIN {$v} tv ON tv.id = r.to_version_id
				 WHERE r.from_doc_id = %d OR r.to_doc_id = %d ORDER BY r.rel_type, r.from_no + 0, r.id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doc->id,
				$doc->id
			)
		);
		?>
		<h2>關聯</h2>
		<table class="widefat striped ur-laws-table">
			<thead><tr><th>類型</th><th>主動方</th><th></th><th>被動方</th><th>說明</th><th>來源</th><th></th></tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?><tr><td colspan="7">沒有關聯。</td></tr><?php endif; ?>
			<?php foreach ( $rows as $x ) : ?>
				<tr>
					<td><?php echo esc_html( isset( self::REL_TYPES[ $x->rel_type ] ) ? self::REL_TYPES[ $x->rel_type ] : $x->rel_type ); ?></td>
					<td class="ur-laws-wrap"><?php self::ref_link( $x->from_key, $x->from_title, $x->from_no ); ?></td>
					<td>→</td>
					<td class="ur-laws-wrap"><?php self::ref_link( $x->to_key, $x->to_title, $x->to_no, $x->to_vk ); ?></td>
					<td><?php echo esc_html( $x->note ); ?></td>
					<td><?php echo 'manual' === $x->origin ? '人工' : '自動'; ?></td>
					<td>
						<?php if ( 'manual' === $x->origin && 'interprets' !== $x->rel_type ) : ?>
							<?php Actions::form_open( 'ur_laws_delete_relation', $here, 'onsubmit="return confirm(\'確定刪除這筆關聯？\');"' ); ?>
								<input type="hidden" name="relation_id" value="<?php echo esc_attr( (string) $x->id ); ?>">
								<button class="button-link button-link-delete">刪除</button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<details class="ur-laws-details" <?php echo $form && isset( $form['action'] ) && 'ur_laws_add_relation' === $form['action'] ? 'open' : ''; ?>>
			<summary>新增人工關聯</summary>
			<?php Actions::form_open( 'ur_laws_add_relation', $here ); ?>
				<p>
					<select name="rel_type">
						<?php foreach ( array( 'authorizes', 'cites', 'supplements', 'supersedes' ) as $k ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( isset( $form['rel_type'] ) ? $form['rel_type'] : '', $k ); ?>><?php echo esc_html( self::REL_TYPES[ $k ] ); ?></option>
						<?php endforeach; ?>
					</select>
					<input type="text" name="from" placeholder="主動方，例：D0070008#65" value="<?php echo esc_attr( isset( $form['from'] ) ? $form['from'] : '' ); ?>">
					→
					<input type="text" name="to" placeholder="被動方，例：<?php echo esc_attr( $doc->doc_key ); ?>" value="<?php echo esc_attr( isset( $form['to'] ) ? $form['to'] : $doc->doc_key ); ?>">
					<input type="text" name="note" placeholder="說明（選填）" value="<?php echo esc_attr( isset( $form['note'] ) ? $form['note'] : '' ); ?>">
					<?php submit_button( '新增', 'secondary', '', false ); ?>
				</p>
				<p class="description">寫法：<code>pcode</code>（整部）、<code>pcode#條號</code>、<code>pcode#條號@版本日期</code>。方向：母法授權子法、新規定取代舊規定、地方規定補充中央規定。解釋關係請到「解釋函」設定。</p>
			</form>
		</details>
		<?php
	}

	// ─────────────────────────── 單一版本

	private static function render_version( $key, $vk, array $form ) {
		global $wpdb;
		$d   = Schema::table( 'doc' );
		$vt  = Schema::table( 'version' );
		$doc = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$d} WHERE doc_key = %s", $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$v   = $doc ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$vt} WHERE doc_id = %d AND version_key = %s", $doc->id, $vk ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $v ) {
			echo '<h1>版本</h1><p>找不到這個版本。</p>';
			return;
		}
		$raw   = json_decode( (string) $v->raw, true );
		$raw   = is_array( $raw ) ? $raw : array();
		$nodes = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'node' ) . ' WHERE version_id = %d ORDER BY seq', $v->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$here  = Menu::url( '-laws', array( 'doc' => $key, 'v' => $vk ) );
		$ae    = Editor::article_effective_map( (int) $v->id );
		$basis = isset( $raw['valid_from_basis'] ) ? $raw['valid_from_basis'] : 'unknown';
		$base  = preg_replace( '/\+partial$/', '', $basis );
		$val   = function ( $field, $fallback ) use ( $form ) {
			return isset( $form[ $field ] ) ? $form[ $field ] : $fallback;
		};
		?>
		<p><a href="<?php echo esc_url( Menu::url( '-laws', array( 'doc' => $key ) ) ); ?>">← <?php echo esc_html( $doc->title ); ?></a></p>
		<h1><?php echo esc_html( $v->title ? $v->title : $doc->title ); ?>　<?php echo esc_html( self::ymd( $vk ) ); ?> 版</h1>

		<div class="ur-laws-columns">
			<div class="ur-laws-col-main">
				<h2>核對日期</h2>
				<table class="widefat ur-laws-kv">
					<tr><th>程式推算的公布日</th><td><?php echo esc_html( $v->promulgated_parsed ? $v->promulgated_parsed : '—' ); ?>（可信度：<?php echo esc_html( $v->promulgated_confidence ? $v->promulgated_confidence : '—' ); ?>）</td></tr>
					<tr><th>程式推算的施行日</th><td><?php echo esc_html( $v->valid_from_parsed ? $v->valid_from_parsed : '無法推算' ); ?></td></tr>
					<tr><th>推算依據</th><td><?php echo esc_html( isset( self::BASIS[ $base ] ) ? self::BASIS[ $base ] : $basis ); ?><?php echo ! empty( $raw['partial'] ) ? '　<span class="ur-laws-badge warn">分別施行</span>' : ''; ?></td></tr>
					<?php if ( ! empty( $raw['history_entry'] ) || ! empty( $raw['histories'] ) ) : ?>
						<tr><th>沿革</th><td class="ur-laws-pre"><?php echo esc_html( ! empty( $raw['history_entry'] ) ? $raw['history_entry'] : self::last_history( $raw['histories'] ) ); ?></td></tr>
					<?php endif; ?>
					<?php if ( ! empty( $raw['effective_note'] ) ) : ?>
						<tr><th>法務部「生效內容」</th><td class="ur-laws-pre"><?php echo esc_html( $raw['effective_note'] ); ?></td></tr>
					<?php endif; ?>
					<?php if ( 'reviewed' === $v->valid_from_status ) : ?>
						<?php $who = $v->reviewed_by ? get_userdata( (int) $v->reviewed_by ) : null; ?>
						<tr><th>核對者</th><td><?php echo esc_html( ( $who ? $who->display_name : '—' ) . '，' . get_date_from_gmt( $v->reviewed_at, 'Y-m-d H:i' ) ); ?></td></tr>
					<?php endif; ?>
				</table>

				<?php Actions::form_open( 'ur_laws_review_version', $here, 'class="ur-laws-review"' ); ?>
					<input type="hidden" name="version_id" value="<?php echo esc_attr( (string) $v->id ); ?>">
					<p><label>公布（發布）日<br><input type="date" name="promulgated" value="<?php echo esc_attr( $val( 'promulgated', $v->promulgated ? $v->promulgated : $v->promulgated_parsed ) ); ?>"></label></p>
					<p><label>施行日（必填）<br><input type="date" name="valid_from" required value="<?php echo esc_attr( $val( 'valid_from', $v->valid_from ? $v->valid_from : $v->valid_from_parsed ) ); ?>"></label></p>
					<p><label>施行說明（前台顯示，選填）<br><textarea name="effective_note" rows="2" class="large-text"><?php echo esc_textarea( $val( 'effective_note', (string) $v->effective_note ) ); ?></textarea></label></p>
					<p><label>分別施行的條文（一行一條，「條號=日期」，例如 <code>28=2026-06-30</code>；其餘條文用上面的施行日）<br>
						<textarea name="article_effective" rows="3" class="large-text code"><?php echo esc_textarea( $val( 'article_effective', implode( "\n", array_map( function ( $no, $d ) { return "{$no}={$d}"; }, array_keys( $ae ), $ae ) ) ) ); ?></textarea></label></p>
					<p class="description">「自公布（發布）日施行」依中央法規標準法第 13 條，自公布日起算至第三日起生效。請對照沿革與官方原文確認。</p>
					<?php submit_button( 'reviewed' === $v->valid_from_status ? '更新核對' : '確認並標為已核對', 'primary', '', false ); ?>
				</form>
				<?php if ( 'reviewed' === $v->valid_from_status ) : ?>
					<?php Actions::form_open( 'ur_laws_unreview_version', $here, 'class="ur-laws-inline-form" onsubmit="return confirm(\'確定取消核對？前台會改回「未經核對」。\');"' ); ?>
						<input type="hidden" name="version_id" value="<?php echo esc_attr( (string) $v->id ); ?>">
						<button class="button-link button-link-delete">取消核對</button>
					</form>
				<?php endif; ?>
				<p>
					<?php if ( 'moj' === $v->source_system ) : ?>
						<a href="<?php echo esc_url( $doc->source_url ); ?>" target="_blank" rel="noopener">全國法規資料庫原文 ↗</a>
					<?php elseif ( ! empty( $raw['url'] ) ) : ?>
						<a href="<?php echo esc_url( $raw['url'] ); ?>" target="_blank" rel="noopener">臺北市法規查詢系統原文 ↗</a>
					<?php endif; ?>
				</p>
			</div>

			<div class="ur-laws-col-side">
				<h2>條文（<?php echo esc_html( (string) count( array_filter( $nodes, function ( $n ) { return 'article' === $n->type; } ) ) ); ?> 條，唯讀）</h2>
				<div class="ur-laws-articles">
				<?php foreach ( $nodes as $n ) : ?>
					<?php if ( 'heading' === $n->type ) : ?>
						<h3 class="ur-laws-h<?php echo esc_attr( (string) (int) $n->heading_level ); ?>"><?php echo esc_html( $n->content ); ?></h3>
					<?php else : ?>
						<div class="ur-laws-article<?php echo $n->deleted ? ' deleted' : ''; ?>" id="a-<?php echo esc_attr( (string) $n->no ); ?>">
							<div class="no"><?php echo esc_html( $n->no_raw ? $n->no_raw : $n->no ); ?><?php echo $n->effective_from ? '<br><small>自 ' . esc_html( $n->effective_from ) . ' 施行</small>' : ''; ?></div>
							<div class="text"><?php echo nl2br( esc_html( $n->content ) ); ?></div>
						</div>
					<?php endif; ?>
				<?php endforeach; ?>
				</div>
			</div>
		</div>
		<?php
	}

	// ─────────────────────────── 小工具

	public static function ymd( $vk ) {
		return preg_match( '/^(\d{4})(\d{2})(\d{2})$/', (string) $vk, $m ) ? "{$m[1]}-{$m[2]}-{$m[3]}" : (string) $vk;
	}

	private static function last_history( $histories ) {
		$entries = \UrLaws\Support\MojHistory::entries( $histories );
		return $entries ? $entries[ count( $entries ) - 1 ]['text'] : '';
	}

	private static function status_badge( $status, $origin ) {
		$class = 'active' === $status ? 'ok' : 'muted';
		echo '<span class="ur-laws-badge ' . esc_attr( $class ) . '">' . esc_html( isset( self::STATUS[ $status ] ) ? self::STATUS[ $status ] : $status ) . '</span>';
		if ( 'manual' === $origin ) {
			echo ' <small>（人工）</small>';
		}
	}

	private static function date_cell( $status, $reviewed, $parsed, $start = null ) {
		if ( 'reviewed' === $status && $reviewed ) {
			echo esc_html( $reviewed );
			return;
		}
		$show = $parsed ? $parsed : $start;
		echo $show ? esc_html( $show ) . ' <small class="ur-laws-muted">（' . esc_html( $parsed ? '推算' : '僅公布日' ) . '）</small>' : '<span class="ur-laws-muted">無法推算</span>';
	}

	private static function ref_link( $key, $title, $no = null, $vk = null ) {
		$url = Menu::url( '-laws', array( 'doc' => $key ) );
		if ( 0 === strpos( (string) $key, 'int-' ) ) {
			$url = Menu::url( '-interpretations', array( 'key' => $key ) );
		}
		echo '<a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>';
		if ( $no ) {
			echo ' 第 ' . esc_html( $no ) . ' 條';
		}
		if ( $vk ) {
			echo ' <small>（' . esc_html( self::ymd( $vk ) ) . ' 版）</small>';
		}
	}
}
