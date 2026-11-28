<?php
/**
 * 跑单个用例文件：php tests/run-case.php tests/cases/10-storage.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

if ( empty( $argv[1] ) || ! file_exists( $argv[1] ) ) {
	fwrite( STDERR, "用法：php tests/run-case.php <case-file>\n" );
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';
require $argv[1];

exit( pt_run() );
