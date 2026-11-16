<?php
/**
 * Plugin Name: Post Translations
 * Description: Attach multiple language versions (title, excerpt, body and featured image) to a single post. The posts list gives every language its own entry, and each entry opens a full-page editor for that language. Every post can declare its own original language; translations are stored in post meta and exposed over REST for headless front ends. The plugin makes no assumption about languages, site paths or stack — the language list is injected through the pt_languages filter.
 * Version: 1.6.5
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: kaisyuan-tseng
 * Text Domain: post-translations
 * Domain Path: /languages
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * ── How it stays generic ──────────────────────────────────────────────
 * The plugin only implements the mechanism; every site-specific decision is
 * injected through a filter, so it works on any install:
 *
 *   pt_languages      array   language list: code => [label, short, meta_prefix?]
 *                             nothing is shown until this is declared
 *   pt_base_language  array   the site-wide original language: code / label / short
 *                             (defaults to en / English / EN)
 *   pt_fields         array   fields to translate (default title / excerpt / body)
 *   pt_field_labels   array   field labels shown in the admin
 *   pt_field_hints    array   per-field help text and character range
 *   pt_rest_field     string  REST field name (default pt_translations)
 *
 * Site config for this repository lives in
 * wp-content/mu-plugins/post-translations-config.php.
 *
 * ── Storage ───────────────────────────────────────────────────────────
 *   The original (base language) is the post itself: post_title,
 *   post_excerpt, post_content and the native featured image. Translations
 *   live in post meta as <meta_prefix><field>, e.g. pt_zh_hans_title.
 *   Each language can also carry its own featured image, stored as an
 *   attachment ID in <meta_prefix>featured_image.
 *
 * ── Original language ─────────────────────────────────────────────────
 *   The site-wide original comes from the pt_base_language filter. Every
 *   post can override it through the "Original language" selector in the
 *   Translations meta box (stored in post meta pt_base_lang). The effective
 *   original's content lives in the native post fields; every other
 *   declared language becomes a translation of that post. This keeps the
 *   model self-consistent even when posts are written in different
 *   languages — a Chinese-written post simply declares zh-hans as its
 *   original, and English moves into the translation slots.
 *
 * ── REST ──────────────────────────────────────────────────────────────
 *   GET/POST /wp-json/post-translations/v1/posts/<id>/translations
 *   { "zh-hans": { "title": "", "excerpt": "", "body": "",
 *                  "featured_image": 12, "featured_image_url": "" }, ... }
 *   Writes only touch meta: post_modified stays as it was and no revision
 *   is created. The per-post original is exposed as the read-only
 *   pt_base_language field on the post object.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Load bundled translations (languages/*.mo). */
add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'post-translations', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
);

/** 版本号：只在这里改，后台资源的 cache busting 跟着走 */
if ( ! defined( 'PT_VERSION' ) ) {
	define( 'PT_VERSION', '1.6.5' );
}

/**
 * 语言清单：完全由站点通过 pt_languages 过滤器声明，插件不含任何具体语言。
 *
 * 每一项支持：
 *   label       后台显示名（如「简体中文」）
 *   short       列表列里的简称（如「简中」）
 *   meta_prefix meta 键前缀，默认 pt_<code>_
 *
 * @return array<string, array{label:string, short:string, meta_prefix:string}>
 */
function pt_langs() {
	$declared = apply_filters( 'pt_languages', array() );
	$out      = array();

	foreach ( (array) $declared as $code => $conf ) {
		$code = (string) $code;
		if ( '' === $code ) {
			continue;
		}
		$conf = (array) $conf;

		$out[ $code ] = array(
			'label'       => isset( $conf['label'] ) ? (string) $conf['label'] : $code,
			'short'       => isset( $conf['short'] ) ? (string) $conf['short'] : strtoupper( $code ),
			'meta_prefix' => isset( $conf['meta_prefix'] ) && '' !== $conf['meta_prefix']
				? (string) $conf['meta_prefix']
				: 'pt_' . str_replace( '-', '_', $code ) . '_',
		);
	}

	return $out;
}

/** 站点级原文语言（也就是没有 meta 时的默认原文） */
function pt_base_language() {
	$base = (array) apply_filters(
		'pt_base_language',
		array(
			'code'  => 'en',
			'label' => 'English',
			'short' => 'EN',
		)
	);

	return array(
		'code'  => isset( $base['code'] ) ? (string) $base['code'] : 'en',
		'label' => isset( $base['label'] ) ? (string) $base['label'] : 'English',
		'short' => isset( $base['short'] ) ? (string) $base['short'] : 'EN',
	);
}

/**
 * 某篇文章生效的原文语言：文章 meta pt_base_lang 优先，否则回落站点默认。
 *
 * 「原文」的含义始终是：这篇文章的标题、摘要、正文与原生特色图像放在
 * 文章自身字段里，不进译文 meta。允许逐篇覆盖，是让「原文不是英文」
 * 甚至「各篇文章原文不同」都能逻辑自洽的关键。
 *
 * @return array{code:string, label:string, short:string}
 */
function pt_effective_base( $post_id = 0 ) {
	$site = pt_base_language();

	$post_id = (int) $post_id;
	if ( $post_id ) {
		$meta = get_post_meta( $post_id, 'pt_base_lang', true );
		$meta = is_string( $meta ) ? sanitize_key( $meta ) : '';

		if ( '' !== $meta && $meta !== $site['code'] ) {
			$langs = pt_langs();
			if ( isset( $langs[ $meta ] ) ) {
				return array(
					'code'  => $meta,
					'label' => $langs[ $meta ]['label'],
					'short' => $langs[ $meta ]['short'],
				);
			}
		}
	}

	return $site;
}

/** 某篇文章要翻译的语言清单：声明语言里去掉该篇的原文 */
function pt_post_langs( $post_id = 0 ) {
	$langs = pt_langs();
	unset( $langs[ pt_effective_base( $post_id )['code'] ] );

	return $langs;
}

/** 每个语言要翻译的字段 */
function pt_fields() {
	$fields = (array) apply_filters( 'pt_fields', array( 'title', 'excerpt', 'body' ) );
	$fields = array_values( array_filter( array_map( 'strval', $fields ) ) );

	return $fields ? $fields : array( 'title', 'excerpt', 'body' );
}

/** 语言 + 字段 → meta 键 */
function pt_meta_key( $lang, $field ) {
	$langs = pt_langs();

	if ( ! isset( $langs[ $lang ] ) ) {
		return '';
	}

	return $langs[ $lang ]['meta_prefix'] . $field;
}

/** REST 字段名（默认 pt_translations） */
function pt_rest_field() {
	return (string) apply_filters( 'pt_rest_field', 'pt_translations' );
}

/** 某语言是否已有译文（以正文为准） */
function pt_has_translation( $post_id, $lang ) {
	$key = pt_meta_key( $lang, 'body' );
	if ( '' === $key ) {
		return false;
	}

	return '' !== trim( (string) get_post_meta( (int) $post_id, $key, true ) );
}

/* ============================================================== REST 字段 */

/** 某语言的封面附件 ID（0 = 未设置） */
function pt_featured_image_id( $post_id, $lang ) {
	$key = pt_meta_key( $lang, 'featured_image' );
	if ( '' === $key ) {
		return 0;
	}

	return absint( get_post_meta( (int) $post_id, $key, true ) );
}

/** 读取某篇文章的全部译文（只返回有内容的语言；原文语言不出现） */
function pt_get_translations( $post_id ) {
	$post_id = (int) $post_id;
	$out     = array();

	foreach ( pt_post_langs( $post_id ) as $lang => $conf ) {
		$item = array();
		$any  = false;

		foreach ( pt_fields() as $field ) {
			$value          = (string) get_post_meta( $post_id, $conf['meta_prefix'] . $field, true );
			$item[ $field ] = $value;
			if ( '' !== $value ) {
				$any = true;
			}
		}

		$img_id = pt_featured_image_id( $post_id, $lang );
		if ( $img_id ) {
			$item['featured_image']     = $img_id;
			$item['featured_image_url'] = esc_url_raw( (string) wp_get_attachment_url( $img_id ) );
			$any                        = true;
		}

		if ( $any ) {
			$out[ $lang ] = $item;
		}
	}

	return $out;
}

/** 写入一篇译文（合并语义：只写给出的字段） */
function pt_apply_translation( $post_id, $lang, $fields ) {
	$langs = pt_langs();

	if ( ! isset( $langs[ $lang ] ) || ! is_array( $fields ) ) {
		return;
	}

	foreach ( pt_fields() as $key ) {
		if ( ! array_key_exists( $key, $fields ) ) {
			continue;
		}
		$raw = $fields[ $key ];
		if ( ! is_string( $raw ) ) {
			continue;
		}
		pt_write_meta( $post_id, $langs[ $lang ]['meta_prefix'] . $key, $raw );
	}

	if ( array_key_exists( 'featured_image', $fields ) && is_numeric( $fields['featured_image'] ) ) {
		pt_write_meta( $post_id, $langs[ $lang ]['meta_prefix'] . 'featured_image', (string) (int) $fields['featured_image'] );
	}
}

add_action(
	'rest_api_init',
	static function () {
		register_rest_field(
			'post',
			pt_rest_field(),
			array(
				'get_callback'    => static function ( $post ) {
					return pt_get_translations( (int) $post['id'] );
				},
				'update_callback' => static function ( $value, $post ) {
					if ( ! is_array( $value ) ) {
						return;
					}
					/* 原文语言不收 meta 写入：它的内容就在文章自身字段里 */
					$base = pt_effective_base( $post->ID )['code'];
					foreach ( $value as $lang => $fields ) {
						if ( (string) $lang === $base ) {
							continue;
						}
						pt_apply_translation( $post->ID, (string) $lang, $fields );
					}
				},
				'schema'          => array(
					'description' => 'Per-language translations stored on this single post.',
					'type'        => 'object',
					'context'     => array( 'view', 'edit' ),
				),
			)
		);

		/* 只读：这篇文章生效的原文语言代码（站点默认或逐篇覆盖值） */
		register_rest_field(
			'post',
			'pt_base_language',
			array(
				'get_callback' => static function ( $post ) {
					return pt_effective_base( (int) $post['id'] )['code'];
				},
				'schema'       => array(
					'description' => 'Language code of the post original (native fields).',
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
				),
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
						return rest_ensure_response( pt_get_translations( (int) $request['id'] ) );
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
						$base = pt_effective_base( $id )['code'];
						foreach ( $data as $lang => $fields ) {
							if ( (string) $lang === $base ) {
								continue;
							}
							pt_apply_translation( $id, (string) $lang, $fields );
						}
						return rest_ensure_response( pt_get_translations( $id ) );
					},
				),
			)
		);
	}
);

/** 统一写入：正文保 HTML（过 wp_kses_post），标题摘要去标签，封面存附件 ID；空值删 meta */
function pt_write_meta( $post_id, $meta_key, $raw ) {
	if ( '_featured_image' === substr( $meta_key, -15 ) ) {
		$id        = absint( $raw );
		$att       = $id ? get_post( $id ) : null;
		$is_image  = $att && 'attachment' === $att->post_type && wp_attachment_is_image( $id );
		if ( $is_image ) {
			update_post_meta( (int) $post_id, $meta_key, (string) $id );
		} else {
			delete_post_meta( (int) $post_id, $meta_key );
		}
		return;
	}

	$is_body = substr( $meta_key, -5 ) === '_body';
	$clean   = $is_body ? wp_kses_post( trim( $raw ) ) : sanitize_text_field( $raw );
	if ( '' === $clean ) {
		delete_post_meta( $post_id, $meta_key );
	} else {
		update_post_meta( $post_id, $meta_key, $clean );
	}
}

/* ========================================================== 编辑页面板 */

/** pt_base_lang 的 meta 注册：让区块编辑器能读写（随文章一起保存） */
add_action(
	'init',
	static function () {
		register_post_meta(
			'post',
			'pt_base_lang',
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'sanitize_key',
				'auth_callback'     => static function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
	}
);

add_action(
	'add_meta_boxes',
	static function () {
		add_meta_box(
			'posttrans-box',
			__( 'Translations', 'post-translations' ),
			'pt_render_box',
			array( 'post' ),
			'normal',
			'high'
		);
	}
);

/** 字段 → 标签（可过滤，插件本身不写死业务含义） */
function pt_field_labels() {
	return array_merge(
		array(
			'title'   => __( 'Title', 'post-translations' ),
			'excerpt' => __( 'Excerpt', 'post-translations' ),
			'body'    => __( 'Body', 'post-translations' ),
		),
		(array) apply_filters( 'pt_field_labels', array() )
	);
}

/** 原文语言下拉的选项：站点默认 + 声明语言（去重，站点默认排第一） */
function pt_base_options() {
	$site = pt_base_language();
	$out  = array( $site['code'] => $site['label'] );

	foreach ( pt_langs() as $code => $conf ) {
		if ( $code === $site['code'] ) {
			continue; // 站点默认已在第一位，不重复出现
		}
		$out[ $code ] = $conf['label'];
	}

	return $out;
}

/**
 * howto 行：字段说明（若有）+ 字符计数。
 * 所有文本编辑栏都带计数器；min/max 来自站点 pt_field_hints（缺省 0 = 不着色）。
 */
function pt_field_counter( $id, $hint = array() ) {
	?>
	<p class="howto">
		<?php echo wp_kses_post( isset( $hint['text'] ) ? $hint['text'] : '' ); ?>
		<span class="pt-ed__count"
			data-for="<?php echo esc_attr( $id ); ?>"
			data-min="<?php echo esc_attr( isset( $hint['min'] ) ? (int) $hint['min'] : 0 ); ?>"
			data-max="<?php echo esc_attr( isset( $hint['max'] ) ? (int) $hint['max'] : 0 ); ?>"></span>
	</p>
	<?php
}

/**
 * 单个语言的封面图选择框（WordPress 原生媒体库弹窗，由 assets/admin.js 驱动）。
 *
 * $meta_key    读取现值用的 meta 键
 * $name        表单字段名（metabox 里与 meta 键同名；整篇编辑页用 pt_featured_image）
 * $id_attr     DOM id
 * $fallback_id 原文特色图像的附件 ID：译文未设封面时预览它（表单值保持为空，
 *              保存不落 meta，前端回退逻辑不变）
 */
function pt_featured_box( $post_id, $meta_key, $name, $id_attr, $fallback_id = 0 ) {
	$att_id     = absint( get_post_meta( (int) $post_id, $meta_key, true ) );
	$preview_id = $att_id ? $att_id : absint( $fallback_id );
	?>
	<div class="pt-featured" data-pt-featured="<?php echo esc_attr( $id_attr ); ?>">
		<input type="hidden" id="<?php echo esc_attr( $id_attr ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo $att_id ? esc_attr( (string) $att_id ) : ''; ?>" />
		<div class="pt-featured__preview">
			<?php if ( $preview_id ) : ?>
				<?php echo wp_get_attachment_image( $preview_id, 'medium' ); ?>
			<?php else : ?>
				<div class="pt-featured__empty"></div>
			<?php endif; ?>
		</div>
		<p class="pt-featured__links hide-if-no-js">
			<a href="#" class="pt-featured__set" data-pt-featured-set="<?php echo esc_attr( $id_attr ); ?>"><?php esc_html_e( 'Set featured image', 'post-translations' ); ?></a>
			<span class="pt-featured__sep<?php echo $att_id ? '' : ' is-hidden'; ?>">·</span>
			<a href="#" class="pt-featured__remove<?php echo $att_id ? '' : ' is-hidden'; ?>" data-pt-featured-remove="<?php echo esc_attr( $id_attr ); ?>"><?php esc_html_e( 'Remove featured image', 'post-translations' ); ?></a>
		</p>
	</div>
	<?php
}

/** 渲染「多语言译文」面板：原文一个标签页，每种译文各一个 */
function pt_render_box( $post ) {
	$langs  = pt_post_langs( $post->ID );
	$base   = pt_effective_base( $post->ID );
	$labels = pt_field_labels();
	$fields = pt_fields();

	wp_nonce_field( 'pt_save_' . $post->ID, 'pt_nonce' );
	?>
	<div class="posttrans">
		<p class="posttrans__intro">
			<?php
			printf(
				/* translators: %s: label of the post original language, e.g. English */
				esc_html__( 'The original (%s) is the title, excerpt, content and featured image in the editor above. Fill in one tab per language; any language left empty falls back to the original on the front end.', 'post-translations' ),
				esc_html( $base['label'] )
			);
			?>
		</p>

		<p class="posttrans__base">
			<label for="pt_base_lang"><strong><?php esc_html_e( 'Original language', 'post-translations' ); ?></strong></label>
			<select id="pt_base_lang" name="pt_base_lang">
				<?php foreach ( pt_base_options() as $code => $label ) : ?>
					<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $base['code'], $code ); ?>><?php
						echo esc_html(
							$code === pt_base_language()['code']
								/* translators: %s: language label */
								? sprintf( __( '%s (site default)', 'post-translations' ), $label )
								: $label
						);
					?></option>
				<?php endforeach; ?>
			</select>
			<span class="posttrans__base-hint">
				<?php esc_html_e( 'The original keeps its content in the post fields; every other declared language becomes a translation.', 'post-translations' ); ?>
			</span>
		</p>

		<nav class="nav-tab-wrapper posttrans__tabs" role="tablist">
			<button type="button" class="nav-tab nav-tab-active" data-posttrans-tab="<?php echo esc_attr( $base['code'] ); ?>">
				<?php
				printf(
					/* translators: %s: label of the original language */
					esc_html__( '%s (original)', 'post-translations' ),
					esc_html( $base['label'] )
				);
				?>
			</button>
			<?php foreach ( $langs as $lang => $conf ) : ?>
				<button type="button" class="nav-tab" data-posttrans-tab="<?php echo esc_attr( $lang ); ?>">
					<?php echo esc_html( $conf['label'] ); ?>
					<?php if ( pt_has_translation( $post->ID, $lang ) ) : ?>
						<span class="posttrans__dot" title="<?php esc_attr_e( 'Translation exists', 'post-translations' ); ?>"></span>
					<?php endif; ?>
				</button>
			<?php endforeach; ?>
		</nav>

		<div class="posttrans__panel is-active" data-posttrans-panel="<?php echo esc_attr( $base['code'] ); ?>">
			<p class="posttrans__hint">
				<?php
				printf(
					wp_kses(
						/* translators: %s: name of the filter, wrapped in <code> */
						__( 'The original content lives in the editor above — nothing to fill in here. Languages are declared through the %s filter.', 'post-translations' ),
						array( 'code' => array() )
					),
					'<code>pt_languages</code>'
				);
				?>
			</p>
		</div>

		<?php
		foreach ( $langs as $lang => $conf ) :
			?>
			<div class="posttrans__panel" data-posttrans-panel="<?php echo esc_attr( $lang ); ?>">
				<?php
				foreach ( $fields as $field ) :
					$key   = $conf['meta_prefix'] . $field;
					$value = (string) get_post_meta( $post->ID, $key, true );
					$label = isset( $labels[ $field ] ) ? $labels[ $field ] : $field;

					/* 封面图插在正文之前：与整篇编辑页同一顺序 */
					if ( 'body' === $field ) :
						?>
						<p class="posttrans__field">
							<label for="<?php echo esc_attr( $conf['meta_prefix'] . 'featured_image' ); ?>"><?php esc_html_e( 'Featured image', 'post-translations' ); ?></label>
							<?php pt_featured_box( $post->ID, $conf['meta_prefix'] . 'featured_image', $conf['meta_prefix'] . 'featured_image', $conf['meta_prefix'] . 'featured_image', get_post_thumbnail_id( $post->ID ) ); ?>
						</p>
						<?php
					endif;
					?>
					<p class="posttrans__field">
						<label for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
						<?php if ( 'body' === $field ) : ?>
							<?php
							/*
							 * 这里只输出 textarea，可视化编辑器由 assets/admin.js 在切到该标签页时
							 * 用 wp.editor.initialize() 懒初始化：隐藏容器里初始化 TinyMCE 会量到 0 宽高。
							 * 必须 wpautop=false，否则保存时会把正文里的 <p> 全部剥掉。
							 */
							wp_editor(
								$value,
								$key,
								array(
									'textarea_name' => $key,
									'textarea_rows' => 16,
									'media_buttons' => false,
									'quicktags'     => false,
									'tinymce'       => false,
								)
							);
							?>
						<?php elseif ( 'excerpt' === $field ) : ?>
							<textarea
								class="widefat"
								rows="3"
								id="<?php echo esc_attr( $key ); ?>"
								name="<?php echo esc_attr( $key ); ?>"
							><?php echo esc_textarea( $value ); ?></textarea>
						<?php else : ?>
							<input
								type="text"
								class="widefat"
								id="<?php echo esc_attr( $key ); ?>"
								name="<?php echo esc_attr( $key ); ?>"
								value="<?php echo esc_attr( $value ); ?>"
							/>
						<?php endif; ?>
						<span class="posttrans__count" data-for="<?php echo esc_attr( $key ); ?>"></span>
					</p>
				<?php endforeach; ?>
			</div>
		<?php endforeach; ?>
	</div>
	<?php
}

/* ============================================================ 保存 */

add_action(
	'save_post',
	static function ( $post_id, $post ) {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( 'post' !== $post->post_type ) {
			return;
		}
		if ( ! isset( $_POST['pt_nonce'] ) ) {
			return; // 不是本面板提交的表单（如 REST 保存）——不碰译文
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pt_nonce'] ) ), 'pt_save_' . $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		/* 原文语言（逐篇覆盖；空值=回到站点默认） */
		if ( isset( $_POST['pt_base_lang'] ) ) {
			$code = sanitize_key( wp_unslash( $_POST['pt_base_lang'] ) );
			if ( '' === $code ) {
				delete_post_meta( $post_id, 'pt_base_lang' );
			} elseif ( isset( pt_base_options()[ $code ] ) ) {
				update_post_meta( $post_id, 'pt_base_lang', $code );
			}
		}

		$fields = pt_fields();
		foreach ( pt_post_langs( $post_id ) as $conf ) {
			foreach ( $fields as $key ) {
				$field = $conf['meta_prefix'] . $key;
				if ( ! isset( $_POST[ $field ] ) ) {
					continue;
				}
				pt_write_meta( $post_id, $field, wp_unslash( $_POST[ $field ] ) );
			}

			$img = $conf['meta_prefix'] . 'featured_image';
			if ( isset( $_POST[ $img ] ) ) {
				pt_write_meta( $post_id, $img, wp_unslash( $_POST[ $img ] ) );
			}
		}
	},
	10,
	2
);

/* ====================================================== 单语言编辑页 */

/**
 * 某个语言的整篇编辑页地址。
 *
 * 点列表里的语言入口就落到这里：标题、摘要、正文全是这一语言的内容，
 * 保存只写文章 meta，原文一个字都不动。
 * 这样分语种写 SEO 文案时不用在两个框之间来回对照。
 */
function pt_editor_url( $post_id, $lang ) {
	return add_query_arg(
		array(
			'page' => 'pt-editor',
			'post' => (int) $post_id,
			'lang' => $lang,
		),
		admin_url( 'admin.php' )
	);
}

add_action(
	'admin_menu',
	static function () {
		$hook = add_submenu_page(
			null,          // 父级为 null：不出现在菜单里，只能从语言列进来
			__( 'Edit translation', 'post-translations' ),
			__( 'Edit translation', 'post-translations' ),
			'edit_posts',
			'pt-editor',
			'pt_render_editor_page'
		);
		if ( ! $hook ) {
			return;
		}
		add_action( 'load-' . $hook, 'pt_handle_editor_save' );
		add_action(
			'load-' . $hook,
			static function () {
				/* 让左侧「文章」菜单保持高亮，不显得像掉进了别的模块 */
				add_filter(
					'parent_file',
					static function () {
						return 'edit.php';
					}
				);
			}
		);
	}
);

/** 保存译文（PRG：写库后 302 回本页，刷新不会重复提交） */
function pt_handle_editor_save() {
	if ( ! isset( $_POST['pt_editor_save'] ) ) {
		return;
	}

	$post_id = isset( $_POST['pt_post'] ) ? (int) $_POST['pt_post'] : 0;
	$lang    = isset( $_POST['pt_lang'] ) ? sanitize_key( wp_unslash( $_POST['pt_lang'] ) ) : '';
	$langs   = pt_post_langs( $post_id );

	if ( ! $post_id || ! isset( $langs[ $lang ] ) ) {
		wp_die( esc_html__( 'Missing parameters.', 'post-translations' ) );
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		wp_die( esc_html__( 'You are not allowed to edit this post.', 'post-translations' ) );
	}
	check_admin_referer( 'pt_editor_' . $post_id . '_' . $lang );

	foreach ( pt_fields() as $field ) {
		if ( ! isset( $_POST[ 'pt_' . $field ] ) ) {
			continue;
		}
		pt_write_meta(
			$post_id,
			$langs[ $lang ]['meta_prefix'] . $field,
			wp_unslash( $_POST[ 'pt_' . $field ] )
		);
	}

	if ( isset( $_POST['pt_featured_image'] ) ) {
		pt_write_meta( $post_id, $langs[ $lang ]['meta_prefix'] . 'featured_image', wp_unslash( $_POST['pt_featured_image'] ) );
	}

	wp_safe_redirect( add_query_arg( 'updated', '1', pt_editor_url( $post_id, $lang ) ) );
	exit;
}

/**
 * 每个字段的说明与字数建议（可选，由站点通过 pt_field_hints 注入）。
 *
 * 返回 field => [ 'text' => '说明文字', 'min' => 70, 'max' => 160 ]。
 * 带 min/max 的字段会显示实时字符计数并按区间着色。
 */
function pt_field_hints() {
	return (array) apply_filters( 'pt_field_hints', array() );
}

function pt_render_editor_page() {
	$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
	$post    = get_post( $post_id );
	$langs   = pt_post_langs( $post_id );
	$base    = pt_effective_base( $post_id );

	if ( ! $post || 'post' !== $post->post_type ) {
		printf(
			'<div class="wrap"><h1>%s</h1><p>%s</p></div>',
			esc_html__( 'Edit translation', 'post-translations' ),
			esc_html__( 'The post does not exist or has been deleted.', 'post-translations' )
		);
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		wp_die( esc_html__( 'You are not allowed to edit this post.', 'post-translations' ) );
	}

	$lang = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : '';
	if ( ! isset( $langs[ $lang ] ) ) {
		$keys = array_keys( $langs );
		$lang = $keys ? (string) $keys[0] : '';
	}
	if ( '' === $lang ) {
		printf(
			'<div class="wrap"><h1>%s</h1><p>%s</p></div>',
			esc_html__( 'Edit translation', 'post-translations' ),
			wp_kses(
				/* translators: %s: name of the filter, wrapped in <code> */
				sprintf( __( 'No languages have been declared yet. Add them through the %s filter.', 'post-translations' ), '<code>pt_languages</code>' ),
				array( 'code' => array() )
			)
		);
		return;
	}
	if ( $lang === $base['code'] ) {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Edit translation', 'post-translations' ); ?></h1>
			<hr class="wp-header-end" />
			<div class="notice notice-info"><p>
				<?php
				printf(
					/* translators: %s: language label */
					esc_html__( 'This post is written in %s, so its content lives in the post fields.', 'post-translations' ),
					esc_html( $base['label'] )
				);
				?>
				<a href="<?php echo esc_url( (string) get_edit_post_link( $post_id ) ); ?>"><?php esc_html_e( 'Open the post editor', 'post-translations' ); ?></a>
			</p></div>
		</div>
		<?php
		return;
	}

	$conf   = $langs[ $lang ];
	$labels = pt_field_labels();
	$hints  = pt_field_hints();
	$fields = pt_fields();
	$values = array();

	foreach ( $fields as $field ) {
		$values[ $field ] = (string) get_post_meta( $post_id, $conf['meta_prefix'] . $field, true );
	}

	?>
	<div class="wrap pt-ed">
		<h1 class="wp-heading-inline">
			<?php
			printf(
				/* translators: %s: language label, e.g. French */
				esc_html__( 'Edit %s translation', 'post-translations' ),
				esc_html( $conf['label'] )
			);
			?>
		</h1>
		<a class="page-title-action" href="<?php echo esc_url( (string) get_edit_post_link( $post_id ) ); ?>">
			<?php
			printf(
				/* translators: %s: label of the original language */
				esc_html__( 'Edit %s original', 'post-translations' ),
				esc_html( $base['label'] )
			);
			?>
		</a>
		<hr class="wp-header-end" />

		<?php if ( isset( $_GET['updated'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p>
				<?php
				printf(
					/* translators: %s: language label */
					esc_html__( 'Saved the %s translation.', 'post-translations' ),
					esc_html( $conf['label'] )
				);
				?>
			</p></div>
		<?php endif; ?>

		<p class="pt-ed__source">
			<?php esc_html_e( 'Original:', 'post-translations' ); ?>
			<strong><?php echo esc_html( get_the_title( $post ) ); ?></strong>
		</p>

		<nav class="nav-tab-wrapper pt-ed__langs">
			<a class="nav-tab" href="<?php echo esc_url( (string) get_edit_post_link( $post_id ) ); ?>">
				<?php
				printf(
					/* translators: %s: label of the original language */
					esc_html__( '%s (original)', 'post-translations' ),
					esc_html( $base['label'] )
				);
				?>
			</a>
			<?php foreach ( $langs as $code => $item ) : ?>
				<a class="nav-tab<?php echo $code === $lang ? ' nav-tab-active' : ''; ?>"
					href="<?php echo esc_url( pt_editor_url( $post_id, $code ) ); ?>">
					<?php echo esc_html( $item['label'] ); ?>
					<?php if ( pt_has_translation( $post_id, $code ) ) : ?>
						<span class="pt-ed__dot" title="<?php esc_attr_e( 'Has content', 'post-translations' ); ?>"></span>
					<?php endif; ?>
				</a>
			<?php endforeach; ?>
		</nav>

		<form method="post" action="<?php echo esc_url( pt_editor_url( $post_id, $lang ) ); ?>" class="pt-ed__form">
			<?php wp_nonce_field( 'pt_editor_' . $post_id . '_' . $lang ); ?>
			<input type="hidden" name="pt_editor_save" value="1" />
			<input type="hidden" name="pt_post" value="<?php echo (int) $post_id; ?>" />
			<input type="hidden" name="pt_lang" value="<?php echo esc_attr( $lang ); ?>" />

			<div id="poststuff">
				<div id="post-body" class="metabox-holder columns-1">
					<div id="post-body-content">

						<?php
						/*
						 * 标题也占一个原版 postbox：与摘要/封面图同一套表头；
						 * 框体保持核心 #titlediv 的 1.7em 规格，空值时显示
						 * 原版式占位标签（聚焦即隐藏，由页尾 JS 控制）。
						 */
						if ( in_array( 'title', $fields, true ) ) :
							?>
							<div class="postbox">
								<div class="postbox-header"><h2 class="hndle"><?php echo esc_html( isset( $labels['title'] ) ? $labels['title'] : 'Title' ); ?></h2></div>
								<div class="inside">
									<div id="titlediv">
										<div id="titlewrap">
											<label id="pt_title-prompt" class="pt-ed__prompt" for="pt_title"><?php echo esc_html( isset( $labels['title'] ) ? $labels['title'] : 'Title' ); ?></label>
											<input type="text" id="pt_title" name="pt_title" value="<?php echo esc_attr( isset( $values['title'] ) ? $values['title'] : '' ); ?>" autocomplete="off" />
										</div>
									</div>
									<?php pt_field_counter( 'pt_title', isset( $hints['title'] ) ? (array) $hints['title'] : array() ); ?>
								</div>
							</div>
						<?php endif; ?>

						<?php
						/*
						 * 其余字段各占一个原版 postbox（hndle 标题 + inside 内边距）。
						 * 封面图插在正文之前：封面属于"先看一眼"的属性，正文最长。
						 * 所有文本编辑栏（标题/摘要/正文/自定义字段）都带字符计数器。
						 */
						foreach ( $fields as $field ) :
							if ( 'title' === $field ) {
								continue;
							}
							$id    = 'pt_' . $field;
							$label = isset( $labels[ $field ] ) ? $labels[ $field ] : $field;
							$hint  = isset( $hints[ $field ] ) ? (array) $hints[ $field ] : array();

							if ( 'body' === $field ) :
								?>
								<div class="postbox">
									<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Featured image', 'post-translations' ); ?></h2></div>
									<div class="inside">
										<?php pt_featured_box( $post_id, $conf['meta_prefix'] . 'featured_image', 'pt_featured_image', 'pt_featured_image', get_post_thumbnail_id( $post_id ) ); ?>
										<p class="howto"><?php esc_html_e( 'Leave empty to use the original featured image.', 'post-translations' ); ?></p>
									</div>
								</div>
								<?php
							endif;
							?>
							<div class="postbox<?php echo 'body' === $field ? ' pt-ed__bodybox' : ''; ?>">
								<div class="postbox-header"><h2 class="hndle"><?php echo esc_html( $label ); ?></h2></div>
								<div class="inside">
									<?php if ( 'body' === $field ) : ?>
										<?php
										/*
										 * wpautop 必须关掉：默认的经典编辑器靠前端 wpautop 把空行变成 <p>，
										 * 所以它保存时会把 <p> 全部剥掉。译文是原样输出给前端的，
										 * 一旦被剥就没有段落结构了 —— 这里要求编辑器保留标签。
										 */
										wp_editor(
											$values[ $field ],
											$id,
											array(
												'textarea_name' => $id,
												'textarea_rows' => 22,
												'media_buttons' => false,
												'quicktags'     => true,
												'tinymce'       => array(
													'wpautop'          => false,
													'wp_autoresize_on' => true,
												),
											)
										);
										?>
									<?php elseif ( 'excerpt' === $field ) : ?>
										<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $id ); ?>"
											class="pt-ed__excerpt"
											placeholder="<?php echo esc_attr( $label ); ?>"><?php echo esc_textarea( $values[ $field ] ); ?></textarea>
									<?php else : ?>
										<input type="text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $id ); ?>"
											class="widefat" value="<?php echo esc_attr( $values[ $field ] ); ?>"
											placeholder="<?php echo esc_attr( $label ); ?>" autocomplete="off" />
									<?php endif; ?>

									<?php pt_field_counter( $id, $hint ); ?>
								</div>
							</div>
						<?php endforeach; ?>

					</div>
				</div>
			</div>

			<p class="pt-ed__actions">
				<button type="submit" class="button button-primary button-large">
					<?php
					printf(
						/* translators: %s: language label */
						esc_html__( 'Save %s translation', 'post-translations' ),
						esc_html( $conf['label'] )
					);
					?>
				</button>
				<span class="pt-ed__note">
					<?php
					printf(
						/* translators: %s: label of the original language */
						esc_html__( 'Only this translation is written; the %s original stays untouched.', 'post-translations' ),
						esc_html( $base['label'] )
					);
					?>
				</span>
			</p>
		</form>
	</div>
	<script>
	window.ptEdI18n = <?php echo wp_json_encode(
		array(
			'charOne'  => __( '%s character', 'post-translations' ),
			'charMany' => __( '%s characters', 'post-translations' ),
		)
	); ?>;
	(function () {
		function refresh(box) {
			var field = document.getElementById(box.getAttribute("data-for"));
			if (!field) return;
			var n = (field.value || "").trim().length;
			var min = parseInt(box.getAttribute("data-min"), 10) || 0;
			var max = parseInt(box.getAttribute("data-max"), 10) || 0;
			var tpl = n === 1 ? window.ptEdI18n.charOne : window.ptEdI18n.charMany;
			box.textContent = tpl.replace("%s", n);
			box.className = "pt-ed__count";
			if (max && n > max) box.className += " is-long";
			else if (min && n < min) box.className += " is-short";
			else if (n > 0) box.className += " is-ok";
		}
		Array.prototype.forEach.call(document.querySelectorAll(".pt-ed__count"), function (box) {
			var field = document.getElementById(box.getAttribute("data-for"));
			if (!field) return;
			field.addEventListener("input", function () { refresh(box); });
			/* 可视化编辑器的内容不触发 textarea 的 input 事件，编辑器就绪后单独绑定 */
			(function bindEditor(tries) {
				var ed = window.tinymce && window.tinymce.get && window.tinymce.get(field.id);
				if (ed) {
					ed.on("change keyup SetContent undo redo", function () { ed.save(); refresh(box); });
					refresh(box);
					return;
				}
				if (tries > 0) setTimeout(function () { bindEditor(tries - 1); }, 300);
			})(10);
			refresh(box);
		});
		/* 标题占位标签：核心 post.js 同款行为——聚焦即隐藏，失焦且为空才出现 */
		(function () {
			var title = document.getElementById("pt_title");
			var prompt = document.getElementById("pt_title-prompt");
			if (!title || !prompt) return;
			function update() { prompt.style.display = title.value ? "none" : ""; }
			title.addEventListener("focus", function () { prompt.style.display = "none"; });
			title.addEventListener("blur", update);
			title.addEventListener("input", update);
			update();
		})();
		/* 提交前把可视化编辑器的内容同步回 textarea */
		document.addEventListener("submit", function () {
			if (window.tinymce && typeof window.tinymce.triggerSave === "function") window.tinymce.triggerSave();
		}, true);
	})();
	</script>
	<?php
}

/* ============================================================ 列表语言列 */

/**
 * 列表列用的语言清单：该篇的原文语言 + 各译文语言。
 *
 * 原文语言的入口是文章本身；其它语言进「单语言整篇编辑页」。
 *
 * @return array<string, array{label:string, short:string, base:bool, has:bool, url:string}>
 */
function pt_column_langs( $post_id ) {
	$post_id = (int) $post_id;
	$base    = pt_effective_base( $post_id );

	$out = array(
		$base['code'] => array(
			'label' => $base['label'],
			'short' => $base['short'],
			'base'  => true,
			'has'   => true,
			'url'   => (string) get_edit_post_link( $post_id, 'raw' ),
		),
	);

	foreach ( pt_post_langs( $post_id ) as $lang => $conf ) {
		$out[ $lang ] = array(
			'label' => $conf['label'],
			'short' => $conf['short'],
			'base'  => false,
			'has'   => pt_has_translation( $post_id, $lang ),
			'url'   => pt_editor_url( $post_id, $lang ),
		);
	}

	return $out;
}

add_filter(
	'manage_post_posts_columns',
	static function ( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['pt_lang'] = __( 'Languages', 'post-translations' );
			}
		}
		if ( ! isset( $out['pt_lang'] ) ) {
			$out['pt_lang'] = __( 'Languages', 'post-translations' );
		}
		return $out;
	}
);

add_action(
	'manage_post_posts_custom_column',
	static function ( $column, $post_id ) {
		if ( 'pt_lang' !== $column ) {
			return;
		}

		/*
		 * 每种语言一行「圆点 + 语言」，样式对齐询盘列表的「发信状态」列：
		 * 有内容 = 绿点 / 缺译文 = 灰环空心；原文语言加粗。
		 */
		echo '<div class="pt-langs">';
		foreach ( pt_column_langs( $post_id ) as $lang => $conf ) {
			if ( $conf['base'] ) {
				$state = 'is-ok';
				$title = sprintf(
					/* translators: %s: label of the original language */
					__( 'Edit the %s original', 'post-translations' ),
					$conf['label']
				);
			} elseif ( $conf['has'] ) {
				$state = 'is-ok';
				$title = sprintf(
					/* translators: %s: language label */
					__( 'Edit %s translation', 'post-translations' ),
					$conf['label']
				);
			} else {
				$state = 'is-none';
				$title = sprintf(
					/* translators: %s: language label */
					__( 'Add %s translation', 'post-translations' ),
					$conf['label']
				);
			}

			printf(
				'<a class="pt-lang%1$s" href="%2$s" title="%3$s"><i class="pt-dot %4$s" aria-hidden="true"></i>%5$s</a>',
				$conf['base'] ? ' is-base' : '',
				esc_url( $conf['url'] ),
				esc_attr( $title ),
				esc_attr( $state ),
				esc_html( $conf['short'] )
			);
		}
		echo '</div>';
	},
	10,
	2
);

/** 语言列样式（每行「圆点 + 语言」，与询盘中心发信状态列同一套规格） */
add_action(
	'admin_head-edit.php',
	static function () {
		echo '<style>
.fixed .column-pt_lang { width: 96px; }
.pt-langs { display: block; }
.pt-lang { display: block; font-size: 12px; line-height: 1.9; color: #50575e; text-decoration: none; white-space: nowrap; }
.pt-lang:hover { color: #2271b1; }
.pt-lang.is-base { font-weight: 600; }
.pt-dot { display: inline-block; width: 9px; height: 9px; margin-right: 6px; border-radius: 50%; vertical-align: -1px; }
.pt-dot.is-ok { background: #00a32a; }
.pt-dot.is-none { box-shadow: inset 0 0 0 1.5px #c3c4c7; }
</style>';
	}
);

/** 列表顶部：按译文缺失筛选 */
add_action(
	'restrict_manage_posts',
	static function ( $post_type ) {
		if ( 'post' !== $post_type ) {
			return;
		}
		$current = isset( $_GET['pt_missing'] ) ? sanitize_key( wp_unslash( $_GET['pt_missing'] ) ) : '';
		printf(
			'<select name="pt_missing"><option value="">%s</option>',
			esc_html__( 'All translation statuses', 'post-translations' )
		);
		foreach ( pt_langs() as $lang => $conf ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $lang ),
				selected( $current, $lang, false ),
				esc_html(
					sprintf(
						/* translators: %s: language label */
						__( 'Missing %s translation', 'post-translations' ),
						$conf['label']
					)
				)
			);
		}
		echo '</select>';
	}
);

add_action(
	'pre_get_posts',
	static function ( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}
		$post_type = $query->get( 'post_type' );
		if ( 'post' !== $post_type ) {
			return;
		}
		$lang  = isset( $_GET['pt_missing'] ) ? sanitize_key( wp_unslash( $_GET['pt_missing'] ) ) : '';
		$langs = pt_langs();
		if ( '' === $lang || ! isset( $langs[ $lang ] ) ) {
			return;
		}
		/*
		 * 注意：(array) $query->get('meta_query') 在没设过时是 ['']（WP_Query 返回空串），
		 * 直接 array_merge 会在数组里塞进一个字符串元素，meta_query 解析会出错。
		 * 先把非数组元素过滤掉再追加。
		 *
		 * 选某语言缺译时，要把「原文就是该语言」的文章排除掉：
		 * pt_base_lang 不存在（跟站点默认一致）或 != 所选语言，且 body meta 不存在。
		 */
		$meta_query = array_values( array_filter( (array) $query->get( 'meta_query' ), 'is_array' ) );
		$meta_query[] = array(
			'relation' => 'AND',
			array(
				'relation' => 'OR',
				array(
					'key'     => 'pt_base_lang',
					'value'   => $lang,
					'compare' => '!=',
				),
				array(
					'key'     => 'pt_base_lang',
					'compare' => 'NOT EXISTS',
				),
			),
			array(
				'key'     => $langs[ $lang ]['meta_prefix'] . 'body',
				'compare' => 'NOT EXISTS',
			),
		);

		$query->set( 'meta_query', $meta_query );
	}
);

/* ============================================ 区块编辑器：侧边栏面板 */

/**
 * 区块编辑器里经典 metabox 的可发现性很差（默认折叠在编辑器最底部），
 * 所以再提供一个原生侧边栏面板 + 全屏弹窗，作为主入口。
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
			plugins_url( 'assets/editor.js', __FILE__ ),
			array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-i18n', 'wp-block-editor' ),
			PT_VERSION,
			true
		);

		$langs = array();
		foreach ( pt_langs() as $code => $conf ) {
			$langs[] = array(
				'code'  => $code,
				'label' => $conf['label'],
				'short' => $conf['short'],
			);
		}
		$base = pt_base_language();
		/*
		 * open_lang：从列表页点某个语言的编辑入口进来时带着 ?pt_lang=xx，
		 * 前端据此直接弹出该语言的编辑框，少一次点击。
		 */
		$open_lang = isset( $_GET['pt_lang'] ) ? sanitize_key( wp_unslash( $_GET['pt_lang'] ) ) : '';
		wp_add_inline_script(
			'posttrans-editor',
			'window.ptEditor = ' . wp_json_encode(
				array(
					'langs'      => $langs,
					'base'       => $base['code'],
					'baseLabel'  => $base['label'],
					'root'       => esc_url_raw( rest_url( 'post-translations/v1/' ) ),
					'nonce'      => wp_create_nonce( 'wp_rest' ),
					'openLang'   => $open_lang,
					'editorBase' => admin_url( 'admin.php?page=pt-editor' ),
				)
			) . ';',
			'before'
		);
	}
);

/* ========================================================== 后台资源 */

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		/* 单语言编辑页：可视化编辑器 + 媒体库弹窗 + 同一套选择器脚本 */
		if ( 'admin_page_pt-editor' === $hook ) {
			wp_enqueue_editor();
			wp_enqueue_media();
			wp_enqueue_script(
				'posttrans-admin',
				plugins_url( 'assets/admin.js', __FILE__ ),
				array( 'jquery', 'wp-editor', 'wp-api-fetch' ),
				PT_VERSION,
				true
			);
			wp_add_inline_script(
				'posttrans-admin',
				'window.ptAdmin = ' . wp_json_encode( pt_admin_config() ) . ';',
				'before'
			);
			wp_register_style( 'posttrans-editor-page', false, array(), PT_VERSION );
			wp_enqueue_style( 'posttrans-editor-page' );
			wp_add_inline_style( 'posttrans-editor-page', pt_editor_page_css() );
			return;
		}

		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		wp_enqueue_editor();
		wp_enqueue_media();
		wp_enqueue_script(
			'posttrans-admin',
			plugins_url( 'assets/admin.js', __FILE__ ),
			array( 'jquery', 'wp-editor', 'wp-api-fetch' ),
			PT_VERSION,
			true
		);
		wp_add_inline_script(
			'posttrans-admin',
			'window.ptAdmin = ' . wp_json_encode( pt_admin_config() ) . ';',
			'before'
		);
		wp_register_style( 'posttrans-admin', false, array(), PT_VERSION );
		wp_enqueue_style( 'posttrans-admin' );
		wp_add_inline_style( 'posttrans-admin', pt_admin_css() );
	}
);

/** admin.js 的运行时配置（语言入口高亮 + 媒体弹窗文案 + 计数器词条） */
function pt_admin_config() {
	return array(
		'openLang'   => isset( $_GET['pt_lang'] ) ? sanitize_key( wp_unslash( $_GET['pt_lang'] ) ) : '',
		'mediaTitle' => __( 'Choose the featured image for this translation', 'post-translations' ),
		'mediaUse'   => __( 'Use as featured image', 'post-translations' ),
		'charOne'    => __( '%s character', 'post-translations' ),
		'charMany'   => __( '%s characters', 'post-translations' ),
	);
}

/** 单语言编辑页样式：只补核心没覆盖的部分，规格全部抄自 wp-admin（edit.css/common.css） */
function pt_editor_page_css() {
	return '
.pt-ed { max-width: 1040px; }
.pt-ed .wp-heading-inline { margin-inline-end: 10px; }
.pt-ed__source { margin: 14px 0 0; color: #50575e; }
.pt-ed__source a { text-decoration: none; }
.pt-ed__sep { margin: 0 8px; color: #c3c4c7; }
.pt-ed__langs { margin: 18px 0 20px; }
.pt-ed__dot { display: inline-block; width: 6px; height: 6px; margin-inline-start: 6px; border-radius: 50%; background: #00a32a; vertical-align: middle; }
/* 标题：#titlediv/#title 的核心规格（edit.css），补回默认输入框边框 */
.pt-ed #titlediv { position: relative; margin: 0 0 4px; }
.pt-ed #titlewrap { border: 0; padding: 0; }
.pt-ed #pt_title {
	padding: 3px 8px;
	font-size: 1.7em;
	line-height: 100%;
	height: 1.7em;
	width: 100%;
	outline: none;
	margin: 0 0 3px;
	background-color: #fff;
	border: 1px solid #8c8f94;
	border-radius: 3px;
	box-sizing: border-box;
}
.pt-ed #pt_title:focus { border-color: #2271b1; box-shadow: 0 0 0 1px #2271b1; }
.pt-ed .pt-ed__prompt { color: #646970; position: absolute; font-size: 1.7em; padding: 9px 10px; pointer-events: none; }
/* 摘要：#excerpt 的核心规格；postbox 结构与其余间距全部来自核心 common.css。
   #post-body/#post-body-content 的核心浮动是为「右侧发布框」准备的，本页没有侧栏，全部撤掉 */
.pt-ed #post-body { float: none; margin-right: 0; width: auto; }
.pt-ed #post-body-content { float: none; width: auto; min-width: 0; }
.pt-ed .pt-ed__excerpt { display: block; width: 100%; height: 4em; margin: 12px 0 0; }
/* inside 顶部补齐间距（核心 .inside 顶部为 0，第一行内容会贴住表头） */
.pt-ed .postbox .inside { padding-top: 12px; }
/* 标题框在 postbox 里保持 1.7em */
.pt-ed .postbox .inside #titlediv { margin: 0; }
.pt-ed .postbox .inside #pt_title { margin: 0; }
.pt-ed .pt-ed__count { margin-inline-start: 6px; }
.pt-ed .pt-ed__count.is-ok { color: #007017; }
.pt-ed .pt-ed__count.is-short { color: #996800; }
.pt-ed .pt-ed__count.is-long { color: #b32d2e; }
.pt-ed .howto { margin: 6px 0 0; }
.pt-ed .pt-featured { margin-top: 12px; }
.pt-ed__actions { display: flex; align-items: center; gap: 14px; margin: 16px 0 40px; }
.pt-ed__note { color: #646970; font-size: 12px; }
' . pt_featured_css();
}

/** 面板样式（内联，省一个请求） */
function pt_admin_css() {
	return '
.posttrans__intro { max-width: 78ch; margin: 4px 0 12px; color: #50575e; }
.posttrans__hint { max-width: 78ch; color: #646970; font-size: 12px; line-height: 1.6; }
.posttrans__base { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0 0 14px; }
.posttrans__base select { max-width: 220px; }
.posttrans__base-hint { flex-basis: 100%; color: #646970; font-size: 12px; }
.posttrans__tabs { margin-bottom: 12px; }
.posttrans__dot { display: inline-block; width: 6px; height: 6px; margin-inline-start: 6px; border-radius: 50%; background: #00a32a; vertical-align: middle; }
.posttrans__panel { display: none; padding-top: 8px; }
.posttrans__panel.is-active { display: block; }
.posttrans__field { margin: 0 0 12px; }
.posttrans__field > label { display: block; margin-bottom: 4px; font-weight: 600; }
.posttrans .wp-editor-wrap { margin-bottom: 8px; }
.posttrans__count { display: block; margin-top: 4px; color: #646970; font-size: 12px; }
.posttrans__featured { max-width: 420px; }
' . pt_featured_css();
}

/** 封面选择框样式（metabox 与整篇编辑页共用） */
function pt_featured_css() {
	return '
.pt-featured__preview img { display: block; max-width: 100%; height: auto; border: 1px solid #dcdcde; border-radius: 2px; }
.pt-featured__empty { box-sizing: border-box; width: 100%; height: 110px; border: 1px dashed #c3c4c7; border-radius: 2px; background: #f6f7f7; }
.pt-featured__links { margin: 6px 0 0; }
.pt-featured__links .is-hidden { display: none; }
.pt-featured__sep { margin: 0 6px; color: #c3c4c7; }
';
}

/* ====================================================== 未配置语言提示 */

add_action(
	'admin_notices',
	static function () {
		if ( pt_langs() ) {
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
					'<code>pt_languages</code>'
				);
				?>
			</p>
			<pre>add_filter( 'pt_languages', function ( $langs ) {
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
