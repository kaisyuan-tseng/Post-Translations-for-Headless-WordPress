<?php
/**
 * Post Translations — 前台按语言预览与渲染
 *
 * @package PostTranslations
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 前台请求要显示的那一版语言。
 *
 * 与后台的 posttrans_editing_lang() 同源：都从 ?posttrans_lang= 取语言
 * （编辑器请求还可以带 X-Posttrans-Lang 头）。前台多一道闸 —— 默认只让
 * 能编辑这篇文章的人看到译文。译文没有独立的发布状态，一旦任意地址都能
 * 唤出，草稿态的语言版本就等于公开了；要让语言版本对访客可见（本地化
 * URL、SEO），用 posttrans_frontend_lang_visible 放行，而不是拆掉这道闸。
 *
 * @param int $post_id 文章 ID.
 * @return string 语言代码；不该渲染译文时为空串.
 */
function posttrans_frontend_lang( $post_id ) {
	$post_id = (int) $post_id;
	if ( ! $post_id ) {
		return '';
	}

	$lang = posttrans_editing_lang( $post_id );
	if ( '' === $lang ) {
		return '';
	}

	/**
	 * 前台是否允许把这个语言版本渲染给当前访客。
	 *
	 * @param bool   $visible 默认：当前用户能编辑这篇文章。
	 * @param int    $post_id 文章 ID。
	 * @param string $lang    语言代码。
	 */
	$visible = (bool) apply_filters(
		'posttrans_frontend_lang_visible',
		current_user_can( 'edit_post', $post_id ),
		$post_id,
		$lang
	);

	return $visible ? $lang : '';
}

/**
 * 某篇文章某个语言版本的前台地址。
 *
 * 未发布的文章走 get_preview_post_link()（带 preview=true 与预览令牌），
 * 其余用固定链接；两种情况都把语言带在地址里。
 *
 * @param int    $post_id 文章 ID.
 * @param string $lang    语言代码.
 * @return string 地址；文章不存在或语言为空时为空串.
 */
function posttrans_frontend_url( $post_id, $lang ) {
	$post = get_post( (int) $post_id );
	if ( ! $post || '' === (string) $lang ) {
		return '';
	}

	$url = 'publish' === $post->post_status
		? get_permalink( $post )
		: get_preview_post_link( $post );

	if ( ! $url ) {
		return '';
	}

	return (string) add_query_arg( 'posttrans_lang', (string) $lang, $url );
}

/**
 * 预览地址带上正在编辑的语言。
 *
 * 经典编辑器的「预览更改」与 admin bar 的「预览」都走 preview_post_link；
 * 区块编辑器的预览按钮取 REST 响应里的 link，见 rest_prepare_post。
 */
add_filter(
	'preview_post_link',
	static function ( $link, $post = null ) {
		$post = get_post( $post );
		if ( ! $post instanceof WP_Post ) {
			return $link;
		}

		$lang = posttrans_editing_lang( $post->ID );

		return '' === $lang ? $link : (string) add_query_arg( 'posttrans_lang', $lang, $link );
	},
	10,
	2
);

/**
 * Admin bar：已发布文章的「查看」节点由核心用 get_permalink() 生成，不经过
 * preview_post_link；在核心挂完（优先级 80）之后补上语言。
 *
 * 核心只在原文是 draft 时给出 preview 节点，其余状态给的是 view 节点 ——
 * 两个都改，译文模式下点哪个都不该掉回原文。
 */
add_action(
	'admin_bar_menu',
	static function ( $wp_admin_bar ) {
		$post = get_post();
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$lang = posttrans_editing_lang( $post->ID );
		if ( '' === $lang ) {
			return;
		}

		foreach ( array( 'preview', 'view' ) as $node_id ) {
			$node = $wp_admin_bar->get_node( $node_id );
			if ( ! $node || empty( $node->href ) ) {
				continue;
			}

			/*
			 * 核心存进来的 href 已经过 esc_url()（& 变成 &#038;），直接在它上面
			 * 拼参数会把实体拆成参数名，得到一条带 #038;preview=true 的坏地址。
			 * 先解回原样再拼；渲染时 _render_item() 会再转义一次。
			 */
			$href = html_entity_decode( (string) $node->href, ENT_QUOTES, 'UTF-8' );
			if ( false !== strpos( $href, 'posttrans_lang=' ) ) {
				continue;
			}

			$wp_admin_bar->add_node(
				array(
					'id'   => $node_id,
					'href' => add_query_arg( 'posttrans_lang', $lang, $href ),
				)
			);
		}
	},
	90
);

/**
 * 预览请求不做规范化跳转。
 *
 * 因为 redirect_canonical 会把 ?p=ID&preview=true&posttrans_lang=xx 跳到固定链接，
 * 顺手把 preview=true 洗掉（实测如此）。语言参数能活下来，预览令牌活不下来。
 */
add_filter(
	'redirect_canonical',
	static function ( $redirect_url ) {
		if ( ! is_singular( 'post' ) || ! is_preview() ) {
			return $redirect_url;
		}

		$post_id = (int) get_queried_object_id();

		return '' === posttrans_editing_lang( $post_id ) ? $redirect_url : false;
	}
);

/**
 * 前台：把这一版语言的标题、摘要、正文与封面接到模板标签上。
 *
 * 只对「单篇 + 已确认语言」的请求生效，且只替换查询到的那一篇 —— 侧栏、
 * 相关文章里出现的同一篇文章仍按原文输出。正文在优先级 1 替换，早于核心
 * 挂在优先级 9 的 do_blocks()，译文里的区块才会被正常渲染。
 */
add_action(
	'template_redirect',
	static function () {
		if ( is_admin() || ! is_singular( 'post' ) ) {
			return;
		}

		$post_id = (int) get_queried_object_id();
		$lang    = posttrans_frontend_lang( $post_id );
		if ( '' === $lang ) {
			return;
		}

		/* 模板里的标题 */
		add_filter(
			'the_title',
			static function ( $title, $id = 0 ) use ( $post_id, $lang ) {
				return $post_id === (int) $id
					? posttrans_translation_field( $post_id, $lang, 'title', $title )
					: $title;
			},
			10,
			2
		);

		/* <title> 与浏览器标签页：wp_get_document_title() 走 single_post_title */
		add_filter(
			'single_post_title',
			static function ( $title, $post = null ) use ( $post_id, $lang ) {
				$id = $post instanceof WP_Post ? (int) $post->ID : (int) $post;

				return $post_id === $id
					? posttrans_translation_field( $post_id, $lang, 'title', $title )
					: $title;
			},
			10,
			2
		);

		add_filter(
			'the_content',
			static function ( $content ) use ( $post_id, $lang ) {
				return get_the_ID() === $post_id
					? posttrans_translation_field( $post_id, $lang, 'body', $content )
					: $content;
			},
			1
		);

		add_filter(
			'get_the_excerpt',
			static function ( $excerpt, $post = null ) use ( $post_id, $lang ) {
				$id = $post instanceof WP_Post ? (int) $post->ID : (int) $post;

				return $post_id === $id
					? posttrans_translation_field( $post_id, $lang, 'excerpt', $excerpt )
					: $excerpt;
			},
			10,
			2
		);

		/* 译文没设封面时保留原文封面，与后台「空则回退原文」的语义一致 */
		add_filter(
			'post_thumbnail_id',
			static function ( $thumbnail_id, $post = null ) use ( $post_id, $lang ) {
				$id = $post instanceof WP_Post ? (int) $post->ID : (int) $post;
				if ( $post_id !== $id ) {
					return $thumbnail_id;
				}

				$translated = posttrans_featured_image_id( $post_id, $lang );

				return $translated > 0 ? $translated : $thumbnail_id;
			},
			10,
			2
		);
	}
);
