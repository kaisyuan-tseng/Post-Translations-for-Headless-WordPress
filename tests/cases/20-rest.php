<?php
/**
 * REST：专用端点、REST 字段、译文模式下的读写。
 */

pt_register_test_languages();

/**
 * 造一篇带 pt-test 译文的文章。
 *
 * @return int
 */
function pt_rest_post() {
	$post_id = pt_make_post( array( 'post_title' => 'EN title' ) );
	update_post_meta( $post_id, 'posttrans_pt_test_enabled', '1' );
	update_post_meta( $post_id, 'posttrans_pt_test_title', 'ZH title' );
	update_post_meta( $post_id, 'posttrans_pt_test_body', 'ZH body' );

	return $post_id;
}

pt_test(
	'专用端点：未登录返回 401，无权编辑返回 403',
	function () {
		$post_id = pt_rest_post();

		wp_set_current_user( 0 );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/post-translations/v1/posts/' . $post_id . '/translations' ) );
		pt_assert( $response->is_error(), '未登录应报错' );
		pt_same( 401, $response->get_status(), '未登录状态码' );

		$subscriber = pt_make_user( 'subscriber' );
		wp_set_current_user( $subscriber );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/post-translations/v1/posts/' . $post_id . '/translations' ) );
		pt_assert( $response->is_error(), '订阅者应报错' );
		pt_same( 403, $response->get_status(), '订阅者状态码' );

		wp_set_current_user( 1 );
	}
);

pt_test(
	'专用端点：读取返回全部译文',
	function () {
		wp_set_current_user( 1 );
		$post_id = pt_rest_post();

		$data = rest_do_request( new WP_REST_Request( 'GET', '/post-translations/v1/posts/' . $post_id . '/translations' ) )->get_data();

		pt_same( 'ZH title', $data['pt-test']['title'], '标题' );
		pt_same( 'ZH body', $data['pt-test']['body'], '正文' );
	}
);

pt_test(
	'专用端点：写入只碰 meta —— post_modified 不变、不产生修订',
	function () {
		wp_set_current_user( 1 );
		$post_id = pt_make_post();
		$before  = get_post( $post_id );

		$request = new WP_REST_Request( 'POST', '/post-translations/v1/posts/' . $post_id . '/translations' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'pt-test' => array( 'title' => 'REST title', 'body' => '<p>REST body</p>' ) ) ) );

		$response = rest_do_request( $request );

		pt_same( 200, $response->get_status(), '状态码' );
		pt_same( 'REST title', $response->get_data()['pt-test']['title'], '响应回读' );
		pt_same( 'REST title', get_post_meta( $post_id, 'posttrans_pt_test_title', true ), '标题落 meta' );

		$after = get_post( $post_id );
		pt_same( $before->post_modified, $after->post_modified, 'post_modified 不变' );
		pt_same( $before->post_title, $after->post_title, '原文标题不变' );
		pt_same( 0, count( wp_get_post_revisions( $post_id ) ), '没有修订版本' );
	}
);

pt_test(
	'专用端点：原文语言不接受写入',
	function () {
		wp_set_current_user( 1 );
		$post_id = pt_make_post();

		$request = new WP_REST_Request( 'POST', '/post-translations/v1/posts/' . $post_id . '/translations' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'en' => array( 'title' => '不允许' ) ) ) );

		rest_do_request( $request );

		pt_assert( ! metadata_exists( 'post', $post_id, 'posttrans_en_title' ), '原文语言被跳过' );
	}
);

pt_test(
	'REST 字段：文章响应里带 posttrans_translations 与只读的原文语言',
	function () {
		wp_set_current_user( 1 );
		$post_id = pt_rest_post();

		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . $post_id );
		$request->set_param( 'context', 'edit' );
		$data = rest_do_request( $request )->get_data();

		pt_same( 'ZH title', $data['posttrans_translations']['pt-test']['title'], '译文出现在文章响应里' );
		pt_same( 'en', $data['posttrans_base_language'], '原文语言字段' );
	}
);

pt_test(
	'译文模式读取：标题/正文/封面换成译文，link 带语言，草稿报成 publish',
	function () {
		wp_set_current_user( 1 );
		$post_id = pt_make_post(
			array(
				'post_status' => 'draft',
				'post_title'  => 'EN draft',
			)
		);
		update_post_meta( $post_id, 'posttrans_pt_test_enabled', '1' );
		update_post_meta( $post_id, 'posttrans_pt_test_title', 'ZH draft' );
		update_post_meta( $post_id, 'posttrans_pt_test_body', 'ZH draft body' );

		$_SERVER['HTTP_X_POSTTRANS_LANG'] = 'pt-test';

		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . $post_id );
		$request->set_param( 'context', 'edit' );
		$data = rest_do_request( $request )->get_data();

		unset( $_SERVER['HTTP_X_POSTTRANS_LANG'] );

		pt_same( 'ZH draft', $data['title']['raw'], '标题用译文' );
		pt_same( 'ZH draft body', $data['content']['raw'], '正文用译文' );
		pt_same( 'publish', $data['status'], '草稿在译文模式报成 publish' );
		pt_contains( 'posttrans_lang=pt-test', $data['link'], 'link 带语言参数' );
	}
);

pt_test(
	'译文模式保存：内容写进 meta，原生字段逐个还原',
	function () {
		wp_set_current_user( 1 );
		$post_id = pt_make_post(
			array(
				'post_title'   => 'EN keep',
				'post_excerpt' => 'EN excerpt',
				'post_content' => 'EN body',
				'post_name'    => 'en-keep',
			)
		);
		update_post_meta( $post_id, 'posttrans_pt_test_enabled', '1' );

		$_SERVER['HTTP_X_POSTTRANS_LANG'] = 'pt-test';

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$request->set_param( 'title', 'ZH new' );
		$request->set_param( 'content', 'ZH new body' );
		$request->set_param( 'excerpt', 'ZH new excerpt' );
		$response = rest_do_request( $request );

		unset( $_SERVER['HTTP_X_POSTTRANS_LANG'] );

		pt_same( 200, $response->get_status(), '保存成功' );
		pt_same( 'ZH new', get_post_meta( $post_id, 'posttrans_pt_test_title', true ), '标题进译文 meta' );

		$post = get_post( $post_id );
		pt_same( 'EN keep', $post->post_title, '原文标题不变' );
		pt_same( 'EN body', $post->post_content, '原文正文不变' );
		pt_same( 'EN excerpt', $post->post_excerpt, '原文摘要不变' );
		pt_same( 'en-keep', $post->post_name, '别名不变' );
	}
);

pt_test(
	'译文模式：关闭文章类型的自动保存',
	function () {
		$_SERVER['HTTP_X_POSTTRANS_LANG'] = 'pt-test';

		$request = new WP_REST_Request( 'GET', '/wp/v2/types/post' );
		$request->set_param( 'context', 'edit' );
		$data = rest_do_request( $request )->get_data();

		unset( $_SERVER['HTTP_X_POSTTRANS_LANG'] );

		pt_assert( isset( $data['supports']['autosave'] ), '响应里应有 supports.autosave' );
		pt_same( false, $data['supports']['autosave'], '译文模式关闭自动保存' );
	}
);

pt_test(
	'译文模式保存：语言版本已被删除时拒绝保存，原文字段不动',
	function () {
		wp_set_current_user( 1 );
		$post_id = pt_make_post(
			array(
				'post_title'   => 'EN keep',
				'post_excerpt' => 'EN excerpt',
				'post_content' => 'EN body',
			)
		);
		/* 不写 enabled、不写译文 meta：模拟这个语言版本已在别处被删掉 */

		$_SERVER['HTTP_X_POSTTRANS_LANG'] = 'pt-test';

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$request->set_param( 'title', '已失效译文的标题' );
		$request->set_param( 'excerpt', '已失效译文的摘要' );
		$request->set_param( 'content', '已失效译文的正文' );
		$response = rest_do_request( $request );

		unset( $_SERVER['HTTP_X_POSTTRANS_LANG'] );

		pt_assert( $response->is_error(), '应拒绝保存' );
		pt_same( 409, $response->get_status(), '冲突状态码' );

		$post = get_post( $post_id );
		pt_same( 'EN keep', $post->post_title, '原文标题不被覆盖' );
		pt_same( 'EN excerpt', $post->post_excerpt, '原文摘要不被覆盖' );
		pt_same( 'EN body', $post->post_content, '原文正文不被覆盖' );
		pt_assert( ! metadata_exists( 'post', $post_id, 'posttrans_pt_test_title' ), '也不应重建译文 meta' );
	}
);

pt_test(
	'区块编辑器：随文章保存提交的暂存操作被应用并清掉',
	function () {
		wp_set_current_user( 1 );
		$post_id = pt_make_post( array( 'post_title' => 'EN staged' ) );

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$request->set_param(
			'meta',
			array(
				'posttrans_staged' => wp_json_encode( array( 'add' => array( 'pt-test' ) ) ),
			)
		);
		$response = rest_do_request( $request );

		pt_same( 200, $response->get_status(), '保存成功' );
		pt_same( '1', get_post_meta( $post_id, 'posttrans_pt_test_enabled', true ), '暂存操作已应用' );
		pt_assert( ! metadata_exists( 'post', $post_id, 'posttrans_staged' ), '暂存 meta 已清掉' );
	}
);

pt_test(
	'专用端点：写入后触发 posttrans_translations_saved（静态站点据此重建）',
	function () {
		wp_set_current_user( 1 );
		$post_id = pt_make_post();
		$fired   = array();

		add_action(
			'posttrans_translations_saved',
			static function ( $id, $langs ) use ( &$fired ) {
				$fired[] = array( (int) $id, (array) $langs );
			},
			10,
			2
		);

		$request = new WP_REST_Request( 'POST', '/post-translations/v1/posts/' . $post_id . '/translations' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'en'      => array( 'title' => '原文语言应被跳过' ),
					'pt-test' => array( 'title' => '写入' ),
				)
			)
		);

		rest_do_request( $request );

		pt_same( 1, count( $fired ), '触发一次' );
		pt_same( $post_id, $fired[0][0], '文章 ID' );
		pt_same( array( 'pt-test' ), $fired[0][1], '只包含真正写入的语言' );
	}
);

pt_test(
	'语言清单端点：公开可读，返回 base 与全部声明语言',
	function () {
		wp_set_current_user( 0 );

		$response = rest_do_request( new WP_REST_Request( 'GET', '/post-translations/v1/languages' ) );
		pt_same( 200, $response->get_status(), '匿名也能读' );

		$data = $response->get_data();
		pt_same( 'en', $data['base']['code'], '站点默认原文语言' );

		$codes = array_column( $data['languages'], 'code' );
		pt_assert( in_array( 'pt-test', $codes, true ), '包含测试语言' );
		pt_assert( in_array( 'en', $codes, true ), '包含站点默认语言' );

		$first = null;
		foreach ( $data['languages'] as $item ) {
			if ( 'pt-test' === $item['code'] ) {
				$first = $item;
			}
		}
		pt_same( 'Test', $first['label'], 'label' );
		pt_same( 'TT', $first['short'], 'short' );

		wp_set_current_user( 1 );
	}
);
