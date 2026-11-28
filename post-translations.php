<?php
/**
 * Plugin Name: Post Translations for Headless WordPress
 * Plugin URI: https://github.com/kaisyuan-tseng/Post-Translations-for-Headless-WordPress
 * Description: One post, every language. The original stays in the post's native title, excerpt, body and featured image; each translation lives in post meta and is exposed over REST, so a headless front end renders every locale from one post ID and one slug. Versions are added per post from Quick Edit, each opens its own full-page editor, and any post can declare which language it was written in. Ships with a 19-language palette and an English original; replace either through the posttrans_languages and posttrans_base_language filters.
 * Version: 2.3.1
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: kaisyuan-tseng
 * Author URI: https://github.com/kaisyuan-tseng
 * Text Domain: post-translations
 * Domain Path: /languages
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * ── Defaults, and how to change them ──────────────────────────────────
 * Every site-specific decision has a working default, so a fresh install is
 * usable without configuration. Each one is replaced by a filter:
 *
 *   posttrans_languages      array   language list: code => [label, short, meta_prefix?]
 *                             (ships with 19 languages: en / zh-hans / zh-hant / ja / ko /
 *                             de / fr / es / pt / it / nl / ru / pl / tr / ar / th / vi /
 *                             id / hi. Labels read "name in the current admin language
 *                             (code)", e.g. 英语 (en) under a Chinese admin.
 *                             This is only the palette the admin offers; it is not a
 *                             front-end contract and extra entries cost nothing, so a
 *                             headless front end asks for whatever code it wants.
 *                             Codes are data keys, not URL segments: the front end
 *                             may serve zh-hans content at /zh-cn/ or any other path.
 *                             Return your own array to replace the built-in list.)
 *   posttrans_base_language  array   the site-wide original language: code / label / short
 *                             (defaults to the literal en, labelled in the same
 *                             "name (code)" form. It is deliberately not derived from
 *                             get_locale(): the site language is an interface setting,
 *                             and which language the content is written in is a
 *                             separate fact.)
 *   posttrans_fields         array   fields to translate (default title / excerpt / body)
 *   posttrans_field_labels   array   field labels shown in the admin
 *   posttrans_field_hints    array   per-field help text and character range
 *   posttrans_rest_field     string  REST field name (default posttrans_translations)
 *   posttrans_frontend_lang_visible
 *                            bool    who may see a language version on the front end
 *                             (default: users who can edit that post)
 *   posttrans_panel_hint     string  a line under the language list in the block-editor
 *                             panel (empty by default; site policy such as "rebuild the
 *                             static site after saving" belongs here)
 *
 * Site config for this repository lives in
 * wp-content/mu-plugins/post-translations-config.php.
 *
 * ── Storage ───────────────────────────────────────────────────────────
 *   The original (base language) is the post itself: post_title,
 *   post_excerpt, post_content and the native featured image. Translations
 *   live in post meta as <meta_prefix><field>, e.g. posttrans_zh_hans_title.
 *   Each language can also carry its own featured image, stored as an
 *   attachment ID in <meta_prefix>featured_image.
 *
 * ── Original language ─────────────────────────────────────────────────
 *   The site-wide original comes from the posttrans_base_language filter. A post
 *   can override it through the posttrans_base_lang post meta (exposed over REST,
 *   and set per post from Quick Edit or the block-editor panel). The effective
 *   original's content lives in the native post fields; every other
 *   declared language becomes a translation of that post. This keeps the
 *   model self-consistent even when posts are written in different
 *   languages — a Chinese-written post simply declares zh-hans as its
 *   original, and English moves into the translation slots.
 *
 * ── REST ──────────────────────────────────────────────────────────────
 *   GET/POST /wp-json/post-translations/v1/posts/<id>/translations
 *   { "zh-hans": { "title": "", "excerpt": "", "body": "",
 *                  "featured_image": 12, "featured_image_url": "" }, ... }
 *   Writes only touch meta: post_modified stays as it was and no revision
 *   is created. The per-post original is exposed as the read-only
 *   posttrans_base_language field on the post object.
 *
 *   Language codes are data keys (meta suffixes, REST object keys), not URL
 *   segments. Serving zh-hans content at /zh-cn/ is a front-end decision; the
 *   plugin only uses its own ?posttrans_lang= parameter for admin previews.
 *
 * @package PostTranslations
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** 插件根目录 / URL：拆成 includes/ 之后，子文件不能再用 __FILE__ 拼路径 */
if ( ! defined( 'POSTTRANS_DIR' ) ) {
	define( 'POSTTRANS_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'POSTTRANS_URL' ) ) {
	define( 'POSTTRANS_URL', plugin_dir_url( __FILE__ ) );
}

/** Load bundled translations (languages/*.mo). */
add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'post-translations', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
);

/** 版本号：只在这里改，后台资源的 cache busting 跟着走 */
if ( ! defined( 'POSTTRANS_VERSION' ) ) {
	define( 'POSTTRANS_VERSION', '2.3.1' );
}

/**
 * 后台资源版本号。
 *
 * 发布时用 POSTTRANS_VERSION；本地环境再拼上文件的 mtime —— 改了 JS/CSS
 * 却忘了动版本号时，浏览器会拿旧缓存跑到天荒地老（实际踩过：译文模式条的
 * 新代码在本地一直看不到）。生产环境不加 mtime，URL 保持稳定。
 *
 * @param string $relative 相对插件目录的资源路径，如 assets/editor.js.
 * @return string
 */
function posttrans_asset_ver( $relative ) {
	$version = POSTTRANS_VERSION;

	if ( 'local' !== wp_get_environment_type() ) {
		return $version;
	}

	$file = plugin_dir_path( __FILE__ ) . ltrim( (string) $relative, '/' );
	if ( file_exists( $file ) ) {
		$version .= '.' . filemtime( $file );
	}

	return $version;
}

/** Safe flags for embedding JSON inside an inline <script> context. */
if ( ! defined( 'POSTTRANS_JSON_FLAGS' ) ) {
	define( 'POSTTRANS_JSON_FLAGS', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
}

/* ---------------------------------------------------------------- 模块 */

require_once POSTTRANS_DIR . 'includes/languages.php';
require_once POSTTRANS_DIR . 'includes/storage.php';
require_once POSTTRANS_DIR . 'includes/rest.php';
require_once POSTTRANS_DIR . 'includes/editor-mode.php';
require_once POSTTRANS_DIR . 'includes/frontend.php';
require_once POSTTRANS_DIR . 'includes/admin-shared.php';
require_once POSTTRANS_DIR . 'includes/admin-editor-page.php';
require_once POSTTRANS_DIR . 'includes/admin-quick-edit.php';
require_once POSTTRANS_DIR . 'includes/admin-block-editor.php';
