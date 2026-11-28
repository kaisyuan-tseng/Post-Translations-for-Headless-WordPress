<?php
/**
 * 生命周期：写入的键都在前缀下、不碰 options、卸载覆盖完整。
 */

pt_register_test_languages();

pt_test(
	'所有译文 meta 键都在 posttrans_ 前缀下（卸载按前缀清理才安全）',
	function () {
		$langs = posttrans_langs();
		pt_assert( ! empty( $langs ), '测试需要至少一个语言' );

		foreach ( array_keys( $langs ) as $code ) {
			foreach ( posttrans_fields() as $field ) {
				$key = posttrans_meta_key( $code, $field );
				pt_assert( '' !== $key, $code . '/' . $field . ' 应有 meta 键' );
				pt_assert( 0 === strpos( $key, 'posttrans_' ), '键必须以 posttrans_ 开头：' . $key );
			}

			$thumb = posttrans_meta_key( $code, 'featured_image' );
			pt_assert( 0 === strpos( $thumb, 'posttrans_' ), '封面键：' . $thumb );
		}

		pt_assert( 0 === strpos( 'posttrans_base_lang', 'posttrans_' ), '原文语言键' );
	}
);

pt_test(
	'插件不写 options / transient',
	function () {
		global $wpdb;

		$options = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'posttrans\_%'" );
		pt_same( 0, $options, '不应有 posttrans_ 开头的 option' );

		$transients = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_posttrans\_%' OR option_name LIKE '\_transient\_timeout\_posttrans\_%'"
		);
		pt_same( 0, $transients, '不应有 posttrans_ 开头的 transient' );
	}
);

pt_test(
	'卸载脚本：前缀删除现格式、精确键名删 1.x、多站点逐站清理',
	function () {
		$uninstall = pt_src( 'uninstall.php' );

		pt_contains( 'posttrans_uninstall_prefix()', $uninstall, '走统一的前缀函数' );
		pt_contains( 'LIKE %s', $uninstall, '现格式按前缀匹配' );
		pt_contains( 'DELETE FROM {$wpdb->postmeta}', $uninstall, '直接按 meta 清理' );
		pt_contains( 'IN ({$placeholders})', $uninstall, '1.x 遗留按精确键名删除' );
		pt_not_contains( "esc_like( 'pt_' )", $uninstall, '不对两字母前缀做模糊删除' );
		pt_contains( 'switch_to_blog', $uninstall, '多站点逐站清理' );
	}
);

pt_test(
	'停用/激活：插件不注册激活钩子，也不需要建表',
	function () {
		$main = pt_src( 'post-translations.php' );

		pt_not_contains( 'register_activation_hook', $main, '没有激活钩子（全部存 meta）' );
		pt_not_contains( 'dbDelta', $main, '不建自定义表' );
		pt_not_contains( 'wp_schedule_event', $main, '不排定时任务' );
	}
);
