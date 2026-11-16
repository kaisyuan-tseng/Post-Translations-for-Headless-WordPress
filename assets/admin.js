/**
 * Post Translations — 文章编辑页「多语言译文」面板
 *
 * 四件事：
 *   1. 标签页切换（原生 nav-tab：原文 / 各译文）。
 *   2. 切到译文标签时才懒初始化可视化编辑器：隐藏容器里初始化 TinyMCE 会量到
 *      0 宽高，工具条错位。JS 失效时退回可编辑的 HTML 文本框，保存照样有效。
 *   3. 保存前把 TinyMCE 内容同步回 textarea：经典编辑器走 submit 事件，
 *      区块编辑器（Gutenberg）走 core/editor 的 isSavingPost 状态监听。
 *   4. 译文封面选择框：wp.media 原生媒体库弹窗，选中/移除只改隐藏 input，
 *      提交时随表单落 meta（空值 = 删除，前端回退原文封面）。
 */
(function () {
  "use strict";

  var initialized = {};

  /** 运行时配置（语言入口、媒体弹窗文案、计数器词条） */
  function conf() {
    return window.posttransAdmin || {};
  }

  /* ------------------------------- 字符计数器（所有文本编辑栏） */

  function countText(n) {
    var c = conf();
    var tpl = n === 1 ? (c.charOne || "%s character") : (c.charMany || "%s characters");
    return tpl.replace("%s", n);
  }

  function refreshCount(box) {
    var field = document.getElementById(box.getAttribute("data-for"));
    if (!field) return;
    box.textContent = countText((field.value || "").trim().length);
  }

  /** 可视化编辑器的内容不触发 textarea 的 input 事件，编辑器就绪后单独绑定 */
  function bindEditorCount(box, field, tries) {
    var ed = window.tinymce && window.tinymce.get && window.tinymce.get(field.id);
    if (ed) {
      ed.on("change keyup SetContent undo redo", function () {
        ed.save();
        refreshCount(box);
      });
      refreshCount(box);
      return;
    }
    if (tries > 0) {
      setTimeout(function () { bindEditorCount(box, field, tries - 1); }, 300);
    }
  }

  function initCounters(scope) {
    Array.prototype.forEach.call((scope || document).querySelectorAll(".posttrans__count"), function (box) {
      if (box.getAttribute("data-posttrans-bound")) return;
      box.setAttribute("data-posttrans-bound", "1");
      var field = document.getElementById(box.getAttribute("data-for"));
      if (!field) return;
      field.addEventListener("input", function () { refreshCount(box); });
      refreshCount(box);
      bindEditorCount(box, field, 10);
    });
  }
  initCounters(document);

  /** 懒初始化某个面板里的正文编辑器 */
  function initPanel(panel) {
    if (!panel || !window.wp || !wp.editor || !wp.editor.initialize) return;

    var areas = panel.querySelectorAll('textarea[id$="_body"]');
    Array.prototype.forEach.call(areas, function (area) {
      if (initialized[area.id]) return;
      initialized[area.id] = true;

      wp.editor.initialize(area.id, {
        tinymce: {
          wpautop: false,
          toolbar1:
            "formatselect,bold,italic,bullist,numlist,blockquote,link,unlink,undo,redo",
          toolbar2: ""
        },
        quicktags: false,
        mediaButtons: false
      });

      /* 编辑器每改一次就写回 textarea：Gutenberg 采集表单数据时不保证先 triggerSave */
      var editor = window.tinymce && window.tinymce.get(area.id);
      if (editor) {
        editor.on("change keyup undo redo SetContent", function () {
          editor.save();
        });
        /* 编辑器就绪后刷新并接管它对应的计数器 */
        Array.prototype.forEach.call(
          document.querySelectorAll('.posttrans__count[data-for="' + area.id + '"]'),
          function (box) {
            refreshCount(box);
            bindEditorCount(box, area, 0);
          }
        );
      }
    });
  }

  /** 切换标签页 */
  function activate(lang) {
    var tabs = document.querySelectorAll(".nav-tab[data-posttrans-tab]");
    var panels = document.querySelectorAll(".posttrans__panel");

    Array.prototype.forEach.call(tabs, function (tab) {
      var active = tab.getAttribute("data-posttrans-tab") === lang;
      tab.classList.toggle("nav-tab-active", active);
      tab.classList.toggle("is-active", active);
    });

    Array.prototype.forEach.call(panels, function (panel) {
      var active = panel.getAttribute("data-posttrans-panel") === lang;
      panel.classList.toggle("is-active", active);
      /*
       * 原文那个面板里没有编辑器（它就是页面顶部的标题/摘要/正文），
       * initPanel 找不到 textarea 会自己返回，所以这里不用判断是哪个语言 ——
       * 判断了反而会把「原文不是英文」的站点写死。
       */
      if (active) initPanel(panel);
    });
  }

  document.addEventListener("click", function (event) {
    var tab = event.target.closest && event.target.closest(".nav-tab[data-posttrans-tab]");
    if (!tab) return;
    event.preventDefault();
    activate(tab.getAttribute("data-posttrans-tab"));
  });

  /* 从文章列表点某个语言的入口进来（?posttrans_lang=xx）：直接切到那个标签页 */
  (function openFromList() {
    var wanted = (window.posttransAdmin && window.posttransAdmin.openLang) || "";
    if (!wanted) return;
    var ready = function () {
      activate(wanted);
      var panel = document.querySelector('.posttrans__panel[data-posttrans-panel="' + wanted + '"]');
      if (panel && panel.scrollIntoView) panel.scrollIntoView({ block: "center", behavior: "smooth" });
    };
    if (document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", ready);
    } else {
      ready();
    }
  })();

  /* ------------------------------- 译文封面：wp.media 原生媒体库弹窗 */

  var frame = null;
  var activeBox = null;

  function ensureFrame() {
    if (frame || !window.wp || !wp.media) return frame;
    frame = wp.media({
      title: conf().mediaTitle || "Featured image",
      button: { text: conf().mediaUse || "Use as featured image" },
      library: { type: "image" },
      multiple: false
    });
    frame.on("select", function () {
      var att = frame.state().get("selection").first();
      if (att) applyAttachment(activeBox, att.toJSON());
    });
    return frame;
  }

  /** 选完图：写隐藏 input、刷新预览、亮出「移除」链接 */
  function applyAttachment(box, att) {
    if (!box || !att) return;
    var input = box.querySelector('input[type="hidden"]');
    var preview = box.querySelector(".posttrans-featured__preview");
    if (!input || !preview) return;

    var size = att.sizes && (att.sizes.medium || att.sizes.thumbnail);
    var url = size ? size.url : att.url;

    input.value = att.id || "";
    preview.innerHTML = url ? '<img src="' + url + '" alt="" />' : '<div class="posttrans-featured__empty"></div>';
    toggleLinks(box, !!att.id);
  }

  function toggleLinks(box, has) {
    var remove = box.querySelector(".posttrans-featured__remove");
    var sep = box.querySelector(".posttrans-featured__sep");
    if (remove) remove.classList.toggle("is-hidden", !has);
    if (sep) sep.classList.toggle("is-hidden", !has);
  }

  document.addEventListener("click", function (event) {
    var setLink = event.target.closest && event.target.closest(".posttrans-featured__set");
    var removeLink = event.target.closest && event.target.closest(".posttrans-featured__remove");
    if (!setLink && !removeLink) return;
    event.preventDefault();

    var box = (setLink || removeLink).closest(".posttrans-featured");
    if (!box) return;

    if (setLink) {
      activeBox = box;
      var f = ensureFrame();
      if (f) f.open();
      return;
    }

    /* 移除：清空 input、恢复虚线空框 */
    var input = box.querySelector('input[type="hidden"]');
    var preview = box.querySelector(".posttrans-featured__preview");
    if (input) input.value = "";
    if (preview) preview.innerHTML = '<div class="posttrans-featured__empty"></div>';
    toggleLinks(box, false);
  });

  /* ------------------------------- 保存前同步 */

  function syncAll() {
    if (window.tinymce && typeof window.tinymce.triggerSave === "function") {
      window.tinymce.triggerSave();
    }
  }

  document.addEventListener("submit", syncAll, true);

  /* 保存前同步：区块编辑器（REST 保存 +  Metabox 表单提交两条路径都覆盖） */
  if (window.wp && wp.data && typeof wp.data.subscribe === "function") {
    var wasSaving = false;
    wp.data.subscribe(function () {
      var editor = wp.data.select("core/editor");
      if (!editor || typeof editor.isSavingPost !== "function") return;
      var saving = editor.isSavingPost();
      if (saving && !wasSaving) syncAll();
      wasSaving = saving;
    });
  }
})();
