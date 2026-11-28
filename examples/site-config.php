<?php
/**
 * Post Translations — example site configuration
 *
 * The plugin works without this file: it ships with a default language list and a
 * default original language of English. Copy this file into wp-content/mu-plugins/
 * only when you want to change those defaults — the languages offered, the labels
 * shown, or which language counts as the original.
 *
 * Everything here is a filter returning a value; the plugin itself carries no
 * site policy.
 *
 * @package PostTranslations
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ------------------------------------------------------------ Languages */

/*
 * The callback receives the built-in list (19 languages, en through hi), so
 * "add a language" is just writing a new key, and "change a label" is writing
 * the same key again. Built-in labels read "name (code)" in the current admin
 * language, e.g. 英语 (en) under a Chinese admin.
 */
add_filter(
	'posttrans_languages',
	static function ( $langs ) {
		/*
		 * The key is the language code and shows up in the REST field
		 * ({ "zh-hans": {...} }).
		 *   label       name shown in the admin
		 *   short       abbreviation used in the posts list column
		 *   meta_prefix prefix of the post meta keys (defaults to posttrans_<code>_)
		 */
		$langs['uk'] = array(
			'label' => 'Українська',
			'short' => 'UK',
		);

		/* Rewrite an entry that the default list already carries. */
		$langs['de'] = array(
			'label' => 'Deutsch (DE)',
			'short' => 'DE',
		);

		return $langs;
	}
);

/*
 * To drop the built-in list entirely and offer only what this site publishes,
 * replace the array instead of extending it:
 *
 * add_filter( 'posttrans_languages', static function () {
 *     return array(
 *         'en'      => array( 'label' => 'English', 'short' => 'EN' ),
 *         'zh-hans' => array( 'label' => '简体中文 (zh-hans)', 'short' => '简中' ),
 *     );
 * } );
 */

/* --------------------------------------------------- Original language */

/*
 * The default original is the literal en, labelled in the same "name (code)" form
 * as the list. It is not derived from the site language, because that setting says
 * which language the admin speaks, not which language the content is written in.
 * Declare a different one here when the site writes in something else — Chinese
 * content run from a Chinese admin is the obvious case.
 */
add_filter(
	'posttrans_base_language',
	static function () {
		return array(
			'code'  => 'en',
			'label' => 'English (en)',
			'short' => 'EN',
		);
	}
);

/* ------------------------------------------- Field help (SEO semantics) */

/*
 * `text` accepts HTML (sanitised with wp_kses_post).
 * Add min / max to show a live character counter: green inside the range,
 * amber when short, red when over.
 */
add_filter(
	'posttrans_field_hints',
	static function ( $hints ) {
		$hints['title']   = array(
			'text' => 'Used as <code>&lt;title&gt;</code>, <code>og:title</code> and the page H1.',
			'max'  => 60,
		);
		$hints['excerpt'] = array(
			'text' => 'Used as <code>meta description</code> and <code>og:description</code>.',
			'min'  => 70,
			'max'  => 160,
		);

		return $hints;
	}
);
