<?php
/**
 * 打包：目录结构、排除规则、主文件位置。
 *
 * 这一组直接验证「上传安装包后不会出现插件没有有效的标题」的结构前提：
 * 压缩包顶层只有一个 post-translations/，主文件就在它下面一层。
 */

/** 读 ZIP 中央目录里的文件名列表 */
function pt_zip_entries( $path ) {
	$data = (string) file_get_contents( $path );
	$eocd = strrpos( $data, "PK\x05\x06" );

	if ( false === $eocd ) {
		throw new Exception( '不是有效的 ZIP：' . $path );
	}

	$end = unpack( 'vdisk/vcd_disk/ventries_disk/ventries/Vcd_size/Vcd_offset', substr( $data, $eocd + 4, 16 ) );

	$offset  = (int) $end['cd_offset'];
	$entries = array();

	for ( $i = 0; $i < (int) $end['entries']; $i++ ) {
		if ( "PK\x01\x02" !== substr( $data, $offset, 4 ) ) {
			break;
		}

		$header = unpack(
			'vmade/vneed/vflag/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnamelen/vextralen/vcommentlen/vdisk/vinternal/Vexternal/Voffset',
			substr( $data, $offset + 4, 42 )
		);

		$entries[] = substr( $data, $offset + 46, (int) $header['namelen'] );
		$offset   += 46 + (int) $header['namelen'] + (int) $header['extralen'] + (int) $header['commentlen'];
	}

	return $entries;
}

pt_test(
	'打包：顶层只有 post-translations/，主文件在根一层',
	function () {
		$root   = pt_root();
		$script = $root . '/scripts/build-zip.php';

		pt_assert( file_exists( $script ), '缺少打包脚本' );

		$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script ) . ' 2>&1';
		$output  = array();
		$code    = 0;
		exec( $command, $output, $code );

		pt_same( 0, $code, "打包脚本失败：\n" . implode( "\n", $output ) );

		$zip = $root . '/dist/post-translations-' . POSTTRANS_VERSION . '.zip';
		pt_assert( file_exists( $zip ), '没有生成 ' . $zip );

		$entries = pt_zip_entries( $zip );
		pt_assert( ! empty( $entries ), '压缩包是空的' );

		foreach ( $entries as $entry ) {
			pt_assert( 0 === strpos( $entry, 'post-translations/' ), '顶层目录只能是 post-translations/：' . $entry );
		}

		foreach ( array( 'post-translations.php', 'readme.txt', 'changelog.txt', 'uninstall.php', 'INTEGRATION.md', 'includes/languages.php', 'includes/frontend.php', 'includes/uninstall-keys.php' ) as $required ) {
			pt_assert( in_array( 'post-translations/' . $required, $entries, true ), '压缩包缺少：' . $required );
		}

		pt_assert( ! in_array( 'post-translations/post-translations/post-translations.php', $entries, true ), '出现了嵌套目录' );

		foreach ( $entries as $entry ) {
			foreach ( array( '/tests/', '/scripts/', '/.git/', '/dist/' ) as $excluded ) {
				pt_assert( false === strpos( $entry, $excluded ), '开发文件不应进包：' . $entry );
			}
		}
	}
);
