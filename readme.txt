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

Activate it and the translation UI is there: the plugin ships with a default list of
seven languages and works out the original language from the site's own language
setting. No configuration file is required to start translating.

* **Default language list** — `en`, `zh-hans`, `zh-hant`, `ja`, `de`, `fr`, `es`,
  labelled in their own language so the admin reads the same whatever the interface
  language is.
* **Default original language** — whatever *Settings → General → Site Language* says:
  a `zh_CN` install starts with 简体中文 as the original, a `zh_TW` install with 繁體中文,
  anything outside the built-in name table with English. The original is a site-wide
  fact and follows the site language, not the interface language of whoever is logged in.
* **Override or replace** — every default is a filter you can return your own value
  from. Returning your own array replaces the built-in list entirely; extending it is
  just adding keys to the array you were handed.

Sites that had no languages before now get seven. To keep the previous "declare
everything yourself" behaviour, return your own list from `posttrans_languages` and
your own original from `posttrans_base_language`.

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
`?posttrans_lang=<code>` — which is exactly what the admin's preview links do.

While a language version is open in the editor, the admin-bar *View* / *Preview*
link, the classic editor's *Preview Changes* button and the block editor's preview
button all carry that language; the front end then renders the version's title,
excerpt, body and featured image, and falls back to the original's cover when the
translation has none. Other posts on the page, menus and internal links keep
rendering the original.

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

= 2.2.0 =
* Previewing a language version now shows that version. While one is open, the
  admin-bar "View" / "Preview" link, the classic editor's "Preview Changes" button
  and the block editor's preview button all carry `?posttrans_lang=<code>`, and the
  front end renders that version's title, excerpt, body and featured image.
* The full-page language editor gains a "Preview this version" action next to
  "Edit original".
* Front-end rendering of a language version is limited to users who can edit the
  post. Serve language versions to every visitor — localized URLs, SEO — with the
  new `posttrans_frontend_lang_visible` filter.
* The block-editor panel no longer claims a site rebuild is required after saving.
  Whether the front end needs a rebuild, a cache purge or nothing is a property of
  the front end, not of the plugin: the panel now only reports progress, and static
  sites can restore the note through `posttrans_panel_hint`.
* The panel refreshes itself after a manual save, so the language dots and the
  "N of M" count no longer go stale; "Reload" is now only the retry for a failed
  read.
* Cleanup: the full-page editor no longer loads the old meta-box script. Tab
  switching, counters and the TinyMCE submit sync it used to handle were replaced
  long ago (tabs are real links now; counters and sync live in editor-page.js), so
  only the featured-image picker remains.
* Cleanup: the quick-edit endpoint no longer accepts the redundant `base`
  operation — `set_base` already handles both cases.
* Cleanup: 15 stale translation strings left over from the removed meta box are
  gone; the PO, POT, MO and the two script catalogues now match the source exactly.
* Added a self-contained test suite under `tests/` (`php tests/run.php` for the
  integration tests, `tests/browser-smoke.js` for the two admin screens).
* Structure: the plugin is now split into `includes/` modules (languages, storage,
  REST, editor mode, front end, three admin screens) behind a thin bootstrap. The
  plugin header stays in `post-translations.php` at the root, so activation and
  updates are unchanged.
* Uninstall now also removes translation keys that use a custom `meta_prefix`,
  cleans every site on multisite, and deletes 1.x `pt_*` keys by exact name instead
  of matching a two-letter prefix.
* New read-only endpoint `GET /wp-json/post-translations/v1/languages` — the
  language list, labels and site default, so front ends stop copying the PHP config.
* New actions `posttrans_translations_saved` and `posttrans_languages_changed` for
  cache invalidation and static-site rebuilds.
* `INTEGRATION.md` documents the data model, the REST surface, front-end rendering
  and the headless patterns.
* `scripts/build-zip.php` builds a correctly nested installable zip
  (`dist/post-translations-<version>.zip`).

= 2.1.43 =
* A language version can no longer change the post itself. While one is open,
  status, visibility, publish date, slug, author, template, discussion, sticky,
  trash, categories and tags are hidden from the sidebar, and the server
  restores every one of them from the original — even if a request sends them.
* The editor always offers a plain Save while a language version is open, so a
  draft original no longer shows a Publish button that would do nothing.
* Saving a language version now reports "Language version saved." instead of
  "Post updated.", without the "View post" link next to it.

= 2.1.42 =
* The language-version bar no longer prints the "only this version is written"
  sentence — the tag, the language and the post title carry the message.
* Removed the "missing translation" filter from the posts list.

= 2.1.41 =
* Asset URLs now carry the file modification time on local environments, so
  edited scripts and styles are no longer served from the browser cache while
  the plugin version stays the same.

= 2.1.40 =
* Block editor: editing a language version is now marked by a persistent bar
  above the canvas — language tag, language name, the post it belongs to, a note
  that only this version is written, and a link back to the original. The sidebar
  row of the language being edited is highlighted with an "Editing" badge.
* Adding a language version now starts from a copy of the original's title,
  excerpt and body, so translating begins on the source text instead of an empty
  screen. Existing content is never overwritten.
* Quick Edit: the language select and its two buttons now share one centre line.
* Block editor: the address bar keeps `posttrans_lang`, so reloading the page or
  copying the URL no longer drops you back into the original by accident.
* Block editor: a language that was never added to the post no longer claims to
  be editable — the editor says so and keeps showing the original.
* Block editor: the original post's autosave notice no longer appears while
  editing a translation; restoring it would have written the original content
  into the translation.
* Fixed: the bundled zh_CN catalogue had an invalid MO header, so pomo-based
  loaders rejected the whole file (WordPress 6.0–6.4).

= 2.1.12 =
* Block editor: the original-language popover now mirrors the post author
  popover: native inspector header, SVG close button and inline select.

= 2.1.11 =
* Block editor: the original-language popover applies the selected language
  immediately and has a native close (x) button instead of a confirmation
  button.

= 2.1.10 =
* Block editor: anchor the original-language popover to the sidebar edge so it
  opens fully to the left instead of overlapping the sidebar.

= 2.1.9 =
* Block editor: the original-language popover now uses the native
  components-dropdown__content padding instead of a custom inner padding.

= 2.1.8 =
* Block editor: the original-language popover now opens to the left of the
  sidebar, matching the post summary panel.

= 2.1.7 =
* Block editor: the original-language row now uses the same label + blue link
  value layout as the post summary panel.

= 2.1.6 =
* Block editor: the original language in the sidebar is now a clickable value.
  It opens a popover with a WordPress-native language selector; choosing a new
  original runs the same content swap as Quick Edit.

= 2.1.5 =
* Quick Edit: the original language is now listed as a version and can be
  selected as the original. Switching moves the chosen translation into the
  post fields and saves the previous original as a translation.
* Quick Edit and the block-editor sidebar now use WordPress-style square
  selection controls for removal. The sidebar no longer prints translation
  titles, and its edit control is a borderless pencil icon.

= 2.1.4 =
* Block editor: the sidebar panel is now titled "Language versions" and its
  add/remove controls follow the same logic as Quick Edit. Each language name
  opens the full-page editor, and the in-place editor is an icon button.

= 2.1.3 =
* Removed the classic-editor Translations meta box; translations are edited in
  the block-editor sidebar or the full-page editor opened from Quick Edit.
* Fixed block-editor and full-page-editor script translations by emitting the
  handle-specific .json catalogues WordPress expects.

= 2.1.2 =
* Quick Edit: the language selector starts with a "Language..." placeholder and
  the Add button stays disabled until a real language is selected.

= 2.1.1 =
* Quick Edit: removal is now a two-step mode. Click Remove, pick one language,
  then Confirm removal; this also works for versions that already contain
  content, which is deleted together with the version.
* Quick Edit: the Add / Remove buttons now match the height of the language
  select.

= 2.1.0 =
* Language versions are now added per post: Quick Edit in the posts list has a
  Languages section where any declared language can be added (or removed while
  it is still empty). Added languages appear as entries that open the full-page
  editor for that language.
* Removed the "Languages" column from the posts list. The post editor (classic
  tabs and the block-editor sidebar) only shows languages added to that post;
  languages that already hold translation content remain visible without being
  re-added.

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
