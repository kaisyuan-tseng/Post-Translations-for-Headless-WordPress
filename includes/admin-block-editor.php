<?php
/**
 * Post Translations — 后台区块编辑器的语言面板
 *
 * @package PostTranslations
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 语言面板底部的站点提示，默认空。
 *
 * 保存译文之后前端要不要做点什么，取决于站点形态：服务端渲染不用、静态生成
 * 要重新构建、有页面缓存要清缓存。插件不替站点断言，只留这个注入点 ——
 * 例如：add_filter( 'posttrans_panel_hint', fn() => '本站为静态前端，保存后需重新构建。' );
 *
 * @return string
 */
function posttrans_panel_hint() {
	return (string) apply_filters( 'posttrans_panel_hint', '' );
}


/**
 * 区块编辑器侧边栏面板 + 全屏弹窗：在编辑器里直接编辑这篇的译文。
 * 列表快速编辑里的语言入口打开的是整篇译文编辑页。
 */
add_action(
	'enqueue_block_editor_assets',
	static function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->post_type ) {
			return;
		}
		wp_enqueue_script(
			'posttrans-editor',
			POSTTRANS_URL . 'assets/editor.js',
			array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-i18n', 'wp-block-editor', 'wp-dom-ready' ),
			posttrans_asset_ver( 'assets/editor.js' ),
			true
		);
		wp_set_script_translations( 'posttrans-editor', 'post-translations', POSTTRANS_DIR . 'languages' );

		$langs = array();
		foreach ( posttrans_langs() as $code => $conf ) {
			$langs[] = array(
				'code'  => $code,
				'label' => $conf['label'],
				'short' => $conf['short'],
			);
		}

		/* 侧边栏和快速编辑共用同一套语言数据：已添加 + 可添加。 */
		$post_id = isset( $GLOBALS['post'] ) && $GLOBALS['post'] instanceof WP_Post ? (int) $GLOBALS['post']->ID : 0;
		$base    = posttrans_effective_base( $post_id );
		$quick   = $post_id ? posttrans_quick_edit_data( $post_id ) : array(
			'added'     => array(),
			'available' => array(),
		);

		/*
		 * 模式条要说清「这是哪一篇的语言版本」：标题按纯文本交给前端，
		 * 先解实体再去标签，JS 里只负责转义一次。没有标题的文章（草稿、
		 * 只填了正文的稿子）退回 #ID —— 认不出是哪一篇，标识就等于没有。
		 */
		$post_title = '';
		if ( $post_id ) {
			$raw_title  = (string) get_post_field( 'post_title', $post_id, 'raw' );
			$post_title = trim( wp_strip_all_tags( html_entity_decode( $raw_title, ENT_QUOTES, 'UTF-8' ) ) );
			if ( '' === $post_title ) {
				$post_title = '#' . $post_id;
			}
		}

		/*
		 * open_lang：从列表页点某个语言的编辑入口进来时带着 ?posttrans_lang=xx，
		 * 前端据此直接弹出该语言的编辑框，少一次点击。
		 *
		 * requested：地址里点了语言、但这一篇并没有添加它。此时不能进入译文模式，
		 * 只把语言名交给前端提示一句，避免界面谎称在编辑译文。
		 */
		$langs_all = posttrans_langs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: picks the notice wording; saving verifies its own nonce.
		$requested = isset( $_GET['posttrans_lang'] ) ? sanitize_key( wp_unslash( $_GET['posttrans_lang'] ) ) : '';
		$open_lang = $post_id ? posttrans_editing_lang( $post_id ) : '';
		/* 地址里点的是原文语言时不算「缺译文」：那本来就是普通编辑 */
		$miss_lang = ( '' !== $requested && $requested !== $open_lang && $requested !== $base['code'] && isset( $langs_all[ $requested ] ) ) ? $requested : '';

		/*
		 * 译文模式里不该出现的面板：状态/可见性/别名/作者/讨论/回收站属于文章，
		 * 分类与标签是各语言共用的，都不属于「这一语言版本」。
		 */
		$lock_panels = array( 'post-status' );
		foreach ( get_object_taxonomies( 'post', 'objects' ) as $taxonomy ) {
			if ( ! empty( $taxonomy->show_in_rest ) ) {
				$lock_panels[] = 'taxonomy-panel-' . $taxonomy->name;
			}
		}

		wp_add_inline_script(
			'posttrans-editor',
			'window.posttransEditor = ' . wp_json_encode(
				array(
					'langs'        => $langs,
					'quick'        => $quick,
					'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
					'langsNonce'   => wp_create_nonce( 'posttrans_quick_langs' ),
					'base'         => $base['code'],
					'root'         => esc_url_raw( rest_url( 'post-translations/v1/' ) ),
					'panelHint'    => posttrans_panel_hint(),
					'openLang'     => $open_lang,
					'editLang'     => $open_lang,
					'editLabel'    => '' !== $open_lang ? $langs_all[ $open_lang ]['label'] : '',
					'editShort'    => '' !== $open_lang ? $langs_all[ $open_lang ]['short'] : '',
					'missingLang'  => $miss_lang,
					'missingLabel' => '' !== $miss_lang ? $langs_all[ $miss_lang ]['label'] : '',
					'postId'       => $post_id,
					'postTitle'    => $post_title,
					'originalUrl'  => $post_id ? (string) get_edit_post_link( $post_id, 'raw' ) : '',
					'editorBase'   => admin_url( 'admin.php?page=posttrans-editor' ),
					'lockPanels'   => $lock_panels,
				),
				POSTTRANS_JSON_FLAGS
			) . ';',
			'before'
		);
	}
);
