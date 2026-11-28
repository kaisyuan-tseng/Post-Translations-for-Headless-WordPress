<?php
/**
 * 默认值：内置语言清单、站点语言 → 原文语言、以及过滤器的覆盖方式。
 *
 * 这个文件故意不调用 pt_register_test_languages()：要验的是「没有站点配置时」
 * 插件拿出来的东西。本站真实的 mu-plugin 清单仍然会生效，所以涉及 posttrans_langs()
 * 的断言都只用「整体替换」的过滤器，不假设站点声明了什么。
 */

pt_test(
	'内置默认清单：七种语言，母语名称与简称齐全',
	function () {
		$defaults = posttrans_default_languages();

		pt_same( array( 'en', 'zh-hans', 'zh-hant', 'ja', 'de', 'fr', 'es' ), array_keys( $defaults ), '默认语言与顺序' );

		/* 默认清单只是名称表的子集；两者不同步会静默丢语言（实现里有 isset 兜底）。 */
		$names = posttrans_language_names();
		foreach ( posttrans_default_language_codes() as $code ) {
			pt_assert( isset( $names[ $code ] ), '名称表缺少默认语言：' . $code );
		}

		foreach ( $defaults as $code => $conf ) {
			pt_assert( '' !== $conf['label'], $code . ' 应有 label' );
			pt_assert( '' !== $conf['short'], $code . ' 应有 short' );
		}

		pt_same( '简体中文', $defaults['zh-hans']['label'], '母语名称（不随后台语言变化）' );
		pt_same( '简中', $defaults['zh-hans']['short'], '中文简称' );
		pt_same( '日本語', $defaults['ja']['label'], '日文母语名称' );
	}
);

pt_test(
	'默认清单过 posttrans_langs() 后补齐 meta_prefix',
	function () {
		$replace = static function () {
			return posttrans_default_languages();
		};
		add_filter( 'posttrans_languages', $replace, 99 );

		$langs = posttrans_langs();

		remove_filter( 'posttrans_languages', $replace, 99 );

		pt_same( 'posttrans_zh_hans_', $langs['zh-hans']['meta_prefix'], '中文的 meta 前缀（连字符转下划线）' );
		pt_same( 'posttrans_ja_', $langs['ja']['meta_prefix'], '单段代码的 meta 前缀' );
	}
);

pt_test(
	'locale → 语言代码：大小写、连字符、中文繁简分支',
	function () {
		$cases = array(
			'en_US'        => 'en',
			'en'           => 'en',
			'zh_CN'        => 'zh-hans',
			'zh_SG'        => 'zh-hans',
			'ZH_cn'        => 'zh-hans',
			'zh_TW'        => 'zh-hant',
			'zh_HK'        => 'zh-hant',
			'zh_MO'        => 'zh-hant',
			'zh_Hant'      => 'zh-hant',
			'zh-Hant-TW'   => 'zh-hant',
			'ja'           => 'ja',
			'ja_JP'        => 'ja',
			'de_DE_formal' => 'de',
			'pt_BR'        => 'pt',
			'es_419'       => 'es',
		);

		foreach ( $cases as $locale => $expected ) {
			pt_same( $expected, posttrans_locale_language_code( $locale ), 'locale：' . $locale );
		}
	}
);

pt_test(
	'默认原文语言：跟着站点语言（zh_CN → 简体中文）',
	function () {
		$pin = static function () {
			return 'zh_CN';
		};
		add_filter( 'locale', $pin );

		$base = posttrans_default_base_language();

		remove_filter( 'locale', $pin );

		pt_same( 'zh-hans', $base['code'], '中文站的默认原文代码' );
		pt_same( '简体中文', $base['label'], '原文语言的标签' );
		pt_same( '简中', $base['short'], '原文语言的简称' );
	}
);

pt_test(
	'默认原文语言：繁体站 → zh-hant，英文站 → en',
	function () {
		foreach ( array( 'zh_TW' => 'zh-hant', 'en_US' => 'en' ) as $locale => $expected ) {
			$pin = static function () use ( $locale ) {
				return $locale;
			};
			add_filter( 'locale', $pin );

			$code = posttrans_default_base_language()['code'];

			remove_filter( 'locale', $pin );

			pt_same( $expected, $code, 'locale：' . $locale );
		}
	}
);

pt_test(
	'默认原文语言：名称表里没有的站点语言回落 en',
	function () {
		$pin = static function () {
			return 'xx_XX';
		};
		add_filter( 'locale', $pin );

		$base = posttrans_default_base_language();

		remove_filter( 'locale', $pin );

		pt_same( 'en', $base['code'], '未知语言回落 en' );
		pt_same( 'English', $base['label'], '回落后的标签' );
	}
);

pt_test(
	'过滤器：返回什么就是什么（可在默认清单上增补，也可整体清空）',
	function () {
		$add = static function ( $langs ) {
			$langs['pt-test'] = array(
				'label' => 'Test',
				'short' => 'TT',
			);

			return $langs;
		};
		add_filter( 'posttrans_languages', $add, 99 );
		$added = posttrans_langs();
		remove_filter( 'posttrans_languages', $add, 99 );

		pt_assert( isset( $added['pt-test'] ), '增补的语言应出现在清单里' );
		pt_same( 'posttrans_pt_test_', $added['pt-test']['meta_prefix'], '增补语言的 meta 前缀' );

		$empty = static function () {
			return array();
		};
		add_filter( 'posttrans_languages', $empty, 99 );
		$cleared = posttrans_langs();
		remove_filter( 'posttrans_languages', $empty, 99 );

		pt_same( array(), $cleared, '返回空数组即清空默认清单' );
	}
);

pt_test(
	'过滤器：原文语言同样可整体覆盖',
	function () {
		$override = static function () {
			return array(
				'code'  => 'zh-hant',
				'label' => '繁體中文',
				'short' => '繁中',
			);
		};
		add_filter( 'posttrans_base_language', $override, 99 );

		$base = posttrans_base_language();

		remove_filter( 'posttrans_base_language', $override, 99 );

		pt_same( 'zh-hant', $base['code'], '过滤器覆盖站点默认原文' );
		pt_same( '繁中', $base['short'], '覆盖后的简称' );
	}
);

pt_test(
	'没有任何过滤器时（新装站点）：七种语言 + 站点语言作为原文',
	function () {
		/*
		 * 本站点自己的 mu-plugin 也挂了这两个过滤器，所以要模拟「干净新装」
		 * 只能把它们整体摘掉 —— 摘掉后无法还原（闭包拿不回来），
		 * 因此这条必须是本文件的最后一个用例。
		 */
		$pin = static function () {
			return 'zh_CN';
		};
		add_filter( 'locale', $pin );

		remove_all_filters( 'posttrans_languages' );
		remove_all_filters( 'posttrans_base_language' );

		$langs = posttrans_langs();
		$base  = posttrans_base_language();

		pt_same( array( 'en', 'zh-hans', 'zh-hant', 'ja', 'de', 'fr', 'es' ), array_keys( $langs ), '新装站点拿到的语言清单' );
		pt_same( 'posttrans_zh_hans_', $langs['zh-hans']['meta_prefix'], '默认清单同样补齐 meta_prefix' );
		pt_same( 'zh-hans', $base['code'], '新装中文站的原文语言' );
		pt_same( '简体中文', $base['label'], '原文语言标签' );
		pt_same( '简中', $base['short'], '原文语言简称' );
	}
);
