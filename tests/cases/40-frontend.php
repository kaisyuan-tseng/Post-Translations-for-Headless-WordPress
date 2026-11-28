<?php
/**
 * 前台：按语言渲染、权限闸门、预览地址。
 */

pt_register_test_languages();
wp_set_current_user( 1 );

pt_test(
	'前台渲染：标题、摘要、正文、封面都换成译文，其它文章不受影响',
	function () {
		$other = pt_make_post(
			array(
				'post_title'   => 'OTHER title',
				'post_content' => 'OTHER body',
			)
		);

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
		update_post_meta( $post_id, 'posttrans_pt_test_body', '<!-- wp:paragraph --><p>ZH body</p><!-- /wp:paragraph -->' );

		$image = pt_any_image_attachment();
		if ( $image ) {
			update_post_meta( $post_id, 'posttrans_pt_test_featured_image', (string) $image );
		}

		$_GET['posttrans_lang'] = 'pt-test';
		remove_action( 'template_redirect', 'redirect_canonical' );
		query_posts( array( 'p' => $post_id ) );
		do_action( 'template_redirect' );
		the_post();

		pt_same( 'ZH title', get_the_title( $post_id ), '模板标题' );
		pt_same( 'ZH title', single_post_title( '', false ), '文档标题' );
		pt_same( 'ZH excerpt', get_the_excerpt( $post_id ), '摘要' );

		$content = apply_filters( 'the_content', get_post_field( 'post_content', $post_id ) );
		pt_contains( 'ZH body', $content, '正文' );
		pt_contains( 'wp-block-paragraph', $content, '正文里的区块被渲染' );

		if ( $image ) {
			pt_same( $image, get_post_thumbnail_id( $post_id ), '封面用译文的' );
		}

		pt_same( 'OTHER title', get_the_title( $other ), '其它文章仍是原文' );

		unset( $_GET['posttrans_lang'] );
	}
);

pt_test(
	'权限闸门：匿名看到空语言，能编辑的人看到译文',
	function () {
		$post_id = pt_make_post();
		update_post_meta( $post_id, 'posttrans_pt_test_enabled', '1' );
		$_GET['posttrans_lang'] = 'pt-test';

		wp_set_current_user( 0 );
		pt_same( '', posttrans_frontend_lang( $post_id ), '匿名被拦下' );

		wp_set_current_user( 1 );
		pt_same( 'pt-test', posttrans_frontend_lang( $post_id ), '编辑可见' );

		unset( $_GET['posttrans_lang'] );
	}
);

pt_test(
	'权限闸门：posttrans_frontend_lang_visible 可以放行给访客',
	function () {
		$post_id = pt_make_post();
		update_post_meta( $post_id, 'posttrans_pt_test_enabled', '1' );
		$_GET['posttrans_lang'] = 'pt-test';
		wp_set_current_user( 0 );

		add_filter( 'posttrans_frontend_lang_visible', '__return_true' );
		$open = posttrans_frontend_lang( $post_id );
		remove_filter( 'posttrans_frontend_lang_visible', '__return_true' );

		pt_same( 'pt-test', $open, '过滤器放行' );

		unset( $_GET['posttrans_lang'] );
		wp_set_current_user( 1 );
	}
);

pt_test(
	'权限闸门：没添加过该语言时，前台不渲染',
	function () {
		$post_id = pt_make_post();
		$_GET['posttrans_lang'] = 'pt-test';

		pt_same( '', posttrans_frontend_lang( $post_id ), '未添加的语言' );

		unset( $_GET['posttrans_lang'] );
	}
);

pt_test(
	'前台地址：已发布用固定链接、草稿用预览地址，都带语言',
	function () {
		$published = pt_make_post( array( 'post_status' => 'publish' ) );
		$draft     = pt_make_post( array( 'post_status' => 'draft' ) );

		$url = posttrans_frontend_url( $published, 'pt-test' );
		pt_contains( 'posttrans_lang=pt-test', $url, '发布：带语言' );
		pt_not_contains( 'preview=true', $url, '发布：不带 preview' );

		$url = posttrans_frontend_url( $draft, 'pt-test' );
		pt_contains( 'preview=true', $url, '草稿：带 preview' );
		pt_contains( 'posttrans_lang=pt-test', $url, '草稿：带语言' );

		pt_same( '', posttrans_frontend_url( 999999, 'pt-test' ), '文章不存在返回空串' );
	}
);

pt_test(
	'preview_post_link：译文模式下把语言拼进预览地址',
	function () {
		$draft = pt_make_post( array( 'post_status' => 'draft' ) );
		update_post_meta( $draft, 'posttrans_pt_test_enabled', '1' );

		$_GET['posttrans_lang'] = 'pt-test';
		$link                   = get_preview_post_link( get_post( $draft ) );
		unset( $_GET['posttrans_lang'] );

		pt_contains( 'preview=true', $link, '仍是预览地址' );
		pt_contains( 'posttrans_lang=pt-test', $link, '带语言' );
	}
);
