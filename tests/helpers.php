<?php
/**
 * 最小测试框架：注册、断言、夹具、收尾。
 *
 * 不依赖 PHPUnit —— 插件本身没有 Composer 依赖，测试也该能直接跑。
 */

$GLOBALS['pt_tests']         = array();
$GLOBALS['pt_created_posts'] = array();
$GLOBALS['pt_created_users'] = array();

/** 注册一个测试 */
function pt_test( $name, $fn ) {
	$GLOBALS['pt_tests'][] = array( $name, $fn );
}

function pt_assert( $condition, $message ) {
	if ( ! $condition ) {
		throw new Exception( $message );
	}
}

function pt_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		throw new Exception(
			$message . "\n  期望: " . var_export( $expected, true ) . "\n  实际: " . var_export( $actual, true )
		);
	}
}

function pt_contains( $needle, $haystack, $message ) {
	if ( false === strpos( (string) $haystack, (string) $needle ) ) {
		throw new Exception( $message . "\n  未找到: " . $needle . "\n  实际: " . substr( (string) $haystack, 0, 300 ) );
	}
}

function pt_not_contains( $needle, $haystack, $message ) {
	if ( false !== strpos( (string) $haystack, (string) $needle ) ) {
		throw new Exception( $message . "\n  不应出现: " . $needle );
	}
}

/** 建一篇测试文章，测试结束统一删除 */
function pt_make_post( $args = array() ) {
	$args = array_merge(
		array(
			'post_title'   => 'PT test post',
			'post_excerpt' => 'PT test excerpt',
			'post_content' => '<!-- wp:paragraph --><p>PT test body</p><!-- /wp:paragraph -->',
			'post_status'  => 'publish',
			'post_type'    => 'post',
		),
		$args
	);

	$id = wp_insert_post( wp_slash( $args ), true );
	if ( is_wp_error( $id ) ) {
		throw new Exception( '建文章失败：' . $id->get_error_message() );
	}

	$GLOBALS['pt_created_posts'][] = (int) $id;

	return (int) $id;
}

/** 建一个附件（mime 足够通过 wp_attachment_is_image 之外的校验） */
function pt_make_attachment() {
	$id = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/jpeg',
			'post_title'     => 'PT test attachment',
			'post_status'    => 'inherit',
		)
	);
	if ( is_wp_error( $id ) || ! $id ) {
		return 0;
	}

	$GLOBALS['pt_created_posts'][] = (int) $id;

	return (int) $id;
}

/** 取站点里真实存在的一张图片附件（没有就返回 0） */
function pt_find_image_attachment() {
	$ids = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_mime_type' => 'image',
			'post_status'    => 'inherit',
			'numberposts'    => 1,
			'fields'         => 'ids',
		)
	);

	return $ids ? (int) $ids[0] : 0;
}

/**
 * 现造一张 2×2 的 PNG 附件（GD 不可用时返回 0）。
 *
 * @return int
 */
function pt_make_image_attachment() {
	if ( ! function_exists( 'imagecreatetruecolor' ) ) {
		return 0;
	}

	$upload = wp_upload_dir();
	$path   = trailingslashit( $upload['path'] ) . 'pt-test-' . wp_rand( 100000, 999999 ) . '.png';

	$image = imagecreatetruecolor( 2, 2 );
	imagepng( $image, $path );
	imagedestroy( $image );

	$id = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/png',
			'post_title'     => 'PT test image',
			'post_status'    => 'inherit',
		),
		$path
	);
	if ( is_wp_error( $id ) || ! $id ) {
		return 0;
	}

	require_once ABSPATH . 'wp-admin/includes/image.php';
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $path ) );

	$GLOBALS['pt_created_posts'][] = (int) $id;

	return (int) $id;
}

/** 优先现造一张，造不出来就用站点已有的 */
function pt_any_image_attachment() {
	$id = pt_make_image_attachment();

	return $id ? $id : pt_find_image_attachment();
}

/** 插件根目录（helpers.php 在 tests/ 下，向上一层就是插件根） */
function pt_root() {
	return dirname( __DIR__ );
}

/** 读插件内文件（路径相对插件根目录）；换行统一成 LF，避免 Windows 下 CRLF 干扰匹配 */
function pt_src( $relative ) {
	$content = (string) file_get_contents( pt_root() . '/' . $relative );

	return str_replace( array( "\r\n", "\r" ), "\n", $content );
}

/**
 * 声明测试专用语言：pt-test / pt-alt，并确保 en 存在。
 *
 * 用「整体替换」而不是在传入清单上增补：插件现在自带默认语言清单，
 * 若在这里增补，站点的真实清单和内置默认都会漏进断言，用例就不再确定。
 * 原文语言同样钉成 en，免得结果随本地站点的 get_locale() 漂移。
 */
function pt_register_test_languages() {
	add_filter(
		'posttrans_languages',
		static function () {
			return array(
				'en'      => array(
					'label' => 'English',
					'short' => 'EN',
				),
				'pt-test' => array(
					'label' => 'Test',
					'short' => 'TT',
				),
				'pt-alt'  => array(
					'label' => 'Alt',
					'short' => 'AL',
				),
			);
		},
		99
	);

	add_filter(
		'posttrans_base_language',
		static function () {
			return array(
				'code'  => 'en',
				'label' => 'English',
				'short' => 'EN',
			);
		},
		99
	);
}

/** 建一个测试用户（默认订阅者），测试结束统一删除 */
function pt_make_user( $role = 'subscriber' ) {
	$id = wp_insert_user(
		array(
			'user_login' => 'pt_user_' . wp_rand( 100000, 999999 ),
			'user_pass'  => wp_generate_password(),
			'role'       => $role,
		)
	);
	if ( is_wp_error( $id ) ) {
		throw new Exception( '建用户失败：' . $id->get_error_message() );
	}

	$GLOBALS['pt_created_users'][] = (int) $id;

	return (int) $id;
}

/** 清掉本进程建的所有文章/附件 */
function pt_cleanup_posts() {	foreach ( $GLOBALS['pt_created_posts'] as $id ) {
		$post = get_post( $id );
		if ( ! $post ) {
			continue;
		}
		if ( 'attachment' === $post->post_type ) {
			wp_delete_attachment( $id, true );
		} else {
			wp_delete_post( $id, true );
		}
	}
	$GLOBALS['pt_created_posts'] = array();

	foreach ( $GLOBALS['pt_created_users'] as $user_id ) {
		if ( get_userdata( $user_id ) ) {
			if ( ! function_exists( 'wp_delete_user' ) ) {
				require_once ABSPATH . 'wp-admin/includes/user.php';
			}
			wp_delete_user( $user_id );
		}
	}
	$GLOBALS['pt_created_users'] = array();
}

/** 运行全部注册的测试 */
function pt_run() {
	$failed = 0;
	$total  = count( $GLOBALS['pt_tests'] );

	foreach ( $GLOBALS['pt_tests'] as $item ) {
		list( $name, $fn ) = $item;
		try {
			call_user_func( $fn );
			echo "  ok    {$name}\n";
		} catch ( Throwable $e ) {
			$failed++;
			echo "  FAIL  {$name}\n        " . str_replace( "\n", "\n        ", $e->getMessage() ) . "\n";
		}
	}

	pt_cleanup_posts();

	echo '  -- ' . ( $total - $failed ) . " passed, {$failed} failed\n";

	return $failed ? 1 : 0;
}

/* ------------------------------------------------------------ AJAX 捕获 */

class PT_Die extends Exception {}

function pt_die_handler( $message = '', $title = '', $args = array() ) {
	throw new PT_Die( is_string( $message ) ? $message : (string) $message );
}

function pt_die_handler_filter() {
	return 'pt_die_handler';
}

/**
 * 执行会走 wp_send_json_* 的代码，拿到 JSON。
 *
 * wp_send_json_* 打印后调用 wp_die；这里换掉 wp_die 处理器并缓冲输出。
 *
 * @return array{raw:string, json:mixed}
 */
function pt_capture_json( $fn ) {
	add_filter( 'wp_die_handler', 'pt_die_handler_filter' );
	add_filter( 'wp_die_ajax_handler', 'pt_die_handler_filter' );
	ob_start();

	try {
		call_user_func( $fn );
	} catch ( PT_Die $e ) {
		$raw = ob_get_clean();
		remove_filter( 'wp_die_handler', 'pt_die_handler_filter' );
		remove_filter( 'wp_die_ajax_handler', 'pt_die_handler_filter' );

		return array(
			'raw'  => $raw,
			'json' => json_decode( $raw, true ),
		);
	}

	$raw = ob_get_clean();
	remove_filter( 'wp_die_handler', 'pt_die_handler_filter' );
	remove_filter( 'wp_die_ajax_handler', 'pt_die_handler_filter' );

	throw new Exception( '预期以 wp_die 结束，实际继续执行。输出：' . $raw );
}
