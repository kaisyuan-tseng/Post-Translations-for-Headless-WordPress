<?php
/**
 * Post Translations — 语言版本管理与快速编辑
 *
 * 侧栏与快速编辑的语言操作先暂存，随后随原生「保存 / 更新」提交，
 * 应用逻辑（posttrans_apply_staged）也在这里，两条入口共用。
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
 * @return array{base: array<string, string>, added: array<int, array<string, mixed>>, available: array<int, array<string, string>>, base_set: bool}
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

	/*
	 * 4. 记录新的原文语言。显式切换过就落库，选的是站点默认语言也不例外 ——
	 * 这条 meta 同时是「这篇已声明过原文」的凭据，删掉会让界面退回未设置状态。
	 */
	update_post_meta( $post_id, 'posttrans_base_lang', $new_base );

	return true;
}

/**
 * 应用暂存的语言操作。
 *
 * 侧栏与快速编辑不再即时写库：操作先攒成一份 JSON，随原生「保存 / 更新」一起提交
 * （区块编辑器放在 posttrans_staged meta，快速编辑放在同名表单字段），保存成功之后
 * 才在这里落地。执行顺序固定为 删除 → 添加 → 切换原文 → 删除原文声明，保证同一份
 * 提交里的操作互相看得到结果。
 *
 * @param int          $post_id 文章 ID.
 * @param string|array $staged  JSON 字符串或已解码的数组.
 * @return string[] 实际应用的语言代码.
 */
function posttrans_apply_staged( $post_id, $staged ) {
	static $running = false;

	$post_id = (int) $post_id;
	$post    = get_post( $post_id );

	if ( ! $post || 'post' !== $post->post_type || $running ) {
		return array();
	}

	/* 与暂存 meta 的净化上限一致：先挡住超大 JSON，再解码。 */
	if ( is_string( $staged ) ) {
		$staged = trim( $staged );
		if ( '' === $staged || strlen( $staged ) > 4096 ) {
			return array();
		}
	}

	$data = is_string( $staged ) ? json_decode( $staged, true ) : $staged;
	if ( ! is_array( $data ) ) {
		return array();
	}

	$langs = posttrans_langs();
	$base  = posttrans_effective_base( $post_id )['code'];

	$remove = array();
	if ( isset( $data['remove'] ) && is_array( $data['remove'] ) ) {
		foreach ( $data['remove'] as $code ) {
			if ( ! is_string( $code ) ) {
				continue;
			}
			$code = sanitize_key( $code );
			if ( '' !== $code && isset( $langs[ $code ] ) && $code !== $base ) {
				$remove[ $code ] = $code;
			}
		}
	}

	$add = array();
	if ( isset( $data['add'] ) && is_array( $data['add'] ) ) {
		foreach ( $data['add'] as $code ) {
			if ( ! is_string( $code ) ) {
				continue;
			}
			$code = sanitize_key( $code );
			if ( '' !== $code && isset( $langs[ $code ] ) && $code !== $base && ! isset( $remove[ $code ] ) ) {
				$add[ $code ] = $code;
			}
		}
	}

	$new_base = isset( $data['base'] ) && is_string( $data['base'] ) ? sanitize_key( $data['base'] ) : '';
	if ( '' === $new_base || ! isset( $langs[ $new_base ] ) || isset( $remove[ $new_base ] ) ) {
		$new_base = '';
	}

	$unset = ! empty( $data['unset'] ) && '' === $new_base;

	$running = true;
	$applied = array();

	try {
		/* 1. 删除语言版本：清掉该语言的全部译文数据。 */
		foreach ( $remove as $code ) {
			$prefix = $langs[ $code ]['meta_prefix'];

			foreach ( posttrans_fields() as $field ) {
				delete_post_meta( $post_id, $prefix . $field );
			}
			delete_post_meta( $post_id, $prefix . 'featured_image' );
			delete_post_meta( $post_id, $prefix . 'enabled' );

			$applied[ $code ] = $code;
		}

		/* 2. 添加语言版本：以刚保存的原文为起点，已有内容不覆盖。 */
		foreach ( $add as $code ) {
			$prefix = $langs[ $code ]['meta_prefix'];

			if ( ! posttrans_lang_has_content( $post_id, $code ) ) {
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

				$thumb_id = absint( get_post_thumbnail_id( $post_id ) );
				if ( $thumb_id ) {
					posttrans_write_meta( $post_id, $prefix . 'featured_image', (string) $thumb_id );
				}
			}

			update_post_meta( $post_id, $prefix . 'enabled', '1' );
			$applied[ $code ] = $code;
		}

		/*
		 * 3. 原文语言。新原文已经是这篇的译文时走内容互换；只是首次声明原文
		 * （包括选的就是站点默认语言）时不动内容，只落库 —— posttrans_base_lang
		 * 是「这篇已声明过原文」的唯一凭据。
		 */
		if ( '' !== $new_base ) {
			$active = posttrans_post_langs( $post_id );

			if ( isset( $active[ $new_base ] ) ) {
				$switched = posttrans_switch_base( $post_id, $new_base );
				if ( ! is_wp_error( $switched ) ) {
					$applied[ $new_base ] = $new_base;
				}
			} else {
				update_post_meta( $post_id, 'posttrans_base_lang', $new_base );
				$applied[ $new_base ] = $new_base;
			}
		}

		/* 4. 删除原文声明：还有译文时不动，避免原文语义与译文错位。 */
		if ( $unset && ! posttrans_post_langs( $post_id ) ) {
			delete_post_meta( $post_id, 'posttrans_base_lang' );
			$applied[ $base ] = $base;
		}
	} finally {
		$running = false;
	}

	return array_values( $applied );
}

/**
 * 快速编辑：原生「更新」保存成功后，应用隐藏字段里的暂存操作。
 *
 * inline-save 已由核心校验 nonce 与编辑权限；这里再查一次权限，并只认
 * action=inline-save 的表单提交。
 */
add_action(
	'save_post_post',
	static function ( $post_id, $post, $update ) {
		if ( ! $update || 'post' !== $post->post_type ) {
			return;
		}

		/*
		 * nonce 与编辑权限由核心的 inline-save 处理器先校验；这里只取已经通过
		 * 校验的表单字段，JSON 内容在 posttrans_apply_staged() 里逐项验证。
		 */
		// phpcs:disable WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- Verified by core's inline-save handler; JSON is validated after decoding.
		$raw_action = isset( $_POST['action'] ) && is_string( $_POST['action'] ) ? $_POST['action'] : '';
		$raw_staged = isset( $_POST['posttrans_staged'] ) && is_string( $_POST['posttrans_staged'] ) ? $_POST['posttrans_staged'] : '';
		// phpcs:enable WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput

		$action = sanitize_key( wp_unslash( $raw_action ) );
		if ( 'inline-save' !== $action || '' === $raw_staged ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$staged_json = wp_unslash( $raw_staged );
		$applied     = posttrans_apply_staged( $post_id, $staged_json );

		foreach ( $applied as $code ) {
			/**
			 * 语言版本被添加、删除，或原文语言被切换之后触发。
			 *
			 * 与 posttrans_translations_saved 的分工：那个说的是「某语言的内容变了」，
			 * 这个说的是「哪些语言存在」变了。缓存失效、静态站点重建两个都该听。
			 *
			 * @param int    $post_id 文章 ID。
			 * @param string $lang    本次操作涉及的语言代码。
			 */
			do_action( 'posttrans_languages_changed', (int) $post_id, (string) $code );
		}
	},
	10,
	3
);

/**
 * 区块编辑器：原生保存把暂存 meta 一并写进来，保存成功后应用并清掉。
 *
 * rest_after_insert_post 在文章字段与 meta 都落库之后触发，所以「以原文为起点」
 * 复制到的就是本次刚保存的内容。
 */
add_action(
	'rest_after_insert_post',
	static function ( $post, $request, $creating ) {
		if ( $creating || ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
			return;
		}
		if ( ! metadata_exists( 'post', $post->ID, 'posttrans_staged' ) ) {
			return;
		}

		$raw     = (string) get_post_meta( $post->ID, 'posttrans_staged', true );
		$applied = posttrans_apply_staged( $post->ID, $raw );
		delete_post_meta( $post->ID, 'posttrans_staged' );

		foreach ( $applied as $code ) {
			/** This action is documented in includes/admin-quick-edit.php */
			do_action( 'posttrans_languages_changed', (int) $post->ID, (string) $code );
		}
	},
	10,
	3
);

/** 列表页：快速编辑的语言版本 UI（样式 + 脚本 + 每篇的当前状态） */
add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( 'edit.php' !== $hook ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->post_type || ! posttrans_langs() ) {
			return;
		}

		wp_enqueue_style(
			'posttrans-admin',
			POSTTRANS_URL . 'assets/admin.css',
			array(),
			posttrans_asset_ver( 'assets/admin.css' )
		);

		wp_enqueue_script(
			'posttrans-quick',
			POSTTRANS_URL . 'assets/quick-edit.js',
			array( 'jquery' ),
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
					'posts'   => $state,
					'i18n'    => array(
						'placeholder'       => __( 'Language...', 'post-translations' ),
						'language'          => __( 'Language', 'post-translations' ),
						'originalLanguage'  => __( 'Original language', 'post-translations' ),
						'needBase'          => __( 'Set the original language first, then add other languages.', 'post-translations' ),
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
						'stagedHint'        => __( 'Language changes are applied when you click Update.', 'post-translations' ),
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
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->post_type || ! posttrans_langs() ) {
			return;
		}
		?>
		<template id="posttrans-quick-template">
			<fieldset class="posttrans-quick" data-posttrans-quick>
				<div class="inline-edit-col">
					<span class="title inline-edit-categories-label"><?php esc_html_e( 'Languages', 'post-translations' ); ?></span>
					<input type="hidden" name="posttrans_staged" value="" data-posttrans-quick-staged />
					<div class="posttrans-quick__ops" data-posttrans-quick-ops hidden>
						<button type="button" class="button" data-posttrans-quick-add-toggle aria-expanded="false"><?php esc_html_e( 'Add', 'post-translations' ); ?></button>
						<button type="button" class="button" data-posttrans-quick-edit-mode aria-pressed="false"><?php esc_html_e( 'Edit', 'post-translations' ); ?></button>
					</div>
					<div class="posttrans-quick__list" data-posttrans-quick-list></div>
					<p class="posttrans-quick__error" data-posttrans-quick-error hidden></p>
					<p class="description" data-posttrans-quick-hint><?php esc_html_e( 'Language changes are applied when you click Update.', 'post-translations' ); ?></p>
				</div>
			</fieldset>
		</template>
		<?php
	}
);
