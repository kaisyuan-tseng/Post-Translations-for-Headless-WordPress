<?php
/**
 * Post Translations — 卸载时的键名计算
 *
 * 只被 uninstall.php 加载：正常运行时用不到，独立成文件是为了能单独测试。
 *
 * @package PostTranslations
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** 当前格式的 meta 前缀 */
function posttrans_uninstall_prefix() {
	return 'posttrans_';
}

/**
 * 当前格式的精确 meta 键名。
 *
 * 默认前缀是 posttrans_，但站点可以通过 posttrans_languages 的 meta_prefix
 * 换成别的；那种情况下前缀删除覆盖不到，必须按声明的语言逐个拼出来。
 *
 * @param mixed $langs 语言清单（code => 配置）.
 * @return string[]
 */
function posttrans_uninstall_current_keys( $langs ) {
	$keys = array( 'posttrans_base_lang' );

	if ( ! is_array( $langs ) ) {
		return $keys;
	}

	$fields = array( 'title', 'excerpt', 'body', 'featured_image', 'enabled' );

	foreach ( $langs as $code => $conf ) {
		$conf   = is_array( $conf ) ? $conf : array();
		$prefix = isset( $conf['meta_prefix'] ) && '' !== $conf['meta_prefix']
			? (string) $conf['meta_prefix']
			: 'posttrans_' . str_replace( '-', '_', (string) $code ) . '_';

		foreach ( $fields as $field ) {
			$keys[] = $prefix . $field;
		}
	}

	return array_values( array_unique( $keys ) );
}

/**
 * 1.x 遗留的精确 meta 键名。
 *
 * 1.x 的前缀是 `pt_<code>_`（代码里的连字符换成下划线）。两字母前缀直接
 * `LIKE 'pt_%'` 会误删别的插件的数据，所以按站点声明的语言逐个拼出精确键名。
 *
 * @param mixed $langs 语言清单（code => 配置）.
 * @return string[]
 */
function posttrans_uninstall_legacy_keys( $langs ) {
	if ( ! is_array( $langs ) || ! $langs ) {
		return array();
	}

	$fields = array( 'title', 'excerpt', 'body', 'featured_image', 'enabled' );
	$keys   = array( 'pt_base_lang' );

	foreach ( array_keys( $langs ) as $code ) {
		$code = str_replace( '-', '_', (string) $code );
		if ( '' === $code ) {
			continue;
		}

		foreach ( $fields as $field ) {
			$keys[] = 'pt_' . $code . '_' . $field;
		}
	}

	return array_values( array_unique( $keys ) );
}
