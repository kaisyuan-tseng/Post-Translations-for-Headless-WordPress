<?php
/**
 * Post Translations — 后台整篇译文编辑页
 *
 * @package PostTranslations
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** 字段 → 标签（可过滤，插件本身不写死业务含义） */
function posttrans_field_labels() {
	return array_merge(
		array(
			'title'   => __( 'Title', 'post-translations' ),
			'excerpt' => __( 'Excerpt', 'post-translations' ),
			'body'    => __( 'Body', 'post-translations' ),
		),
		(array) apply_filters( 'posttrans_field_labels', array() )
	);
}

/**
 * Howto 行：字段说明（若有）+ 字符计数。
 *
 * 所有文本编辑栏都带计数器；min/max 来自站点 posttrans_field_hints。
 *
 * @param string $id   计数器对应的表单字段 DOM id.
 * @param array  $hint 该字段的说明与字数区间：text / min / max；缺省 0 表示不着色.
 * @return void
 */
function posttrans_field_counter( $id, $hint = array() ) {
	?>
	<p class="howto">
		<?php echo wp_kses_post( isset( $hint['text'] ) ? $hint['text'] : '' ); ?>
		<span class="posttrans-ed__count"
			data-for="<?php echo esc_attr( $id ); ?>"
			data-min="<?php echo esc_attr( isset( $hint['min'] ) ? (int) $hint['min'] : 0 ); ?>"
			data-max="<?php echo esc_attr( isset( $hint['max'] ) ? (int) $hint['max'] : 0 ); ?>"></span>
	</p>
	<?php
}

/**
 * 单个语言的封面图选择框（WordPress 原生媒体库弹窗，由 assets/admin.js 驱动）。
 *
 * @param int    $post_id     文章 ID.
 * @param string $meta_key    读取现值用的 meta 键.
 * @param string $name        表单字段名（整篇编辑页用 posttrans_featured_image）.
 * @param string $id_attr     DOM id.
 * @param int    $fallback_id 原文特色图像的附件 ID：译文未设封面时预览它；表单值保持为空，
 *                            保存不落 meta，前端回退逻辑不变.
 * @return void
 */
function posttrans_featured_box( $post_id, $meta_key, $name, $id_attr, $fallback_id = 0 ) {
	$att_id     = absint( get_post_meta( (int) $post_id, $meta_key, true ) );
	$preview_id = $att_id ? $att_id : absint( $fallback_id );
	?>
	<div class="posttrans-featured" data-posttrans-featured="<?php echo esc_attr( $id_attr ); ?>">
		<input type="hidden" id="<?php echo esc_attr( $id_attr ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo $att_id ? esc_attr( (string) $att_id ) : ''; ?>" />
		<div class="posttrans-featured__preview">
			<?php if ( $preview_id ) : ?>
				<?php echo wp_get_attachment_image( $preview_id, 'medium' ); ?>
			<?php else : ?>
				<div class="posttrans-featured__empty"></div>
			<?php endif; ?>
		</div>
		<p class="posttrans-featured__links hide-if-no-js">
			<a href="#" class="posttrans-featured__set" data-posttrans-featured-set="<?php echo esc_attr( $id_attr ); ?>"><?php esc_html_e( 'Set featured image', 'post-translations' ); ?></a>
			<span class="posttrans-featured__sep<?php echo $att_id ? '' : ' is-hidden'; ?>">·</span>
			<a href="#" class="posttrans-featured__remove<?php echo $att_id ? '' : ' is-hidden'; ?>" data-posttrans-featured-remove="<?php echo esc_attr( $id_attr ); ?>"><?php esc_html_e( 'Remove featured image', 'post-translations' ); ?></a>
		</p>
	</div>
	<?php
}

/* ====================================================== 单语言编辑页 */

/**
 * 某个语言的整篇编辑页地址。
 *
 * 点列表里的语言入口就落到这里：标题、摘要、正文全是这一语言的内容，
 * 保存只写文章 meta，原文一个字都不动。
 * 这样分语种写 SEO 文案时不用在两个框之间来回对照。
 *
 * @param int    $post_id 文章 ID.
 * @param string $lang    语言代码.
 * @return string
 */
function posttrans_editor_url( $post_id, $lang ) {
	return add_query_arg(
		array(
			'page' => 'posttrans-editor',
			'post' => (int) $post_id,
			'lang' => $lang,
		),
		admin_url( 'admin.php' )
	);
}

/**
 * 某个译文的区块编辑器地址。
 *
 * @param int    $post_id 文章 ID.
 * @param string $lang    语言代码.
 * @return string post.php?post=ID&action=edit&posttrans_lang=xx.
 */
function posttrans_block_editor_url( $post_id, $lang ) {
	return add_query_arg(
		array(
			'post'           => (int) $post_id,
			'action'         => 'edit',
			'posttrans_lang' => sanitize_key( $lang ),
		),
		admin_url( 'post.php' )
	);
}

add_action(
	'admin_menu',
	static function () {
		$hook = add_submenu_page(
			null,          // 父级为 null：不出现在菜单里，只能从语言列进来.
			__( 'Edit translation', 'post-translations' ),
			__( 'Edit translation', 'post-translations' ),
			'edit_posts',
			'posttrans-editor',
			'posttrans_render_editor_page'
		);
		if ( ! $hook ) {
			return;
		}
		add_action( 'load-' . $hook, 'posttrans_handle_editor_save' );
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
function posttrans_handle_editor_save() {
	if ( ! isset( $_POST['posttrans_editor_save'] ) ) {
		return;
	}

	$post_id = isset( $_POST['posttrans_post'] ) ? (int) $_POST['posttrans_post'] : 0;
	$lang    = isset( $_POST['posttrans_lang'] ) ? sanitize_key( wp_unslash( $_POST['posttrans_lang'] ) ) : '';
	$langs   = posttrans_post_langs( $post_id );

	if ( ! $post_id || ! isset( $langs[ $lang ] ) ) {
		wp_die( esc_html__( 'Missing parameters.', 'post-translations' ) );
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		wp_die( esc_html__( 'You are not allowed to edit this post.', 'post-translations' ) );
	}
	check_admin_referer( 'posttrans_editor_' . $post_id . '_' . $lang );

	foreach ( posttrans_fields() as $field ) {
		if ( ! isset( $_POST[ 'posttrans_' . $field ] ) ) {
			continue;
		}
		posttrans_write_meta(
			$post_id,
			$langs[ $lang ]['meta_prefix'] . $field,
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised inside posttrans_write_meta(), which picks wp_kses_post or sanitize_text_field per field.
			wp_unslash( $_POST[ 'posttrans_' . $field ] )
		);
	}

	if ( isset( $_POST['posttrans_featured_image'] ) ) {
		posttrans_write_meta(
			$post_id,
			$langs[ $lang ]['meta_prefix'] . 'featured_image',
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised inside posttrans_write_meta(), which absints the value and checks it is an image attachment.
			wp_unslash( $_POST['posttrans_featured_image'] )
		);
	}

	wp_safe_redirect( add_query_arg( 'updated', '1', posttrans_editor_url( $post_id, $lang ) ) );
	exit;
}

/**
 * 每个字段的说明与字数建议（可选，由站点通过 posttrans_field_hints 注入）。
 *
 * 返回 field => [ 'text' => '说明文字', 'min' => 70, 'max' => 160 ]。
 * 带 min/max 的字段会显示实时字符计数并按区间着色。
 */
function posttrans_field_hints() {
	return (array) apply_filters( 'posttrans_field_hints', array() );
}

/**
 * 渲染整篇译文编辑页（标题 / 摘要 / 封面 / 正文，只针对一种语言）。
 *
 * @return void
 */
function posttrans_render_editor_page() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which post this admin screen shows; the save handler below verifies a nonce.
	$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
	$post    = get_post( $post_id );
	$langs   = posttrans_post_langs( $post_id );
	$base    = posttrans_effective_base( $post_id );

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

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which language this admin screen shows.
	$lang = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : '';
	if ( ! isset( $langs[ $lang ] ) ) {
		$keys = array_keys( $langs );
		$lang = $keys ? (string) $keys[0] : '';
	}
	if ( '' === $lang ) {
		if ( ! posttrans_langs() ) {
			$message = wp_kses(
				/* translators: %s: name of the filter, wrapped in <code> */
				sprintf( __( 'No languages have been declared yet. Add them through the %s filter.', 'post-translations' ), '<code>posttrans_languages</code>' ),
				array( 'code' => array() )
			);
		} else {
			$message = sprintf(
				/* translators: %s: URL of the posts list */
				__( 'No language versions have been added to this post yet. <a href="%s">Add one from Quick Edit in the posts list.</a>', 'post-translations' ),
				esc_url( admin_url( 'edit.php' ) )
			);
		}
		printf(
			'<div class="wrap"><h1>%s</h1><p>%s</p></div>',
			esc_html__( 'Edit translation', 'post-translations' ),
			wp_kses_post( $message )
		);
		return;
	}
	if ( $base['code'] === $lang ) {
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
	$labels = posttrans_field_labels();
	$hints  = posttrans_field_hints();
	$fields = posttrans_fields();
	$values = array();

	foreach ( $fields as $field ) {
		$values[ $field ] = (string) get_post_meta( $post_id, $conf['meta_prefix'] . $field, true );
	}

	?>
	<div class="wrap posttrans-ed">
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
		<a class="page-title-action" href="<?php echo esc_url( posttrans_frontend_url( $post_id, $lang ) ); ?>" target="_blank" rel="noopener">
			<?php esc_html_e( 'Preview this version', 'post-translations' ); ?>
		</a>
		<hr class="wp-header-end" />

		<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: shows a "saved" notice after a redirect. ?>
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

		<p class="posttrans-ed__source">
			<?php esc_html_e( 'Original:', 'post-translations' ); ?>
			<strong><?php echo esc_html( get_the_title( $post ) ); ?></strong>
		</p>

		<nav class="nav-tab-wrapper posttrans-ed__langs">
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
					href="<?php echo esc_url( posttrans_editor_url( $post_id, $code ) ); ?>">
					<?php echo esc_html( $item['label'] ); ?>
					<?php if ( posttrans_has_translation( $post_id, $code ) ) : ?>
						<span class="posttrans-ed__dot" title="<?php esc_attr_e( 'Has content', 'post-translations' ); ?>"></span>
					<?php endif; ?>
				</a>
			<?php endforeach; ?>
		</nav>

		<form method="post" action="<?php echo esc_url( posttrans_editor_url( $post_id, $lang ) ); ?>" class="posttrans-ed__form">
			<?php wp_nonce_field( 'posttrans_editor_' . $post_id . '_' . $lang ); ?>
			<input type="hidden" name="posttrans_editor_save" value="1" />
			<input type="hidden" name="posttrans_post" value="<?php echo (int) $post_id; ?>" />
			<input type="hidden" name="posttrans_lang" value="<?php echo esc_attr( $lang ); ?>" />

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
											<label id="posttrans_title-prompt" class="posttrans-ed__prompt" for="posttrans_title"><?php echo esc_html( isset( $labels['title'] ) ? $labels['title'] : 'Title' ); ?></label>
											<input type="text" id="posttrans_title" name="posttrans_title" value="<?php echo esc_attr( isset( $values['title'] ) ? $values['title'] : '' ); ?>" autocomplete="off" />
										</div>
									</div>
									<?php posttrans_field_counter( 'posttrans_title', isset( $hints['title'] ) ? (array) $hints['title'] : array() ); ?>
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
							$id    = 'posttrans_' . $field;
							$label = isset( $labels[ $field ] ) ? $labels[ $field ] : $field;
							$hint  = isset( $hints[ $field ] ) ? (array) $hints[ $field ] : array();

							if ( 'body' === $field ) :
								?>
								<div class="postbox">
									<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Featured image', 'post-translations' ); ?></h2></div>
									<div class="inside">
										<?php posttrans_featured_box( $post_id, $conf['meta_prefix'] . 'featured_image', 'posttrans_featured_image', 'posttrans_featured_image', get_post_thumbnail_id( $post_id ) ); ?>
										<p class="howto"><?php esc_html_e( 'Leave empty to use the original featured image.', 'post-translations' ); ?></p>
									</div>
								</div>
								<?php
							endif;
							?>
							<div class="postbox<?php echo 'body' === $field ? ' posttrans-ed__bodybox' : ''; ?>">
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
												'quicktags' => true,
												'tinymce' => array(
													'wpautop'          => false,
													'wp_autoresize_on' => true,
												),
											)
										);
										?>
									<?php elseif ( 'excerpt' === $field ) : ?>
										<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $id ); ?>"
											class="posttrans-ed__excerpt"
											placeholder="<?php echo esc_attr( $label ); ?>"><?php echo esc_textarea( $values[ $field ] ); ?></textarea>
									<?php else : ?>
										<input type="text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $id ); ?>"
											class="widefat" value="<?php echo esc_attr( $values[ $field ] ); ?>"
											placeholder="<?php echo esc_attr( $label ); ?>" autocomplete="off" />
									<?php endif; ?>

									<?php posttrans_field_counter( $id, $hint ); ?>
								</div>
							</div>
						<?php endforeach; ?>

					</div>
				</div>
			</div>

			<p class="posttrans-ed__actions">
				<button type="submit" class="button button-primary button-large">
					<?php
					printf(
						/* translators: %s: language label */
						esc_html__( 'Save %s translation', 'post-translations' ),
						esc_html( $conf['label'] )
					);
					?>
				</button>
				<span class="posttrans-ed__note">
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
	<?php
}
