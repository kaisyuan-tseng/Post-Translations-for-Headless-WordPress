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
 * 语言代码 → 当前后台语言里的名称（不含代码）。
 *
 * 名称走 text domain，而不是写死母语名：中文后台里英语读作「英语」，
 * 后台切成英文又自动变回 English。要支持更多后台语言，补一份翻译即可，
 * 不必改代码。
 *
 * @return array<string, string>
 */
function posttrans_default_language_names() {
	return array(
		'en'      => __( 'English', 'post-translations' ),
		'zh-hans' => __( 'Chinese (Simplified)', 'post-translations' ),
		'zh-hant' => __( 'Chinese (Traditional)', 'post-translations' ),
		'ja'      => __( 'Japanese', 'post-translations' ),
		'ko'      => __( 'Korean', 'post-translations' ),
		'de'      => __( 'German', 'post-translations' ),
		'fr'      => __( 'French', 'post-translations' ),
		'es'      => __( 'Spanish', 'post-translations' ),
		'pt'      => __( 'Portuguese', 'post-translations' ),
		'it'      => __( 'Italian', 'post-translations' ),
		'nl'      => __( 'Dutch', 'post-translations' ),
		'ru'      => __( 'Russian', 'post-translations' ),
		'pl'      => __( 'Polish', 'post-translations' ),
		'tr'      => __( 'Turkish', 'post-translations' ),
		'ar'      => __( 'Arabic', 'post-translations' ),
		'th'      => __( 'Thai', 'post-translations' ),
		'vi'      => __( 'Vietnamese', 'post-translations' ),
		'id'      => __( 'Indonesian', 'post-translations' ),
		'hi'      => __( 'Hindi', 'post-translations' ),
	);
}

/**
 * 一个语言在后台里显示成什么：「当前后台语言的叫法 (语言代码)」。
 *
 * @param string $code 语言代码，如 en.
 * @return string 例如中文后台里的「英语 (en)」.
 */
function posttrans_language_label( $code ) {
	$names = posttrans_default_language_names();
	$code  = (string) $code;
	$name  = isset( $names[ $code ] ) ? $names[ $code ] : $code;

	return sprintf( '%1$s (%2$s)', $name, $code );
}

/**
 * 内置默认语言清单：装完即可用，不必先写配置文件。
 *
 * 这份清单只是「后台可以添加哪些语言」的调色板，不是前端契约 —— 前端按语言
 * 代码自己挑，清单里多出来的语言不影响任何渲染，也不产生任何数据。站点要收窄
 * 或扩宽，用 posttrans_languages 过滤器返回自己的清单即可，默认值会被整体替换。
 *
 * 名称显示成「当前后台语言的叫法 (语言代码)」：中文后台里是「英语 (en)」，
 * 英文后台里是「English (en)」。代码是数据键，不是 URL 片段。
 *
 * @return array<string, array{label:string, short:string}>
 */
function posttrans_default_languages() {
	$shorts = array(
		'zh-hans' => '简中',
		'zh-hant' => '繁中',
	);

	$langs = array();
	foreach ( posttrans_default_language_names() as $code => $name ) {
		$langs[ $code ] = array(
			'label' => sprintf( '%1$s (%2$s)', $name, $code ),
			'short' => isset( $shorts[ $code ] ) ? $shorts[ $code ] : strtoupper( $code ),
		);
	}

	return $langs;
}

/**
 * 语言清单：默认取内置清单，站点通过 posttrans_languages 过滤器整体替换或增补。
 *
 * 每一项支持：
 *   label       后台显示名（如「简体中文 (zh-hans)」）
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

/**
 * 站点级原文语言（没有逐篇 meta 时的默认原文）。
 *
 * 来源只有两处：posttrans_base_language 过滤器的返回值，以及这里的字面量 en。
 * 不去猜 get_locale() —— 站点语言是「后台界面用哪种语言」的设置，和「正文是用
 * 哪种语言写的」没有必然关系（中文后台跑英文内容的站很常见），拿界面配置推断
 * 内容语义就是耦合。要改，一行过滤器的事。
 */
function posttrans_base_language() {
	$base = (array) apply_filters(
		'posttrans_base_language',
		array(
			'code'  => 'en',
			'label' => posttrans_language_label( 'en' ),
			'short' => 'EN',
		)
	);

	return array(
		'code'  => isset( $base['code'] ) ? (string) $base['code'] : 'en',
		'label' => isset( $base['label'] ) ? (string) $base['label'] : posttrans_language_label( 'en' ),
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
 * @param int $post_id 文章 ID；0 表示只取站点默认.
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

/**
 * 某语言是否已经有任何内容（任一字段或封面图）。
 *
 * @param int    $post_id 文章 ID.
 * @param string $lang    语言代码.
 * @return bool
 */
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
 *
 * @param int $post_id 文章 ID；0 表示按站点默认原文过滤.
 * @return array<string, array{label:string, short:string, meta_prefix:string}>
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

/**
 * 语言 + 字段 → meta 键。
 *
 * @param string $lang  语言代码.
 * @param string $field 字段名.
 * @return string 未声明的语言返回空串.
 */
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

/**
 * 某语言是否已有译文（以正文为准）。
 *
 * @param int    $post_id 文章 ID.
 * @param string $lang    语言代码.
 * @return bool
 */
function posttrans_has_translation( $post_id, $lang ) {
	$key = posttrans_meta_key( $lang, 'body' );
	if ( '' === $key ) {
		return false;
	}

	return '' !== trim( (string) get_post_meta( (int) $post_id, $key, true ) );
}
