=== Post Translations ===
Contributors: kaisyuan-tseng
Tags: translation, multilingual, i18n, meta, headless
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Keep one post per article and attach every language to it. The posts list gives each language its own entry; each entry opens a full-page editor in that language.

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

* **A "Languages" column in the posts list.** One line per language, each shown as
  a status dot followed by the language name — green dot when the translation
  exists, grey ring when it does not, the original in bold (same visual language
  as a status column).
* **A full-page editor per language.** Click a language and you get that language's
  title, excerpt and body in one screen. Saving writes only the translation — the
  original is never touched. Handy when each language needs its own SEO title and
  meta description.
* **A featured image per language.** Each translation can carry its own cover
  (picked from the native media library); when left empty the original's featured
  image is used.
* **A per-post original language.** The site-wide original comes from the
  `posttrans_base_language` filter, and the Translations meta box lets any post override
  it — a post written in Chinese simply declares Chinese as its original.
* **A sidebar panel in the block editor** for quick edits without leaving the post.
  A classic-editor meta box is included as well.
* **A "missing translation" filter** at the top of the posts list.

== Generic by design ==

The plugin implements the *mechanism*; every site decision is injected through a
filter. It ships with no languages, no URL scheme and no assumptions about your
stack — until you declare a language, nothing is shown (and the admin tells you how).

* `posttrans_languages` — the language list: `code => [ label, short, meta_prefix? ]`.
* `posttrans_base_language` — which language is the original by default (defaults to
  `en / English / EN`). The original can be any language, including Chinese or
  Arabic; individual posts can override it from the meta box.
* `posttrans_fields` — fields to translate, default `title / excerpt / body`. Every
  language also carries a featured image alongside these fields.
* `posttrans_field_labels` — field labels in the admin.
* `posttrans_field_hints` — per-field help text and an optional character range.
* `posttrans_rest_field` — REST field name, default `posttrans_translations`.

`examples/site-config.php` in the plugin folder is a ready-to-copy configuration file.

== REST ==

* Every post gains a `posttrans_translations` field:
  `{ "zh-hans": { "title": "", "excerpt": "", "body": "", "featured_image": 12,
  "featured_image_url": "" }, ... }` — readable and writable. The original
  language of each post is exposed separately as the read-only `posttrans_base_language`
  field, so headless front ends know which locale maps to the native fields.
* Dedicated endpoint `GET|POST /wp-json/post-translations/v1/posts/<id>/translations`.
  It writes meta only: `post_modified` is untouched and no revision is created.

== Installation ==

1. Upload the zip through *Plugins → Add New → Upload Plugin*, then activate.
2. Copy `examples/site-config.php` to `wp-content/mu-plugins/` and edit the language
   list for your site. Until then the plugin stays invisible and shows a notice
   explaining what to declare.
3. Open *Posts*, then click a language in the "Languages" column to start translating.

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

No. The meta box has an "Original language" selector: any post can declare a
different original from the site default. Its native fields then belong to that
language, and every other declared language becomes a translation of it. Posts
whose original equals the filtered language are also excluded from the
"missing translation" list.

= What about featured images? =

The original keeps using the native WordPress featured image. Every translation
can set its own cover through the media library (in the meta box, the full-page
editor or the block-editor modal). Empty means the front end falls back to the
original's featured image. The REST payload exposes the chosen attachment as
`featured_image` (ID) and `featured_image_url`.

= Is the HTML in a translation sanitized? =

The body goes through `wp_kses_post` (common markup kept, scripts stripped); title
and excerpt go through `sanitize_text_field`.

= Does it work with right-to-left languages? =

The admin styles use logical properties (`margin-inline-start` and friends), so the
UI mirrors correctly under an RTL locale.

== Changelog ==

= 2.0.0 =
* Breaking: all global symbols now use the `posttrans_` prefix (was the 2-letter
  `pt_`) — functions, filters, post-meta keys, REST field names, nonce actions,
  menu slug and admin CSS classes. This satisfies the WordPress.org prefix rule.
* Breaking: REST fields renamed to `posttrans_translations` and
  `posttrans_base_language`; the old `pt_*` fields are removed, not aliased.
  Headless front ends must be updated to the new field names.
* Breaking: no data migration is performed. Existing `pt_*` translation meta is
  left in the database but is no longer read; start fresh or migrate manually.
* Filters renamed accordingly: `posttrans_languages`, `posttrans_base_language`,
  `posttrans_fields`, `posttrans_field_labels`, `posttrans_field_hints`,
  `posttrans_rest_field`. Update your mu-plugin site config in the same deploy.
* Fixed: the classic-editor language tabs did not switch (JS selector mismatch).
* Fixed: block-editor and full-page-editor strings are now translated via
  `wp.i18n` JSON catalogues (`wp_set_script_translations`).
* Admin inline `<script>`/`<style>` blocks moved to `assets/editor-page.js` and
  `assets/admin.css`; inline JSON now uses XSS-safe encoding flags.
* Added `uninstall.php` and a bundled `LICENSE.txt` (GPL-2.0-or-later).

= 1.6.5 =
* Removed the "Front-end URL" preview line and the `pt_preview_url` /
  `pt_preview_base` filters: the URL was assembled from site-config rules rather
  than a real permalink, and a stale guess invites mistakes. Sites that want it
  can reintroduce it as a filter of their own.

= 1.6.4 =
* The body editor gets its own postbox header in the full-page editor (all
  sections now read the same way), with the editor kept on the native
  classic-editor layout inside.
* Every text field now shows a live character counter: full-page editor (title,
  excerpt, body and custom fields, including TinyMCE content), the classic
  meta box and the block-editor modal.

= 1.6.3 =
* The full-page editor: the title field gets its own postbox header, and the body
  editor is rendered unboxed like the native classic editor instead of inside a
  card.
* The featured image preview falls back to the original's featured image when the
  translation has none (meta box, full-page editor and block-editor modal); the
  stored value stays empty until a cover is picked for that translation.

= 1.6.2 =
* The featured image picker now sits above the body field everywhere (meta box,
  full-page editor, block-editor modal).
* The full-page editor rebuilt on native wp-admin structures: core `#titlediv`
  title with the original placeholder behaviour, excerpt / featured image / body
  as regular postboxes, `nav-tab` language switcher — spacing and typography
  follow core (`#title` 1.7em, `#excerpt` 4em, postbox `inside` paddings).

= 1.6.1 =
* The "Languages" column now shows one line per language in a `dot + language`
  format (green dot = translated, grey ring = missing, original in bold), matching
  the status-column look used elsewhere in the admin.

= 1.6.0 =
* Per-post original language: an "Original language" selector in the meta box lets
  any post override the site default (`posttrans_base_lang` meta, exposed over REST as the
  read-only `posttrans_base_language` field). A post written in Chinese can simply declare
  Chinese as its original; translation UI, list column, full-page editor, missing
  filter and REST writes all follow the effective original.
* Per-language featured images: each translation can pick its own cover through the
  native media library (meta box, full-page editor and block-editor modal), stored
  as an attachment ID and exposed via `featured_image` / `featured_image_url`.
* Admin surfaces now lean on native WordPress components: `nav-tab` tabs in the
  meta box, plain links with a `dashicons-yes` marker in the posts list column,
  `wp.media` for cover picking.
* POT template and the Simplified Chinese translation refreshed for the new strings.

= 1.5.0 =
* Every user-facing string is now translatable (`post-translations` text domain),
  with a POT template and a bundled Simplified Chinese translation.
* Admin CSS switched to logical properties so the UI mirrors under RTL locales.
* Plugin header, readme and inline documentation translated to English.

= 1.4.2 =
* Fixed: the classic-editor script hard-coded `en` as the original language, so the
  visual editor never initialised when the original was another language.

= 1.4.1 =
* Fixed: the "missing translation" filter could push an empty string into
  `meta_query` when merging with an existing one.
* Asset version numbers now follow a single `POSTTRANS_VERSION` constant.

= 1.4.0 =
* Generic rewrite: languages, fields, REST field name and front-end URL are all
  injected through filters; the plugin carries no site assumptions.
* Added the per-language full-page editor.
* The posts list column now lists one entry per language.

= 1.3.0 =
* Added the per-language editor screen with character counters.

= 1.2.0 =
* Added the language column to the posts list.

= 1.0.0 =
* First release: per-post translation meta plus a REST field.
