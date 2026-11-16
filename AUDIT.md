# Post Translations — 规范化审计报告

审计对象：`wp-content/plugins/post-translations/`（独立插件，审计时版本 1.6.5，整改后 2.0.0）
审计框架：`wordpress-plugin-skill`（WordPress Plugin Handbook × WPCS），风格权威 = WordPress Coding Standards（本项目决定）
审计日期：2026-11-16
结论：8 项问题全部整改完毕；前缀由 2 字母改为 10 字母 `posttrans_`；已按用户决策做破坏性硬切换（无数据迁移、无 REST 别名）。

## 一、问题分级清单（审计时状态 → 整改结果）

| 级别 | 编号 | 问题 | 位置（审计时） | 整改结果 |
|---|---|---|---|---|
| 🔴 高（功能缺陷） | P1 | 经典 metabox 语言标签切换失效：JS 查 `.posttrans__tab`，PHP 输出的是 `.nav-tab[data-posttrans-tab]`，集合永远为空 | `assets/admin.js:106,128`；`post-translations.php:529-540` | JS 选择器改为 `.nav-tab[data-posttrans-tab]`，两处 |
| 🟡 中 | P2 | 全部全局符号仅 `pt_`/`PT_` 2 字母前缀，违反"≥4 字母、推荐 5"规则（C2 FAIL），污染全局命名空间 | 全仓（26 函数 + 1 常量 + 6 钩子 + meta/REST/nonce/表单/CSS/JS 全局） | 全量改为 `posttrans_`/`POSTTRANS_`（10 字母，C1–C4 PASS），见第二节映射 |
| 🟡 中 | P3 | 区块编辑器 JS 文案未翻译：用了 `wp.i18n.__()` 但无 `wp_set_script_translations`、无 `.json` 目录 | `post-translations.php:1296-1302`；`assets/editor.js` 多处 | 两处 enqueue 补 `wp_set_script_translations`；新增 Jed 格式 `post-translations-zh_CN.json`；构建脚本新增 `write_json()` |
| ⚪ 低 | P4 | Yoda 条件不一致（6+1 处非 Yoda） | `:141,283,344,371,434,813` | 全部改为常量/字面量在左 |
| ⚪ 低 | P5 | 站点配置与示例配置的 `add_filter('…field_hints')` 块整体多一层 tab | `mu-plugins/post-translations-config.php:46-61`；`examples/site-config.php:64-79` | 各减一层缩进 |
| ⚪ 低 | P6 | 版本元数据不一致：PHP/readme 为 1.6.5，POT/MO/构建脚本硬编码 1.6.0 | `post-translations.php:5,70`；`readme.txt:7`；`scripts/build-l10n.py:50,70` | 统一 2.0.0；构建脚本引入 `PROJECT_VERSION`，MO 头改为从 PO 头读取 |
| ⚪ 低 | P7 | 缺 `uninstall.php` 与 `LICENSE.txt`（.org 上架完整性） | 插件根目录 | 新增两者；uninstall 清理 `posttrans_%` 与遗留 `pt_%` meta |
| ⚪ 低 | P8 | 内联 `<script>`/`<style>`；`wp_json_encode` 无 XSS-safe flags；REST schema 文案未 i18n；POT 复数规则错误 | `:1027-1080,1138-1147,1398-1475`；`:1028,1320,1354,1377`；`:290,306`；POT:7 | 外置 `assets/editor-page.js` + `assets/admin.css`；加 `POSTTRANS_JSON_FLAGS`；schema 用 `__()`；POT 复数改 `nplurals=2`，zh_CN 保持 `nplurals=1` |

## 二、前缀映射（P2，全部符号）

- **常量**：`PT_VERSION` → `POSTTRANS_VERSION`（另新增 `POSTTRANS_JSON_FLAGS`）
- **26 个全局函数**：`pt_*()` → `posttrans_*()`（ langs / base_language / effective_base / post_langs / fields / meta_key / rest_field / has_translation / featured_image_id / get_translations / apply_translation / write_meta / field_labels / base_options / field_counter / featured_box / render_box / editor_url / handle_editor_save / field_hints / render_editor_page / column_langs / admin_config / editor_page_css / admin_css / featured_css）
- **6 个过滤器**：`pt_languages` / `pt_base_language` / `pt_fields` / `pt_field_labels` / `pt_field_hints` / `pt_rest_field` → `posttrans_*`（插件与 mu-plugin 配置同批更新）
- **post meta**：`pt_base_lang` → `posttrans_base_lang`；`pt_<code>_<field>` → `posttrans_<code>_<field>`（默认前缀与示例 `pt_zh_hans_` / `pt_zh_hant_` 同步）
- **REST 字段**：`pt_translations` → `posttrans_translations`；`pt_base_language` → `posttrans_base_language`（**硬切，无别名**）
- **nonce / 表单 / 查询 / 菜单 / CSS / JS**：`pt_save_`·`pt_editor_`·`pt_nonce`·`pt_post`·`pt_lang`·`pt_editor_save`·`pt_title`·`pt_excerpt`·`pt_body`·`pt_featured_image`·`pt_missing`·`pt-editor`·`.column-pt_lang`·`pt-ed*`·`pt-featured*`·`pt-langs`·`pt-dot`·`data-pt-*`·`window.ptEditor`·`window.ptAdmin` → 全部 `posttrans_*`；`window.ptEdI18n` 取消（改 `wp.i18n`）
- **刻意保留**（已合规或对外契约）：REST 命名空间 `post-translations/v1`、脚本 handle `posttrans-editor`/`posttrans-admin`、text domain `post-translations`、容器类 `posttrans__*` 与 `data-posttrans-*`

> 验证：全仓 grep 无双重前缀（`posttransposttrans`/`pt_` 残留仅在 uninstall 清理字面量与 changelog 历史说明），PHP/JS 语法全通过。

## 三、WordPress.org 18 条 guideline 合规审查

| # | 条目 | 结论 | 说明 |
|---|---|---|---|
| 1 | 明确且实质的功能 | PASS | 多语言机制完整 |
| 2 | GPL 兼容许可证 | ✅ 已整改 | 补 `LICENSE.txt`（GPL-2.0 全文），头与 readme 已声明 GPL-2.0-or-later |
| 3 | 禁 trialware / 付费墙 | PASS | 无付费或校验逻辑 |
| 4 | 不未经同意跟踪 | PASS | 无埋点，仅本站 REST |
| 5 | 不运行时下发可执行代码 / 不混淆 | PASS | 无远程代码、无 eval/base64 |
| 6 | 不捆绑核心已打包库 | PASS | 复用 `wp.media`/`wp.editor`/`wp.i18n`/`wp-api-fetch` |
| 7 | 全局符号唯一前缀 ≥4 字母 | ✅ 已整改 | `posttrans_`（核心整改项） |
| 8 | nonce + capability 校验 | PASS | 保存/REST 均有 nonce 与 `current_user_can`，随前缀同步 |
| 9 | 输入净化 / 输出转义 | ✅ 加固 | 原有 `sanitize_*`/`esc_*`/`wp_kses_post`；新增内联 JSON HEX flags |
| 10 | 数据库用 WP API / prepare | PASS | 查询走 `WP_Query`/`meta_query`；uninstall 的 `$wpdb->query` 已 `prepare` + `esc_like` |
| 11 | 代码可读 / 结构清晰 | PASS | 单文件 1510→约 1400 行，注释详尽；内联资源已外置 |
| 12 | i18n 完整 / text domain = slug | ✅ 已整改 | JS JSON 目录 + schema i18n + POT 复数规则修正；text domain `post-translations` = slug |
| 13 | readme 规范 | ✅ 已整改 | Stable tag 2.0.0、Changelog、License 齐全 |
| 14 | 无 affiliate / 垃圾推广 | ✅ 已整改 | 删除 `polylang-alternative` tag 与正文第三方商标对比措辞 |
| 15 | 商标（slug/名称/图片） | 附条件 | `post-translations` 为描述性通用词，风险低；提交前需在 .org 目录复核 slug 未被占用（工程判断，非法律意见） |
| 16 | 描述 / 截图不误导 | PASS | 描述与实现一致 |
| 17 | 无调试输出 / PHP notice | 待运行时复测 | 静态 `php -l` 通过；建议 `WP_DEBUG` 下走一遍三套 UI |
| 18 | 数据持久化与卸载清晰 | ✅ 已整改 | 补 `uninstall.php`；FAQ 说明停用不丢数据 |

## 四、本次整改的用户决策（破坏性变更记录）

| 决策点 | 选择 | 影响 |
|---|---|---|
| 规范化深度 | 全面整改含换前缀 | 全符号 `pt_` → `posttrans_` |
| 分发目标 | 计划上架 WordPress.org | 过 guideline、补 LICENSE/uninstall、商标处理 |
| 存量数据 | 不迁移，全新开始 | 旧 `pt_*` meta 保留在库但不再读取；uninstall 时清理 |
| REST 兼容 | 立即硬切 | 无 `pt_translations` 旧别名，headless 前端需同步 |
| CSS 命名 | 同步改名 | CSS 类与 `data-pt-*` 一并改为 `posttrans-*` |

## 五、部署提醒

1. **插件与 mu-plugin 配置必须同一次部署**：过滤器已改名，若先更新插件、后更新 `wp-content/mu-plugins/post-translations-config.php`，会出现"语言 UI 消失"的窗口。
2. **headless 前端**：REST 字段名、菜单 slug、CSS 选择器均已改，前端需同步为 `posttrans_*`。
3. **回滚**：整改前已打快照 `pre-normalization-1.6.5`（commit `730af2d`），整改在分支 `refactor/prefix-normalization` 上；需要回滚时 `git reset --hard pre-normalization-1.6.5`。
4. **运行时验证**（建议在有 WP 环境的站点执行）：`WP_DEBUG` 下走一遍列表列/筛选、metabox 标签切换、整篇编辑页、区块侧栏、封面选择；REST `GET|POST /wp-json/post-translations/v1/posts/<id>/translations` 返回新字段名且 `post_modified` 不变。
