<?php
/**
 * 打包：生成可直接上传的 dist/post-translations-<version>.zip
 *
 * 结构保证：压缩包里只有 post-translations/ 一个顶层目录，主文件就在它下面。
 * 这样 WordPress 上传解压后不会出现 post-translations/post-translations/ 的
 * 嵌套，也就不会在启用时提示「该插件没有有效的标题」。
 *
 * 排除规则来自 .distignore（开发文件不进包）。
 *
 * 用法：php scripts/build-zip.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$root = dirname( __DIR__ );
$main = $root . '/post-translations.php';

if ( ! file_exists( $main ) ) {
	fwrite( STDERR, "找不到 post-translations.php\n" );
	exit( 1 );
}

/* 打包前先确认插件头能被 WordPress 读到（前 8KB） */
$head = (string) file_get_contents( $main, false, null, 0, 8192 );

if ( false === strpos( $head, 'Plugin Name:' ) ) {
	fwrite( STDERR, "主文件前 8KB 没有 Plugin Name，打包中止。\n" );
	exit( 1 );
}
if ( ! preg_match( '/^ \* Version:\s*([0-9][0-9.]*)\s*$/m', $head, $match ) ) {
	fwrite( STDERR, "解析不到版本号，打包中止。\n" );
	exit( 1 );
}

$version = $match[1];
$slug    = basename( $root );

/* ------------------------------------------------------------ 排除规则 */

$patterns = array( 'dist' );

$distignore = $root . '/.distignore';
if ( file_exists( $distignore ) ) {
	foreach ( preg_split( '/\R/', (string) file_get_contents( $distignore ) ) as $line ) {
		$line = trim( $line );
		if ( '' === $line || '#' === $line[0] ) {
			continue;
		}
		$patterns[] = ltrim( $line, '/' );
	}
}

/**
 * 路径是否命中排除规则（支持目录、精确文件、*.ext）。
 *
 * @param string   $relative 相对插件根目录的路径。
 * @param string[] $patterns 规则列表。
 * @return bool
 */
function pt_zip_excluded( $relative, $patterns ) {
	foreach ( $patterns as $pattern ) {
		if ( substr( $pattern, 0, 2 ) === '*.' ) {
			if ( substr( $relative, -strlen( substr( $pattern, 1 ) ) ) === substr( $pattern, 1 ) ) {
				return true;
			}
			continue;
		}

		if ( $relative === $pattern || 0 === strpos( $relative, rtrim( $pattern, '/' ) . '/' ) ) {
			return true;
		}
	}

	return false;
}

/* ------------------------------------------------------------ 收集文件 */

$directory = new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS );
$filter    = new RecursiveCallbackFilterIterator(
	$directory,
	static function ( $current ) use ( $root, $patterns ) {
		$relative = str_replace( '\\', '/', substr( $current->getPathname(), strlen( $root ) + 1 ) );

		return ! pt_zip_excluded( $relative, $patterns );
	}
);

$files = array();
foreach ( new RecursiveIteratorIterator( $filter ) as $file ) {
	if ( ! $file->isFile() ) {
		continue;
	}
	$relative         = str_replace( '\\', '/', substr( $file->getPathname(), strlen( $root ) + 1 ) );
	$files[ $relative ] = $file->getPathname();
}

ksort( $files );

/* ------------------------------------------------------------ 写 ZIP */

$zip_data    = '';
$central_dir = '';
$count       = 0;
$stamp       = getdate();

$dos_time = ( $stamp['hours'] << 11 ) | ( $stamp['minutes'] << 5 ) | ( $stamp['seconds'] >> 1 );
$dos_date = ( ( $stamp['year'] - 1980 ) << 9 ) | ( $stamp['mon'] << 5 ) | $stamp['mday'];

foreach ( $files as $relative => $path ) {
	$data = (string) file_get_contents( $path );
	$crc  = crc32( $data );

	$deflated = function_exists( 'gzdeflate' ) ? gzdeflate( $data, 6 ) : false;
	if ( false !== $deflated && strlen( $deflated ) < strlen( $data ) ) {
		$method     = 8;
		$compressed = $deflated;
	} else {
		$method     = 0;
		$compressed = $data;
	}

	$name   = $slug . '/' . $relative;
	$offset = strlen( $zip_data );

	$zip_data .= "PK\x03\x04"
		. pack( 'v', 20 )            // version needed
		. pack( 'v', 0x0800 )        // UTF-8 文件名
		. pack( 'v', $method )
		. pack( 'v', $dos_time )
		. pack( 'v', $dos_date )
		. pack( 'V', $crc )
		. pack( 'V', strlen( $compressed ) )
		. pack( 'V', strlen( $data ) )
		. pack( 'v', strlen( $name ) )
		. pack( 'v', 0 )
		. $name
		. $compressed;

	$central_dir .= "PK\x01\x02"
		. pack( 'v', 0x031E )        // version made by
		. pack( 'v', 20 )
		. pack( 'v', 0x0800 )
		. pack( 'v', $method )
		. pack( 'v', $dos_time )
		. pack( 'v', $dos_date )
		. pack( 'V', $crc )
		. pack( 'V', strlen( $compressed ) )
		. pack( 'V', strlen( $data ) )
		. pack( 'v', strlen( $name ) )
		. pack( 'v', 0 )             // extra
		. pack( 'v', 0 )             // comment
		. pack( 'v', 0 )             // disk
		. pack( 'v', 0 )             // internal attrs
		. pack( 'V', 0 )             // external attrs
		. pack( 'V', $offset )
		. $name;

	$count++;
}

$cd_offset = strlen( $zip_data );
$archive   = $zip_data . $central_dir
	. "PK\x05\x06"
	. pack( 'v', 0 )
	. pack( 'v', 0 )
	. pack( 'v', $count )
	. pack( 'v', $count )
	. pack( 'V', strlen( $central_dir ) )
	. pack( 'V', $cd_offset )
	. pack( 'v', 0 );

if ( ! is_dir( $root . '/dist' ) ) {
	mkdir( $root . '/dist' );
}

$output = $root . '/dist/' . $slug . '-' . $version . '.zip';
file_put_contents( $output, $archive );

printf(
	"built dist/%s-%s.zip — %d files, %.1f KB\n",
	$slug,
	$version,
	$count,
	strlen( $archive ) / 1024
);
