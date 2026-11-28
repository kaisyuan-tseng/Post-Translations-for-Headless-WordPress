<?php
/**
 * Post Translations — 后台列表快速编辑与语言增删
 *
 * @package PostTranslations
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 快速编辑面板的数据：原文 + 已添加的语言 + 还能添加的语言。
 *
 * @param int $post_id 文章 ID.
 * @return array{base: array<string, string>, added: array<int, array<string, mixed>>, available: array<int, array<string, string>>}
 */
function posttrans_quick_edit_data( $post_id ) {
	$post_id = (int) $post_id;
	$base    = posttrans_effective_base( $post_id );
	$active  = posttrans_post_langs( $post_id );
	$added   = array();

	foreach ( $active as $code => $conf ) {
		$added[] = array(
			'code'  => $code,
			'label' => $conf['label'],
			'has'   => posttrans_has_translation( $post_id, $code ),
			'url'   => posttrans_block_editor_url( $post_id, $code ),
		);
	}

	$available = array();
	foreach ( posttrans_langs() as $code => $conf ) {
		if ( $base['code'] === $code || isset( $active[ $code ] ) ) {
			continue;
		}
		$available[] = array(
			'code'  => $code,
			'label' => $conf['label'],
		);
	}

	/* 原文是否已确立：显式设过原文语言，或已经存在译文（历史数据） */
	$base_set = (bool) get_post_meta( $post_id, 'posttrans_base_lang', true );
	if ( ! $base_set && $added ) {
		$base_set = true;
	}

	return array(
		'base'      => array(
			'code'  => $base['code'],
			'label' => $base['label'],
		),
		'added'     => $added,
		'available' => $available,
		'base_set'  => $base_set,
	);
}

/**
 * 快速编辑 / AJAX 的统一响应：面板数据 + 原文标题。
 *
 * 标题要带上：切换原文会把译文写进文章原生字段，列表行的标题得跟着改。
 *
 * @param int    $post_id 文章 ID.
 * @param string $lang    本次操作涉及的语言；非空时触发 posttrans_languages_changed.
 * @return void
 */
function posttrans_send_quick_edit( $post_id, $lang = '' ) {
	$data               = posttrans_quick_edit_data( $post_id );
	$data['post_title'] = (string) get_post_field( 'post_title', $post_id, 'raw' );

	if ( '' !== (string) $lang ) {
		/**
		 * 语言版本被添加、删除，或原文语言被切换之后触发。
		 *
		 * 与 posttrans_translations_saved 的分工：那个说的是「某语言的内容变了」，
		 * 这个说的是「哪些语言存在」变了。缓存失效、静态站点重建两个都该听。
		 *
		 * @param int    $post_id 文章 ID。
		 * @param string $lang    本次操作涉及的语言代码。
		 */
		do_action( 'posttrans_languages_changed', (int) $post_id, (string) $lang );
	}

	wp_send_json_success( $data );
}

/**
 * 切换原文语言：旧原文的原生字段存成旧语言的译文，新原文的译文 meta 写回原生字段。
 *
 * @param int    $post_id  文章 ID.
 * @param string $new_base 新的原文语言代码；必须是这篇文章已添加的语言.
 * @return true|WP_Error
 */
function posttrans_switch_base( $post_id, $new_base ) {
	$post = get_post( $post_id );
	if ( ! $post || 'post' !== $post->post_type ) {
		return new WP_Error( 'posttrans_missing_post', __( 'The post does not exist or has been deleted.', 'post-translations' ) );
	}

	$langs    = posttrans_langs();
	$old_base = posttrans_effective_base( $post_id )['code'];

	if ( $old_base === $new_base ) {
		return true;
	}
	if ( ! isset( $langs[ $old_base ] ) || ! isset( $langs[ $new_base ] ) ) {
		return new WP_Error( 'posttrans_invalid_lang', __( 'Invalid language.', 'post-translations' ) );
	}

	$old_prefix = $langs[ $old_base ]['meta_prefix'];
	$new_prefix = $langs[ $new_base ]['meta_prefix'];

	/* 1. 旧原文的原生字段存成旧语言的译文。 */
	posttrans_write_meta( $post_id, $old_prefix . 'title', $post->post_title );
	posttrans_write_meta( $post_id, $old_prefix . 'excerpt', $post->post_excerpt );
	posttrans_write_meta( $post_id, $old_prefix . 'body', $post->post_content );
	posttrans_write_meta( $post_id, $old_prefix . 'featured_image', (string) get_post_thumbnail_id( $post_id ) );
	update_post_meta( $post_id, $old_prefix . 'enabled', '1' );

	/* 2. 新原文的译文内容写回文章原生字段。 */
	$new_title   = (string) get_post_meta( $post_id, $new_prefix . 'title', true );
	$new_excerpt = (string) get_post_meta( $post_id, $new_prefix . 'excerpt', true );
	$new_body    = (string) get_post_meta( $post_id, $new_prefix . 'body', true );
	$new_thumb   = absint( get_post_meta( $post_id, $new_prefix . 'featured_image', true ) );

	$updated = wp_update_post(
		wp_slash(
			array(
				'ID'           => (int) $post_id,
				'post_title'   => $new_title,
				'post_excerpt' => $new_excerpt,
				'post_content' => $new_body,
			)
		),
		true
	);
	if ( is_wp_error( $updated ) ) {
		return $updated;
	}

	if ( $new_thumb ) {
		set_post_thumbnail( $post_id, $new_thumb );
	} else {
		delete_post_thumbnail( $post_id );
	}

	/* 3. 新原文不再是译文：清掉它的译文 meta 与启用标记。 */
	foreach ( posttrans_fields() as $field ) {
		delete_post_meta( $post_id, $new_prefix . $field );
	}
	delete_post_meta( $post_id, $new_prefix . 'featured_image' );
	delete_post_meta( $post_id, $new_prefix . 'enabled' );

	/* 4. 记录新的原文语言（等于站点默认时直接删掉逐篇覆盖值）。 */
	$site = posttrans_base_language();
	if ( $new_base === $site['code'] ) {
		delete_post_meta( $post_id, 'posttrans_base_lang' );
	} else {
		update_post_meta( $post_id, 'posttrans_base_lang', $new_base );
	}

	return true;
}

/** 快速编辑里添加/移除语言版本：添加只记启用标记；移除会删掉该语言的译文 meta */
function posttrans_ajax_quick_langs() {
	check_ajax_referer( 'posttrans_quick_langs', 'nonce' );

	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
	$lang    = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : '';
	$op      = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';

	if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to edit this post.', 'post-translations' ) ), 403 );
	}

	$post = get_post( $post_id );
	if ( ! $post || 'post' !== $post->post_type ) {
		wp_send_json_error( array( 'message' => __( 'The post does not exist or has been deleted.', 'post-translations' ) ), 404 );
	}

	$langs = posttrans_langs();
	if ( ! isset( $langs[ $lang ] ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid language.', 'post-translations' ) ), 400 );
	}

	/*
	 * 只有一个原文标签时，可以删掉原文设置，恢复成站点默认语言。
	 * 还有其它译文时不允许，避免原文语义和已有译文错位。
	 */
	if ( 'unset_base' === $op ) {
		if ( posttrans_post_langs( $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Delete the other language versions first.', 'post-translations' ) ), 400 );
		}

		delete_post_meta( $post_id, 'posttrans_base_lang' );
		posttrans_send_quick_edit( $post_id, $lang );
	}

	/*
	 * 先设定原文：允许选任意语言。选的是已添加的译文时走原文切换，
	 * 否则只记录这篇的原文语言，不动文章内容。
	 */
	if ( 'set_base' === $op ) {
		$active = posttrans_post_langs( $post_id );
		if ( isset( $active[ $lang ] ) ) {
			$switched = posttrans_switch_base( $post_id, $lang );
			if ( is_wp_error( $switched ) ) {
				wp_send_json_error( array( 'message' => $switched->get_error_message() ), 500 );
			}
		} elseif ( posttrans_base_language()['code'] === $lang ) {
			/* 选回站点默认语言：删掉逐篇覆盖值，别留一条与默认值相同的 meta */
			delete_post_meta( $post_id, 'posttrans_base_lang' );
		} else {
			update_post_meta( $post_id, 'posttrans_base_lang', $lang );
		}

		posttrans_send_quick_edit( $post_id, $lang );
	}

	if ( posttrans_effective_base( $post_id )['code'] === $lang ) {
		wp_send_json_error( array( 'message' => __( 'Invalid language.', 'post-translations' ) ), 400 );
	}

	if ( 'add' === $op ) {
		/* 没有确立原文之前不允许添加语言版本 */
		$current = posttrans_quick_edit_data( $post_id );
		if ( empty( $current['base_set'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Set the original language first, then add other languages.', 'post-translations' ) ), 400 );
		}

		$prefix = $langs[ $lang ]['meta_prefix'];

		/*
		 * 新语言版本以原文为起点：把原文的标题、摘要、正文复制一份，译者直接在
		 * 副本上改。已经有内容的（旧数据、删掉后又加回来）不覆盖。
		 * 正文走 posttrans_write_meta()，区块注释（<!-- wp:… -->）会被 KSES 保留。
		 */
		if ( ! posttrans_lang_has_content( $post_id, $lang ) ) {
			$seed = array(
				'title'   => $post->post_title,
				'excerpt' => $post->post_excerpt,
				'body'    => $post->post_content,
			);
			foreach ( $seed as $field => $value ) {
				if ( '' !== trim( (string) $value ) ) {
					posttrans_write_meta( $post_id, $prefix . $field, $value );
				}
			}
		}

		update_post_meta( $post_id, $prefix . 'enabled', '1' );
	} elseif ( 'remove' === $op ) {
		$conf = $langs[ $lang ];

		foreach ( posttrans_fields() as $field ) {
			delete_post_meta( $post_id, $conf['meta_prefix'] . $field );
		}
		delete_post_meta( $post_id, $conf['meta_prefix'] . 'featured_image' );
		delete_post_meta( $post_id, $conf['meta_prefix'] . 'enabled' );
	} else {
		wp_send_json_error( array( 'message' => __( 'Invalid action.', 'post-translations' ) ), 400 );
	}

	posttrans_send_quick_edit( $post_id, $lang );
}
add_action( 'wp_ajax_posttrans_quick_langs', 'posttrans_ajax_quick_langs' );

/** 列表页：快速编辑的语言版本 UI（样式 + 脚本 + 每篇的当前状态） */
add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( 'edit.php' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'posttrans-admin',
			POSTTRANS_URL . 'assets/admin.css',
			array(),
			posttrans_asset_ver( 'assets/admin.css' )
		);

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->post_type || ! posttrans_langs() ) {
			return;
		}

		wp_enqueue_script(
			'posttrans-quick',
			POSTTRANS_URL . 'assets/quick-edit.js',
			array(),
			posttrans_asset_ver( 'assets/quick-edit.js' ),
			true
		);

		$posts = isset( $GLOBALS['wp_query']->posts ) ? (array) $GLOBALS['wp_query']->posts : array();
		$state = array();
		foreach ( $posts as $item ) {
			if ( $item instanceof WP_Post ) {
				$state[ (string) $item->ID ] = posttrans_quick_edit_data( $item->ID );
			}
		}

		wp_add_inline_script(
			'posttrans-quick',
			'window.posttransQuick = ' . wp_json_encode(
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'posttrans_quick_langs' ),
					'posts'   => $state,
					'i18n'    => array(
						'placeholder'       => __( 'Language...', 'post-translations' ),
						'originalLanguage'  => __( 'Original language', 'post-translations' ),
						'add'               => __( 'Add', 'post-translations' ),
						'needBase'          => __( 'Set the original language first, then add other languages.', 'post-translations' ),
						'cancel'            => __( 'Cancel', 'post-translations' ),
						'edit'              => __( 'Edit', 'post-translations' ),
						'done'              => __( 'Done', 'post-translations' ),
						'setOriginal'       => __( 'Set as original', 'post-translations' ),
						'delete'            => __( 'Delete', 'post-translations' ),
						'original'          => __( 'Original', 'post-translations' ),
						/* translators: 1: language that becomes the original, 2: language that stops being the original. */
						'confirmSwitchBase' => __( 'Switch the original language to %1$s? The current original (%2$s) will be saved as a translation, and the %1$s version will be moved into the post fields.', 'post-translations' ),
						'confirmUnsetBase'  => __( 'Delete the original language setting and return to the default (no language match, output as-is)?', 'post-translations' ),
						/* translators: %s: language version being removed. */
						'confirmRemoveLang' => __( 'Delete the %s translation? Its content will be deleted.', 'post-translations' ),
						'editHint'          => __( 'Click a language to edit that version.', 'post-translations' ),
						'has'               => __( 'Has content', 'post-translations' ),
						'empty'             => __( 'Not translated', 'post-translations' ),
						'noTitle'           => __( '(no title)', 'post-translations' ),
						'failed'            => __( 'Could not save. Please try again.', 'post-translations' ),
					),
				),
				POSTTRANS_JSON_FLAGS
			) . ';',
			'before'
		);
	}
);

/** 快速编辑面板模板：JS 在页面就绪后把它插进 .inline-edit-wrapper */
add_action(
	'admin_footer-edit.php',
	static function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->post_type || ! posttrans_langs() ) {
			return;
		}
		?>
		<template id="posttrans-quick-template">
			<fieldset class="posttrans-quick" data-posttrans-quick>
				<legend class="posttrans-quick__legend"><?php esc_html_e( 'Languages', 'post-translations' ); ?></legend>
				<div class="posttrans-quick__bar">
					<div class="posttrans-quick__list" data-posttrans-quick-list></div>
					<div class="posttrans-quick__add" data-posttrans-quick-add-row>
						<label>
							<span class="screen-reader-text"><?php esc_html_e( 'Language', 'post-translations' ); ?></span>
							<select data-posttrans-quick-select></select>
						</label>
						<button type="button" class="button" data-posttrans-quick-add><?php esc_html_e( 'Add', 'post-translations' ); ?></button>
						<button type="button" class="button" data-posttrans-quick-edit-mode aria-pressed="false"><?php esc_html_e( 'Edit', 'post-translations' ); ?></button>
					</div>
					<div class="posttrans-quick__actions" data-posttrans-quick-actions hidden></div>
				</div>
				<p class="posttrans-quick__error" data-posttrans-quick-error hidden></p>
				<p class="description" data-posttrans-quick-hint><?php esc_html_e( 'Click a language to edit that version.', 'post-translations' ); ?></p>
			</fieldset>
		</template>
		<?php
	}
);
