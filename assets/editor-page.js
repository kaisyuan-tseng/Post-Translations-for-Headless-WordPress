/**
 * Post Translations — 单语言整篇编辑页的交互脚本
 *
 * 从 post-translations.php 内联脚本外置而来（WPCS：不内联 <script>）。
 * 三件事：
 *   1. 所有文本编辑栏的实时字符计数（含 TinyMCE 内容）。
 *   2. 标题占位标签：聚焦即隐藏，失焦且为空才出现（核心 post.js 同款行为）。
 *   3. 提交前把可视化编辑器的内容同步回 textarea。
 *
 * 文案走 wp.i18n（依赖 wp-i18n，翻译由 wp_set_script_translations 提供）。
 */
(function () {
  "use strict";

  var __ = window.wp && wp.i18n && wp.i18n.__;
  var sprintf = window.wp && wp.i18n && wp.i18n.sprintf;

  function countLabel(n) {
    var template = n === 1 ? __("%s character", "post-translations") : __("%s characters", "post-translations");
    return sprintf(template, n);
  }

  function refresh(box) {
    var field = document.getElementById(box.getAttribute("data-for"));
    if (!field) return;
    var n = (field.value || "").trim().length;
    var min = parseInt(box.getAttribute("data-min"), 10) || 0;
    var max = parseInt(box.getAttribute("data-max"), 10) || 0;
    box.textContent = countLabel(n);
    box.className = "posttrans-ed__count";
    if (max && n > max) box.className += " is-long";
    else if (min && n < min) box.className += " is-short";
    else if (n > 0) box.className += " is-ok";
  }

  Array.prototype.forEach.call(document.querySelectorAll(".posttrans-ed__count"), function (box) {
    var field = document.getElementById(box.getAttribute("data-for"));
    if (!field) return;
    field.addEventListener("input", function () { refresh(box); });
    /* 可视化编辑器的内容不触发 textarea 的 input 事件，编辑器就绪后单独绑定 */
    (function bindEditor(tries) {
      var ed = window.tinymce && window.tinymce.get && window.tinymce.get(field.id);
      if (ed) {
        ed.on("change keyup SetContent undo redo", function () { ed.save(); refresh(box); });
        refresh(box);
        return;
      }
      if (tries > 0) setTimeout(function () { bindEditor(tries - 1); }, 300);
    })(10);
    refresh(box);
  });

  /* 标题占位标签 */
  (function () {
    var title = document.getElementById("posttrans_title");
    var prompt = document.getElementById("posttrans_title-prompt");
    if (!title || !prompt) return;
    function update() { prompt.style.display = title.value ? "none" : ""; }
    title.addEventListener("focus", function () { prompt.style.display = "none"; });
    title.addEventListener("blur", update);
    title.addEventListener("input", update);
    update();
  })();

  /* 提交前把可视化编辑器的内容同步回 textarea */
  document.addEventListener("submit", function () {
    if (window.tinymce && typeof window.tinymce.triggerSave === "function") window.tinymce.triggerSave();
  }, true);
})();
