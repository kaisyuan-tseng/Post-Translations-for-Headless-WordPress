<?php
/**
 * Post Translations — REST 字段、专用端点与原文语言 meta 注册
 *
 * @package PostTranslations
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'rest_api_init',
	static function () {
		register_rest_field(
			'post',
			posttrans_rest_field(),
			array(
				'get_callback'    => static function ( $post ) {
					return posttrans_get_translations( (int) $post['id'] );
				},
				'update_callback' => static function ( $value, $post ) {
					if ( ! is_array( $value ) ) {
						return;
					}
					/* 原文语言不收 meta 写入：它的内容就在文章自身字段里 */
					$base = posttrans_effective_base( $post->ID )['code'];
					foreach ( $value as $lang => $fields ) {
						if ( $base === (string) $lang ) {
							continue;
						}
						posttrans_apply_translation( $post->ID, (string) $lang, $fields );
					}
				},
				'schema'          => array(
					'description' => __( 'Per-language translations stored on this single post.', 'post-translations' ),
					'type'        => 'object',
					'context'     => array( 'view', 'edit' ),
				),
			)
		);

		/* 只读：这篇文章生效的原文语言代码（站点默认或逐篇覆盖值） */
		register_rest_field(
			'post',
			'posttrans_base_language',
			array(
				'get_callback' => static function ( $post ) {
					return posttrans_effective_base( (int) $post['id'] )['code'];
				},
				'schema'       => array(
					'description' => __( 'Language code of the post original (native fields).', 'post-translations' ),
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
				),
			)
		);

		/*
		 * 语言清单：前端的语言切换器、hreflang 与取数用的语言代码都从这里取，
		 * 不必把站点的 PHP 配置抄一份到前端。只读、公开。
		 *
		 * code 是数据键（读 posttrans_translations 用它），不是 URL 片段：
		 * 前端地址栏用 /zh-cn/、插件里存的是 zh-hans 完全没问题，两者的映射
		 * 由前端自己做。
		 */
		register_rest_route(
			'post-translations/v1',
			'/languages',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					$languages = array();

					foreach ( posttrans_langs() as $code => $conf ) {
						$languages[] = array(
							'code'  => (string) $code,
							'label' => $conf['label'],
							'short' => $conf['short'],
						);
					}

					return rest_ensure_response(
						array(
							'base'      => posttrans_base_language(),
							'languages' => $languages,
						)
					);
				},
			)
		);

		/*
		 * 专用端点：区块编辑器的侧边栏面板用它读写译文。
		 * 不经过 /wp/v2/posts/{id}，所以保存译文不会改 post_modified、不产生修订版本。
		 */
		register_rest_route(
			'post-translations/v1',
			'/posts/(?P<id>\d+)/translations',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'permission_callback' => static function ( $request ) {
						return current_user_can( 'edit_post', (int) $request['id'] );
					},
					'callback'            => static function ( $request ) {
						return rest_ensure_response( posttrans_get_translations( (int) $request['id'] ) );
					},
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => static function ( $request ) {
						return current_user_can( 'edit_post', (int) $request['id'] );
					},
					'callback'            => static function ( $request ) {
						$id   = (int) $request['id'];
						$data = $request->get_json_params();
						if ( ! is_array( $data ) ) {
							$data = $request->get_params();
						}
						unset( $data['id'], $data['_locale'] );
						$base    = posttrans_effective_base( $id )['code'];
						$langs   = posttrans_langs();
						$written = array();

						foreach ( $data as $lang => $fields ) {
							$lang = (string) $lang;
							if ( $base === $lang || ! isset( $langs[ $lang ] ) || ! is_array( $fields ) ) {
								continue;
							}
							posttrans_apply_translation( $id, $lang, $fields );
							$written[] = $lang;
						}

						if ( $written ) {
							/**
							 * 译文通过专用端点写入之后触发（保存译文不改 post_modified，也不会触发 save_post）。
							 *
							 * @param int      $post_id 文章 ID。
							 * @param string[] $written 本次写入的语言代码。
							 */
							do_action( 'posttrans_translations_saved', $id, $written );
						}

						return rest_ensure_response( posttrans_get_translations( $id ) );
					},
				),
			)
		);
	}
);

/** 注册 posttrans_base_lang 的 meta：让区块编辑器能读写（随文章一起保存） */
add_action(
	'init',
	static function () {
		register_post_meta(
			'post',
			'posttrans_base_lang',
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'sanitize_key',
				'auth_callback'     => static function ( $allowed, $meta_key, $object_id ) {
					return current_user_can( 'edit_post', (int) $object_id );
				},
			)
		);

		/*
		 * 语言版本的增删与原文切换不在点击时写库，而是攒成一份 JSON 随原生保存提交。
		 * 保存成功后由 posttrans_apply_staged() 应用并删除；写权限等同于编辑这篇文章。
		 */
		register_post_meta(
			'post',
			'posttrans_staged',
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'posttrans_sanitize_staged_meta',
				'auth_callback'     => static function ( $allowed, $meta_key, $object_id ) {
					return current_user_can( 'edit_post', (int) $object_id );
				},
			)
		);
	}
);

/**
 * 暂存 meta 的净化：只接受能解码成数组的 JSON，并限制体积。
 *
 * @param mixed $value 原始值.
 * @return string 合法 JSON 原样返回，其余返回空串.
 */
function posttrans_sanitize_staged_meta( $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}

	$value = trim( $value );
	if ( '' === $value || strlen( $value ) > 4096 ) {
		return '';
	}

	$decoded = json_decode( $value, true );

	return is_array( $decoded ) ? $value : '';
}
