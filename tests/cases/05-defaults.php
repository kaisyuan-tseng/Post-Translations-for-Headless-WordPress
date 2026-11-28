<?php
/**
 * 默认值：内置语言清单、默认原文语言、以及过滤器的覆盖方式。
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
	'默认原文语言：固定 en，不读站点语言',
	function () {
		$pin = static function () {
			return 'zh_CN';
		};
		add_filter( 'locale', $pin );

		$code = posttrans_base_language()['code'];

		remove_filter( 'locale', $pin );

		/*
		 * 只断言代码：本站的 mu-plugin 会覆盖 label（按后台语言返回「英语 (en)」之类的
		 * 本地化写法），那是站点自己的政策。字面量的 label / short 在最后一条
		 * 「没有任何过滤器」的用例里验，那里才是插件自己的默认值。
		 */
		pt_same( 'en', $code, '中文后台不会把原文语言推成中文' );
	}
);

pt_test(
	'默认原文语言：换任何站点语言都不变（界面设置不进内容语义）',
	function () {
		foreach ( array( 'zh_TW', 'ja', 'de_DE_formal', 'pt_BR', 'xx_XX' ) as $locale ) {
			$pin = static function () use ( $locale ) {
				return $locale;
			};
			add_filter( 'locale', $pin );

			$code = posttrans_base_language()['code'];

			remove_filter( 'locale', $pin );

			pt_same( 'en', $code, 'locale 为 ' . $locale . ' 时原文仍应是 en' );
		}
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
	'没有任何过滤器时（新装站点）：七种语言 + English 原文',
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
		pt_same( 'en', $base['code'], '新装中文站的原文语言仍是 en' );
		pt_same( 'English', $base['label'], '原文语言标签' );
	}
);
