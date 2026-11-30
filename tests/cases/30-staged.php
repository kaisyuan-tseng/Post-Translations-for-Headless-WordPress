<?php
/**
 * 暂存的语言操作：随原生「保存 / 更新」一起应用（侧栏与快速编辑共用）。
 */

pt_register_test_languages();
wp_set_current_user( 1 );

pt_test(
	'add：以刚保存的原文为起点，记启用标记并复制封面',
	function () {
		$post_id = pt_make_post(
			array(
				'post_title'   => 'EN seed',
				'post_excerpt' => 'EN excerpt',
				'post_content' => 'EN body',
			)
		);

		$image = pt_make_image_attachment();
		if ( $image ) {
			set_post_thumbnail( $post_id, $image );
		}

		$applied = posttrans_apply_staged( $post_id, wp_json_encode( array( 'add' => array( 'pt-test' ) ) ) );

		pt_same( array( 'pt-test' ), $applied, '应用的代码' );
		pt_same( '1', get_post_meta( $post_id, 'posttrans_pt_test_enabled', true ), '启用标记' );
		pt_same( 'EN seed', get_post_meta( $post_id, 'posttrans_pt_test_title', true ), '标题以原文为起点' );
		pt_same( 'EN body', get_post_meta( $post_id, 'posttrans_pt_test_body', true ), '正文以原文为起点' );
		if ( $image ) {
			pt_same( (string) $image, get_post_meta( $post_id, 'posttrans_pt_test_featured_image', true ), '封面图以原文为起点' );
		}
	}
);

pt_test(
	'add：已有内容时绝不覆盖',
	function () {
		$post_id = pt_make_post( array( 'post_title' => 'EN seed' ) );
		update_post_meta( $post_id, 'posttrans_pt_test_body', '译者的稿子' );

		posttrans_apply_staged( $post_id, wp_json_encode( array( 'add' => array( 'pt-test' ) ) ) );

		pt_same( '译者的稿子', get_post_meta( $post_id, 'posttrans_pt_test_body', true ), '旧内容保留' );
		pt_same( '1', get_post_meta( $post_id, 'posttrans_pt_test_enabled', true ), '启用标记' );
	}
);

pt_test(
	'remove：清掉该语言的全部 meta，不动其它语言',
	function () {
		$post_id = pt_make_post();
		update_post_meta( $post_id, 'posttrans_pt_test_enabled', '1' );
		update_post_meta( $post_id, 'posttrans_pt_test_title', 'T' );
		update_post_meta( $post_id, 'posttrans_pt_test_body', 'B' );
		update_post_meta( $post_id, 'posttrans_pt_test_featured_image', '12' );
		update_post_meta( $post_id, 'posttrans_pt_alt_enabled', '1' );
		update_post_meta( $post_id, 'posttrans_pt_alt_title', 'ALT' );

		posttrans_apply_staged( $post_id, wp_json_encode( array( 'remove' => array( 'pt-test' ) ) ) );

		foreach ( array( 'enabled', 'title', 'body', 'featured_image' ) as $suffix ) {
			pt_assert( ! metadata_exists( 'post', $post_id, 'posttrans_pt_test_' . $suffix ), $suffix . ' 应被删除' );
		}
		pt_same( 'ALT', get_post_meta( $post_id, 'posttrans_pt_alt_title', true ), '其它语言不受影响' );
	}
);

pt_test(
	'base：首次声明原文语言 —— 不动内容，仅落库',
	function () {
		$post_id = pt_make_post(
			array(
				'post_title'   => 'JA title',
				'post_content' => 'JA body',
			)
		);

		/* 选的是站点默认语言：仍要写 base_lang，界面才知道「已声明」 */
		$applied = posttrans_apply_staged( $post_id, wp_json_encode( array( 'base' => 'en' ) ) );

		pt_same( array( 'en' ), $applied, '应用的代码' );
		pt_same( 'en', get_post_meta( $post_id, 'posttrans_base_lang', true ), '原文语言落库' );
		pt_same( 'JA title', get_post( $post_id )->post_title, '内容不被改写' );
		pt_same( 'JA body', get_post( $post_id )->post_content, '正文不被改写' );
	}
);

pt_test(
	'base：新原文已是译文 → 内容互换并记录',
	function () {
		$post_id = pt_make_post(
			array(
				'post_title'   => 'EN title',
				'post_content' => 'EN body',
			)
		);
		update_post_meta( $post_id, 'posttrans_pt_test_enabled', '1' );
		update_post_meta( $post_id, 'posttrans_pt_test_title', 'ZH title' );
		update_post_meta( $post_id, 'posttrans_pt_test_body', 'ZH body' );

		$applied = posttrans_apply_staged( $post_id, wp_json_encode( array( 'base' => 'pt-test' ) ) );

		pt_same( array( 'pt-test' ), $applied, '应用的代码' );
		pt_same( 'ZH title', get_post( $post_id )->post_title, '原文换成译文' );
		pt_same( 'ZH body', get_post( $post_id )->post_content, '正文换成译文' );
		pt_same( 'EN title', get_post_meta( $post_id, 'posttrans_en_title', true ), '旧原文存为译文' );
		pt_same( 'pt-test', get_post_meta( $post_id, 'posttrans_base_lang', true ), '记录新原文语言' );
		pt_assert( ! metadata_exists( 'post', $post_id, 'posttrans_pt_test_title' ), '新原文不再保留译文 meta' );
	}
);

pt_test(
	'unset：还有其它译文时不生效；清空后才允许',
	function () {
		$post_id = pt_make_post();
		update_post_meta( $post_id, 'posttrans_base_lang', 'pt-test' );
		update_post_meta( $post_id, 'posttrans_pt_alt_enabled', '1' );

		$applied = posttrans_apply_staged( $post_id, wp_json_encode( array( 'unset' => true ) ) );
		pt_same( array(), $applied, '有译文时忽略' );
		pt_same( 'pt-test', get_post_meta( $post_id, 'posttrans_base_lang', true ), '原文设置保留' );

		delete_post_meta( $post_id, 'posttrans_pt_alt_enabled' );
		pt_same( array( 'pt-test' ), posttrans_apply_staged( $post_id, wp_json_encode( array( 'unset' => true ) ) ), '清空后应用' );
		pt_assert( ! metadata_exists( 'post', $post_id, 'posttrans_base_lang' ), '原文设置被删除' );
	}
);

pt_test(
	'非法输入：未知语言、删除原文、坏 JSON 都不产生副作用',
	function () {
		$post_id = pt_make_post( array( 'post_title' => 'EN' ) );

		pt_same( array(), posttrans_apply_staged( $post_id, 'not json' ), '坏 JSON' );
		pt_same( array(), posttrans_apply_staged( $post_id, wp_json_encode( array( 'add' => array( 'nope' ) ) ) ), '未知语言' );
		pt_same( array(), posttrans_apply_staged( $post_id, wp_json_encode( array( 'remove' => array( 'en' ) ) ) ), '不能删除原文语言' );
		pt_same( 'EN', get_post( $post_id )->post_title, '内容不变' );
	}
);

pt_test(
	'快速编辑：原生 inline-save 提交后应用隐藏字段里的暂存操作',
	function () {
		wp_set_current_user( 1 );
		$post_id = pt_make_post( array( 'post_title' => 'EN quick' ) );

		$_POST = array(
			'action'           => 'inline-save',
			'post_ID'          => (string) $post_id,
			'posttrans_staged' => wp_json_encode( array( 'add' => array( 'pt-test' ) ) ),
		);

		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => 'EN quick saved',
			)
		);

		pt_same( '1', get_post_meta( $post_id, 'posttrans_pt_test_enabled', true ), '暂存操作随更新应用' );
		pt_same( 'EN quick saved', get_post_meta( $post_id, 'posttrans_pt_test_title', true ), '以本次保存后的内容为起点' );
	}
);
