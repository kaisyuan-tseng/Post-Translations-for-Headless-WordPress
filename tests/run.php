<?php
/**
 * 测试入口：php tests/run.php
 *
 * 每个用例文件单独起一个 PHP 进程 —— 前台渲染测试会往 template_redirect
 * 上挂过滤器，同一进程里反复跑会互相污染，隔离进程是最省事的解法。
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$files = glob( __DIR__ . '/cases/*.php' );
sort( $files );

if ( ! $files ) {
	fwrite( STDERR, "没有找到用例文件。\n" );
	exit( 1 );
}

$failed = 0;

foreach ( $files as $file ) {
	echo "\n== " . basename( $file ) . " ==\n";

	$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/run-case.php' ) . ' ' . escapeshellarg( $file );
	passthru( $command, $code );

	if ( 0 !== $code ) {
		$failed++;
	}
}

echo "\n" . ( $failed ? "FAILED: {$failed} 个文件有失败\n" : "ALL PASSED\n" );

exit( $failed ? 1 : 0 );
