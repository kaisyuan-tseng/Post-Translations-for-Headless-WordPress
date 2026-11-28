<?php
/**
 * 生成一个管理员会话的 Cookie 串，供浏览器冒烟测试使用。
 *
 * 用法：
 *   PT_COOKIE=$(php tests/make-cookie.php) node tests/browser-smoke.js
 *
 * 环境变量：PT_USER_ID（默认 1）、PT_TTL（默认 3600 秒）。
 */

require __DIR__ . '/bootstrap.php';

$user_id = (int) ( getenv( 'PT_USER_ID' ) ?: 1 );
$ttl     = (int) ( getenv( 'PT_TTL' ) ?: 3600 );
$expire  = time() + $ttl;

$user = get_userdata( $user_id );
if ( ! $user ) {
	fwrite( STDERR, "找不到用户 {$user_id}\n" );
	exit( 1 );
}

$manager = WP_Session_Tokens::get_instance( $user_id );
$token   = $manager->create( $expire );

$pairs = array(
	AUTH_COOKIE . '=' . wp_generate_auth_cookie( $user_id, $expire, 'auth', $token ),
	LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie( $user_id, $expire, 'logged_in', $token ),
);

echo implode( '; ', $pairs );
