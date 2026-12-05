<?php
/**
 * 設定頁的「使用說明」分頁：前台網址、建立頁面步驟、短代碼（可一鍵複製）、法規代碼對照、短網址、API。
 *
 * @package UrLaws
 */

namespace UrLaws\Admin;

use UrLaws\Front\Router;
use UrLaws\Model\Laws;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UsageHelp {

	/**
	 * 短代碼：代碼、說明、可用屬性。
	 */
	const SHORTCODES = array(
		array(
			'code'  => '[ur_laws_page]',
			'title' => '完整「都更法規」頁（建議）',
			'desc'  => '說明文字、搜尋框（結果直接顯示在同一頁，附條文摘要）、法規清單（每部附最新修正日期與條數）、資料來源與收錄範圍說明。',
			'attrs' => array(
				'title="都更法規"'            => '在最上方加標題（頁面本身已有標題時不用加）',
				'intro="……"'                 => '改掉說明文字；intro="" 不顯示',
				'level="law"'                 => '只列法律；level="order" 只列命令',
				'abolished="no"'              => '不列已廢止的法規',
				'notes="no"'                  => '不顯示資料來源與收錄範圍說明',
			),
		),
		array(
			'code'  => "[ur_laws_page]\n<h3>條文看不懂？先讀白話整理</h3>\n<ul>\n<li><a href=\"/你的文章網址/\">都更同意比例怎麼算？</a></li>\n</ul>\n[/ur_laws_page]",
			'title' => '完整「都更法規」頁＋延伸閱讀',
			'desc'  => '夾在 [ur_laws_page] 與 [/ur_laws_page] 中間的內容，會顯示在頁面最下方，適合放白話文章的連結。',
			'attrs' => array(),
		),
		array(
			'code'  => '[ur_laws_list]',
			'title' => '法規清單',
			'desc'  => '只有搜尋框與法規清單（搜尋結果會開到法規搜尋頁）。適合放在側欄或其他頁面的一部分。',
			'attrs' => array(
				'level="law"'    => '只列法律；level="order" 只列命令',
				'search="no"'    => '不顯示搜尋框',
				'abolished="no"' => '不列已廢止的法規',
			),
		),
		array(
			'code'  => '[ur_laws_doc key="D0070008"]',
			'title' => '一部法規的全文',
			'desc'  => '現行全文，附章節目錄；每一條都連到條文頁。key 是法規代碼，見下方「法規代碼」。',
			'attrs' => array(
				'key="D0070008"' => '（必填）法規代碼',
				'toc="no"'       => '不顯示章節目錄',
			),
		),
		array(
			'code'  => '[ur_laws_article key="D0070008" no="65"]',
			'title' => '引用一條條文',
			'desc'  => '在文章裡引用一條現行條文，附施行日與連結。寫都更文章時引用法條用。',
			'attrs' => array(
				'key="D0070008"'    => '（必填）法規代碼',
				'no="65"'           => '（必填）條號，例如 65、22-1',
				'date="2018-01-01"' => '引用那一天適用的條文（舊案用）',
			),
		),
		array(
			'code'  => '[ur_laws_search]',
			'title' => '只有搜尋框',
			'desc'  => '放一個搜尋框，搜尋結果開到法規搜尋頁。',
			'attrs' => array(),
		),
	);

	public static function render() {
		$base = Router::url();
		?>
		<div class="ur-laws-help">

			<h2>一、外掛自動產生的頁面（不用另外建立）</h2>
			<p>這些頁面由外掛自動產生，<strong>不會出現在「頁面」清單裡</strong>，但網址可以直接開、可以加到選單：</p>
			<table class="widefat striped">
				<thead><tr><th>網址</th><th>內容</th></tr></thead>
				<tbody>
					<tr><td><a href="<?php echo esc_url( $base ); ?>" target="_blank"><?php echo esc_html( $base ); ?></a></td><td>法規列表與搜尋</td></tr>
					<tr><td><a href="<?php echo esc_url( Router::doc_url( 'D0070008' ) ); ?>" target="_blank"><?php echo esc_html( Router::doc_url( 'D0070008' ) ); ?></a></td><td>一部法規的全文（歷次版本、查某日期適用的條文）</td></tr>
					<tr><td><a href="<?php echo esc_url( Router::article_url( 'D0070008', '65' ) ); ?>" target="_blank"><?php echo esc_html( Router::article_url( 'D0070008', '65' ) ); ?></a></td><td>單一條文（本條沿革、依本條訂定的法規、解釋函）</td></tr>
					<tr><td><?php echo esc_html( Router::doc_url( 'D0070008' ) . '?date=2018-01-01' ); ?></td><td>那一天適用的版本</td></tr>
				</tbody>
			</table>
			<p class="description">網址開頭的「<?php echo esc_html( Router::base() ); ?>」可在「一般」分頁修改；改了以後舊網址會失效，建議一開始就決定好。</p>

			<h2>二、自己建立「都更法規」頁面</h2>
			<ol>
				<li>後台「頁面 → 新增頁面」，標題輸入「都更法規」。</li>
				<li>按「＋」新增區塊，搜尋「<strong>短代碼</strong>」（Shortcode），加入一個短代碼區塊。</li>
				<li>貼上下方的短代碼，例如 <code>[ur_laws_page]</code>，按「發布」。</li>
				<li>要放到選單：「外觀 → 選單」把這個頁面加進去。</li>
			</ol>
			<p class="description">用傳統編輯器的網站，直接把短代碼貼在內容裡即可。</p>

			<h2>三、短代碼</h2>
			<p>按「複製」後貼到頁面或文章的短代碼區塊裡。</p>
			<?php foreach ( self::SHORTCODES as $i => $sc ) : ?>
				<div class="ur-laws-help-card">
					<h3><?php echo esc_html( $sc['title'] ); ?></h3>
					<p><?php echo esc_html( $sc['desc'] ); ?></p>
					<div class="ur-laws-copy">
						<pre id="ur-laws-sc-<?php echo esc_attr( (string) $i ); ?>"><?php echo esc_html( $sc['code'] ); ?></pre>
						<button type="button" class="button" data-copy="ur-laws-sc-<?php echo esc_attr( (string) $i ); ?>">複製</button>
					</div>
					<?php if ( $sc['attrs'] ) : ?>
						<table class="ur-laws-attrs">
							<?php foreach ( $sc['attrs'] as $attr => $desc ) : ?>
								<tr><td><code><?php echo esc_html( $attr ); ?></code></td><td><?php echo esc_html( $desc ); ?></td></tr>
							<?php endforeach; ?>
						</table>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>

			<h2>四、法規代碼（給 key 屬性用）</h2>
			<?php $docs = Laws::docs(); ?>
			<?php if ( ! $docs ) : ?>
				<p>還沒有匯入法規。匯入後這裡會列出每部法規的代碼。</p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr><th>代碼</th><th>法規名稱</th><th>條數</th><th>全文頁</th></tr></thead>
					<tbody>
					<?php foreach ( $docs as $d ) : ?>
						<tr>
							<td><code><?php echo esc_html( $d->doc_key ); ?></code></td>
							<td><?php echo esc_html( $d->title ); ?><?php echo 'active' !== $d->status ? ' <span class="ur-laws-badge muted">已廢止</span>' : ''; ?></td>
							<td><?php echo esc_html( (string) (int) $d->articles ); ?></td>
							<td><a href="<?php echo esc_url( Router::doc_url( $d->doc_key ) ); ?>" target="_blank">開啟</a></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h2>五、好記的短網址</h2>
			<p>網站若有裝 <strong>Pretty Links</strong>：「Pretty Links → 新增」，目標網址填法規頁網址（例如 <code><?php echo esc_html( Router::doc_url( 'D0070008' ) ); ?></code>），短網址填 <code>ur-act</code>，就得到 <code><?php echo esc_html( home_url( '/ur-act' ) ); ?></code>。</p>

			<h2>六、給其他系統使用的 API</h2>
			<p>都更試算、AI 助理等可透過公開 API 查條文，例如 <code><?php echo esc_html( rest_url( 'ur-laws/v1/article/D0070008/65' ) ); ?></code>。完整說明見 GitHub repo 的 <code>docs/API說明.md</code>。可在「匯入與 API」分頁關閉公開 API。</p>
		</div>
		<script>
		document.querySelectorAll('.ur-laws-help [data-copy]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var text = document.getElementById(btn.getAttribute('data-copy')).textContent;
				var done = function () { var t = btn.textContent; btn.textContent = '已複製'; setTimeout(function () { btn.textContent = t; }, 1500); };
				if (navigator.clipboard && window.isSecureContext) {
					navigator.clipboard.writeText(text).then(done);
				} else {
					var ta = document.createElement('textarea'); ta.value = text; document.body.appendChild(ta); ta.select();
					try { document.execCommand('copy'); done(); } catch (e) {}
					document.body.removeChild(ta);
				}
			});
		});
		</script>
		<?php
	}
}
