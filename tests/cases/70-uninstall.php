<?php
/**
 * 卸载：键名计算与匹配范围（不真正执行删除）。
 */

pt_register_test_languages();

require_once pt_root() . '/includes/uninstall-keys.php';

pt_test(
	'现格式前缀：覆盖插件写入的每一个键',
	function () {
		global $wpdb;

		$prefix = posttrans_uninstall_prefix();
		pt_same( 'posttrans_', $prefix, '前缀' );

		$keys = array( 'posttrans_base_lang' );
		foreach ( array_keys( posttrans_langs() ) as $code ) {
			foreach ( posttrans_fields() as $field ) {
				$keys[] = posttrans_meta_key( $code, $field );
			}
			$keys[] = posttrans_meta_key( $code, 'featured_image' );
			$keys[] = posttrans_meta_key( $code, 'enabled' );
		}

		$like = $wpdb->esc_like( $prefix ) . '%';

		foreach ( array_filter( $keys ) as $key ) {
			$matched = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT %s LIKE %s', $key, $like ) );
			pt_same( 1, $matched, '应被前缀匹配：' . $key );
		}

		/* 1.x 的键不该被现格式前缀顺手带走 —— 它们要走精确删除 */
		$legacy = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT %s LIKE %s', 'pt_zh_hans_title', $like ) );
		pt_same( 0, $legacy, 'pt_ 键不该匹配 posttrans_ 前缀' );
	}
);

pt_test(
	'1.x 遗留键：按语言精确重建（含连字符转下划线）',
	function () {
		$keys = posttrans_uninstall_legacy_keys(
			array(
				'zh-hans' => array(),
				'ja'      => array(),
				''        => array(),
			)
		);

		$expected = array(
			'pt_base_lang',
			'pt_zh_hans_title',
			'pt_zh_hans_excerpt',
			'pt_zh_hans_body',
			'pt_zh_hans_featured_image',
			'pt_zh_hans_enabled',
			'pt_ja_title',
			'pt_ja_excerpt',
			'pt_ja_body',
			'pt_ja_featured_image',
			'pt_ja_enabled',
		);

		pt_same( $expected, $keys, '精确键名列表' );
		pt_assert( ! in_array( 'pt_other_key', $keys, true ), '不应包含无关的 pt_ 键' );
	}
);

pt_test(
	'1.x 遗留键：语言清单为空或形状不对时返回空数组（宁可少删，不误删）',
	function () {
		pt_same( array(), posttrans_uninstall_legacy_keys( array() ), '空数组' );
		pt_same( array(), posttrans_uninstall_legacy_keys( 'zh-hans' ), '非数组' );
		pt_same( array(), posttrans_uninstall_legacy_keys( null ), 'null' );
	}
);

pt_test(
	'自定义 meta_prefix：精确键名覆盖前缀删除够不到的数据',
	function () {
		$keys = posttrans_uninstall_current_keys(
			array(
				'zh-hans' => array( 'meta_prefix' => 'lfx_zh_' ),
				'ja'      => array(),
			)
		);

		foreach ( array( 'lfx_zh_title', 'lfx_zh_excerpt', 'lfx_zh_body', 'lfx_zh_featured_image', 'lfx_zh_enabled' ) as $custom ) {
			pt_assert( in_array( $custom, $keys, true ), '缺少自定义前缀键：' . $custom );
		}

		foreach ( array( 'posttrans_ja_title', 'posttrans_ja_body', 'posttrans_base_lang' ) as $default ) {
			pt_assert( in_array( $default, $keys, true ), '缺少默认前缀键：' . $default );
		}

		pt_same( array( 'posttrans_base_lang' ), posttrans_uninstall_current_keys( 'nope' ), '形状不对时只返回原文语言键' );
	}
);
