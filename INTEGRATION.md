# Post Translations for Headless WordPress — 前端集成指南

面向需要**自己渲染译文**的调用方：Headless（Next.js / Nuxt / Astro / 自建 Node 服务）、自建 WordPress 主题、以及任何要按语言取内容的系统。

- 插件版本：**2.3.x**
- 环境：WordPress 6.0+、PHP 7.4+
- 数据形态：一篇文章 = 一个 post，所有语言是同一篇上的 post meta
- 代码与问题反馈：[github.com/kaisyuan-tseng/Post-Translations-for-Headless-WordPress](https://github.com/kaisyuan-tseng/Post-Translations-for-Headless-WordPress) ｜ 作者：[kaisyuan-tseng](https://github.com/kaisyuan-tseng)

---

## 目录

1. [数据模型](#1-数据模型)
2. [REST 接口](#2-rest-接口)
3. [用 WordPress 主题渲染](#3-用-wordpress-主题渲染)
4. [Headless 集成](#4-headless-集成)
5. [写入译文](#5-写入译文)
6. [过滤器与动作](#6-过滤器与动作)
7. [回退规则与边界](#7-回退规则与边界)
8. [排错清单](#8-排错清单)

---

## 1. 数据模型

### 1.1 原文与译文

| 角色 | 存放位置 |
|---|---|
| 原文（base language） | 文章原生字段：`post_title` / `post_excerpt` / `post_content` / 特色图像 |
| 译文 | post meta：`<meta_prefix>title` / `excerpt` / `body` / `featured_image` |
| 每篇的原文语言 | post meta `posttrans_base_lang`（不设则用站点默认） |

**关键点：原文不在 meta 里。** 一篇文章永远有一份"原生内容"，它是哪种语言由 `posttrans_base_lang` 或站点默认决定。其余声明语言都是译文。

**语言代码是数据键，不是 URL。** `zh-hans` 决定 meta 键名与 REST 下标，不决定前端地址长什么样 —— 前端地址栏用 `/zh-cn/`、`/chinese/` 还是 `/zh-hans/`，都由前端自己定。

语言清单与站点默认原文都有内置默认值：清单是 19 种常见语言（`en / zh-hans / zh-hant / ja / ko / de / fr / es / pt / it / nl / ru / pl / tr / ar / th / vi / id / hi`，只是后台可选语言的调色板，不是前端契约——多出来的语言不产生数据，前端按代码自己取），显示成「当前后台语言的叫法 (代码)」，例如中文后台里是 `英语 (en)`；默认原文固定 `en`，**不读 `get_locale()`**——站点语言是界面设置，跟正文用什么语言写是两件事。两者都可以用过滤器整体替换，见 [6.1](#61-过滤器)。

### 1.2 meta 键名

默认前缀由语言代码生成，`-` 换成 `_`：

```text
zh-hans  →  posttrans_zh_hans_title
           posttrans_zh_hans_excerpt
           posttrans_zh_hans_body
           posttrans_zh_hans_featured_image
           posttrans_zh_hans_enabled
```

站点的 `posttrans_languages` 过滤器可以用 `meta_prefix` 覆盖前缀：

```php
add_filter( 'posttrans_languages', function ( $langs ) {
	$langs['zh-hans'] = array(
		'label'       => '简体中文 (zh-hans)',
		'short'       => '简中',
		'meta_prefix' => 'lfx_zh_',   // 可选
	);
	return $langs;
} );
```

取键名的规则只有一条：**前缀 + 字段名**。如果你在 `posttrans_fields` 里加了自定义字段（如 `seo_title`），键名就是 `posttrans_zh_hans_seo_title`，REST 里也会带上这个字段。

### 1.3 什么算"有译文"

一个语言出现在译文列表里，需要满足任一条件：

- `<meta_prefix>enabled = '1'`（后台点过「添加」）
- 任一字段或特色图像已经有内容

`enabled` 只是"已添加"的标记，**不是发布状态**。译文没有草稿/发布之分，有内容就能读。

REST 的 `posttrans_translations` 只返回**有内容**的语言；`enabled` 但全空的语言不会出现。

### 1.4 逐篇原文语言

```php
get_post_meta( $post_id, 'posttrans_base_lang', true ); // '' 表示用站点默认
```

后台的快速编辑与区块编辑器面板都能改它。改的时候插件会**互换内容**：旧原文写进旧语言的 meta，新原文的 meta 写进原生字段。前端只需要读 `posttrans_base_language` 字段即可知道哪份是原生内容。

### 1.5 哪些是共享的

同一篇文章的所有语言共享：slug、状态、作者、发布时间、置顶、分类、标签、评论。译文只替换**标题、摘要、正文、特色图像**这四样。

---

## 2. REST 接口

### 2.1 语言清单（公开）

```http
GET /wp-json/post-translations/v1/languages
```

```json
{
  "base": { "code": "en", "label": "English (en)", "short": "EN" },
  "languages": [
    { "code": "en", "label": "English (en)", "short": "EN" },
    { "code": "zh-hans", "label": "Chinese (Simplified) (zh-hans)", "short": "简中" },
    { "code": "ja", "label": "Japanese (ja)", "short": "JA" }
  ]
}
```

前端的语言切换器、`hreflang` 和取数用的语言代码都应该从这里取，不必在代码里再抄一份语言表。

注意 `code` 是数据键，不是 URL 片段：这里返回 `zh-hans`，前端地址栏照样可以用 `/zh-cn/`、`/chinese/` 或 `/zh-hans/`。插件不规定也不读取你的 URL 结构（`?posttrans_lang=` 只是它自己的预览参数），路由前缀用什么、怎么映射，由前端或主题决定。

### 2.2 文章对象上的字段

`/wp-json/wp/v2/posts/<id>` 的响应里多了两个字段：

```json
{
  "id": 6250,
  "posttrans_base_language": "en",
  "posttrans_translations": {
    "zh-hans": {
      "title": "如何为灯具选择合适的鹅颈管",
      "excerpt": "外径、壁厚、螺纹与弯曲半径……",
      "body": "<!-- wp:paragraph -->\n<p>鹅颈管看起来很简单……</p>\n<!-- /wp:paragraph -->",
      "featured_image": 134,
      "featured_image_url": "https://example.com/wp-content/uploads/2026/11/cover-01.jpg"
    },
    "ja": { "...": "..." }
  }
}
```

- `posttrans_base_language`：只读，当前这篇的原文语言代码。
- `posttrans_translations`：可读可写；键是语言代码，只包含有内容的语言。
- `featured_image` / `featured_image_url`：只有该语言单独设过封面才出现。
- `view` 上下文（默认）就能读；`draft` 等未发布文章需要 `context=edit` 与相应权限。

写入这个字段会走正常的文章更新流程（会改 `post_modified`、可能产生修订）。要"只写译文、不碰原文"，用下面的专用端点。

### 2.3 专用端点（读写译文）

```http
GET  /wp-json/post-translations/v1/posts/<id>/translations
POST /wp-json/post-translations/v1/posts/<id>/translations
```

- 权限：`edit_post`（未登录 401，无权限 403）。
- GET 返回与 `posttrans_translations` 相同的结构。
- POST 是**合并语义**：只写请求里出现的字段，没出现的保持原样。
- **只改 meta**：`post_modified` 不变，不产生修订，不触发 `save_post`。
- 原文语言会被自动跳过（它的内容在原生字段里）。
- 正文过 `wp_kses_post`（保留常见 HTML，去掉脚本）；标题/摘要过 `sanitize_text_field`；封面必须是图片附件。

```bash
curl -X POST "https://example.com/wp-json/post-translations/v1/posts/6250/translations" \
  -H "Authorization: Basic $(printf 'user:APP_PASSWORD' | base64)" \
  -H "Content-Type: application/json" \
  -d '{
    "zh-hans": {
      "title": "如何为灯具选择合适的鹅颈管",
      "body": "<!-- wp:paragraph --><p>……</p><!-- /wp:paragraph -->",
      "featured_image": 134
    }
  }'
```

### 2.4 认证

| 场景 | 方式 |
|---|---|
| 后台 / 已登录浏览器 | Cookie + `X-WP-Nonce`（`wp_create_nonce( 'wp_rest' )`） |
| 外部服务 / CI | Application Password（WordPress 5.6+，Basic Auth） |
| 只读公开内容 | 不需要认证 |

---

## 3. 用 WordPress 主题渲染

### 3.1 URL 约定

插件用查询参数 `?posttrans_lang=<code>` 表示"这次请求要看哪种语言"。后台的预览链接、全页编辑页的「预览此版本」都会自动带上它。

```text
https://example.com/choosing-a-gooseneck-tube/?posttrans_lang=zh-hans
```

插件不规定你的 URL 长什么样。要用 `/zh-cn/<slug>/` 这种前缀（URL 片段和插件里的语言代码不必同名），自己在主题里加一条 rewrite，把前缀映射成这个查询参数：

```php
// functions.php
add_action( 'init', function () {
	add_rewrite_rule(
		'^([a-z]{2}(?:-[a-z0-9]+)?)/(.+?)/?$',
		'index.php?posttrans_lang=$matches[1]&name=$matches[2]',
		'top'
	);
} );

add_filter( 'query_vars', function ( $vars ) {
	$vars[] = 'posttrans_lang';
	return $vars;
} );

/*
 * 插件读的是 $_GET['posttrans_lang']，rewrite 只会把值放进 $wp_query。
 * 在 parse_request 里桥接一次，前台渲染层才认得到。
 *
 * 地址片段与语言代码不必同名：URL 里是 zh-cn，插件里存的是 zh-hans。
 * 在这里做一次映射即可（未列出的片段按原样传）。
 */
add_action( 'parse_request', function ( $wp ) {
	if ( empty( $wp->query_vars['posttrans_lang'] ) ) {
		return;
	}

	$route = sanitize_key( $wp->query_vars['posttrans_lang'] );
	$map   = array(
		'zh-cn' => 'zh-hans',
		'zh-tw' => 'zh-hant',
	);

	$_GET['posttrans_lang'] = isset( $map[ $route ] ) ? $map[ $route ] : $route;
} );
```

> 改完 rewrite 记得在「设置 → 固定链接」保存一次，或 `wp rewrite flush`。

### 3.2 插件替你做了什么

当请求命中「单篇文章 + 有效语言」时，插件会替换：

| 模板标签 | 行为 |
|---|---|
| `the_title` / `single_post_title` | 换成译文标题（含 `<title>` 与浏览器标签页） |
| `the_content` | 换成译文正文，**先替换再渲染区块**（优先级 1） |
| `get_the_excerpt` | 换成译文摘要；为空时由正文自动生成 |
| `post_thumbnail_id` | 换成译文的特色图像；没设则回退原文 |

其它文章、菜单、侧栏、相关文章**不受影响**——只替换当前查询到的那一篇。

### 3.3 权限闸门

默认只有**能编辑这篇文章的人**能看到译文：

```php
posttrans_frontend_lang_visible  // 默认 current_user_can( 'edit_post', $post_id )
```

理由：译文没有发布状态，对所有人开放等于把未完成的语言版本公开。要让访客看到本地化页面（SEO、多语言站点），显式放行：

```php
add_filter( 'posttrans_frontend_lang_visible', '__return_true' );
```

放行之后需要自己补上 SEO 配套：

- 每种语言一个 canonical（不要把 `?posttrans_lang=` 当 canonical）
- `hreflang` 互指
- sitemap 收录各语言 URL
- 页面缓存按完整 URL 区分

### 3.4 什么时候前台不生效

- 请求不是单篇文章（归档、搜索、首页列表不替换）
- 语言没有声明，或这一篇没添加该语言
- 当前用户没有编辑权限且没有放行
- 主题直接读 `$post->post_content` 而不走 `the_content`

---

## 4. Headless 集成

### 4.1 取内容 + 字段级回退

译文是按字段存的，**回退也按字段**：某个字段为空就用原文的同名字段，不要整篇回退。

```js
const WP = 'https://example.com';

async function getPost(slug, lang) {
  const url = `${WP}/wp-json/wp/v2/posts`
    + `?slug=${encodeURIComponent(slug)}`
    + `&_fields=id,slug,link,title,excerpt,content,posttrans_base_language,posttrans_translations`;

  const [post] = await (await fetch(url)).json();
  if (!post) return null;

  const t = post.posttrans_translations?.[lang] ?? {};

  return {
    id: post.id,
    title: t.title || post.title.rendered,
    excerpt: t.excerpt || post.excerpt.rendered,
    body: t.body || post.content.rendered,
    cover: t.featured_image_url || null,   // null 时用文章自己的特色图像
    baseLanguage: post.posttrans_base_language,
    isBase: post.posttrans_base_language === lang,
  };
}
```

### 4.2 SSR（每次请求取）

```js
// app/[lang]/[slug]/page.js（Next.js App Router 为例）
// URL 片段与插件语言代码是两回事：地址里是 zh-cn，取数要用 zh-hans
const ROUTE_TO_CODE = { en: 'en', 'zh-cn': 'zh-hans', 'zh-tw': 'zh-hant' };

export default async function Page({ params }) {
  const code = ROUTE_TO_CODE[params.lang] ?? params.lang;
  const post = await getPost(params.slug, code);
  if (!post) notFound();

  return (
    <article lang={params.lang}>
      <h1>{post.title}</h1>
      <div dangerouslySetInnerHTML={{ __html: post.body }} />
    </article>
  );
}

export async function generateStaticParams() {
  const langs = await fetch(`${WP}/wp-json/post-translations/v1/languages`)
    .then((r) => r.json());

  // 插件给的是数据代码，路径参数要换回你的 URL 片段
  const CODE_TO_ROUTE = { 'zh-hans': 'zh-cn', 'zh-hant': 'zh-tw' };

  // 只生成"清单里 + 默认原文"的语言；具体某篇有没有该语言，取 posttrans_translations 判断
  return langs.languages.map((item) => ({ lang: CODE_TO_ROUTE[item.code] ?? item.code }));
}
```

### 4.3 SSG（构建时取）

构建时建议按「文章 × 语言」展开，只给**真的有内容**的语言出页面：

```js
const CODE_TO_ROUTE = { 'zh-hans': 'zh-cn', 'zh-hant': 'zh-tw' };
const posts = await fetch(`${WP}/wp-json/wp/v2/posts?per_page=100&_fields=id,slug,posttrans_translations`).then(r => r.json());

const paths = [];
for (const post of posts) {
  const codes = Object.keys(post.posttrans_translations ?? {});
  for (const code of codes) {
    // code 是插件里的数据键；生成 URL 时换成你的路由片段
    paths.push({ lang: CODE_TO_ROUTE[code] ?? code, slug: post.slug });
  }
}
```

**内容变更后触发重建**——插件提供两个动作：

```php
// mu-plugins/rebuild.php
add_action( 'posttrans_translations_saved', function ( $post_id, $langs ) {
	wp_remote_post( 'https://ci.example.com/hooks/rebuild', array(
		'timeout'  => 3,
		'blocking' => false,
		'body'     => array(
			'post'  => $post_id,
			'langs' => implode( ',', $langs ),
		),
	) );
}, 10, 2 );

// 语言被添加/删除、或原文语言被切换
add_action( 'posttrans_languages_changed', function ( $post_id, $lang ) {
	wp_remote_post( 'https://ci.example.com/hooks/rebuild', array(
		'timeout'  => 3,
		'blocking' => false,
		'body'     => array( 'post' => $post_id, 'lang' => $lang ),
	) );
}, 10, 2 );
```

两个动作的分工：

| 动作 | 何时触发 | 参数 |
|---|---|---|
| `posttrans_translations_saved` | 某个语言的**内容**写入（专用端点 / 编辑器保存） | `$post_id`, `$langs[]` |
| `posttrans_languages_changed` | **语言清单**变化（添加/删除/切换原文） | `$post_id`, `$lang` |

### 4.4 预览

Headless 的预览不能走 WordPress 前台。后台预览链接由 `preview_post_link` 生成，可以改指到你的前端预览路由：

```php
add_filter( 'preview_post_link', function ( $link, $post ) {
	$lang = posttrans_editing_lang( $post->ID );   // 公共函数，非译文模式返回 ''
	if ( '' === $lang ) {
		return $link;
	}

	return add_query_arg(
		array( 'lang' => $lang ),
		'https://front.example.com/preview/' . $post->ID
	);
}, 10, 2 );
```

前端预览路由需要用 Application Password 拉 `context=edit` 的内容，或让用户在 WordPress 登录后用 Cookie + nonce 访问。

---

## 5. 写入译文

### 5.1 用专用端点（推荐）

见 [2.3](#23-专用端点读写译文)。特点：只动 meta、不产生修订、不触发 `save_post`。

### 5.2 用 REST 字段

```js
await fetch(`${WP}/wp-json/wp/v2/posts/${id}`, {
  method: 'POST',
  headers: {
    'Content-Type': 'application/json',
    'X-WP-Nonce': nonce,
  },
  body: JSON.stringify({
    posttrans_translations: {
      'zh-hans': { title: '标题', body: '<p>正文</p>' },
    },
  }),
});
```

这条路径会更新文章本身（`post_modified` 会变），适合"顺手一起保存"的场景。

### 5.3 写入规则

| 字段 | 规则 |
|---|---|
| `title` / `excerpt` | 去标签（`sanitize_text_field`） |
| `body` | 过 `wp_kses_post`，保留常见 HTML 与区块注释 |
| `featured_image` | 必须是图片附件 ID；传 `0` 或非图片会删除该键 |
| 空字符串 | 删除该 meta 键（回退原文） |
| 原文语言 | 忽略，不写 meta |

---

## 6. 过滤器与动作

### 6.1 过滤器

| 过滤器 | 类型 | 默认 | 说明 |
|---|---|---|---|
| `posttrans_languages` | array | 内置 19 种：`en, zh-hans, zh-hant, ja, ko, de, fr, es, pt, it, nl, ru, pl, tr, ar, th, vi, id, hi` | 语言清单：`code => [label, short, meta_prefix?]`；只是后台调色板，返回自己的数组会整体替换 |
| `posttrans_base_language` | array | `en`，标签是「名称 (代码)」（不读站点语言） | 站点默认原文语言 |
| `posttrans_fields` | array | `title, excerpt, body` | 要翻译的字段 |
| `posttrans_field_labels` | array | Title / Excerpt / Body | 后台字段标签 |
| `posttrans_field_hints` | array | `[]` | 字段说明与字数区间：`[ 'text' => '', 'min' => 0, 'max' => 0 ]` |
| `posttrans_rest_field` | string | `posttrans_translations` | 文章对象上的 REST 字段名 |
| `posttrans_frontend_lang_visible` | bool | `current_user_can( 'edit_post' )` | 前台是否把译文渲染给当前访客 |
| `posttrans_panel_hint` | string | `''` | 区块编辑器面板底部的一行站点提示（如"保存后需重建静态站点"） |

### 6.2 动作

| 动作 | 参数 | 说明 |
|---|---|---|
| `posttrans_translations_saved` | `$post_id, $langs[]` | 译文内容写入完成（端点写入 / 编辑器保存） |
| `posttrans_languages_changed` | `$post_id, $lang` | 语言版本被添加、删除，或原文语言被切换 |

参考实现文件：`examples/site-config.php`（语言、原文语言、字段说明）。

---

## 7. 回退规则与边界

**按字段回退**，不是按整篇：

| 情况 | 结果 |
|---|---|
| 译文标题为空 | 用原文标题 |
| 译文摘要为空 | 用原文摘要；原文摘要也为空则由正文自动截取 |
| 译文正文为空 | 用原文正文 |
| 译文没设封面 | 用原文特色图像 |
| 语言没有 `enabled` 也没有内容 | 不出现在译文列表与 REST 响应里 |

**不会发生的事**：

- 译文不会生成独立 slug——所有语言共用同一个 slug，靠前缀/参数区分
- 译文不会产生修订版本（专用端点写入）
- 译文不会改文章状态、作者、发布时间、分类、置顶
- 译文没有"发布/草稿"状态

---

## 8. 排错清单

| 现象 | 检查 |
|---|---|
| REST 里没有 `posttrans_translations` | 插件是否启用；文章类型是否是 `post` |
| 某语言不出现 | 语言是否在 `posttrans_languages` 里声明；这一篇是否添加了它；是否只有 `enabled` 而没有内容 |
| 写入返回 401 | 没带认证，或 Application Password 失效 |
| 写入返回 403 | 当前用户没有该文章的 `edit_post` |
| 前台带 `?posttrans_lang=` 仍是原文 | 语言是否添加到这一篇；当前用户是否有编辑权限（或是否放行）；主题是否走 `the_content` |
| 前端 URL 生效但刷新就丢 | 预览/编辑场景下地址参数被前端路由洗掉；检查 rewrite 与 `parse_request` 桥接 |
| 中文变问号 | 数据库/表字符集不是 `utf8mb4` |
| 静态站点不更新 | 是否监听了 `posttrans_translations_saved` 与 `posttrans_languages_changed` |
| 页面缓存串语言 | 缓存键要包含语言（URL 或 `posttrans_lang`） |

---

## 附：版本说明

- **2.0.0**：所有全局符号从 `pt_` 改为 `posttrans_`，REST 字段改名，**无数据迁移**。1.x 的 `pt_*` meta 不再读取，卸载时会清理。
- **2.2.0**：新增前台按语言渲染与预览（`?posttrans_lang=`）、`posttrans_frontend_lang_visible`、`posttrans_panel_hint`、`GET /languages`、两个动作钩子。
