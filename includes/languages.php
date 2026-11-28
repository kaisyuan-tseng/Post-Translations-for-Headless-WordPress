<?php
/**
 * Post Translations — 语言清单、字段与原文语言解析
 *
 * @package PostTranslations
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 已知语言的名称表：代码 → [label, short]，与语言清单同构。
 *
 * 只回答「这个代码叫什么」，不决定站点发布哪些语言。用母语名称而不是
 * 「当前后台语言里的叫法」，是为了让同一份默认清单在任何后台语言下
 * 显示一致；站点要本地化的名字，自己用 posttrans_languages 覆盖。
 *
 * @return array<string, array{label:string, short:string}>
 */
function posttrans_language_names() {
	return array(
		'en'      => array( 'label' => 'English', 'short' => 'EN' ),
		'zh-hans' => array( 'label' => '简体中文', 'short' => '简中' ),
		'zh-hant' => array( 'label' => '繁體中文', 'short' => '繁中' ),
		'ja'      => array( 'label' => '日本語', 'short' => 'JA' ),
		'ko'      => array( 'label' => '한국어', 'short' => 'KO' ),
		'de'      => array( 'label' => 'Deutsch', 'short' => 'DE' ),
		'fr'      => array( 'label' => 'Français', 'short' => 'FR' ),
		'es'      => array( 'label' => 'Español', 'short' => 'ES' ),
		'pt'      => array( 'label' => 'Português', 'short' => 'PT' ),
		'it'      => array( 'label' => 'Italiano', 'short' => 'IT' ),
		'nl'      => array( 'label' => 'Nederlands', 'short' => 'NL' ),
		'ru'      => array( 'label' => 'Русский', 'short' => 'RU' ),
		'pl'      => array( 'label' => 'Polski', 'short' => 'PL' ),
		'tr'      => array( 'label' => 'Türkçe', 'short' => 'TR' ),
		'ar'      => array( 'label' => 'العربية', 'short' => 'AR' ),
		'th'      => array( 'label' => 'ไทย', 'short' => 'TH' ),
		'vi'      => array( 'label' => 'Tiếng Việt', 'short' => 'VI' ),
		'id'      => array( 'label' => 'Bahasa Indonesia', 'short' => 'ID' ),
		'hi'      => array( 'label' => 'हिन्दी', 'short' => 'HI' ),
	);
}

/**
 * 内置默认清单包含哪些语言。
 *
 * 覆盖「原文 + 常见译文」的组合，装完就有东西可翻；站点要收窄或扩宽，
 * 用 posttrans_languages 过滤器返回自己的清单即可，默认值会被整体替换。
 *
 * @return string[]
 */
function posttrans_default_language_codes() {
	return array( 'en', 'zh-hans', 'zh-hant', 'ja', 'de', 'fr', 'es' );
}

/**
 * 内置默认语言清单（装完即可用，不必先写配置文件）。
 *
 * @return array<string, array{label:string, short:string}>
 */
function posttrans_default_languages() {
	$names = posttrans_language_names();
	$out   = array();

	foreach ( posttrans_default_language_codes() as $code ) {
		/* 名称表与默认清单必须对得上；对不上就跳过，别让后台报 undefined index。 */
		if ( isset( $names[ $code ] ) ) {
			$out[ $code ] = $names[ $code ];
		}
	}

	return $out;
}

/**
 * WordPress 站点语言（get_locale）→ 插件用的语言代码。
 *
 * zh_CN / zh_SG → zh-hans；zh_TW / zh_HK / zh_MO / zh_Hant → zh-hant；
 * 其余取语言主标签（de_DE_formal → de）。这里是纯函数，方便单独测。
 *
 * @param string $locale 形如 zh_CN、de_DE_formal、ja 的 locale。
 * @return string
 */
function posttrans_locale_language_code( $locale ) {
	$locale = strtolower( str_replace( '-', '_', (string) $locale ) );
	$parts  = explode( '_', $locale );
	$lang   = $parts[0];

	if ( 'zh' === $lang ) {
		$traditional = false !== strpos( $locale, 'hant' )
			|| in_array( $locale, array( 'zh_tw', 'zh_hk', 'zh_mo' ), true );

		return $traditional ? 'zh-hant' : 'zh-hans';
	}

	return $lang;
}

/**
 * 默认原文语言：跟着站点的语言设置走，不在名称表里时回落 English。
 *
 * 用 get_locale()（站点语言）而不是 determine_locale()（当前用户的界面语言）：
 * 原文语言是站点级事实，不能因为换个管理员登录就变。
 *
 * @return array{code:string, label:string, short:string}
 */
function posttrans_default_base_language() {
	$names = posttrans_language_names();
	$code  = posttrans_locale_language_code( get_locale() );

	if ( ! isset( $names[ $code ] ) ) {
		$code = 'en';
	}

	return array(
		'code'  => $code,
		'label' => $names[ $code ]['label'],
		'short' => $names[ $code ]['short'],
	);
}

/**
 * 语言清单：默认取内置清单，站点通过 posttrans_languages 过滤器整体替换或增补。
 *
 * 每一项支持：
 *   label       后台显示名（如「简体中文」）
 *   short       列表列里的简称（如「简中」）
 *   meta_prefix meta 键前缀，默认 posttrans_<code>_
 *
 * @return array<string, array{label:string, short:string, meta_prefix:string}>
 */
function posttrans_langs() {
	$declared = apply_filters( 'posttrans_languages', posttrans_default_languages() );
	$out      = array();

	foreach ( (array) $declared as $code => $conf ) {
		$code = (string) $code;
		if ( '' === $code ) {
			continue;
		}
		$conf = (array) $conf;

		$out[ $code ] = array(
			'label'       => isset( $conf['label'] ) ? (string) $conf['label'] : $code,
			'short'       => isset( $conf['short'] ) ? (string) $conf['short'] : strtoupper( $code ),
			'meta_prefix' => isset( $conf['meta_prefix'] ) && '' !== $conf['meta_prefix']
				? (string) $conf['meta_prefix']
				: 'posttrans_' . str_replace( '-', '_', $code ) . '_',
		);
	}

	return $out;
}

/** 站点级原文语言（也就是没有 meta 时的默认原文）：默认跟站点语言，可整体覆盖 */
function posttrans_base_language() {
	$base = (array) apply_filters(
		'posttrans_base_language',
		posttrans_default_base_language()
	);

	return array(
		'code'  => isset( $base['code'] ) ? (string) $base['code'] : 'en',
		'label' => isset( $base['label'] ) ? (string) $base['label'] : 'English',
		'short' => isset( $base['short'] ) ? (string) $base['short'] : 'EN',
	);
}

/**
 * 某篇文章生效的原文语言：文章 meta posttrans_base_lang 优先，否则回落站点默认。
 *
 * 「原文」的含义始终是：这篇文章的标题、摘要、正文与原生特色图像放在
 * 文章自身字段里，不进译文 meta。允许逐篇覆盖，是让「原文不是英文」
 * 甚至「各篇文章原文不同」都能逻辑自洽的关键。
 *
 * @return array{code:string, label:string, short:string}
 */
function posttrans_effective_base( $post_id = 0 ) {
	$site = posttrans_base_language();

	$post_id = (int) $post_id;
	if ( $post_id ) {
		$meta = get_post_meta( $post_id, 'posttrans_base_lang', true );
		$meta = is_string( $meta ) ? sanitize_key( $meta ) : '';

		if ( '' !== $meta && $site['code'] !== $meta ) {
			$langs = posttrans_langs();
			if ( isset( $langs[ $meta ] ) ) {
				return array(
					'code'  => $meta,
					'label' => $langs[ $meta ]['label'],
					'short' => $langs[ $meta ]['short'],
				);
			}
		}
	}

	return $site;
}

/** 某语言是否已经有任何内容（任一字段或封面图） */
function posttrans_lang_has_content( $post_id, $lang ) {
	$langs = posttrans_langs();
	if ( ! isset( $langs[ $lang ] ) ) {
		return false;
	}

	$post_id = (int) $post_id;
	$prefix  = $langs[ $lang ]['meta_prefix'];

	foreach ( posttrans_fields() as $field ) {
		if ( '' !== trim( (string) get_post_meta( $post_id, $prefix . $field, true ) ) ) {
			return true;
		}
	}

	return posttrans_featured_image_id( $post_id, $lang ) > 0;
}

/**
 * 某篇文章可用的译文语言：已显式添加，或已经有内容（兼容旧数据）。
 * 显式添加的标记是 <meta_prefix>enabled = 1；原文语言不出现在译文列表里。
 */
function posttrans_post_langs( $post_id = 0 ) {
	$post_id = (int) $post_id;
	$langs   = posttrans_langs();
	unset( $langs[ posttrans_effective_base( $post_id )['code'] ] );

	foreach ( $langs as $code => $conf ) {
		$enabled = '1' === (string) get_post_meta( $post_id, $conf['meta_prefix'] . 'enabled', true );
		if ( ! $enabled && ! posttrans_lang_has_content( $post_id, $code ) ) {
			unset( $langs[ $code ] );
		}
	}

	return $langs;
}

/** 每个语言要翻译的字段 */
function posttrans_fields() {
	$fields = (array) apply_filters( 'posttrans_fields', array( 'title', 'excerpt', 'body' ) );
	$fields = array_values( array_filter( array_map( 'strval', $fields ) ) );

	return $fields ? $fields : array( 'title', 'excerpt', 'body' );
}

/** 语言 + 字段 → meta 键 */
function posttrans_meta_key( $lang, $field ) {
	$langs = posttrans_langs();

	if ( ! isset( $langs[ $lang ] ) ) {
		return '';
	}

	return $langs[ $lang ]['meta_prefix'] . $field;
}

/** REST 字段名（默认 posttrans_translations） */
function posttrans_rest_field() {
	return (string) apply_filters( 'posttrans_rest_field', 'posttrans_translations' );
}

/** 某语言是否已有译文（以正文为准） */
function posttrans_has_translation( $post_id, $lang ) {
	$key = posttrans_meta_key( $lang, 'body' );
	if ( '' === $key ) {
		return false;
	}

	return '' !== trim( (string) get_post_meta( (int) $post_id, $key, true ) );
}
