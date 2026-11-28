/**
 * Post Translations — 文章列表「快速编辑」里的语言版本管理
 *
 * 三件事：
 *   1. 把模板插进 #inline-edit 的 .inline-edit-wrapper，这样每篇文章展开
 *      快速编辑时都会带上这一块。
 *   2. 打开某一行时，按该篇的状态渲染「原文 + 已添加的译文」标签。
 *   3. 添加直接走 AJAX；每个译文标签带一个铅笔按钮，点开后才出现
 *      「设为原文 / 删除」，避免在列表里直接暴露破坏性操作。
 */
(function () {
  "use strict";

  var conf = window.posttransQuick || {};
  var state = conf.posts || {};
  var i18n = conf.i18n || {};

  function t(key, fallback) {
    return i18n[key] || fallback;
  }

  /** 快速编辑行的文章 ID */
  function postIdOf(box) {
    var row = box && box.closest("tr[id^='edit-']");
    return row ? row.id.replace("edit-", "") : "";
  }

  /** 把模板插到快速编辑行的字段区里（提交按钮之前） */
  function mount() {
    var tpl = document.getElementById("posttrans-quick-template");
    var row = document.getElementById("inline-edit");
    if (!tpl || !row || !tpl.content) return;

    var wrapper = row.querySelector(".inline-edit-wrapper");
    if (!wrapper || wrapper.querySelector(".posttrans-quick")) return;

    var submit = wrapper.querySelector(".submit.inline-edit-save");
    wrapper.insertBefore(tpl.content.cloneNode(true), submit || null);
  }

  /** 按服务端返回的数据重绘一块面板 */
  function render(box, data) {
    if (!box) return;

    data = data || { added: [], available: [] };

    var list = box.querySelector("[data-posttrans-quick-list]");
    var select = box.querySelector("[data-posttrans-quick-select]");
    var addBtn = box.querySelector("[data-posttrans-quick-add]");
    var addRow = box.querySelector("[data-posttrans-quick-add-row]");
    var editModeBtn = box.querySelector("[data-posttrans-quick-edit-mode]");
    var hint = box.querySelector("[data-posttrans-quick-hint]");
    var actions = box.querySelector("[data-posttrans-quick-actions]");

    /* 原文未确立时，先只能选原文，不能添加其它语言 */
    var baseSet = !!data.base_set;

    /* 「编辑」按钮打开后才显示标签后面的铅笔 */
    var editMode = baseSet && !!box._ptEditMode;

    /* 当前用铅笔点开的译文或原文；数据里没有了就自动收起 */
    var active = editMode ? (box._ptActive || "") : "";
    var activeItem = null;
    var activeBase = editMode && !(data.added || []).length && active === "@base" ? data.base : null;
    (data.added || []).forEach(function (item) {
      if (item.code === active) activeItem = item;
    });
    if (!activeItem && !activeBase) {
      active = "";
      box._ptActive = "";
    }

    list.innerHTML = "";

    if (!baseSet) {
      /* 原文还没确立：只显示一个原文语言选择，选定后才能添加语言 */
      var setupWrap = document.createElement("span");
      setupWrap.className = "posttrans-quick__lang-item";

      var setupSelect = document.createElement("select");
      setupSelect.className = "posttrans-quick__base-setup";
      setupSelect.setAttribute("data-posttrans-quick-base-set", "1");
      setupSelect.setAttribute("aria-label", t("originalLanguage", "Original language"));

      var setupPh = document.createElement("option");
      setupPh.value = "";
      setupPh.textContent = t("placeholder", "Language...");
      setupPh.disabled = true;
      setupPh.selected = true;
      setupSelect.appendChild(setupPh);

      var seen = {};
      [data.base || null].concat(data.added || [], data.available || []).forEach(function (item) {
        if (!item || seen[item.code]) return;
        seen[item.code] = true;
        var option = document.createElement("option");
        option.value = item.code;
        option.textContent = item.label;
        setupSelect.appendChild(option);
      });

      setupWrap.appendChild(setupSelect);
      list.appendChild(setupWrap);
    } else {
      /* 原文标签：蓝色实心，永远排在第一个；只有它一个时也能编辑并恢复默认 */
      if (data.base) {
        var baseTab = document.createElement("span");
        baseTab.className = "posttrans-quick__lang-tab is-base";
        baseTab.textContent = data.base.label;
        baseTab.title = t("original", "原文");

        if (editMode && !data.added.length) {
          var baseWrap = document.createElement("span");
          baseWrap.className = "posttrans-quick__lang-item is-editing";

          var baseEdit = document.createElement("button");
          baseEdit.type = "button";
          baseEdit.className = "posttrans-quick__lang-edit";
          baseEdit.setAttribute("data-posttrans-quick-edit-base", "1");
          baseEdit.setAttribute("aria-label", t("edit", "Edit") + " " + data.base.label);

          var basePencil = document.createElement("span");
          basePencil.className = "dashicons dashicons-edit";
          basePencil.setAttribute("aria-hidden", "true");
          baseEdit.appendChild(basePencil);

          baseWrap.appendChild(baseTab);
          baseWrap.appendChild(baseEdit);
          list.appendChild(baseWrap);
        } else {
          list.appendChild(baseTab);
        }
      }

      /* 译文标签：标签本身进整篇编辑页，铅笔展开「设为原文 / 删除」 */
      data.added.forEach(function (item) {
        var wrap = document.createElement("span");
        wrap.className = "posttrans-quick__lang-item" + (editMode ? " is-editing" : "");

        var tab = document.createElement("a");
        tab.className = "posttrans-quick__lang-tab";
        tab.href = item.url;

        var dot = document.createElement("span");
        dot.className = "posttrans-dot " + (item.has ? "is-ok" : "is-none");
        dot.title = item.has ? t("has", "Has content") : t("empty", "Not translated");
        dot.setAttribute("aria-hidden", "true");

        var tabName = document.createElement("span");
        tabName.textContent = item.label;

        tab.appendChild(dot);
        tab.appendChild(tabName);

        if (editMode) {
          var editBtn = document.createElement("button");
          editBtn.type = "button";
          editBtn.className = "posttrans-quick__lang-edit";
          editBtn.setAttribute("data-posttrans-quick-edit", item.code);
          editBtn.setAttribute("aria-label", t("edit", "Edit") + " " + item.label);

          var pencil = document.createElement("span");
          pencil.className = "dashicons dashicons-edit";
          pencil.setAttribute("aria-hidden", "true");
          editBtn.appendChild(pencil);

          wrap.appendChild(tab);
          wrap.appendChild(editBtn);
        } else {
          wrap.appendChild(tab);
        }

        list.appendChild(wrap);
      });
    }

    addRow.hidden = !baseSet;

    /* 操作行：只有点了铅笔才出现 */
    actions.innerHTML = "";
    actions.hidden = !(activeItem || activeBase);
    if (activeItem) {
      var actionsLang = document.createElement("span");
      actionsLang.className = "posttrans-quick__actions-lang";
      actionsLang.textContent = activeItem.label;

      var setBase = document.createElement("button");
      setBase.type = "button";
      setBase.className = "button button-small";
      setBase.setAttribute("data-posttrans-quick-set-base", activeItem.code);
      setBase.textContent = t("setOriginal", "Set as original");

      var del = document.createElement("button");
      del.type = "button";
      del.className = "button button-small posttrans-quick__delete";
      del.setAttribute("data-posttrans-quick-delete", activeItem.code);
      del.textContent = t("delete", "Delete");

      var cancel = document.createElement("button");
      cancel.type = "button";
      cancel.className = "button button-link";
      cancel.setAttribute("data-posttrans-quick-actions-cancel", "1");
      cancel.textContent = t("cancel", "Cancel");

      actions.appendChild(actionsLang);
      actions.appendChild(setBase);
      actions.appendChild(del);
      actions.appendChild(cancel);
    } else if (activeBase) {
      var baseActionsLang = document.createElement("span");
      baseActionsLang.className = "posttrans-quick__actions-lang";
      baseActionsLang.textContent = activeBase.label;

      var unsetBase = document.createElement("button");
      unsetBase.type = "button";
      unsetBase.className = "button button-small posttrans-quick__delete";
      unsetBase.setAttribute("data-posttrans-quick-unset-base", "1");
      unsetBase.textContent = t("delete", "Delete");

      var baseCancel = document.createElement("button");
      baseCancel.type = "button";
      baseCancel.className = "button button-link";
      baseCancel.setAttribute("data-posttrans-quick-actions-cancel", "1");
      baseCancel.textContent = t("cancel", "Cancel");

      actions.appendChild(baseActionsLang);
      actions.appendChild(unsetBase);
      actions.appendChild(baseCancel);
    }

    select.innerHTML = "";

    /* 占位选项：不选真实语言就不允许点「添加」 */
    var placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = t("placeholder", "Language...");
    placeholder.disabled = true;
    placeholder.selected = true;
    select.appendChild(placeholder);

    data.available.forEach(function (item) {
      var option = document.createElement("option");
      option.value = item.code;
      option.textContent = item.label;
      select.appendChild(option);
    });

    if (hint) {
      hint.textContent = baseSet
        ? t("editHint", "Click a language to edit that version.")
        : t("needBase", "Set the original language first, then add other languages.");
    }

    if (editModeBtn) {
      editModeBtn.textContent = editMode ? t("done", "Done") : t("edit", "Edit");
      editModeBtn.setAttribute("aria-pressed", editMode ? "true" : "false");
    }

    addBtn.disabled = !select.value;
  }

  /** 添加 / 删除 / 切换原文；删除会删掉该语言的译文 meta */
  function request(box, op, lang, onError) {
    var row = box && box.closest("tr[id^='edit-']");
    if (!row || !conf.ajaxUrl) return;

    var postId = row.id.replace("edit-", "");
    var error = box.querySelector("[data-posttrans-quick-error]");

    if (error) {
      error.hidden = true;
      error.textContent = "";
    }
    box.classList.add("is-busy");

    var body = new URLSearchParams();
    body.append("action", "posttrans_quick_langs");
    body.append("nonce", conf.nonce || "");
    body.append("post_id", postId);
    body.append("op", op);
    body.append("lang", lang);

    fetch(conf.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    })
      .then(function (response) {
        return response.json();
      })
      .then(function (result) {
        if (!result || !result.success) {
          var message = result && result.data && result.data.message;
          throw new Error(message || t("failed", "Could not save. Please try again."));
        }
        state[postId] = result.data;

        if (op === "set_base") {
          /* 原文切换会改文章原生字段：同步快速编辑里的标题与列表行标题 */
          var editRow = box.closest("tr[id^='edit-']");
          var titleInput = editRow ? editRow.querySelector('input[name="post_title"]') : null;
          if (titleInput) titleInput.value = result.data.post_title || "";

          var titleLink = document.querySelector("#post-" + postId + " .row-title");
          if (titleLink) titleLink.textContent = result.data.post_title || t("noTitle", "(no title)");

          render(box, result.data);
          return;
        }

        render(box, result.data);
      })
      .catch(function (err) {
        if (error) {
          error.hidden = false;
          error.textContent = err && err.message ? err.message : t("failed", "Could not save. Please try again.");
        }
        if (typeof onError === "function") onError();
      })
      .finally(function () {
        box.classList.remove("is-busy");
      });
  }

  /* 选好下拉项后才允许点「添加」；先选原文时直接保存 */
  document.addEventListener("change", function (event) {
    var target = event.target;
    if (!target || !target.matches) return;

    var box = target.closest(".posttrans-quick");
    if (!box) return;

    if (target.matches("[data-posttrans-quick-base-set]")) {
      if (target.value) request(box, "set_base", target.value);
      return;
    }

    if (!target.matches("[data-posttrans-quick-select]")) return;

    var addBtn = box.querySelector("[data-posttrans-quick-add]");
    if (addBtn) addBtn.disabled = !target.value;
  });

  document.addEventListener("click", function (event) {
    var target = event.target;
    if (!target || !target.closest) return;

    /* 打开快速编辑：等核心克隆出 #edit-<id> 之后再填内容 */
    var edit = target.closest(".editinline");
    if (edit) {
      var tr = edit.closest("tr");
      var id = tr && /^post-\d+$/.test(tr.id) ? tr.id.slice(5) : "";
      if (!id) return;
      setTimeout(function () {
        var row = document.getElementById("edit-" + id);
        var box = row && row.querySelector(".posttrans-quick");
        if (box) render(box, state[id]);
      }, 0);
      return;
    }

    var box = target.closest(".posttrans-quick");
    if (!box) return;

    var data = state[postIdOf(box)];

    /* 「编辑」：切换铅笔按钮的显示，关闭时同时收起操作行 */
    if (target.closest("[data-posttrans-quick-edit-mode]")) {
      box._ptEditMode = !box._ptEditMode;
      box._ptActive = "";
      render(box, data);
      return;
    }

    /* 只有原文一个标签时的铅笔：展开 / 收起「恢复默认」操作 */
    if (target.closest("[data-posttrans-quick-edit-base]")) {
      box._ptActive = box._ptActive === "@base" ? "" : "@base";
      render(box, data);
      return;
    }

    /* 铅笔：展开 / 收起这个译文的操作行 */
    var pencilBtn = target.closest("[data-posttrans-quick-edit]");
    if (pencilBtn) {
      var code = pencilBtn.getAttribute("data-posttrans-quick-edit");
      box._ptActive = box._ptActive === code ? "" : code;
      render(box, data);
      return;
    }

    if (target.closest("[data-posttrans-quick-actions-cancel]")) {
      box._ptActive = "";
      render(box, data);
      return;
    }

    /* 设为原文：与侧栏同一套确认和内容交换 */
    var setBaseBtn = target.closest("[data-posttrans-quick-set-base]");
    if (setBaseBtn) {
      if (!data || !data.base) return;

      var newCode = setBaseBtn.getAttribute("data-posttrans-quick-set-base");
      var newItem = null;
      (data.added || []).forEach(function (item) {
        if (item.code === newCode) newItem = item;
      });
      if (!newItem) return;

      var baseMessage = t(
        "confirmSwitchBase",
        "Switch the original language to %1$s? The current original (%2$s) will be saved as a translation, and the %1$s version will be moved into the post fields."
      ).split("%1$s").join(newItem.label).split("%2$s").join(data.base.label);

      if (!window.confirm(baseMessage)) return;
      request(box, "set_base", newCode);
      return;
    }

    /* 删除：确认后删掉这个语言的译文内容 */
    var deleteBtn = target.closest("[data-posttrans-quick-delete]");
    if (deleteBtn) {
      if (!data) return;

      var delCode = deleteBtn.getAttribute("data-posttrans-quick-delete");
      var delItem = null;
      (data.added || []).forEach(function (item) {
        if (item.code === delCode) delItem = item;
      });
      if (!delItem) return;

      var delMessage = t(
        "confirmRemoveLang",
        "Delete the %s translation? Its content will be deleted."
      ).split("%s").join(delItem.label);

      if (!window.confirm(delMessage)) return;
      request(box, "remove", delCode);
      return;
    }

    /* 删除原文设置：恢复为站点默认语言 */
    if (target.closest("[data-posttrans-quick-unset-base]")) {
      if (!data || !data.base) return;

      var resetMessage = t("confirmUnsetBase", "Delete the original language setting and return to the default (no language match, output as-is)?");
      if (!window.confirm(resetMessage)) return;

      box._ptEditMode = false;
      request(box, "unset_base", data.base.code);
      return;
    }

    /* 添加 */
    var add = target.closest("[data-posttrans-quick-add]");
    if (add) {
      var select = box.querySelector("[data-posttrans-quick-select]");
      if (select && select.value) request(box, "add", select.value);
    }
  });

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", mount);
  } else {
    mount();
  }
})();
