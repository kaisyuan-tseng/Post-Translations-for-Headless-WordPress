/**
 * Post Translations — 文章列表「快速编辑」里的语言版本管理
 *
 * 三件事：
 *   1. 把模板插进 #inline-edit 的 .inline-edit-wrapper，这样每篇文章展开
 *      快速编辑时都会带上这一块。
 *   2. 打开某一行时渲染语言列表：上面是添加 / 编辑，下面一项一种语言。
 *   3. 语言操作先暂存，点原生「更新」时才随表单一起提交并写库；
 *      关闭 / 取消不保存，等于什么都没做。
 */
(function () {
  "use strict";

  var conf = window.posttransQuick || {};
  var state = conf.posts || {};
  var i18n = conf.i18n || {};

  /* 正在提交的语言操作，按文章 ID 记：原生成功回调可能已经把快速编辑行换掉 */
  var pending = {};

  function t(key, fallback) {
    return i18n[key] || fallback;
  }

  /** 快速编辑行的文章 ID */
  function postIdOf(box) {
    var row = box && box.closest("tr[id^='edit-']");
    return row ? row.id.replace("edit-", "") : "";
  }

  /** 语言代码 → 条目（名称从服务端给的原文/已添加/可添加清单里找） */
  function langItem(data, code, postId) {
    var label = code;
    [data.base || null].concat(data.added || [], data.available || []).forEach(function (item) {
      if (item && item.code === code) label = item.label;
    });

    return {
      code: code,
      label: label,
      url: "post.php?post=" + encodeURIComponent(postId || "") + "&action=edit&posttrans_lang=" + encodeURIComponent(code)
    };
  }

  /**
   * 服务端状态 + 暂存操作 → 面板上看到的状态。
   *
   * 未保存的增删与原文切换只在这里体现；点「更新」之后服务端按同一顺序落地。
   */
  function derive(data, staged, postId) {
    data = data || { added: [], available: [] };
    staged = staged || {};

    var remove = staged.remove || [];
    var add = staged.add || [];
    var oldBase = data.base || null;
    var base = oldBase;

    if (staged.base) base = langItem(data, staged.base, postId);

    var baseSet = !staged.unset && (!!data.base_set || !!staged.base);
    var added = [];

    (data.added || []).forEach(function (item) {
      if (remove.indexOf(item.code) === -1 && (!base || item.code !== base.code)) {
        added.push(item);
      }
    });

    /* 切换原文后，旧原文会变成译文 */
    if (base && oldBase && base.code !== oldBase.code && remove.indexOf(oldBase.code) === -1) {
      added.push(langItem(data, oldBase.code, postId));
    }

    add.forEach(function (code) {
      if (remove.indexOf(code) !== -1 || (base && code === base.code)) return;
      if (added.some(function (item) { return item.code === code; })) return;
      added.push(langItem(data, code, postId));
    });

    var taken = {};
    if (base) taken[base.code] = true;
    added.forEach(function (item) { taken[item.code] = true; });

    var available = [];
    (data.available || []).forEach(function (item) {
      if (!taken[item.code]) available.push(item);
    });

    /* 原文切换后，旧原文可能本来在可添加清单里；已添加语言也可能回到清单 */
    (data.added || []).forEach(function (item) {
      if (taken[item.code] || available.some(function (entry) { return entry.code === item.code; })) return;
      available.push({ code: item.code, label: item.label });
    });

    return { base: base, added: added, available: available, base_set: baseSet };
  }

  /** 暂存操作写入隐藏字段，随原生「更新」一起提交 */
  function setStaged(box, next) {
    var clean = {};
    Object.keys(next).forEach(function (key) {
      var value = next[key];
      if (Array.isArray(value) ? value.length : (value !== "" && value !== false && value != null)) {
        clean[key] = value;
      }
    });

    box._ptStaged = clean;

    var input = box.querySelector("[data-posttrans-quick-staged]");
    if (input) {
      input.value = Object.keys(clean).length ? JSON.stringify(clean) : "";
    }
  }

  /** 把模板插到「标签」列的右边，作为快速编辑的第四列 */
  function mount() {
    var tpl = document.getElementById("posttrans-quick-template");
    var row = document.getElementById("inline-edit");
    if (!tpl || !row || !tpl.content) return;

    var wrapper = row.querySelector(".inline-edit-wrapper");
    if (!wrapper || wrapper.querySelector(".posttrans-quick")) return;

    var tagColumn = wrapper.querySelector(".inline-edit-col-right");
    if (tagColumn) {
      wrapper.insertBefore(tpl.content.cloneNode(true), tagColumn.nextSibling);
      return;
    }

    /* 没有右侧字段列时（别的文章类型）退回提交按钮之前 */
    var submit = wrapper.querySelector(".submit.inline-edit-save");
    wrapper.insertBefore(tpl.content.cloneNode(true), submit || null);
  }

  /** 语言行：名称 + （原文标记），行尾图标由调用方追加 */
  function rowShell(label, isBase) {
    var row = document.createElement("div");
    row.className = "posttrans-quick__row";

    var wrap = document.createElement("span");
    wrap.className = "posttrans-quick__label";

    var name = document.createElement("span");
    name.className = "posttrans-quick__name";
    name.textContent = label;
    wrap.appendChild(name);

    if (isBase) {
      var tag = document.createElement("span");
      tag.className = "posttrans-quick__base-tag";
      tag.textContent = t("original", "原文");
      wrap.appendChild(tag);
    }

    row.appendChild(wrap);
    return row;
  }

  /** 行尾图标按钮（旗标 / 垃圾桶） */
  function iconAction(icon, label, destructive) {
    var btn = document.createElement("button");
    btn.type = "button";
    btn.className = "posttrans-quick__icon" + (destructive ? " is-destructive" : "");
    btn.setAttribute("aria-label", label);
    btn.title = label;

    var glyph = document.createElement("span");
    glyph.className = "dashicons dashicons-" + icon;
    glyph.setAttribute("aria-hidden", "true");
    btn.appendChild(glyph);

    return btn;
  }

  /** 铅笔：进整篇编辑页 */
  function editLink(url, label) {
    var link = document.createElement("a");
    link.className = "posttrans-quick__icon";
    link.href = url;
    link.setAttribute("aria-label", label);
    link.title = label;

    var glyph = document.createElement("span");
    glyph.className = "dashicons dashicons-edit";
    glyph.setAttribute("aria-hidden", "true");
    link.appendChild(glyph);

    return link;
  }

  /** 已暂存、还没保存：不能进编辑页，铅笔置灰 */
  function editPlaceholder() {
    var holder = document.createElement("span");
    holder.className = "posttrans-quick__icon is-disabled";
    holder.setAttribute("aria-hidden", "true");
    holder.title = t("stagedHint", "Language changes are applied when you click Update.");

    var glyph = document.createElement("span");
    glyph.className = "dashicons dashicons-edit";
    glyph.setAttribute("aria-hidden", "true");
    holder.appendChild(glyph);

    return holder;
  }

  /** 添加下拉：直接长在列表末尾，选中才成为一项 */
  function addSelect(view) {
    var wrap = document.createElement("div");
    wrap.className = "posttrans-quick__add-row";
    wrap.setAttribute("data-posttrans-quick-add-row", "1");

    var select = document.createElement("select");
    select.setAttribute("data-posttrans-quick-select", "1");
    select.setAttribute("aria-label", t("language", "Language"));

    var placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = t("placeholder", "Language...");
    placeholder.disabled = true;
    placeholder.selected = true;
    select.appendChild(placeholder);

    view.available.forEach(function (item) {
      var option = document.createElement("option");
      option.value = item.code;
      option.textContent = item.label;
      select.appendChild(option);
    });

    wrap.appendChild(select);
    return { wrap: wrap, select: select };
  }

  /** 按服务端状态 + 暂存操作重绘一块面板 */
  function render(box, data, staged) {
    if (!box) return;

    var postId = postIdOf(box);
    var current = staged || box._ptStaged || {};
    var hasStaged = Object.keys(current).length > 0;
    var view = derive(data, current, postId);
    var baseSet = !!view.base_set;
    var editMode = baseSet && !!box._ptEditMode;
    var adding = baseSet && !!box._ptAdding;

    if (!baseSet) {
      box._ptEditMode = false;
      box._ptAdding = false;
    }

    var list = box.querySelector("[data-posttrans-quick-list]");
    var ops = box.querySelector("[data-posttrans-quick-ops]");
    var addToggle = box.querySelector("[data-posttrans-quick-add-toggle]");
    var editModeBtn = box.querySelector("[data-posttrans-quick-edit-mode]");
    var hint = box.querySelector("[data-posttrans-quick-hint]");

    list.innerHTML = "";
    if (ops) ops.hidden = !baseSet;

    var focus = null;

    if (!baseSet) {
      /* 原文还没确立：列表里只放一个原文语言选择，选定后才能添加语言 */
      var setupWrap = document.createElement("div");
      setupWrap.className = "posttrans-quick__add-row";

      var setupSelect = document.createElement("select");
      setupSelect.setAttribute("data-posttrans-quick-base-set", "1");
      setupSelect.setAttribute("aria-label", t("originalLanguage", "Original language"));

      var setupPh = document.createElement("option");
      setupPh.value = "";
      setupPh.textContent = t("placeholder", "Language...");
      setupPh.disabled = true;
      setupPh.selected = true;
      setupSelect.appendChild(setupPh);

      var seen = {};
      [view.base || null].concat(view.available || []).forEach(function (item) {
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
      /* 原文行：铅笔进普通编辑；只剩原文时，编辑模式下可以删掉原文声明 */
      if (view.base) {
        var baseRow = rowShell(view.base.label, true);

        if (!editMode) {
          /* 有未保存的语言改动时留在本页：先把「更新」点掉，避免跳走丢改动 */
          baseRow.appendChild(hasStaged
            ? editPlaceholder()
            : editLink(
              "post.php?post=" + encodeURIComponent(postId) + "&action=edit",
              t("edit", "Edit") + " " + view.base.label
            ));
        } else if (!view.added.length) {
          var unset = iconAction("trash", t("delete", "Delete"), true);
          unset.setAttribute("data-posttrans-quick-unset-base", "1");
          baseRow.appendChild(unset);
        }

        list.appendChild(baseRow);
      }

      /* 译文行：铅笔常驻；编辑模式下换成设为原文 / 删除 */
      view.added.forEach(function (item) {
        var row = rowShell(item.label, false);
        var isNew = (current.add || []).indexOf(item.code) !== -1;

        if (!editMode) {
          row.appendChild(isNew || !item.url
            ? editPlaceholder()
            : editLink(item.url, t("edit", "Edit") + " " + item.label));
        } else {
          var setBase = iconAction("flag", t("setOriginal", "Set as original"), false);
          setBase.setAttribute("data-posttrans-quick-set-base", item.code);
          row.appendChild(setBase);

          var del = iconAction("trash", t("delete", "Delete"), true);
          del.setAttribute("data-posttrans-quick-delete", item.code);
          row.appendChild(del);
        }

        list.appendChild(row);
      });

      if (adding) {
        var built = addSelect(view);
        list.appendChild(built.wrap);
        focus = built.select;
      }
    }

    if (addToggle) addToggle.setAttribute("aria-expanded", adding ? "true" : "false");

    if (editModeBtn) {
      editModeBtn.textContent = editMode ? t("done", "Done") : t("edit", "Edit");
      editModeBtn.setAttribute("aria-pressed", editMode ? "true" : "false");
    }

    if (hint) {
      hint.textContent = baseSet
        ? t("stagedHint", "Language changes are applied when you click Update.")
        : t("needBase", "Set the original language first, then add other languages.");
    }

    if (focus) focus.focus();
  }

  /** 暂存一次语言操作并重绘；真正的写库发生在原生「更新」 */
  function stage(box, next) {
    if (!box) return;

    var error = box.querySelector("[data-posttrans-quick-error]");
    if (error) {
      error.hidden = true;
      error.textContent = "";
    }

    setStaged(box, next);
    render(box, state[postIdOf(box)], next);
  }

  /* 选原文只暂存声明；添加下拉选中即成为一项，空着不算数 */
  document.addEventListener("change", function (event) {
    var target = event.target;
    if (!target || !target.matches) return;

    var box = target.closest(".posttrans-quick");
    if (!box) return;

    if (target.matches("[data-posttrans-quick-base-set]")) {
      if (target.value) {
        var next = Object.assign({}, box._ptStaged || {});
        next.base = target.value;
        delete next.unset;
        stage(box, next);
      }
      return;
    }

    if (!target.matches("[data-posttrans-quick-select]") || !target.value) return;

    var addCode = target.value;
    var addNext = Object.assign({}, box._ptStaged || {});
    addNext.add = (addNext.add || []).filter(function (entry) { return entry !== addCode; });
    addNext.add.push(addCode);
    addNext.remove = (addNext.remove || []).filter(function (entry) { return entry !== addCode; });

    box._ptAdding = false;
    stage(box, addNext);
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
        if (!box) return;

        box._ptEditMode = false;
        box._ptAdding = false;
        setStaged(box, {});
        render(box, state[id], {});
      }, 0);
      return;
    }

    var box = target.closest(".posttrans-quick");

    /*
     * 添加下拉是一次性的：没选语言就点别处，直接收回，
     * 不在列表里留一条空白项。
     */
    var openBox = document.querySelector(".posttrans-quick");
    if (openBox && openBox._ptAdding) {
      var addRowEl = openBox.querySelector("[data-posttrans-quick-add-row]");
      var addToggleEl = openBox.querySelector("[data-posttrans-quick-add-toggle]");
      var inside = (addRowEl && addRowEl.contains(target)) || (addToggleEl && addToggleEl.contains(target));

      if (!inside) {
        openBox._ptAdding = false;
        render(openBox, state[postIdOf(openBox)], openBox._ptStaged);
      }
    }

    if (!box) return;

    var data = state[postIdOf(box)];
    var view = derive(data, box._ptStaged, postIdOf(box));

    /* 「添加」：在列表末尾放出下拉；再点一次收回 */
    if (target.closest("[data-posttrans-quick-add-toggle]")) {
      box._ptAdding = !box._ptAdding;
      render(box, data, box._ptStaged);
      return;
    }

    /* 「编辑 / 完成」：切换行尾操作（设为原文 / 删除） */
    if (target.closest("[data-posttrans-quick-edit-mode]")) {
      box._ptEditMode = !box._ptEditMode;
      box._ptAdding = false;
      render(box, data, box._ptStaged);
      return;
    }

    /* 设为原文：暂存切换，点「更新」后服务端互换内容 */
    var setBaseBtn = target.closest("[data-posttrans-quick-set-base]");
    if (setBaseBtn) {
      if (!view.base) return;

      var newCode = setBaseBtn.getAttribute("data-posttrans-quick-set-base");
      var newItem = null;
      (view.added || []).forEach(function (item) {
        if (item.code === newCode) newItem = item;
      });
      if (!newItem) return;

      var baseMessage = t(
        "confirmSwitchBase",
        "Switch the original language to %1$s? The current original (%2$s) will be saved as a translation, and the %1$s version will be moved into the post fields."
      ).split("%1$s").join(newItem.label).split("%2$s").join(view.base.label);

      if (!window.confirm(baseMessage)) return;

      var baseNext = Object.assign({}, box._ptStaged || {});
      baseNext.base = newCode;
      delete baseNext.unset;

      stage(box, baseNext);
      return;
    }

    /* 删除：暂存删除，点「更新」后清掉该语言的译文 */
    var deleteBtn = target.closest("[data-posttrans-quick-delete]");
    if (deleteBtn) {
      if (!data) return;

      var delCode = deleteBtn.getAttribute("data-posttrans-quick-delete");
      var delItem = null;
      (view.added || []).forEach(function (item) {
        if (item.code === delCode) delItem = item;
      });
      if (!delItem) return;

      /* 还没保存的新增没有内容可删，直接撤掉，不必确认 */
      var isNew = ((box._ptStaged || {}).add || []).indexOf(delCode) !== -1;

      if (!isNew) {
        var delMessage = t(
          "confirmRemoveLang",
          "Delete the %s translation? Its content will be deleted."
        ).split("%s").join(delItem.label);

        if (!window.confirm(delMessage)) return;
      }

      var delNext = Object.assign({}, box._ptStaged || {});
      if (isNew) {
        delNext.add = delNext.add.filter(function (entry) { return entry !== delCode; });
      } else {
        delNext.remove = (delNext.remove || []).filter(function (entry) { return entry !== delCode; });
        delNext.remove.push(delCode);
      }

      stage(box, delNext);
      return;
    }

    /* 删除原文设置：暂存，点「更新」后恢复为站点默认语言 */
    if (target.closest("[data-posttrans-quick-unset-base]")) {
      if (!view.base) return;

      var resetMessage = t("confirmUnsetBase", "Delete the original language setting and return to the default (no language match, output as-is)?");
      if (!window.confirm(resetMessage)) return;

      var resetNext = Object.assign({}, box._ptStaged || {});
      resetNext.unset = true;
      delete resetNext.base;

      box._ptEditMode = false;
      box._ptAdding = false;
      stage(box, resetNext);
    }
  });

  /* 添加下拉没选语言时，Esc 同样收回 */
  document.addEventListener("keydown", function (event) {
    if (event.key !== "Escape") return;

    var box = document.querySelector(".posttrans-quick");
    if (!box || !box._ptAdding) return;

    box._ptAdding = false;
    render(box, state[postIdOf(box)], box._ptStaged);
  });

  /*
   * 原生「更新」之后用提交时的暂存操作更新本地状态：
   * 列表页不再单独拉数据，下次打开同一行时看到的就是已保存的结果。
   */
  if (window.jQuery) {
    var $ = window.jQuery;

    $(document).on("ajaxSend", function (event, xhr, settings) {
      var payload = String((settings && settings.data) || "");
      if (payload.indexOf("action=inline-save") === -1) return;

      var match = /(?:^|&)post_ID=(\d+)/.exec(payload);
      var id = match ? match[1] : "";
      var row = id ? document.getElementById("edit-" + id) : null;
      var box = row && row.querySelector(".posttrans-quick");
      if (!box) return;

      var staged = Object.assign({}, box._ptStaged || {});
      pending[id] = staged;

      /*
       * 显式再补一次参数：不依赖隐藏字段是否被原生表单序列化命中。
       * 先去掉同名值，避免重复提交两份。
       */
      var json = Object.keys(staged).length ? JSON.stringify(staged) : "";
      var cleaned = payload.replace(/(^|&)posttrans_staged=[^&]*/g, "");
      if (json) {
        settings.data = cleaned + (cleaned ? "&" : "") + "posttrans_staged=" + encodeURIComponent(json);
      } else if (cleaned !== payload) {
        settings.data = cleaned;
      }
    });

    $(document).on("ajaxSuccess", function (event, xhr, settings) {
      var payload = String((settings && settings.data) || "");
      if (payload.indexOf("action=inline-save") === -1) return;

      var match = /(?:^|&)post_ID=(\d+)/.exec(payload);
      var id = match ? match[1] : "";
      if (!Object.prototype.hasOwnProperty.call(pending, id)) return;

      var staged = pending[id];
      delete pending[id];

      var next = derive(state[id], staged, id);
      state[id] = next;

      /* 行通常已被原生回调替换；还在的话顺手清掉暂存 */
      var row = document.getElementById("edit-" + id);
      var box = row && row.querySelector(".posttrans-quick");
      if (box) setStaged(box, {});
    });

    $(document).on("ajaxError", function (event, xhr, settings) {
      var payload = String((settings && settings.data) || "");
      if (payload.indexOf("action=inline-save") === -1) return;

      var match = /(?:^|&)post_ID=(\d+)/.exec(payload);
      var id = match ? match[1] : "";
      delete pending[id];
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", mount);
  } else {
    mount();
  }
})();
