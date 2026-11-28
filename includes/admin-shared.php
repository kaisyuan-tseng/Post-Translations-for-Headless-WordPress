<?php
/**
 * Post Translations — 后台资源入队与未配置提示
 *
 * @package PostTranslations
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		/*
		 * 区块编辑器的译文模式：顶部标识与侧边栏徽标都在这份 admin.css 里。
		 * 只在真的进入译文模式时入队，普通编辑文章不加载。
		 */
		if ( 'post.php' === $hook ) {
			$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 只读，用来判定是否译文模式
			if ( $post_id && '' !== posttrans_editing_lang( $post_id ) ) {
				wp_enqueue_style(
					'posttrans-admin',
					POSTTRANS_URL . 'assets/admin.css',
					array(),
					posttrans_asset_ver( 'assets/admin.css' )
				);
			}
			return;
		}

		/* 单语言编辑页：可视化编辑器 + 媒体库弹窗 + 同一套选择器脚本 */
		if ( 'admin_page_posttrans-editor' === $hook ) {
			wp_enqueue_editor();
			wp_enqueue_media();
			wp_enqueue_script(
				'posttrans-admin',
				POSTTRANS_URL . 'assets/admin.js',
				array(),
				posttrans_asset_ver( 'assets/admin.js' ),
				true
			);
			wp_add_inline_script(
				'posttrans-admin',
				'window.posttransAdmin = ' . wp_json_encode( posttrans_admin_config(), POSTTRANS_JSON_FLAGS ) . ';',
				'before'
			);
			/* 整篇编辑页交互（字符计数 / 占位标签 / 提交同步），文案走 wp.i18n */
			wp_enqueue_script(
				'posttrans-editor-page',
				POSTTRANS_URL . 'assets/editor-page.js',
				array( 'wp-i18n' ),
				posttrans_asset_ver( 'assets/editor-page.js' ),
				true
			);
			wp_set_script_translations( 'posttrans-editor-page', 'post-translations', POSTTRANS_DIR . 'languages' );
			wp_enqueue_style(
				'posttrans-admin',
				POSTTRANS_URL . 'assets/admin.css',
				array(),
				posttrans_asset_ver( 'assets/admin.css' )
			);
			return;
		}
	}
);

/** admin.js 的运行时配置（媒体弹窗文案） */
function posttrans_admin_config() {
	return array(
		'mediaTitle' => __( 'Choose the featured image for this translation', 'post-translations' ),
		'mediaUse'   => __( 'Use as featured image', 'post-translations' ),
	);
}

/* 后台样式已外置到 assets/admin.css（快速编辑 + 整篇编辑页 + 封面），
   在 admin_enqueue_scripts 中按屏幕入队。 */

/* ====================================================== 未配置语言提示 */

add_action(
	'admin_notices',
	static function () {
		if ( posttrans_langs() ) {
			return;
		}
		?>
		<div class="notice notice-warning">
			<p>
				<strong>Post Translations</strong> —
				<?php
				printf(
					wp_kses(
						/* translators: %s: name of the filter, wrapped in <code> */
						__( 'no languages have been declared yet, so no translation UI is shown. Declare them through the %s filter, for example:', 'post-translations' ),
						array( 'code' => array() )
					),
					'<code>posttrans_languages</code>'
				);
				?>
			</p>
			<pre>add_filter( 'posttrans_languages', function ( $langs ) {
	$langs['fr'] = array(
		'label' => 'Français',   // shown in the admin
		'short' => 'FR',         // shown in the posts list column
	);
	return $langs;
} );</pre>
		</div>
		<?php
	}
);
