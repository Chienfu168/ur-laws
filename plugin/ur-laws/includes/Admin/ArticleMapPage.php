<?php
/**
 * 後台「條號對照」：全文修正（例如都更條例 108 年）後新舊條號的對應。
 *
 * 用途：舊條文頁連到新法對應條文；解釋舊條號的函釋，修法後能找到現行對應條文判斷是否過時。
 *
 * @package UrLaws
 */

namespace UrLaws\Admin;

use UrLaws\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ArticleMapPage {

	const TYPES = array(
		'same'    => '對應',
		'split'   => '一條拆成多條',
		'merge'   => '多條併成一條',
		'deleted' => '刪除',
		'added'   => '新增',
	);

	public static function render() {
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$key = isset( $_GET['doc'] ) ? sanitize_text_field( wp_unslash( $_GET['doc'] ) ) : '';
		$old = isset( $_GET['old'] ) ? (int) $_GET['old'] : 0;
		$new = isset( $_GET['new'] ) ? (int) $_GET['new'] : 0;
		// phpcs:enable
		$d    = Schema::table( 'doc' );
		$v    = Schema::table( 'version' );
		$m    = Schema::table( 'article_map' );
		$docs = $wpdb->get_results( "SELECT d.doc_key, d.title, COUNT(v.id) n FROM {$d} d JOIN {$v} v ON v.doc_id = d.id WHERE d.shape = 'statute' GROUP BY d.id HAVING n > 1 ORDER BY d.level = 'law' DESC, d.doc_key" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$existing = $wpdb->get_results( "SELECT d.doc_key, d.title, ov.id old_id, ov.version_key old_vk, nv.id new_id, nv.version_key new_vk, COUNT(*) n FROM {$m} am JOIN {$v} ov ON ov.id = am.old_version_id JOIN {$v} nv ON nv.id = am.new_version_id JOIN {$d} d ON d.id = ov.doc_id GROUP BY d.doc_key, d.title, ov.id, ov.version_key, nv.id, nv.version_key" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		?>
		<div class="wrap ur-laws">
			<h1>條號對照</h1>
			<?php $form = Actions::render_notice(); ?>
			<p class="description">只有全文修正（條號重編）才需要建立。一般修正條號不變，不用建。</p>

			<?php if ( $existing ) : ?>
				<h2>已建立的對照</h2>
				<ul>
				<?php foreach ( $existing as $e ) : ?>
					<li><a href="<?php echo esc_url( Menu::url( '-article-map', array( 'doc' => $e->doc_key, 'old' => $e->old_id, 'new' => $e->new_id ) ) ); ?>"><?php echo esc_html( "{$e->title}：" . LawsPage::ymd( $e->old_vk ) . ' 版 → ' . LawsPage::ymd( $e->new_vk ) . " 版（{$e->n} 筆）" ); ?></a></li>
				<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<h2>選擇版本</h2>
			<form method="get" class="ur-laws-filter">
				<input type="hidden" name="page" value="ur-laws-article-map">
				<select name="doc" onchange="this.form.submit()">
					<option value="">選擇法規（有兩版以上的）</option>
					<?php foreach ( $docs as $x ) : ?><option value="<?php echo esc_attr( $x->doc_key ); ?>" <?php selected( $key, $x->doc_key ); ?>><?php echo esc_html( "{$x->title}（{$x->n} 版）" ); ?></option><?php endforeach; ?>
				</select>
				<?php
				if ( $key ) :
					$versions = $wpdb->get_results( $wpdb->prepare( "SELECT v.id, v.version_key FROM {$v} v JOIN {$d} d ON d.id = v.doc_id WHERE d.doc_key = %s ORDER BY v.version_key", $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					?>
					舊版 <select name="old"><?php foreach ( $versions as $x ) : ?><option value="<?php echo esc_attr( (string) $x->id ); ?>" <?php selected( $old, (int) $x->id ); ?>><?php echo esc_html( LawsPage::ymd( $x->version_key ) ); ?></option><?php endforeach; ?></select>
					→ 新版 <select name="new"><?php foreach ( $versions as $x ) : ?><option value="<?php echo esc_attr( (string) $x->id ); ?>" <?php selected( $new, (int) $x->id ); ?>><?php echo esc_html( LawsPage::ymd( $x->version_key ) ); ?></option><?php endforeach; ?></select>
					<?php submit_button( '開啟', 'secondary', '', false ); ?>
				<?php endif; ?>
			</form>

			<?php
			if ( $key && $old && $new ) :
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT old_no, new_no, map_type FROM {$m} WHERE old_version_id = %d AND new_version_id = %d ORDER BY id", $old, $new ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$csv  = isset( $form['csv'] ) ? $form['csv'] : implode(
					"\n",
					array_map(
						function ( $r ) {
							return $r->old_no . ',' . $r->new_no . ',' . $r->map_type;
						},
						$rows
					)
				);
				$here = Menu::url( '-article-map', array( 'doc' => $key, 'old' => $old, 'new' => $new ) );
				?>
				<h2>對照內容（<?php echo esc_html( (string) count( $rows ) ); ?> 筆）</h2>
				<?php Actions::form_open( 'ur_laws_save_article_map', $here, 'enctype="multipart/form-data"' ); ?>
					<input type="hidden" name="old_version_id" value="<?php echo esc_attr( (string) $old ); ?>">
					<input type="hidden" name="new_version_id" value="<?php echo esc_attr( (string) $new ); ?>">
					<p>一行一筆：<code>舊條號,新條號,類型</code>。新條號空白＝刪除；舊條號空白＝新增；類型可省略。類型：<?php echo esc_html( implode( '、', array_map( function ( $k, $l ) { return "{$k}（{$l}）"; }, array_keys( self::TYPES ), self::TYPES ) ) ); ?>。</p>
					<textarea name="csv" rows="18" class="large-text code" placeholder="19,32&#10;19-1,33&#10;22,37,split&#10;22,38,split"><?php echo esc_textarea( $csv ); ?></textarea>
					<p>或上傳 CSV 檔（會取代上面的內容）：<input type="file" name="csv_file" accept=".csv,text/csv"></p>
					<p class="description">儲存會整批取代這兩版之間的對照，並檢查每個條號都真的存在於對應版本。修改前的內容可在「修改紀錄」還原。</p>
					<?php submit_button( '儲存對照' ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
