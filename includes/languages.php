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
 * 语言清单：完全由站点通过 posttrans_languages 过滤器声明，插件不含任何具体语言。
 *
 * 每一项支持：
 *   label       后台显示名（如「简体中文」）
 *   short       列表列里的简称（如「简中」）
 *   meta_prefix meta 键前缀，默认 posttrans_<code>_
 *
 * @return array<string, array{label:string, short:string, meta_prefix:string}>
 */
function posttrans_langs() {
	$declared = apply_filters( 'posttrans_languages', array() );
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

/** 站点级原文语言（也就是没有 meta 时的默认原文） */
function posttrans_base_language() {
	$base = (array) apply_filters(
		'posttrans_base_language',
		array(
			'code'  => 'en',
			'label' => 'English',
			'short' => 'EN',
		)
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
