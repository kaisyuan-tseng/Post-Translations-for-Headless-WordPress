<?php
/**
 * Post Translations — 原生编辑器的译文模式
 *
 * @package PostTranslations
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 当前请求要编辑的译文语言（编辑器 apiFetch 中间件通过请求头附加）。
 *
 * 只决定「显示哪一种语言」，不写任何数据：所有落库路径都各自校验 nonce
 * （整篇编辑页 check_admin_referer()，AJAX 走 check_ajax_referer()）。
 * 因此这里刻意不挂 nonce —— 地址栏参数要能被刷新、收藏、从 admin bar 复用。
 */
function posttrans_request_edit_lang() {
	// phpcs:disable WordPress.Security.NonceVerification -- read-only display selector; every write path verifies its own nonce.
	$lang = '';
	if ( isset( $_SERVER['HTTP_X_POSTTRANS_LANG'] ) ) {
		$lang = sanitize_key( wp_unslash( $_SERVER['HTTP_X_POSTTRANS_LANG'] ) );
	}
	if ( '' === $lang && isset( $_GET['posttrans_lang'] ) ) {
		$lang = sanitize_key( wp_unslash( $_GET['posttrans_lang'] ) );
	}
	// phpcs:enable WordPress.Security.NonceVerification

	if ( '' === $lang ) {
		return '';
	}

	$langs = posttrans_langs();
	return isset( $langs[ $lang ] ) ? $lang : '';
}

/**
 * 这篇文章是否正在以 $lang 的译文模式编辑。
 *
 * @param int    $post_id 文章 ID.
 * @param string $lang    语言代码.
 * @return bool
 */
function posttrans_is_editing_translation( $post_id, $lang ) {
	if ( '' === $lang ) {
		return false;
	}

	$post = get_post( (int) $post_id );
	if ( ! $post || 'post' !== $post->post_type ) {
		return false;
	}
	if ( posttrans_effective_base( $post->ID )['code'] === $lang ) {
		return false;
	}

	$active = posttrans_post_langs( $post->ID );
	return isset( $active[ $lang ] );
}

/**
 * 当前请求的译文编辑语言，且必须真的能编辑这一篇的该语言。
 *
 * 这里比 posttrans_request_edit_lang() 多查一步：后者只核对「站点有没有声明
 * 这个语言」，不核对「这一篇有没有添加它」。地址栏里带着一个没添加过的语言时，
 * 若直接采信，编辑器会亮出「正在编辑 xx 译文」的标识，实际显示的却是原文 ——
 * 标识说谎，保存也只会落回原文。所有对外输出标识的地方都走这个函数。
 *
 * @param int $post_id 文章 ID.
 * @return string 语言代码；不是有效的译文编辑请求时为空串.
 */
function posttrans_editing_lang( $post_id ) {
	$lang = posttrans_request_edit_lang();

	if ( '' === $lang || ! posttrans_is_editing_translation( (int) $post_id, $lang ) ) {
		return '';
	}

	return $lang;
}

/** 原生编辑器读文章时，把译文内容填进标题/摘要/正文/封面 */
add_filter(
	'rest_prepare_post',
	static function ( $response, $post ) {
		$lang = posttrans_request_edit_lang();
		if ( ! posttrans_is_editing_translation( $post->ID, $lang ) ) {
			return $response;
		}

		$prefix  = posttrans_langs()[ $lang ]['meta_prefix'];
		$title   = (string) get_post_meta( $post->ID, $prefix . 'title', true );
		$excerpt = (string) get_post_meta( $post->ID, $prefix . 'excerpt', true );
		$body    = (string) get_post_meta( $post->ID, $prefix . 'body', true );
		$thumb   = absint( get_post_meta( $post->ID, $prefix . 'featured_image', true ) );

		$data = $response->get_data();
		if ( isset( $data['title'] ) && is_array( $data['title'] ) ) {
			$data['title']['raw']      = $title;
			$data['title']['rendered'] = $title;
		}
		if ( isset( $data['excerpt'] ) && is_array( $data['excerpt'] ) ) {
			$data['excerpt']['raw']      = $excerpt;
			$data['excerpt']['rendered'] = $excerpt;
		}
		if ( isset( $data['content'] ) && is_array( $data['content'] ) ) {
			$data['content']['raw']      = $body;
			$data['content']['rendered'] = $body;
		}
		$data['featured_media'] = $thumb;

		/*
		 * 区块编辑器的预览/查看按钮用的是这个 link，不带语言就还是原文。
		 * 编辑器的预览会在此之上再加 preview=true 等参数。
		 */
		if ( isset( $data['link'] ) ) {
			$data['link'] = (string) add_query_arg( 'posttrans_lang', $lang, (string) $data['link'] );
		}

		/*
		 * 译文模式没有「发布」这回事：原文还没发布时，编辑器若看到 draft 就会把
		 * 主按钮渲染成「发布」，点下去还会弹发布前检查。这里只把状态报成已发布，
		 * 让编辑器给出一个纯粹的「保存」；真正的状态由 rest_pre_insert_post
		 * 原样写回，文章不会被这段逻辑发布。
		 */
		if ( isset( $data['status'] ) && in_array( $data['status'], array( 'draft', 'auto-draft', 'pending' ), true ) ) {
			$data['status'] = 'publish';
		}

		$response->set_data( $data );
		return $response;
	},
	10,
	3
);

/** 原生编辑器保存时，写回译文 meta，文章原生字段保持原文 */
add_filter(
	'rest_pre_insert_post',
	static function ( $prepared_post, $request ) {
		$lang = posttrans_request_edit_lang();
		if ( empty( $prepared_post->ID ) || '' === $lang ) {
			return $prepared_post;
		}
		if ( ! posttrans_is_editing_translation( (int) $prepared_post->ID, $lang ) ) {
			/*
			 * 编辑器停留在已失效的译文视图里（例如另一个标签页删掉了这个语言版本，
			 * 或刚在侧边栏删掉了它）。此时不能按普通文章保存：画布里的译文会覆盖
			 * 原文的原生字段。拒绝保存，让页面刷新后回到原文再改。
			 */
			return new WP_Error(
				'posttrans_translation_gone',
				__( 'This language version no longer exists. Reload the page and edit the original instead.', 'post-translations' ),
				array( 'status' => 409 )
			);
		}

		$post   = get_post( (int) $prepared_post->ID );
		$prefix = posttrans_langs()[ $lang ]['meta_prefix'];
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}

		if ( array_key_exists( 'title', $params ) ) {
			posttrans_write_meta( $post->ID, $prefix . 'title', (string) $prepared_post->post_title );
		}
		if ( array_key_exists( 'excerpt', $params ) ) {
			posttrans_write_meta( $post->ID, $prefix . 'excerpt', (string) $prepared_post->post_excerpt );
		}
		if ( array_key_exists( 'content', $params ) ) {
			posttrans_write_meta( $post->ID, $prefix . 'body', (string) $prepared_post->post_content );
		}

		/* 标题/摘要/正文/别名/状态/时间/作者/层级/密码都保持原文 */
		$prepared_post->post_title        = $post->post_title;
		$prepared_post->post_excerpt      = $post->post_excerpt;
		$prepared_post->post_content      = $post->post_content;
		$prepared_post->post_name         = $post->post_name;
		$prepared_post->post_status       = $post->post_status;
		$prepared_post->post_author       = $post->post_author;
		$prepared_post->post_date         = $post->post_date;
		$prepared_post->post_date_gmt     = $post->post_date_gmt;
		$prepared_post->post_modified     = $post->post_modified;
		$prepared_post->post_modified_gmt = $post->post_modified_gmt;
		$prepared_post->post_parent       = $post->post_parent;
		$prepared_post->menu_order        = $post->menu_order;
		$prepared_post->comment_status    = $post->comment_status;
		$prepared_post->ping_status       = $post->ping_status;
		$prepared_post->post_password     = $post->post_password;

		/*
		 * 请求里还有两样东西不在 $prepared_post 上，会在 wp_update_post() 之后
		 * 才生效：置顶（sticky）与分类法（categories / tags / 自定义）。把它们
		 * 换回原文现值，后续那几步就等于空操作 —— 否则在译文编辑器里点一下
		 * 「置顶」或改个分类，改的是原文。
		 */
		$request->set_param( 'sticky', is_sticky( $post->ID ) );

		foreach ( get_object_taxonomies( 'post', 'objects' ) as $taxonomy ) {
			if ( empty( $taxonomy->show_in_rest ) ) {
				continue;
			}
			$param = ! empty( $taxonomy->rest_base ) ? $taxonomy->rest_base : $taxonomy->name;
			if ( ! $request->has_param( $param ) ) {
				continue;
			}
			$terms = wp_get_object_terms( $post->ID, $taxonomy->name, array( 'fields' => 'ids' ) );
			$request->set_param( $param, array_map( 'intval', is_array( $terms ) ? $terms : array() ) );
		}

		return $prepared_post;
	},
	10,
	2
);

/** 保存译文时把封面写进译文 meta，随后恢复原文封面 */
add_action(
	'rest_insert_post',
	static function ( $post, $request, $creating ) {
		$lang = posttrans_request_edit_lang();
		if ( $creating || ! posttrans_is_editing_translation( $post->ID, $lang ) ) {
			return;
		}

		$GLOBALS['posttrans_rest_thumb'][ $post->ID ] = (int) get_post_thumbnail_id( $post->ID );

		if ( isset( $request['featured_media'] ) ) {
			$prefix = posttrans_langs()[ $lang ]['meta_prefix'];
			posttrans_write_meta( $post->ID, $prefix . 'featured_image', (string) absint( $request['featured_media'] ) );
		}

		/** 与专用端点同一个通知：静态站点据此触发重建 */
		do_action( 'posttrans_translations_saved', $post->ID, array( $lang ) );
	},
	10,
	3
);

add_action(
	'rest_after_insert_post',
	static function ( $post, $request, $creating ) {
		$lang = posttrans_request_edit_lang();
		if ( $creating || ! posttrans_is_editing_translation( $post->ID, $lang ) ) {
			return;
		}
		if ( ! isset( $GLOBALS['posttrans_rest_thumb'][ $post->ID ] ) ) {
			return;
		}

		$thumb = (int) $GLOBALS['posttrans_rest_thumb'][ $post->ID ];
		unset( $GLOBALS['posttrans_rest_thumb'][ $post->ID ] );

		if ( $thumb ) {
			set_post_thumbnail( $post->ID, $thumb );
		} else {
			delete_post_thumbnail( $post->ID );
		}
	},
	10,
	3
);

/** 译文模式下关闭自动保存，避免把译文写进原文的自动保存/修订 */
add_filter(
	'rest_prepare_post_type',
	static function ( $response, $post_type ) {
		if ( '' === posttrans_request_edit_lang() || 'post' !== $post_type->name ) {
			return $response;
		}

		$data = $response->get_data();

		if ( isset( $data['supports'] ) && is_array( $data['supports'] ) ) {
			$data['supports']['autosave'] = false;
		}

		/*
		 * 保存成功后的浮层文案取自文章类型的 item_updated 标签。译文模式里写的是
		 * 语言版本、不是文章，沿用「文章已更新」会让人以为动了原文。
		 * labels 在响应里是 stdClass（不是数组），两种形状都兜住。
		 */
		$saved_label = __( 'Language version saved.', 'post-translations' );
		if ( isset( $data['labels'] ) && is_object( $data['labels'] ) ) {
			$data['labels']               = clone $data['labels'];
			$data['labels']->item_updated = $saved_label;
		} elseif ( isset( $data['labels'] ) && is_array( $data['labels'] ) ) {
			$data['labels']['item_updated'] = $saved_label;
		}

		$response->set_data( $data );

		return $response;
	},
	10,
	3
);

/**
 * 译文模式不把原文的自动保存递给编辑器。
 *
 * 编辑器的「此文章存在比下列版本更新的自动保存」提示来自原文的 autosave，
 * 与译文无关；点「查看自动保存」会把原文内容载进译文画布，再保存就等于
 * 把原文写进译文 meta。核心在 edit-form-blocks.php 里无条件读取它，
 * 这里在设置进入编辑器之前摘掉。
 */
add_filter(
	'block_editor_settings_all',
	static function ( $settings ) {
		$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 只读，用来判定是否译文模式
		if ( ! $post_id || '' === posttrans_editing_lang( $post_id ) ) {
			return $settings;
		}

		unset( $settings['autosave'] );

		return $settings;
	}
);
