<?php
/**
 * 還沒實作的後台頁面，說明會在哪個里程碑完成。
 *
 * 每完成一頁就從 Menu 改指向正式的頁面類別，並刪掉這裡對應的項目。
 *
 * @package UrLaws
 */

namespace UrLaws\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PlaceholderPage {

	const PAGES = array(
		'laws'            => array( '法規', 'M4', '法規列表；每部法規的版本時間軸、公布日與施行日核對、分別施行條文、母子法關聯。條文唯讀（來自匯入）。' ),
		'review'          => array( '待辦', 'M4', '待核對日期、核對過期、函釋依據已修正、歷史版本不一致，一鍵跳到要處理的地方。' ),
		'interpretations' => array( '解釋函', 'M4', '解釋函列表與編輯：字號、日期、機關、主旨、說明、解釋條文（法規 → 版本 → 條號）、狀態、取代關係。' ),
		'article_map'     => array( '條號對照', 'M4', '全文修正的新舊條號對照，可上傳 CSV、逐列編輯。' ),
		'import'          => array( '匯入', 'M2', '手動上傳資料包（先試算差異再確認匯入）、匯入紀錄與錯誤訊息。' ),
	);

	public static function __callStatic( $name, $args ) {
		self::render( $name );
	}

	public static function render( $key ) {
		$p = isset( self::PAGES[ $key ] ) ? self::PAGES[ $key ] : array( '頁面', '', '' );
		?>
		<div class="wrap ur-laws">
			<h1><?php echo esc_html( $p[0] ); ?></h1>
			<div class="notice notice-info inline">
				<p><strong>尚未完成</strong>：預計在里程碑 <?php echo esc_html( $p[1] ); ?> 實作。</p>
				<p><?php echo esc_html( $p[2] ); ?></p>
			</div>
		</div>
		<?php
	}
}
