<?php
/**
 * 存储层：语言注册、译文读写、原文切换。
 */

pt_register_test_languages();

pt_test(
	'语言注册：meta_prefix 由语言代码生成（连字符转下划线）',
	function () {
		$langs = posttrans_langs();

		pt_same( 'posttrans_pt_test_', $langs['pt-test']['meta_prefix'], 'pt-test 的 meta 前缀' );
		pt_same( 'Test', $langs['pt-test']['label'], 'label 原样保留' );
		pt_same( 'TT', $langs['pt-test']['short'], 'short 原样保留' );
	}
);

pt_test(
	'原文语言：默认取站点值，逐篇 meta 优先',
	function () {
		$post_id = pt_make_post();

		pt_same( 'en', posttrans_effective_base( $post_id )['code'], '默认原文' );

		update_post_meta( $post_id, 'posttrans_base_lang', 'pt-test' );
		pt_same( 'pt-test', posttrans_effective_base( $post_id )['code'], '逐篇覆盖生效' );

		update_post_meta( $post_id, 'posttrans_base_lang', 'not-a-language' );
		pt_same( 'en', posttrans_effective_base( $post_id )['code'], '未声明的语言被忽略' );
	}
);

pt_test(
	'posttrans_post_langs：显式添加或有内容才算译文，原文语言不出现',
	function () {
		$empty = pt_make_post();
		pt_same( array(), array_keys( posttrans_post_langs( $empty ) ), '新文章没有译文' );

		$enabled = pt_make_post();
		update_post_meta( $enabled, 'posttrans_pt_test_enabled', '1' );
		pt_same( array( 'pt-test' ), array_keys( posttrans_post_langs( $enabled ) ), '显式添加' );

		$has_body = pt_make_post();
		update_post_meta( $has_body, 'posttrans_pt_alt_body', '已有内容' );
		pt_same( array( 'pt-alt' ), array_keys( posttrans_post_langs( $has_body ) ), '有内容也算（兼容旧数据）' );

		$base = pt_make_post();
		update_post_meta( $base, 'posttrans_base_lang', 'pt-test' );
		update_post_meta( $base, 'posttrans_pt_test_title', '原文' );
		pt_assert( ! isset( posttrans_post_langs( $base )['pt-test'] ), '原文语言不出现在译文列表' );
	}
);

pt_test(
	'posttrans_write_meta：标题去标签、正文保 HTML 去脚本、空值删除、封面只收图片附件',
	function () {
		$post_id = pt_make_post();

		posttrans_write_meta( $post_id, 'posttrans_pt_test_title', '<b>Hello</b> <script>x</script>' );
		pt_same( 'Hello', get_post_meta( $post_id, 'posttrans_pt_test_title', true ), '标题去标签' );

		posttrans_write_meta( $post_id, 'posttrans_pt_test_body', '<p>ok</p><script>alert(1)</script>' );
		$body = (string) get_post_meta( $post_id, 'posttrans_pt_test_body', true );
		pt_contains( '<p>ok</p>', $body, '正文保留段落' );
		pt_not_contains( '<script', $body, '正文去掉脚本标签' );

		posttrans_write_meta( $post_id, 'posttrans_pt_test_excerpt', '   ' );
		pt_assert( ! metadata_exists( 'post', $post_id, 'posttrans_pt_test_excerpt' ), '空白摘要不落库' );

		posttrans_write_meta( $post_id, 'posttrans_pt_test_featured_image', (string) $post_id );
		pt_assert( ! metadata_exists( 'post', $post_id, 'posttrans_pt_test_featured_image' ), '非附件 ID 被拒绝' );

		$image = pt_find_image_attachment();
		if ( $image ) {
			posttrans_write_meta( $post_id, 'posttrans_pt_test_featured_image', (string) $image );
			pt_same( (string) $image, get_post_meta( $post_id, 'posttrans_pt_test_featured_image', true ), '图片附件被接受' );
		}
	}
);

pt_test(
	'posttrans_get_translations：只返回有内容的语言，字段齐全',
	function () {
		$post_id = pt_make_post();
		update_post_meta( $post_id, 'posttrans_pt_test_enabled', '1' );
		update_post_meta( $post_id, 'posttrans_pt_test_title', 'T' );
		update_post_meta( $post_id, 'posttrans_pt_test_body', 'B' );

		$all = posttrans_get_translations( $post_id );

		pt_same( array( 'pt-test' ), array_keys( $all ), '只含有内容的语言' );
		pt_same( 'T', $all['pt-test']['title'], 'title' );
		pt_same( 'B', $all['pt-test']['body'], 'body' );
		pt_same( '', $all['pt-test']['excerpt'], '空字段返回空串' );
		pt_assert( ! isset( $all['pt-test']['featured_image'] ), '没设封面就不出现封面键' );
	}
);

pt_test(
	'posttrans_translation_field：空译文回退原文，未知语言也回退',
	function () {
		$post_id = pt_make_post();

		pt_same( '原文', posttrans_translation_field( $post_id, 'pt-test', 'title', '原文' ), '空 → 回退' );

		update_post_meta( $post_id, 'posttrans_pt_test_title', '译文' );
		pt_same( '译文', posttrans_translation_field( $post_id, 'pt-test', 'title', '原文' ), '有值 → 用译文' );
		pt_same( '回退', posttrans_translation_field( $post_id, 'nope', 'title', '回退' ), '未知语言' );
	}
);

pt_test(
	'posttrans_switch_base：内容互换、meta 清理、原文语言记录与还原',
	function () {
		$post_id = pt_make_post(
			array(
				'post_title'   => 'EN title',
				'post_excerpt' => 'EN excerpt',
				'post_content' => 'EN body',
			)
		);
		update_post_meta( $post_id, 'posttrans_pt_test_enabled', '1' );
		update_post_meta( $post_id, 'posttrans_pt_test_title', 'ZH title' );
		update_post_meta( $post_id, 'posttrans_pt_test_excerpt', 'ZH excerpt' );
		update_post_meta( $post_id, 'posttrans_pt_test_body', 'ZH body' );

		pt_same( true, posttrans_switch_base( $post_id, 'pt-test' ), '切换应成功' );

		$post = get_post( $post_id );
		pt_same( 'ZH title', $post->post_title, '新原文标题进原生字段' );
		pt_same( 'ZH body', $post->post_content, '新原文正文进原生字段' );
		pt_same( 'EN title', get_post_meta( $post_id, 'posttrans_en_title', true ), '旧原文存成 en 译文' );
		pt_same( 'pt-test', get_post_meta( $post_id, 'posttrans_base_lang', true ), '记录新原文语言' );
		pt_assert( ! metadata_exists( 'post', $post_id, 'posttrans_pt_test_title' ), '新原文的译文 meta 被清掉' );
		pt_same( 'pt-test', posttrans_effective_base( $post_id )['code'], '生效原文' );
		pt_same( array( 'en' ), array_keys( posttrans_post_langs( $post_id ) ), '旧原文成为唯一译文' );

		pt_same( true, posttrans_switch_base( $post_id, 'en' ), '切回默认原文应成功' );
		pt_assert( ! metadata_exists( 'post', $post_id, 'posttrans_base_lang' ), '切回默认语言后删除逐篇覆盖' );
		pt_same( 'EN title', get_post( $post_id )->post_title, '切回后标题还原' );
	}
);

pt_test(
	'posttrans_switch_base：文章不存在或语言非法时返回 WP_Error',
	function () {
		$missing = posttrans_switch_base( 999999, 'pt-test' );
		pt_assert( is_wp_error( $missing ), '不存在的文章' );

		$post_id = pt_make_post();
		$invalid = posttrans_switch_base( $post_id, 'nope' );
		pt_assert( is_wp_error( $invalid ), '非法语言' );

		pt_same( true, posttrans_switch_base( $post_id, 'en' ), '与当前原文相同直接成功' );
	}
);
