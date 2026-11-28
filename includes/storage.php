<?php
/**
 * Post Translations — 译文 meta 的读写
 *
 * @package PostTranslations
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 某语言的封面附件 ID（0 = 未设置）。
 *
 * @param int    $post_id 文章 ID.
 * @param string $lang    语言代码.
 * @return int
 */
function posttrans_featured_image_id( $post_id, $lang ) {
	$key = posttrans_meta_key( $lang, 'featured_image' );
	if ( '' === $key ) {
		return 0;
	}

	return absint( get_post_meta( (int) $post_id, $key, true ) );
}

/**
 * 取某篇译文的一个字段，空值回退原文的值。
 *
 * 后台的「空译文回退原文」与前台渲染是同一条规则，读法也只该有一份。
 *
 * @param int    $post_id  文章 ID.
 * @param string $lang     语言代码.
 * @param string $field    字段名（title / excerpt / body / 自定义）.
 * @param string $fallback 译文为空时返回的值.
 * @return string
 */
function posttrans_translation_field( $post_id, $lang, $field, $fallback ) {
	$key = posttrans_meta_key( $lang, $field );
	if ( '' === $key ) {
		return $fallback;
	}

	$value = (string) get_post_meta( (int) $post_id, $key, true );

	return '' !== $value ? $value : $fallback;
}

/**
 * 读取某篇文章的全部译文（只返回有内容的语言；原文语言不出现）。
 *
 * @param int $post_id 文章 ID.
 * @return array<string, array<string, string>>
 */
function posttrans_get_translations( $post_id ) {
	$post_id = (int) $post_id;
	$out     = array();

	foreach ( posttrans_post_langs( $post_id ) as $lang => $conf ) {
		$item = array();
		$any  = false;

		foreach ( posttrans_fields() as $field ) {
			$value          = (string) get_post_meta( $post_id, $conf['meta_prefix'] . $field, true );
			$item[ $field ] = $value;
			if ( '' !== $value ) {
				$any = true;
			}
		}

		$img_id = posttrans_featured_image_id( $post_id, $lang );
		if ( $img_id ) {
			$item['featured_image']     = $img_id;
			$item['featured_image_url'] = esc_url_raw( (string) wp_get_attachment_url( $img_id ) );
			$any                        = true;
		}

		if ( $any ) {
			$out[ $lang ] = $item;
		}
	}

	return $out;
}

/**
 * 写入一篇译文（合并语义：只写给出的字段）。
 *
 * @param int                 $post_id 文章 ID.
 * @param string              $lang    语言代码.
 * @param array<string,mixed> $fields  字段名 => 值；未知字段与空值会被忽略.
 * @return void
 */
function posttrans_apply_translation( $post_id, $lang, $fields ) {
	$langs = posttrans_langs();

	if ( ! isset( $langs[ $lang ] ) || ! is_array( $fields ) ) {
		return;
	}

	foreach ( posttrans_fields() as $key ) {
		if ( ! array_key_exists( $key, $fields ) ) {
			continue;
		}
		$raw = $fields[ $key ];
		if ( ! is_string( $raw ) ) {
			continue;
		}
		posttrans_write_meta( $post_id, $langs[ $lang ]['meta_prefix'] . $key, $raw );
	}

	if ( array_key_exists( 'featured_image', $fields ) && is_numeric( $fields['featured_image'] ) ) {
		posttrans_write_meta( $post_id, $langs[ $lang ]['meta_prefix'] . 'featured_image', (string) (int) $fields['featured_image'] );
	}
}

/**
 * 统一写入：正文保 HTML（过 wp_kses_post），标题摘要去标签，封面存附件 ID；空值删 meta。
 *
 * @param int    $post_id  文章 ID.
 * @param string $meta_key 完整 meta 键（含语言前缀）.
 * @param string $raw      未净化的原始值；净化按字段类型在这里发生.
 * @return void
 */
function posttrans_write_meta( $post_id, $meta_key, $raw ) {
	if ( '_featured_image' === substr( $meta_key, -15 ) ) {
		$id       = absint( $raw );
		$att      = $id ? get_post( $id ) : null;
		$is_image = $att && 'attachment' === $att->post_type && wp_attachment_is_image( $id );
		if ( $is_image ) {
			update_post_meta( (int) $post_id, $meta_key, (string) $id );
		} else {
			delete_post_meta( (int) $post_id, $meta_key );
		}
		return;
	}

	$is_body = '_body' === substr( $meta_key, -5 );
	$clean   = $is_body ? wp_kses_post( trim( $raw ) ) : sanitize_text_field( $raw );
	if ( '' === $clean ) {
		delete_post_meta( $post_id, $meta_key );
	} else {
		update_post_meta( $post_id, $meta_key, $clean );
	}
}
