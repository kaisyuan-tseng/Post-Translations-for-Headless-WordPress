/**
 * Post Translations — 区块编辑器侧边栏面板 + 译文编辑模式标识
 *
 * 译文模式（?posttrans_lang=xx）下，编辑器里的一切都在编辑该语言的译文，
 * 原文一个字都不动。这个前提必须随时可见，所以用一条常驻模式条标出来：
 * 语言标签 + 语言名 + 「只写这一语言」+ 回原文。
 *
 * 与列表快速编辑共用同一套语言版本逻辑：
 *   - 侧栏列表一项一种语言；铅笔进整篇编辑页，编辑模式显示设为原文/删除。
 *   - 添加从操作区的下拉开始，选中才成为一项。
 *   - 添加 / 删除 / 切换原文：先暂存，随原生「保存」一起提交。
 *
 * 数据：
 *   - 译文 GET/POST /wp-json/post-translations/v1/posts/{id}/translations
 *   - 暂存操作放在 posttrans_staged meta，服务端在保存成功后应用
 */
(function () {
  "use strict";

  var wp = window.wp;
  if (!wp || !wp.plugins || !wp.element) return;

  var el = wp.element.createElement;
  var Fragment = wp.element.Fragment;
  var useState = wp.element.useState;
  var useEffect = wp.element.useEffect;
  var useRef = wp.element.useRef;

  var registerPlugin = wp.plugins.registerPlugin;
  var Panel = wp.editor && wp.editor.PluginDocumentSettingPanel;
  if (!Panel) return;

  var c = wp.components;
  var Button = c.Button;
  var Modal = c.Modal;
  var TextControl = c.TextControl;
  var TextareaControl = c.TextareaControl;
  var SelectControl = c.SelectControl;
  var Spinner = c.Spinner;
  /* Flex 是较新的组件；缺了就退回普通 div，面板不至于整块挂掉 */
  var Flex = c.Flex || "div";

  /* 原生媒体选择器（区块编辑器环境里才有；缺了就只显示当前封面不带换图入口） */
  var blockEditor = wp.blockEditor || wp.editor || {};
  var MediaUpload = blockEditor.MediaUpload || null;
  var MediaUploadCheck = blockEditor.MediaUploadCheck || null;

  var apiFetch = wp.apiFetch;
  var select = wp.data.select;
  var dispatch = wp.data.dispatch;

  var __ = wp.i18n.__;
  var sprintf = wp.i18n.sprintf;

  var CONF = window.posttransEditor || {};
  var QUICK = CONF.quick || { added: [], available: [] };

  var EDIT_LANG = CONF.editLang || "";
  var EDIT_LABEL = CONF.editLabel || EDIT_LANG;
  var POST_TITLE = CONF.postTitle || "";

  /* 语言名来自站点的 posttrans_languages 过滤器：写进 HTML 前一律转义 */
  function escHtml(value) {
    return String(value == null ? "" : value).replace(/[&<>"']/g, function (ch) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[ch];
    });
  }

  /*
   * 译文编辑模式：给所有 wp/v2 请求带上语言头。
   * 服务端据此把译文内容当作文章字段返回，并在保存时写回译文 meta。
   */
  if (EDIT_LANG) {
    apiFetch.use(function (options, next) {
      var path = options.path || "";
      if (path.indexOf("/wp/v2/") === 0) {
        options.headers = Object.assign({}, options.headers, {
          "X-Posttrans-Lang": EDIT_LANG
        });
      }
      return next(options);
    });
  }

  /*
   * 地址栏里的 posttrans_lang 是「正在编辑哪种语言」的凭据。
   *
   * 核心的 <BrowserURL> 组件会在挂载时用 replaceState 把地址改写成
   * post.php?post=ID&action=edit —— 顺手把我们的参数丢掉，刷新一次就会
   * 悄悄退回原文模式（内容变了，标识也没了）。这里把 replaceState 包一层：
   * 本页任何改写地址的调用都补回参数。
   */
  function keepLangInUrl(lang) {
    if (!lang || !window.history || !window.history.replaceState) return;

    var nativeReplace = window.history.replaceState;
    if (nativeReplace.posttransPatched) return;

    var patched = function (state, title, url) {
      if (url != null) {
        var raw = String(url);
        var hash = "";
        var hashAt = raw.indexOf("#");
        if (hashAt > -1) {
          hash = raw.slice(hashAt);
          raw = raw.slice(0, hashAt);
        }
        if (raw.indexOf("posttrans_lang=") === -1) {
          raw += (raw.indexOf("?") === -1 ? "?" : "&") + "posttrans_lang=" + encodeURIComponent(lang);
        }
        url = raw + hash;
      }
      return nativeReplace.call(window.history, state, title, url);
    };
    patched.posttransPatched = true;
    window.history.replaceState = patched;

    /* 首次进入时核心可能已经写过了：补一次，保证刷新/收藏仍是译文模式 */
    var current = new URL(window.location.href);
    if (current.searchParams.get("posttrans_lang") !== lang) {
      current.searchParams.set("posttrans_lang", lang);
      nativeReplace.call(window.history, {}, "", current.toString());
    }
  }

  /**
   * 编辑器顶部的译文模式标识。
   *
   * 只用 core/notices 一个通道（通知区是编辑器里唯一常驻在画布上方的位置），
   * 但内容与样式都按「模式条」做：语言标签 + 语言名 + 一句「只写这一语言」，
   * 右侧是回原文的出口。通知内容走 __unstableHTML，值全部经过 escHtml()。
   */
  function showModeNotice() {
    var notices = dispatch("core/notices");
    if (!notices || !notices.createNotice) return;

    /* 地址里点了某语言、这一篇却没有添加：不能谎称在编辑译文 */
    if (!EDIT_LANG) {
      if (CONF.missingLang) {
        notices.createNotice(
          "warning",
          sprintf(
            __("The %s version has not been added to this post, so the original is shown instead.", "post-translations"),
            CONF.missingLabel || CONF.missingLang
          ),
          {
            id: "posttrans-missing-lang",
            isDismissible: true,
            actions: CONF.originalUrl
              ? [{ label: __("Back to original", "post-translations"), url: CONF.originalUrl }]
              : []
          }
        );
      }
      return;
    }

    /* 哪一篇的语言版本：标题太长时由 CSS 截断，悬停仍能看到全名 */
    var post = POST_TITLE
      ? '<span class="posttrans-mode__post" title="' + escHtml(POST_TITLE) + '">' +
          escHtml(sprintf(__("Post: %s", "post-translations"), POST_TITLE)) +
        "</span>"
      : "";

    var content = '<span class="posttrans-mode">' +
      '<span class="posttrans-mode__icon dashicons dashicons-translation" aria-hidden="true"></span>' +
      '<span class="posttrans-mode__tag">' + escHtml(__("Language version", "post-translations")) + "</span>" +
      '<strong class="posttrans-mode__lang">' + escHtml(EDIT_LABEL) + "</strong>" +
      post +
      "</span>";

    notices.createNotice("info", content, {
      id: "posttrans-editing-lang",
      isDismissible: false,
      __unstableHTML: true,
      actions: CONF.originalUrl
        ? [{ label: __("Back to original", "post-translations"), url: CONF.originalUrl }]
        : []
    });
  }

  /** 走专用端点读写译文；nonce 交给 wp-api-fetch 的中间件（过期会自动续期） */
  function request(data) {
    return apiFetch({
      url: CONF.root + "posts/" + select("core/editor").getCurrentPostId() + "/translations",
      method: data ? "POST" : "GET",
      data: data
    });
  }

  function notify(message, status) {
    var notices = dispatch("core/notices");
    if (notices && notices.createNotice) {
      notices.createNotice(status || "success", message, { type: "snackbar" });
    }
  }

  /** 当前原文的特色图像地址（译文未设封面时用作预览回退） */
  function baseFeaturedUrl() {
    var id = select("core/editor").getEditedPostAttribute("featured_media");
    if (!id) return "";
    var getMedia = wp.data.select("core").getMedia;
    if (!getMedia) return "";
    var media = getMedia(id, { context: "view" });
    return (media && media.source_url) || "";
  }

  /** 读取文章 meta 里暂存的语言操作（随原生保存提交） */
  function readStaged() {
    var meta = select("core/editor").getEditedPostAttribute("meta") || {};
    try {
      var parsed = JSON.parse(meta.posttrans_staged || "{}");
      return parsed && typeof parsed === "object" ? parsed : {};
    } catch (e) {
      return {};
    }
  }

  /** 语言代码 → 面板条目（名称来自站点声明的语言清单） */
  function langItem(code, url) {
    var label = code;
    (CONF.langs || []).forEach(function (item) {
      if (item.code === code) label = item.label;
    });

    return { code: code, label: label, url: url || "" };
  }

  /** 译文模式的编辑器地址 */
  function blockEditorUrl(postId, code) {
    if (!postId) return "";
    return "post.php?post=" + encodeURIComponent(postId) + "&action=edit&posttrans_lang=" + encodeURIComponent(code);
  }

  /**
   * 服务端状态 + 暂存操作 → 面板上看到的状态。
   *
   * 暂存操作还没落库，但界面要立刻反映出来：原文、已添加语言、可添加语言
   * 都在这里合成，保存成功后服务端状态会再读一次。
   */
  function deriveQuick(source, staged, postId) {
    source = source || {};
    staged = staged || {};

    var remove = staged.remove || [];
    var add = staged.add || [];
    var oldBase = source.base || null;
    var base = oldBase;

    if (staged.base) {
      base = langItem(staged.base, "");
    }

    var baseSet = !staged.unset && (!!source.base_set || !!staged.base);

    var added = [];
    (source.added || []).forEach(function (item) {
      if (remove.indexOf(item.code) === -1 && (!base || item.code !== base.code)) {
        added.push(item);
      }
    });

    /* 切换原文后，旧原文会变成译文 */
    if (base && oldBase && base.code !== oldBase.code && remove.indexOf(oldBase.code) === -1) {
      added.push(langItem(oldBase.code, blockEditorUrl(postId, oldBase.code)));
    }

    add.forEach(function (code) {
      if (remove.indexOf(code) !== -1 || (base && code === base.code)) return;

      var exists = added.some(function (item) { return item.code === code; });
      if (exists) return;

      added.push(langItem(code, blockEditorUrl(postId, code)));
    });

    var taken = {};
    if (base) taken[base.code] = true;
    added.forEach(function (item) { taken[item.code] = true; });

    var available = [];
    (CONF.langs || []).forEach(function (item) {
      if (!taken[item.code]) available.push(item);
    });

    return { base: base, added: added, available: available, base_set: baseSet };
  }

  /** 译文封面：原生 MediaUpload + 预览 + 移除 */
  function FeaturedPicker(props) {
    var s1 = useState(props.initialId || 0);
    var featId = s1[0], setFeatId = s1[1];
    var s2 = useState(props.initialUrl || "");
    var featUrl = s2[0], setFeatUrl = s2[1];

    /* 每次渲染把最新值交给父级，随保存一起提交 */
    useEffect(function () { props.onChange(featId); });

    var preview = featUrl || props.fallbackUrl || "";

    if (!MediaUpload) {
      return preview ? el("img", {
        src: preview,
        alt: "",
        style: { maxWidth: "100%", height: "auto", display: "block", marginBottom: "8px" }
      }) : null;
    }

    return el(MediaUploadCheck, null,
      el("div", { style: { marginTop: "8px" } },
        el("p", { style: { margin: "0 0 6px", fontWeight: "600", fontSize: "12px" } },
          __("Featured image", "post-translations")),
        preview ? el("img", {
          src: preview,
          alt: "",
          style: { maxWidth: "100%", height: "auto", display: "block", marginBottom: "8px" }
        }) : null,
        el(Flex, { gap: 2 },
          el(MediaUpload, {
            onSelect: function (att) {
              setFeatId(att.id);
              var size = att.sizes && (att.sizes.medium || att.sizes.thumbnail);
              setFeatUrl(size ? size.url : att.url);
            },
            allowedTypes: ["image"],
            value: featId || undefined,
            render: function (media) {
              return el(Button, {
                variant: "secondary",
                onClick: media.open
              }, featId ? __("Replace image", "post-translations") : __("Set featured image", "post-translations"));
            }
          }),
          featId ? el(Button, {
            variant: "link",
            isDestructive: true,
            onClick: function () { setFeatId(0); setFeatUrl(""); }
          }, __("Remove featured image", "post-translations")) : null
        ),
        el("p", { style: { margin: "6px 0 0", color: "#787c82", fontSize: "11.5px" } },
          __("Leave empty to use the original featured image.", "post-translations"))
      )
    );
  }

  /** 弹窗里的字符计数行 */
  function CharCount(props) {
    var n = (props.value || "").length;
    return el("p", { style: { margin: "4px 0 0", color: "#787c82", fontSize: "11.5px" } },
      sprintf(__("%s characters", "post-translations"), n));
  }

  /** 编辑弹窗 */
  function EditModal(props) {
    var lang = props.lang;
    var initial = props.initial || {};
    var s1 = useState(initial.title || "");
    var title = s1[0], setTitle = s1[1];
    var s2 = useState(initial.excerpt || "");
    var excerpt = s2[0], setExcerpt = s2[1];
    var s3 = useState(initial.body || "");
    var body = s3[0], setBody = s3[1];
    var s4 = useState(false);
    var saving = s4[0], setSaving = s4[1];
    var s5 = useState(null);
    var error = s5[0], setError = s5[1];
    var s6 = useState(initial.featured_image || 0);
    var featId = s6[0], setFeatId = s6[1];

    function submit() {
      setSaving(true);
      setError(null);
      var payload = {};
      payload[lang.code] = { title: title, excerpt: excerpt, body: body, featured_image: featId };
      request(payload)
        .then(function (res) {
          setSaving(false);
          props.onSaved(res || {});
          notify(sprintf(__("%s translation saved.", "post-translations"), lang.label));
        })
        .catch(function (e) {
          setSaving(false);
          setError((e && e.message) || __("Could not save the translation.", "post-translations"));
        });
    }

    return el(Modal, {
      title: sprintf(__("Edit %s translation", "post-translations"), lang.label),
      onRequestClose: props.onClose,
      size: "large",
      style: { maxWidth: "820px", width: "92vw" },
      footer: el(Fragment, null,
        el(Button, { variant: "tertiary", onClick: props.onClose, disabled: saving }, __("Cancel", "post-translations")),
        el(Button, { variant: "primary", onClick: submit, isBusy: saving, disabled: saving },
          saving ? __("Saving…", "post-translations") : __("Save translation", "post-translations")),
        el(Button, {
          variant: "link",
          isDestructive: true,
          disabled: saving,
          onClick: function () { setTitle(""); setExcerpt(""); setBody(""); }
        }, __("Clear", "post-translations"))
      )
    },
      error ? el("div", {
        style: { marginBottom: "12px", padding: "8px 12px", borderLeft: "4px solid #d63638", background: "#fcf0f1", fontSize: "13px" }
      }, error) : null,
      el("p", { style: { marginTop: 0, color: "#50575e", fontSize: "12px" } },
        sprintf(
          __("This %s version shares the same URL as the original — only the language prefix differs. Empty fields fall back to the original on the front end. HTML is allowed in the body.", "post-translations"),
          lang.label
        )),
      el(TextControl, {
        label: __("Title", "post-translations"),
        value: title,
        onChange: setTitle,
        placeholder: __("Leave empty to use the original title", "post-translations"),
        __nextHasNoMarginBottom: true
      }),
      el(CharCount, { value: title }),
      el("div", { style: { height: "12px" } }),
      el(TextareaControl, {
        label: __("Excerpt", "post-translations"),
        value: excerpt,
        onChange: setExcerpt,
        rows: 3,
        placeholder: __("Leave empty to use the original excerpt", "post-translations"),
        __nextHasNoMarginBottom: true
      }),
      el(CharCount, { value: excerpt }),
      el(FeaturedPicker, {
        initialId: initial.featured_image || 0,
        initialUrl: initial.featured_image_url || "",
        fallbackUrl: baseFeaturedUrl(),
        onChange: setFeatId
      }),
      el("div", { style: { height: "12px" } }),
      el(TextareaControl, {
        label: __("Body (HTML)", "post-translations"),
        value: body,
        onChange: setBody,
        rows: 16,
        style: { fontFamily: "ui-monospace, SFMono-Regular, Menlo, monospace", fontSize: "12.5px", lineHeight: "1.6" },
        placeholder: "<h2>Section title</h2>\n<p>Paragraph text…</p>",
        __nextHasNoMarginBottom: true
      }),
      el(CharCount, { value: body })
    );
  }

  function PanelBody() {
    var s1 = useState(true);
    var loading = s1[0], setLoading = s1[1];
    var s2 = useState({});
    var data = s2[0], setData = s2[1];
    var s3 = useState(null);
    var editing = s3[0], setEditing = s3[1];
    var s4 = useState(null);
    var error = s4[0], setError = s4[1];
    var s5 = useState(QUICK);
    var quick = s5[0], setQuick = s5[1];
    var s10 = useState(false);
    var adding = s10[0], setAdding = s10[1];
    var s6 = useState(false);
    var manageMode = s6[0], setManageMode = s6[1];
    var s9 = useState(readStaged);
    var staged = s9[0], setStaged = s9[1];

    var quickRef = useRef(quick);
    var stagedRef = useRef(staged);
    var pendingRef = useRef(null);
    var addRowRef = useRef(null);
    var addBtnRef = useRef(null);

    quickRef.current = quick;
    stagedRef.current = staged;

    function load() {
      var postId = select("core/editor").getCurrentPostId();
      if (!postId) {
        /* 新文章还没落库，没有 post id 就没地方存译文 */
        setLoading(false);
        setError(__("Save the post as a draft first, then come back to edit the translation.", "post-translations"));
        return;
      }
      setLoading(true);
      setError(null);
      request()
        .then(function (res) {
          setData(res || {});
          setLoading(false);
        })
        .catch(function (e) { setError((e && e.message) || __("Could not load translations.", "post-translations")); setLoading(false); });
    }

    useEffect(load, []);

    /**
     * 把语言操作暂存到文章 meta，随原生「保存」一起提交。
     *
     * 不写库、也不单独发请求：编辑器因此会进入「有未保存修改」状态，
     * 取消或直接离开页面等同于放弃这些操作。
     */
    function stage(next) {
      var clean = {};

      Object.keys(next).forEach(function (key) {
        var value = next[key];
        if (Array.isArray(value) ? value.length : (value !== "" && value !== false && value != null)) {
          clean[key] = value;
        }
      });

      stagedRef.current = clean;
      setStaged(clean);

      var meta = Object.assign({}, select("core/editor").getEditedPostAttribute("meta") || {});

      if (Object.keys(clean).length) {
        meta.posttrans_staged = JSON.stringify(clean);
      } else {
        delete meta.posttrans_staged;
      }

      dispatch("core/editor").editPost({ meta: meta });
    }

    /*
     * 画布保存成功后译文 meta 已经变了，而面板只在挂载时读过一次 ——
     * 不补这一次读取，语言圆点和「已完成 N / M」会停在保存前的状态。
     * 只在「手动保存中 → 结束」的落点刷新：自动保存不会动译文，不必跟。
     */
    useEffect(function () {
      var wasSaving = false;

      return wp.data.subscribe(function () {
        var editor = select("core/editor");
        if (!editor) return;

        var saving = editor.isSavingPost() && !editor.isAutosavingPost();

        if (!wasSaving && saving) {
          /* 记下这次保存提交了哪些暂存操作，保存完成后据此决定去留 */
          pendingRef.current = stagedRef.current || {};
        }

        if (wasSaving && !saving) {
          var pending = pendingRef.current || {};
          pendingRef.current = null;

          var saved = typeof editor.didPostSaveRequestSucceed === "function"
            ? editor.didPostSaveRequestSucceed()
            : true;

          if (!saved) {
            /* 保存失败：暂存不动，用户修正后重试 */
            wasSaving = false;
            return;
          }

          /* 原文切换会重写文章原生字段；整页重载保证画布与数据库一致 */
          if (pending.base) {
            window.location.reload();
            return;
          }

          /* 删掉的是正在编辑的译文：按入口原路返回 */
          if (EDIT_LANG && (pending.remove || []).indexOf(EDIT_LANG) !== -1) {
            leaveDeletedTranslation();
            return;
          }

          var postId = select("core/editor").getCurrentPostId();
          if (postId) {
            setQuick(deriveQuick(quickRef.current, pending, postId));
          }
          setStaged({});
          load();
        }

        wasSaving = saving;
      });
    }, []);

    /*
     * 添加下拉是一次性的：没选语言就点别处、按 Esc、点「完成」「添加」，
     * 都直接收回，不在列表里留一条空白项。
     */
    useEffect(function () {
      if (!adding) return;

      function dismissOnOutside(e) {
        if (addRowRef.current && addRowRef.current.contains(e.target)) return;
        if (addBtnRef.current && addBtnRef.current.contains(e.target)) return;
        setAdding(false);
      }

      function dismissOnEscape(e) {
        if (e.key === "Escape") setAdding(false);
      }

      document.addEventListener("pointerdown", dismissOnOutside);
      document.addEventListener("keydown", dismissOnEscape);
      return function () {
        document.removeEventListener("pointerdown", dismissOnOutside);
        document.removeEventListener("keydown", dismissOnEscape);
      };
    }, [adding]);

    /* 「编辑 / 完成」只切换操作模式，顺手收回没选语言的下拉 */
    function toggleManage() {
      setAdding(false);
      setManageMode(!manageMode);
    }

    /** 添加语言：下拉里选中即生效（暂存），空着不算数 */
    function addLanguage(code) {
      if (!code) return;

      var next = Object.assign({}, stagedRef.current);
      next.add = (next.add || []).filter(function (entry) { return entry !== code; });
      next.add.push(code);
      next.remove = (next.remove || []).filter(function (entry) { return entry !== code; });

      stage(next);
      setAdding(false);
    }

    /**
     * 删掉当前正在编辑的译文后按入口原路返回。
     *
     * 从列表或原文编辑器点进来的，来源页就是上一页；直接在地址栏打开、没有同源
     * 来源页的，退回原文。两种情况都不能留在已失效的译文视图里继续保存。
     */
    function leaveDeletedTranslation() {
      var fallback = CONF.originalUrl || ("post.php?post=" +
        select("core/editor").getCurrentPostId() + "&action=edit");
      var referrer = document.referrer || "";

      /* 只回同源页面，避免被外部来源页带走 */
      if (referrer.indexOf(window.location.origin + "/") === 0) {
        window.location.href = referrer;
        return;
      }

      window.location.href = fallback;
    }

    /** 删除一个语言的译文：暂存删除，随原生保存生效 */
    function deleteLanguage(code) {
      if (!code) return;

      var postId = select("core/editor").getCurrentPostId();
      var viewData = deriveQuick(quickRef.current, stagedRef.current, postId);
      var item = null;
      (viewData.added || []).forEach(function (entry) {
        if (entry.code === code) item = entry;
      });
      if (!item) return;

      /* 还没保存的新增没有内容可删，直接撤掉，不必确认 */
      var isNew = (stagedRef.current.add || []).indexOf(code) !== -1;

      if (!isNew) {
        var message = sprintf(
          __("Delete the %s translation? Its content will be deleted.", "post-translations"),
          item.label
        );
        if (!window.confirm(message)) return;
      }

      if (code === EDIT_LANG) {
        /* 正在编辑的译文：保存成功后按入口原路返回 */
        setError(null);
      }

      var next = Object.assign({}, stagedRef.current);

      if ((next.add || []).indexOf(code) !== -1) {
        /* 还没保存过的新增：撤掉即可，不必排队删除 */
        next.add = next.add.filter(function (entry) { return entry !== code; });
      } else {
        next.remove = (next.remove || []).filter(function (entry) { return entry !== code; });
        next.remove.push(code);
      }

      stage(next);
    }

    /** 原文还没确立时，先声明这一篇的原文语言（不动文章内容） */
    function setInitialBase(code) {
      if (!code) return;

      var next = Object.assign({}, stagedRef.current);
      next.base = code;
      delete next.unset;

      stage(next);
    }

    /** 只有原文一个标签时：删掉原文设置，恢复站点默认语言 */
    function resetBase() {
      var postId = select("core/editor").getCurrentPostId();
      var viewData = deriveQuick(quickRef.current, stagedRef.current, postId);
      if (!viewData.base) return;
      if (!window.confirm(__("Delete the original language setting and return to the default (no language match, output as-is)?", "post-translations"))) return;

      var next = Object.assign({}, stagedRef.current);
      next.unset = true;
      delete next.base;

      stage(next);
    }

    /** 切换原文：保存后服务端互换内容，整页重载 */
    function switchBase(nextCode) {
      var postId = select("core/editor").getCurrentPostId();
      var viewData = deriveQuick(quickRef.current, stagedRef.current, postId);
      if (!nextCode || !viewData.base || nextCode === viewData.base.code) return;

      var newItem = null;
      (viewData.added || []).forEach(function (item) {
        if (item.code === nextCode) newItem = item;
      });
      if (!newItem) return;

      var message = __("Switch the original language to %1$s? The current original (%2$s) will be saved as a translation, and the %1$s version will be moved into the post fields.", "post-translations")
        .split("%1$s").join(newItem.label)
        .split("%2$s").join(viewData.base.label);

      if (!window.confirm(message)) return;

      var next = Object.assign({}, stagedRef.current);
      next.base = nextCode;
      delete next.unset;

      stage(next);
    }

    var postId = select("core/editor").getCurrentPostId();
    var view = deriveQuick(quick, staged, postId);

    /* 正在编辑哪一种语言：译文模式是地址里的语言，普通编辑就是原文 */
    var editingCode = EDIT_LANG || (view.base ? view.base.code : "");

    var rows = view.added || [];

    var editItem = null;
    for (var i = 0; i < rows.length; i++) {
      if (rows[i].code === editing) editItem = rows[i];
    }

    var selectOptions = [{ value: "", label: __("Language...", "post-translations"), disabled: true }];
    (view.available || []).forEach(function (item) {
      selectOptions.push({ value: item.code, label: item.label });
    });

    var originalOptions = [{ value: "", label: __("Language...", "post-translations"), disabled: true }];
    (CONF.langs || []).forEach(function (item) {
      originalOptions.push({ value: item.code, label: item.label });
    });

    /* 原文标签回到普通编辑（不带 posttrans_lang），译文模式也有退路 */
    var currentPostId = postId;
    var plainEditUrl = currentPostId ? "post.php?post=" + currentPostId + "&action=edit" : undefined;

    return el(Fragment, null,
      el(Panel, {
        name: "posttrans-panel",
        title: __("Language versions", "post-translations"),
        className: "posttrans-panel"
      },
        loading
          ? el("div", { style: { padding: "10px 0" } }, el(Spinner, null))
          : el(Fragment, null,
              !view.base
                ? el("p", { style: { margin: "0 0 8px", color: "#787c82", fontSize: "12px" } },
                    __("Save the post as a draft first, then come back to edit the translation.", "post-translations"))
                : !view.base_set
                  ? el(Fragment, null,
                      el(SelectControl, {
                        label: __("Original language", "post-translations"),
                        value: "",
                        options: originalOptions,
                        onChange: setInitialBase,
                        __nextHasNoMarginBottom: true
                      }),
                      el("p", { style: { margin: "8px 0 0", color: "#757575", fontSize: "12px", lineHeight: "1.5" } },
                        __("Set the original language first, then add other languages.", "post-translations")))
                  : el(Fragment, null,
                      /* 操作区：添加（展开下拉）+ 编辑（显隐行内操作） */
                      el(Flex, { gap: 1, align: "center", justify: "flex-start", style: { marginBottom: "8px" } },
                        el("span", { ref: addBtnRef, style: { display: "inline-flex" } },
                          el(Button, {
                            variant: "secondary",
                            size: "small",
                            disabled: !(view.available || []).length,
                            "aria-expanded": adding,
                            onClick: function () { setAdding(!adding); }
                          }, __("Add", "post-translations"))),
                        el(Button, {
                          variant: "secondary",
                          size: "small",
                          isPressed: manageMode,
                          "aria-pressed": manageMode,
                          onClick: toggleManage
                        }, manageMode ? __("Done", "post-translations") : __("Edit", "post-translations"))
                      ),
                      /* 语言列表：默认只有铅笔，编辑模式换成设为原文/删除 */
                      el("div", {
                        style: {
                          display: "flex",
                          flexDirection: "column",
                          gap: "2px",
                          padding: "4px",
                          border: "1px solid #dcdcde",
                          borderRadius: "2px",
                          background: "#fff"
                        }
                      },
                        (view.base ? [ { code: view.base.code, label: view.base.label, base: true } ] : []).concat(rows).map(function (item) {
                          var pending = !item.base && (staged.add || []).indexOf(item.code) !== -1;
                          var editUrl = item.base ? plainEditUrl : item.url;
                          var canDelete = item.base ? rows.length === 0 : true;

                          return el("div", {
                            key: item.code,
                            style: { display: "flex", alignItems: "center", gap: "2px", minHeight: "26px" }
                          },
                            el("span", {
                              style: {
                                flex: "1 1 auto",
                                display: "flex",
                                alignItems: "center",
                                gap: "6px",
                                minWidth: 0,
                                padding: "0 6px"
                              }
                            },
                              el("span", {
                                style: {
                                  minWidth: 0,
                                  overflow: "hidden",
                                  fontSize: "12px",
                                  lineHeight: "26px",
                                  color: "#1e1e1e",
                                  textOverflow: "ellipsis",
                                  whiteSpace: "nowrap"
                                }
                              }, item.label),
                              item.base
                                ? el("span", { className: "posttrans-lang__tag" }, __("Original", "post-translations"))
                                : null),
                            !manageMode
                              ? item.code === editingCode
                                ? el("span", { className: "posttrans-lang__tag is-editing" }, __("Editing", "post-translations"))
                                : el(Button, {
                                    icon: "edit",
                                    label: __("Edit", "post-translations"),
                                    showTooltip: true,
                                    size: "small",
                                    variant: "tertiary",
                                    disabled: pending,
                                    onClick: function () {
                                      if (editUrl) window.location.href = editUrl;
                                    }
                                  })
                              : null,
                            manageMode && !item.base
                              ? el(Button, {
                                  icon: "flag",
                                  label: __("Set as original", "post-translations"),
                                  showTooltip: true,
                                  size: "small",
                                  variant: "tertiary",
                                  onClick: function () { switchBase(item.code); }
                                })
                              : null,
                            manageMode && canDelete
                              ? el(Button, {
                                  icon: "trash",
                                  label: __("Delete", "post-translations"),
                                  showTooltip: true,
                                  size: "small",
                                  variant: "tertiary",
                                  isDestructive: true,
                                  onClick: function () {
                                    if (item.base) resetBase();
                                    else deleteLanguage(item.code);
                                  }
                                })
                              : null
                          );
                        }),
                        adding
                          ? el("div", {
                              ref: addRowRef,
                              style: { padding: "2px 4px 2px" }
                            },
                              el(SelectControl, {
                                label: __("Language", "post-translations"),
                                hideLabelFromVision: true,
                                value: "",
                                options: selectOptions,
                                onChange: addLanguage,
                                autoFocus: true,
                                __nextHasNoMarginBottom: true
                              }))
                          : null
                      ),
                      rows.length === 0
                        ? el("p", { style: { margin: "8px 0 0", color: "#787c82", fontSize: "12px" } },
                            __("No language versions yet.", "post-translations"))
                        : null,
                      rows.length && CONF.panelHint
                        ? el("p", { style: { margin: "10px 0 0", color: "#787c82", fontSize: "11.5px", lineHeight: "1.6" } },
                            CONF.panelHint)
                        : null,
                      Object.keys(staged).length
                        ? el("p", { style: { margin: "6px 0 0", color: "#996800", fontSize: "11.5px", lineHeight: 1.6 } },
                            __("Language changes are saved with the post.", "post-translations"))
                        : null),
              error ? el("p", { style: { color: "#d63638", fontSize: "12px" } }, error) : null,
              /* 保存后会自动重读；这个入口只在读取失败时当重试用 */
              error && currentPostId
                ? el(Button, { variant: "link", onClick: load, style: { paddingInlineStart: 0 } }, __("Reload", "post-translations"))
                : null)
      ),
      editItem
        ? el(EditModal, {
            key: editItem.code,
            lang: editItem,
            initial: data[editItem.code] || {},
            onClose: function () { setEditing(null); },
            onSaved: function (res) { setData(res || {}); setEditing(null); }
          })
        : null
    );
  }

  /**
   * 译文编辑器里没有「文章的设置」。
   *
   * 状态、可见性、发布时间、别名、作者、模板、讨论、回收站都挂在 post-status
   * 面板里；分类与标签是各语言共用的分类法。它们都不属于「这一语言版本」，
   * 服务端也一律按回原文现值 —— 留在界面上只会让人以为改了会生效。
   */
  function lockPostPanels() {
    var names = CONF.lockPanels || [ "post-status" ];

    names.forEach(function (name) {
      var stores = [ dispatch("core/editor"), dispatch("core/edit-post") ];
      for (var i = 0; i < stores.length; i++) {
        if (stores[i] && typeof stores[i].removeEditorPanel === "function") {
          stores[i].removeEditorPanel(name);
          break;
        }
      }
    });
  }

  /**
   * 保存浮层只留一句话。
   *
   * 核心的保存成功通知会顺手带上「查看文章」（草稿时是「查看预览」），指向的是
   * 原文；译文模式里存的是语言版本，这个链接文不对题，去掉。
   * 用同一个 id 再 create 一次就是原地替换，不会闪出两条。
   */
  function simplifySaveNotice() {
    var store = wp.data;
    if (!store || typeof store.subscribe !== "function") return;

    var handled = "";

    store.subscribe(function () {
      var notices = store.select("core/notices").getNotices();

      for (var i = 0; i < notices.length; i++) {
        var notice = notices[i];
        if (notice.id !== "editor-save" || notice.type !== "snackbar" || notice.status !== "success") {
          continue;
        }

        var content = String(notice.content || "");
        if (!notice.actions || !notice.actions.length || content === handled) {
          return;
        }

        handled = content;
        store.dispatch("core/notices").createSuccessNotice(content, {
          id: "editor-save",
          type: "snackbar",
          isDismissible: true,
          speak: false
        });
        return;
      }
    });
  }

  /*
   * 标识在编辑器外壳就绪时创建，不挂在侧边栏面板的组件里：
   * 侧边栏可以收起、面板可以折叠，标识不该跟着消失。
   */
  function bootModeMarker() {
    keepLangInUrl(EDIT_LANG);
    showModeNotice();

    if (EDIT_LANG) {
      lockPostPanels();
      simplifySaveNotice();
    }
  }

  if (wp.domReady) {
    wp.domReady(bootModeMarker);
  } else if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", bootModeMarker);
  } else {
    bootModeMarker();
  }

  registerPlugin("posttrans", { render: PanelBody });
})();
