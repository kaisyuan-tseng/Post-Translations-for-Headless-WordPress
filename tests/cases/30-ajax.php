<?php
/**
 * 快速编辑的 AJAX 处理器：增删语言、切换/恢复原文。
 */

pt_register_test_languages();
wp_set_current_user( 1 );

/*
 * admin-ajax.php 会定义 DOING_AJAX；命令行里没有。
 * wp_send_json_* 只有在 wp_doing_ajax() 为真时才走 wp_die（否则直接 die），
 * 这里补上，测试走的才是真实路径。
 */
add_filter( 'wp_doing_ajax', '__return_true' );

/** 组一次 admin-ajax 请求并捕获 JSON 响应 */
function pt_ajax_request( $op, $post_id, $lang, $nonce = null ) {
	$_POST = array(
		'action'  => 'posttrans_quick_langs',
		'nonce'   => null === $nonce ? wp_create_nonce( 'posttrans_quick_langs' ) : $nonce,
		'post_id' => (string) $post_id,
		'op'      => $op,
		'lang'    => $lang,
	);
	$_REQUEST = $_POST;

	return pt_capture_json( 'posttrans_ajax_quick_langs' );
}

pt_test(
	'add：记启用标记，并以原文为起点复制一份',
	function () {
		$post_id = pt_make_post(
			array(
				'post_title'   => 'EN seed',
				'post_excerpt' => 'EN excerpt',
				'post_content' => 'EN body',
			)
		);
		update_post_meta( $post_id, 'posttrans_base_lang', 'en' );

		$image = pt_make_image_attachment();
		if ( $image ) {
			set_post_thumbnail( $post_id, $image );
		}

		$result = pt_ajax_request( 'add', $post_id, 'pt-test' );

		pt_same( true, $result['json']['success'], '响应 success' );
		pt_same( '1', get_post_meta( $post_id, 'posttrans_pt_test_enabled', true ), '启用标记' );
		pt_same( 'EN seed', get_post_meta( $post_id, 'posttrans_pt_test_title', true ), '标题以原文为起点' );
		pt_same( 'EN body', get_post_meta( $post_id, 'posttrans_pt_test_body', true ), '正文以原文为起点' );
		if ( $image ) {
			pt_same( (string) $image, get_post_meta( $post_id, 'posttrans_pt_test_featured_image', true ), '封面图以原文为起点' );
		}
		pt_same( array( 'pt-test' ), array_column( $result['json']['data']['added'], 'code' ), '响应里带回新语言' );
	}
);

pt_test(
	'add：已有内容时绝不覆盖',
	function () {
		$post_id = pt_make_post( array( 'post_title' => 'EN seed' ) );
		update_post_meta( $post_id, 'posttrans_base_lang', 'en' );
		update_post_meta( $post_id, 'posttrans_pt_test_body', '译者的稿子' );

		pt_ajax_request( 'add', $post_id, 'pt-test' );

		pt_same( '译者的稿子', get_post_meta( $post_id, 'posttrans_pt_test_body', true ), '旧内容保留' );
	}
);

pt_test(
	'remove：清掉该语言的全部 meta',
	function () {
		$post_id = pt_make_post();
		update_post_meta( $post_id, 'posttrans_base_lang', 'en' );
		update_post_meta( $post_id, 'posttrans_pt_test_enabled', '1' );
		update_post_meta( $post_id, 'posttrans_pt_test_title', 'T' );
		update_post_meta( $post_id, 'posttrans_pt_test_body', 'B' );

		$result = pt_ajax_request( 'remove', $post_id, 'pt-test' );

		pt_same( true, $result['json']['success'], '响应 success' );
		foreach ( array( 'enabled', 'title', 'body' ) as $suffix ) {
			pt_assert( ! metadata_exists( 'post', $post_id, 'posttrans_pt_test_' . $suffix ), $suffix . ' 应被删除' );
		}
	}
);

pt_test(
	'set_base：选已添加的译文 → 内容互换并记录原文语言',
	function () {
		$post_id = pt_make_post(
			array(
				'post_title'   => 'EN title',
				'post_content' => 'EN body',
			)
		);
		update_post_meta( $post_id, 'posttrans_base_lang', 'en' );
		update_post_meta( $post_id, 'posttrans_pt_test_enabled', '1' );
		update_post_meta( $post_id, 'posttrans_pt_test_title', 'ZH title' );
		update_post_meta( $post_id, 'posttrans_pt_test_body', 'ZH body' );

		$result = pt_ajax_request( 'set_base', $post_id, 'pt-test' );

		pt_same( true, $result['json']['success'], '响应 success' );
		pt_same( 'ZH title', get_post( $post_id )->post_title, '原文换成译文' );
		pt_same( 'ZH title', $result['json']['data']['post_title'], '响应带回新标题' );
		pt_same( 'pt-test', get_post_meta( $post_id, 'posttrans_base_lang', true ), '记录新原文语言' );
	}
);

pt_test(
	'set_base：选回站点默认语言 → 也落库（显式声明过原文）',
	function () {
		$post_id = pt_make_post();
		update_post_meta( $post_id, 'posttrans_base_lang', 'pt-test' );
		update_post_meta( $post_id, 'posttrans_pt_test_title', '原文标题' );

		$result = pt_ajax_request( 'set_base', $post_id, 'en' );

		pt_same( true, $result['json']['success'], '响应 success' );
		pt_same( 'en', get_post_meta( $post_id, 'posttrans_base_lang', true ), '记录站点默认语言' );
		pt_same( 'en', posttrans_effective_base( $post_id )['code'], '生效原文' );
		pt_same( true, $result['json']['data']['base_set'], '响应里已声明原文' );
	}
);

pt_test(
	'set_base：新文章选站点默认语言 → 视为已声明，可以直接添加语言',
	function () {
		$post_id = pt_make_post( array( 'post_title' => 'EN seed' ) );

		$result = pt_ajax_request( 'set_base', $post_id, 'en' );
		pt_same( true, $result['json']['success'], '响应 success' );
		pt_same( true, $result['json']['data']['base_set'], '不再停在「先选原文语言」' );

		$added = pt_ajax_request( 'add', $post_id, 'pt-test' );
		pt_same( true, $added['json']['success'], '随后可以添加语言' );
		pt_same( 'EN seed', get_post_meta( $post_id, 'posttrans_pt_test_title', true ), '新语言以原文为起点' );
	}
);

pt_test(
	'unset_base：还有其它译文时拒绝，清空后允许',
	function () {
		$post_id = pt_make_post();
		update_post_meta( $post_id, 'posttrans_base_lang', 'pt-test' );
		/* 原文是 pt-test 时它不出现在译文列表里，所以要另加一个语言才算「还有译文」 */
		update_post_meta( $post_id, 'posttrans_pt_alt_enabled', '1' );

		$blocked = pt_ajax_request( 'unset_base', $post_id, 'pt-test' );
		pt_same( false, $blocked['json']['success'], '有译文时应拒绝' );
		pt_same( 'Delete the other language versions first.', $blocked['json']['data']['message'], '拒绝理由' );

		delete_post_meta( $post_id, 'posttrans_pt_alt_enabled' );

		$ok = pt_ajax_request( 'unset_base', $post_id, 'pt-test' );
		pt_same( true, $ok['json']['success'], '清空后允许' );
		pt_assert( ! metadata_exists( 'post', $post_id, 'posttrans_base_lang' ), '原文设置被删除' );
	}
);

pt_test(
	'非法语言与非法动作都被拒绝',
	function () {
		$post_id = pt_make_post();
		update_post_meta( $post_id, 'posttrans_base_lang', 'en' );

		$bad_lang = pt_ajax_request( 'add', $post_id, 'nope' );
		pt_same( false, $bad_lang['json']['success'], '未声明的语言' );
		pt_same( 'Invalid language.', $bad_lang['json']['data']['message'], '拒绝理由' );

		$bad_op = pt_ajax_request( 'nuke', $post_id, 'pt-test' );
		pt_same( false, $bad_op['json']['success'], '未知动作' );
		pt_same( 'Invalid action.', $bad_op['json']['data']['message'], '拒绝理由' );

		$base_lang = pt_ajax_request( 'add', $post_id, 'en' );
		pt_same( false, $base_lang['json']['success'], '不能把原文语言当译文添加' );
	}
);

pt_test(
	'非法 nonce：什么都不做',
	function () {
		$post_id = pt_make_post();
		update_post_meta( $post_id, 'posttrans_base_lang', 'en' );

		pt_ajax_request( 'add', $post_id, 'pt-test', 'not-a-nonce' );

		pt_assert( ! metadata_exists( 'post', $post_id, 'posttrans_pt_test_enabled' ), '没有写入' );
	}
);

pt_test(
	'无权限：未登录直接拒绝',
	function () {
		$post_id = pt_make_post();

		wp_set_current_user( 0 );
		$result = pt_ajax_request( 'add', $post_id, 'pt-test' );
		wp_set_current_user( 1 );

		pt_same( false, $result['json']['success'], '未登录应失败' );
		pt_same( 'You are not allowed to edit this post.', $result['json']['data']['message'], '拒绝理由' );
	}
);

pt_test(
	'add：触发 posttrans_languages_changed（语言清单变了）',
	function () {
		$post_id = pt_make_post();
		update_post_meta( $post_id, 'posttrans_base_lang', 'en' );

		$fired = array();
		add_action(
			'posttrans_languages_changed',
			static function ( $id, $lang ) use ( &$fired ) {
				$fired[] = array( (int) $id, (string) $lang );
			},
			10,
			2
		);

		pt_ajax_request( 'add', $post_id, 'pt-test' );

		pt_same( array( array( $post_id, 'pt-test' ) ), $fired, '触发一次并带语言' );
	}
);
