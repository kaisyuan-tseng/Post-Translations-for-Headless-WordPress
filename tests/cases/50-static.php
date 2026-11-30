<?php
/**
 * 静态检查：目录结构、插件头可解析、版本一致、i18n、代码卫生、字符串回调。
 */

/** 随插件发布的 PHP 文件（相对插件根） */
function pt_php_files() {
	$files = array( 'post-translations.php', 'uninstall.php' );

	foreach ( glob( pt_root() . '/includes/*.php' ) as $path ) {
		$files[] = 'includes/' . basename( $path );
	}

	return $files;
}

/** 所有 PHP 源码拼在一起，供跨文件检索 */
function pt_all_php() {
	$out = '';
	foreach ( pt_php_files() as $file ) {
		$out .= pt_src( $file ) . "\n";
	}

	return $out;
}

pt_test(
	'目录结构：主文件在根、模块在 includes/、根级只有主文件与卸载脚本',
	function () {
		$root = pt_root();

		$root_php = array_map( 'basename', glob( $root . '/*.php' ) );
		sort( $root_php );
		pt_same( array( 'post-translations.php', 'uninstall.php' ), $root_php, '根级 PHP 文件' );

		$modules = array(
			'languages',
			'storage',
			'rest',
			'editor-mode',
			'frontend',
			'admin-shared',
			'admin-editor-page',
			'admin-quick-edit',
			'admin-block-editor',
		);
		foreach ( $modules as $module ) {
			pt_assert( file_exists( $root . '/includes/' . $module . '.php' ), '缺少模块：includes/' . $module . '.php' );
		}

		foreach ( array( 'readme.txt', 'LICENSE.txt', 'uninstall.php', 'assets', 'languages' ) as $entry ) {
			pt_assert( file_exists( $root . '/' . $entry ), '缺少标准条目：' . $entry );
		}
	}
);

pt_test(
	'插件头：WordPress 能解析（不会出现「该插件没有有效的标题」）',
	function () {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		$basename = plugin_basename( pt_root() . '/post-translations.php' );
		$plugins  = get_plugins();

		pt_assert( isset( $plugins[ $basename ] ), 'get_plugins() 里找不到 ' . $basename );
		pt_same( 'Post Translations for Headless WordPress', $plugins[ $basename ]['Name'], '插件显示名' );
		pt_same( 'https://github.com/kaisyuan-tseng/Post-Translations-for-Headless-WordPress', $plugins[ $basename ]['PluginURI'], '插件主页' );
		pt_same( 'https://github.com/kaisyuan-tseng', $plugins[ $basename ]['AuthorURI'], '作者链接' );
		pt_same( 0, validate_plugin( $basename ), 'validate_plugin() 必须通过' );

		$raw = pt_src( 'post-translations.php' );

		pt_assert( 0 === strpos( $raw, '<?php' ), '主文件必须以 <?php 开头（不能有 BOM 或空行）' );
		pt_assert( "\xEF\xBB\xBF" !== substr( $raw, 0, 3 ), '主文件不能带 BOM' );
		pt_contains( 'Plugin Name:', substr( $raw, 0, 8192 ), '插件头必须落在前 8KB（get_file_data 的读取窗口）' );
	}
);

pt_test(
	'插件头：必填字段齐全，版本四处一致',
	function () {
		$main = pt_src( 'post-translations.php' );

		foreach ( array( 'Plugin Name:', 'Plugin URI:', 'Description:', 'Version:', 'Requires at least:', 'Requires PHP:', 'Author:', 'Author URI:', 'Text Domain:', 'Domain Path:', 'License:', 'License URI:' ) as $field ) {
			pt_contains( $field, $main, '头部字段 ' . $field );
		}

		preg_match( '/^ \* Version:\s*([0-9][0-9.]*)\s*$/m', $main, $match );
		pt_assert( ! empty( $match[1] ), '解析不到头部版本号' );
		$version = $match[1];

		pt_same( $version, POSTTRANS_VERSION, 'POSTTRANS_VERSION 与头部一致' );

		preg_match( '/^Stable tag:\s*([0-9][0-9.]*)\s*$/m', pt_src( 'readme.txt' ), $tag );
		pt_same( $version, isset( $tag[1] ) ? $tag[1] : '', 'readme Stable tag 一致' );

		pt_contains( 'Post Translations for Headless WordPress ' . $version, pt_src( 'languages/post-translations.pot' ), 'POT 的 Project-Id-Version 一致' );
	}
);

pt_test(
	'i18n：源码里的字符串与 PO/POT 完全对应（无缺失、无孤儿）',
	function () {
		$po  = pt_src( 'languages/post-translations-zh_CN.po' );
		$pot = pt_src( 'languages/post-translations.pot' );
		$php = pt_all_php();
		$js  = pt_src( 'assets/editor.js' ) . pt_src( 'assets/quick-edit.js' ) . pt_src( 'assets/editor-page.js' );

		preg_match_all( '/^msgid "(.*)"$/m', $po, $m );
		$translated = array();
		foreach ( $m[1] as $msgid ) {
			if ( '' !== $msgid ) {
				$translated[] = stripcslashes( $msgid );
			}
		}

		preg_match_all( '/^msgid "(.*)"$/m', $pot, $m );
		$template = array();
		foreach ( $m[1] as $msgid ) {
			if ( '' !== $msgid ) {
				$template[] = stripcslashes( $msgid );
			}
		}

		$used = array();

		preg_match_all(
			"/(?:esc_html__|esc_attr__|esc_html_e|esc_attr_e|__|_e)\s*\(\s*'((?:[^'\\\\]|\\\\.)*)'\s*,\s*'post-translations'/",
			$php,
			$m
		);
		foreach ( $m[1] as $raw ) {
			$used[] = stripcslashes( $raw );
		}

		preg_match_all( '/__\(\s*"((?:[^"\\\\]|\\\\.)*)"\s*,\s*"post-translations"\s*\)/', $js, $m );
		foreach ( $m[1] as $raw ) {
			$used[] = stripcslashes( $raw );
		}

		$used = array_values( array_unique( $used ) );

		$missing = array_diff( $used, $translated );
		$orphan  = array_diff( $translated, $used );
		$potgap  = array_merge( array_diff( $used, $template ), array_diff( $template, $used ) );

		pt_same( array(), array_values( $missing ), '源码里有、PO 里没有的字符串' );
		pt_same( array(), array_values( $orphan ), 'PO 里有、源码不再使用的字符串' );
		pt_same( array(), array_values( $potgap ), 'POT 与源码不一致' );
	}
);

pt_test(
	'代码卫生：无调试残留、文件末尾无关闭标签、无 BOM',
	function () {
		foreach ( pt_php_files() as $file ) {
			$source = pt_src( $file );

			foreach ( array( 'var_dump(', 'print_r(', 'error_log(', 'dd(' ) as $needle ) {
				pt_not_contains( $needle, $source, $file . ' 不应出现 ' . $needle );
			}

			pt_assert( '?>' !== substr( rtrim( $source ), -2 ), $file . ' 末尾不应写关闭标签' );
			pt_assert( "\xEF\xBB\xBF" !== substr( $source, 0, 3 ), $file . ' 不应带 BOM' );

			/* uninstall.php 的标准守卫是 WP_UNINSTALL_PLUGIN，其余文件用 ABSPATH */
			if ( 'uninstall.php' === $file ) {
				pt_contains( "defined( 'WP_UNINSTALL_PLUGIN' )", $source, 'uninstall.php 必须有卸载守卫' );
			} else {
				pt_contains( "if ( ! defined( 'ABSPATH' ) )", $source, $file . ' 必须有 ABSPATH 守卫' );
			}
		}

		foreach ( array( 'assets/editor.js', 'assets/quick-edit.js', 'assets/editor-page.js', 'assets/admin.js' ) as $file ) {
			pt_not_contains( 'console.log', pt_src( $file ), $file . ' 不应留 console.log' );
		}

		pt_contains( 'WP_UNINSTALL_PLUGIN', pt_src( 'uninstall.php' ), 'uninstall.php 必须有守卫' );
	}
);

pt_test(
	'钩子：字符串回调都指向真实存在的函数',
	function () {
		$php = pt_all_php();

		preg_match_all( "/add_(?:action|filter)\(\s*[^,]+,\s*'(posttrans_[a-z0-9_]+)'/s", $php, $m );

		pt_assert( ! empty( $m[1] ), '没有找到字符串回调（预期至少有 load- 钩子这类字符串回调）' );

		foreach ( array_unique( $m[1] ) as $function ) {
			pt_assert( function_exists( $function ), '回调函数不存在：' . $function );
		}
	}
);
