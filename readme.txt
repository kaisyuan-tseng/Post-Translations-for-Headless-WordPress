=== Post Translations for Headless WordPress ===
Contributors: kaisyuan-tseng
Tags: translation, multilingual, i18n, meta, headless
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.3.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

One post, every language. Attach translations to the original as post meta, edit each in its own full-page editor, and read them all over REST.

Source, issues and release notes: [github.com/kaisyuan-tseng/Post-Translations-for-Headless-WordPress](https://github.com/kaisyuan-tseng/Post-Translations-for-Headless-WordPress)

== Description ==

Out of the box, a WordPress post has one title, one excerpt and one body. The usual
way to publish it in several languages is *one post per language*:
the posts list fills up with near-duplicates, slugs have to be kept in sync, and
sticky flags, categories and revisions all multiply.

This plugin takes the opposite route: **one post, many languages.** The original
lives in the native fields; every other language is stored as post meta. All
languages share the same slug, so localized URLs differ only by the language prefix
your front end chooses.

What you get in the admin:

* **Language versions in Quick Edit.** Each post starts with no translations.
  Add a language from Quick Edit and it becomes a clickable entry in the same
  row — open it to write that language's title, excerpt, body and featured
  image. A status dot shows whether the body is already written, and only
  added languages appear in the editor's translation panel. Click Remove in the
  same row, pick one language, then confirm removal; that version's translation
  content is deleted. The Original language selector can make any added version
  the original.
* **A full-page editor per language.** Click a language and you get that language's
  title, excerpt and body in one screen. Saving writes only the translation — the
  original is never touched. Handy when each language needs its own SEO title and
  meta description.
* **A featured image per language.** Each translation can carry its own cover
  (picked from the native media library); when left empty the original's featured
  image is used.
* **A per-post original language.** The site-wide original comes from the
  `posttrans_base_language` filter. Quick Edit can make any added version the
  original; switching moves the chosen version into the post fields and saves
  the previous original as a translation.
* **A sidebar panel in the block editor** for quick edits without leaving the post.

== Works out of the box ==

Activate it and the translation UI is there. The plugin ships with `en`, `zh-hans`,
`zh-hant`, `ja`, `de`, `fr` and `es`, labelled in their own language so the admin reads
the same whatever the interface language is. The original language comes from
*Settings → General → Site Language*: a `zh_CN` install starts with 简体中文 as the
original, a `zh_TW` install with 繁體中文, and a locale outside the built-in name table
falls back to English. The original is a site-wide fact, so it follows the site
language rather than the interface language of whoever is logged in.

Both are filters. Returning your own array replaces the built-in one; to keep the
previous "declare everything yourself" behaviour, return your own list from
`posttrans_languages` and your own original from `posttrans_base_language`.

== Filters ==

* `posttrans_languages` — the language list: `code => [ label, short, meta_prefix? ]`.
  Defaults to the seven languages above.
* `posttrans_base_language` — which language is the original by default. Defaults to
  the site language as described above. The original can be any language, including
  Chinese or Arabic; individual posts can override it through the `posttrans_base_lang`
  post meta.
* `posttrans_fields` — fields to translate, default `title / excerpt / body`. Every
  language also carries a featured image alongside these fields.
* `posttrans_field_labels` — field labels in the admin.
* `posttrans_field_hints` — per-field help text and an optional character range.
* `posttrans_rest_field` — REST field name, default `posttrans_translations`.
* `posttrans_frontend_lang_visible` — who may see a language version on the front
  end. Defaults to users who can edit that post; return `true` to serve language
  versions to every visitor.
* `posttrans_panel_hint` — a line shown under the language list in the block-editor
  panel. Empty by default: whether a saved translation needs a rebuild, a cache
  purge or nothing at all depends on how the front end renders, so the plugin does
  not assert it. Static sites can say so here.

`examples/site-config.php` in the plugin folder is a ready-to-copy configuration file
showing both ways to change the list: extending the defaults, and replacing them.

== REST ==

* Every post gains a `posttrans_translations` field:
  `{ "zh-hans": { "title": "", "excerpt": "", "body": "", "featured_image": 12,
  "featured_image_url": "" }, ... }` — readable and writable. The original
  language of each post is exposed separately as the read-only `posttrans_base_language`
  field, so headless front ends know which locale maps to the native fields.
* Dedicated endpoint `GET|POST /wp-json/post-translations/v1/posts/<id>/translations`.
  It writes meta only: `post_modified` is untouched and no revision is created.

== Front end ==

The plugin does not change how your theme renders posts: the original lives in the
post fields and translations live in meta, so a plain request always renders the
original. A language version is rendered on the front end only when the URL carries
`?posttrans_lang=<code>` — which is what the admin's preview links use. Other posts on
the page, menus and internal links keep rendering the original.

While a language version is open in the editor, every preview link (the admin bar, the
classic editor's *Preview Changes*, the block editor's preview button) carries that
language, and the front end then renders that version's title, excerpt, body and
featured image.

By default such a URL renders the translation only for users who can edit the post.
A translation has no published state of its own, so opening it to everyone would
expose unfinished language versions. To serve language versions to visitors
(localized URLs, SEO), opt in:

`add_filter( 'posttrans_frontend_lang_visible', '__return_true' );`

When you do, make sure the rest of the stack agrees: canonical URLs, `hreflang`,
sitemaps and page caches all need to know that one post answers on several URLs.

== Installation ==

1. Upload the zip through *Plugins → Add New → Upload Plugin*, then activate.
2. Open *Posts*, use *Quick Edit* to add a language version, then click it to start translating.
   The default list covers `en`, `zh-hans`, `zh-hant`, `ja`, `de`, `fr` and `es`; if your
   site needs a different set, copy `examples/site-config.php` to `wp-content/mu-plugins/`
   and edit the list there.

Front-end contract — data model, REST payloads, preview behaviour and headless
patterns — is documented in `INTEGRATION.md` inside the plugin folder.

== Frequently Asked Questions ==

= Will I lose data if I deactivate the plugin? =

No. Translations are ordinary post meta (`posttrans_<language>_title` and friends). The
plugin only adds the UI and the REST surface on top of it.

= Can the original language be something other than English? =

Yes — set `posttrans_base_language` for the site-wide default. The original is always the
post's own fields, so "original" simply means "the one that is not stored in meta".

Note that switching the original language of an existing site means moving content:
the translations have to be written back into the native fields, and the previous
original moved into meta. Plan for a migration.

= Do all posts have to share the same original language? =

No. Quick Edit can switch the original for an individual post. The switch moves
the chosen translation into the native fields and saves the previous original as
a translation, so nothing is lost.

= What about featured images? =

The original keeps using the native WordPress featured image. Every translation
can set its own cover through the media library (in the full-page editor or the
block-editor modal). Empty means the front end falls back to the original's
featured image. The REST payload exposes the chosen attachment as
`featured_image` (ID) and `featured_image_url`.

= Is the HTML in a translation sanitized? =

The body goes through `wp_kses_post` (common markup kept, scripts stripped); title
and excerpt go through `sanitize_text_field`.

= Does it work with right-to-left languages? =

The admin styles use logical properties (`margin-inline-start` and friends), so the
UI mirrors correctly under an RTL locale.

== Changelog ==

= 2.3.0 =
* The plugin now works out of the box. It ships with a default language list
  (`en`, `zh-hans`, `zh-hant`, `ja`, `de`, `fr`, `es`) instead of starting empty, so a
  fresh install shows the translation UI without any configuration file.
* The default original language now follows *Settings → General → Site Language*:
  `zh_CN` starts with 简体中文, `zh_TW` with 繁體中文, a locale outside the built-in name
  table with English. The original is read from `get_locale()` — the site language —
  not from the interface language of the current user, so it does not change when a
  different administrator logs in.
* Both defaults are still filters: return your own array from `posttrans_languages`
  to replace the list, or from `posttrans_base_language` to pin the original.
* Language labels are native names (English, 简体中文, 日本語), so the admin reads the
  same whatever the interface language is.
* Note for existing installs: a site that declared languages but never filtered
  `posttrans_base_language` used to get English as the original. It now gets the site
  language. Add the filter if you need the previous behaviour; sites that already
  filter it are unaffected.
* The "no languages declared" notice stays as a guard, but it can now only appear if
  a filter removes every language.

= 2.2.1 =
* Renamed to **Post Translations for Headless WordPress**, with a description
  rewritten around the case the plugin actually serves: one post ID, one slug,
  and every language read over REST.
* Display name only. The plugin folder, text domain, `posttrans_` prefix, stored
  meta keys, REST routes and filters are unchanged, so an in-place upgrade keeps
  every existing translation.

Older releases — 2.2.0 back to 1.0.0 — are in changelog.txt.
