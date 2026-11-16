<?php
/**
 * Post Translations — example site configuration
 *
 * Copy this file into wp-content/mu-plugins/ and edit the language list.
 * The plugin itself is generic; everything site-specific lives here:
 * the languages, which one is the original, and the field help texts.
 *
 * The plugin activates fine without this file — it just shows no translation
 * UI until a language is declared.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ------------------------------------------------------------ Languages */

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
		$langs['zh-hans'] = array(
			'label'       => '简体中文',
			'short'       => '简中',
			'meta_prefix' => 'posttrans_zh_hans_',
		);
		$langs['zh-hant'] = array(
			'label'       => '繁體中文',
			'short'       => '繁中',
			'meta_prefix' => 'posttrans_zh_hant_',
		);

		return $langs;
	}
);

/* --------------------------------------------------- Original language */

add_filter(
	'posttrans_base_language',
	static function () {
		return array(
			'code'  => 'en',
			'label' => 'English',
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
		$hints['title'] = array(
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
