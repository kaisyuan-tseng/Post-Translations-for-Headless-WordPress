<?php
/**
 * 测试引导：定位 WordPress、以命令行身份加载、提供夹具。
 *
 * 只在命令行运行。站点地址默认 http://localhost:8081，
 * 用环境变量 PT_SITE_URL 覆盖（例如 http://example.test）。
 */

if ( 'cli' !== PHP_SAPI ) {
	fwrite( STDERR, "只能在命令行运行。\n" );
	exit( 1 );
}

/* 从 tests/ 往上找 wp-load.php：插件被移动或符号链接时也不会找错 */
$pt_root = __DIR__;
while ( $pt_root && ! file_exists( $pt_root . '/wp-load.php' ) ) {
	$parent = dirname( $pt_root );
	if ( $parent === $pt_root ) {
		break;
	}
	$pt_root = $parent;
}
if ( ! file_exists( $pt_root . '/wp-load.php' ) ) {
	fwrite( STDERR, "找不到 wp-load.php（可用 PT_SITE_URL 指定站点，但 WordPress 目录仍需在上级）。\n" );
	exit( 1 );
}

$pt_site = getenv( 'PT_SITE_URL' );
$pt_site = $pt_site ? $pt_site : 'http://localhost:8081';
$pt_url  = parse_url( $pt_site );

$_SERVER['HTTP_HOST']       = ( isset( $pt_url['host'] ) ? $pt_url['host'] : 'localhost' )
	. ( isset( $pt_url['port'] ) ? ':' . $pt_url['port'] : '' );
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['REQUEST_METHOD']  = 'GET';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';

error_reporting( E_ALL & ~E_DEPRECATED );

require $pt_root . '/wp-load.php';
require __DIR__ . '/helpers.php';

if ( ! function_exists( 'posttrans_langs' ) ) {
	fwrite( STDERR, "Post Translations 没有启用。\n" );
	exit( 1 );
}
