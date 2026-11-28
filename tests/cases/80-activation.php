<?php
/**
 * 启用：模拟 WordPress 激活插件时对主文件的 include（plugin_sandbox_scrape）。
 *
 * 在「插件未加载」的干净进程里定义 WP_INSTALLING、加载 WordPress，
 * 再手动 include 主文件 —— 与 activate_plugin() 的路径一致。
 * 有任何 fatal、重复声明、缺失依赖，这里都会以非零退出码暴露。
 */

pt_test(
	'启用：主文件能在未加载插件的进程里被 include，且模块齐全',
	function () {
		$probe = sys_get_temp_dir() . '/pt-activation-' . wp_rand( 100000, 999999 ) . '.php';

		$code = "<?php\n"
			. "define( 'WP_INSTALLING', true );\n"
			. '$_SERVER[\'HTTP_HOST\'] = ' . var_export( isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : 'localhost', true ) . ";\n"
			. '$_SERVER[\'REQUEST_URI\'] = "/";' . "\n"
			. '$_SERVER[\'REQUEST_METHOD\'] = "GET";' . "\n"
			. 'require ' . var_export( ABSPATH . 'wp-load.php', true ) . ";\n"
			. 'echo "preloaded=" . ( function_exists( "posttrans_langs" ) ? "yes" : "no" ) . PHP_EOL;' . "\n"
			. 'require_once ' . var_export( pt_root() . '/post-translations.php', true ) . ";\n"
			. 'echo "loaded=" . ( function_exists( "posttrans_langs" ) ? "yes" : "no" ) . PHP_EOL;' . "\n"
			. 'echo "modules=" . ( function_exists( "posttrans_frontend_lang" ) && function_exists( "posttrans_translation_field" ) ? "yes" : "no" ) . PHP_EOL;' . "\n"
			. 'echo "hooks=" . ( has_action( "template_redirect" ) ? "yes" : "no" ) . PHP_EOL;' . "\n";

		file_put_contents( $probe, $code );

		$output = array();
		$exit   = 0;
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $probe ) . ' 2>&1', $output, $exit );

		@unlink( $probe );

		$text = implode( "\n", $output );

		pt_same( 0, $exit, "include 主文件失败：\n" . $text );
		pt_contains( 'preloaded=no', $text, '干净进程里插件不应已被加载（否则测不到 include 路径）' );
		pt_contains( 'loaded=yes', $text, '主文件应能加载并定义函数' );
		pt_contains( 'modules=yes', $text, 'includes 里的模块应全部可用' );
		pt_contains( 'hooks=yes', $text, '前台钩子应已注册' );
	}
);
