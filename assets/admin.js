/**
 * Post Translations — 整篇译文编辑页：封面选择
 *
 * 只做一件事：用 wp.media 原生媒体库给这一语言的译文选/换/移除封面。
 * 结果写进隐藏 input，随表单提交落 meta（空值 = 删除该键，前端回退原文封面）。
 *
 * 字符计数、标题占位标签、提交前同步 TinyMCE 都在 assets/editor-page.js；
 * 标签页切换是真的链接（?page=posttrans-editor&lang=xx），不需要脚本。
 */
(function () {
  "use strict";

  /** 运行时配置（媒体弹窗文案） */
  function conf() {
    return window.posttransAdmin || {};
  }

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
    preview.textContent = "";
    if (url) {
      var img = document.createElement("img");
      img.src = url;
      img.alt = "";
      preview.appendChild(img);
    } else {
      var empty = document.createElement("div");
      empty.className = "posttrans-featured__empty";
      preview.appendChild(empty);
    }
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
    if (preview) {
      preview.textContent = "";
      var empty = document.createElement("div");
      empty.className = "posttrans-featured__empty";
      preview.appendChild(empty);
    }
    toggleLinks(box, false);
  });
})();
