<?php
/**
 * Post Translations — uninstall cleanup.
 *
 * 只在「删除插件」时运行，停用不跑。插件的数据全部是 post meta：
 *   posttrans_base_lang
 *   posttrans_<code>_title / _excerpt / _body / _featured_image / _enabled
 * 现格式统一在 posttrans_ 前缀下，一次前缀删除即可覆盖。
 *
 * 1.x 用的是 pt_<code>_<field> 与 pt_base_lang。两字母前缀直接模糊删除会误伤
 * 别的插件，所以按站点声明的语言逐个拼出精确键名再删（见 includes/uninstall-keys.php）。
 *
 * 插件不写 option / transient / 自定义表，也不排定时任务；options 那一步是按
 * 命名空间兜底，防止旧版本或站点脚本留下的残留。
 *
 * @package PostTranslations
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/uninstall-keys.php';

/**
 * 清理单个站点的数据。
 *
 * 卸载只能直接查库：meta API 没有「按前缀批量删除」，也没有缓存层可用。
 */
function posttrans_uninstall_site() {
	global $wpdb;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- uninstall: no prefix-delete in the meta API, and no cache to prime.
	$prefix = posttrans_uninstall_prefix();

	/* 现格式：键都在 posttrans_ 下，一条前缀删除覆盖标题/摘要/正文/封面/启用标记/原文语言 */
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( $prefix ) . '%'
		)
	);

	$langs = apply_filters( 'posttrans_languages', array() );

	/* 自定义 meta_prefix：前缀删除覆盖不到，按声明的语言拼精确键名 */
	$current = posttrans_uninstall_current_keys( $langs );
	if ( $current ) {
		$placeholders = implode( ', ', array_fill( 0, count( $current ), '%s' ) );

		$wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table name is a wpdb property; the %s list is built here and the values still go through prepare().
				"DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ({$placeholders})",
				$current
			)
		);
	}

	/* 1.x 遗留：只删精确键名，不做 pt_ 前缀模糊匹配 */
	$legacy = posttrans_uninstall_legacy_keys( $langs );
	if ( $legacy ) {
		$placeholders = implode( ', ', array_fill( 0, count( $legacy ), '%s' ) );

		$wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table name is a wpdb property; the %s list is built here and the values still go through prepare().
				"DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ({$placeholders})",
				$legacy
			)
		);
	}

	/* 兜底：本插件不写选项，但按命名空间清一遍，保证卸载后无残留 */
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( $prefix ) . '%',
			$wpdb->esc_like( '_transient_' . $prefix ) . '%',
			$wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%'
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery
}

if ( is_multisite() ) {
	/* 网络里每个站点都可能存过译文，逐站清理 */
	$posttrans_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $posttrans_sites as $posttrans_blog_id ) {
		switch_to_blog( (int) $posttrans_blog_id );
		posttrans_uninstall_site();
		restore_current_blog();
	}
} else {
	posttrans_uninstall_site();
}
