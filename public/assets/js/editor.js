/* Éditeur visuel d'article : on écrit dans la page, le texte structuré du champ « text » est produit automatiquement. */
(function () {
  "use strict";
  var BLOCK = /^(P|H[1-6]|BLOCKQUOTE|UL|OL|LI|TABLE|PRE|HR|DIV|SECTION|ARTICLE|FIGURE|THEAD|TBODY|TR|TD|TH)$/;

  /* ---------- Page → texte structuré ---------- */
  function clean(s) { return s.replace(/[\u200B\uFEFF]/g, "").replace(/[ \t\r\n]+/g, " "); }
  function plain(n) {
    var c = n.cloneNode(true);
    c.querySelectorAll("br").forEach(function (b) { b.replaceWith(" "); });
    return clean(c.textContent).trim();
  }
  function esc(s) {
    return s.replace(/[\\`]/g, "\\$&").replace(/\*/g, function (m, i, t) { return /^\s\*\s$/.test(t.slice(i - 1, i + 2)) ? m : "\\*"; }).replace(/(^|[^\p{L}\p{N}])_|_(?![\p{L}\p{N}])/gu, function (m) { return m.replace("_", "\\_"); })
      .replace(/\[/g, "\\[").replace(/\]/g, "\\]").replace(/<(?=[a-z\/!?])/gi, "\\<").replace(/~~/g, "\\~\\~").replace(/&(?=#?\w+;)/g, "\\&");
  }
  function escStart(s) { return s.replace(/^([#>+\-=])/, "\\$1").replace(/^(\d+)([.)])(?=\s|$)/, "$1\\$2").replace(/^([QR])( ?):/, "$1$2\\:"); }
  function webUrl(v) {
    try { var u = new URL(v, location.origin); return /^(https?:|mailto:)$/.test(u.protocol) ? u.href.replace(/[()\\\s<>]/g, function (c) { return "%" + ("0" + c.charCodeAt(0).toString(16).toUpperCase()).slice(-2); }) : null; } catch (e) { return null; }
  }
  function wrap(mark, s) { // les espaces restent à l'extérieur des marques
    var m = s.match(/^(\s*)([\s\S]*?)(\s*)$/);
    return m[2] ? m[1] + mark + m[2] + mark + m[3] : s;
  }
  function inline(node, st) {
    st = st || {};
    var out = "";
    node.childNodes.forEach(function (n) {
      if (n.nodeType === 3) { out += esc(clean(n.nodeValue)); return; }
      if (n.nodeType !== 1) return;
      var t = n.tagName, css = n.style || {};
      if (t === "BR") { out += n.nextSibling ? "  \n" : ""; return; }
      if (t === "IMG") { var src = webUrl(n.getAttribute("src") || ""); if (src) out += "![" + (n.alt || "").replace(/[\[\]\\]/g, "") + "](" + src + ")"; return; }
      if (t === "CODE") { out += "`" + n.textContent.replace(/`/g, "") + "`"; return; }
      var b = !st.b && (/^(B|STRONG)$/.test(t) || css.fontWeight === "bold" || +css.fontWeight >= 600), i = !st.i && (/^(I|EM)$/.test(t) || css.fontStyle === "italic"), d = /^(S|DEL|STRIKE)$/.test(t);
      if (t === "A") {
        var url = webUrl(n.getAttribute("href") || ""), txt = n.textContent;
        if (url && (txt === n.getAttribute("href") || txt === url) && /^https?:/.test(txt)) { out += txt; return; }
        var lab = inline(n, st); out += url && lab.trim() ? "[" + lab.trim() + "](" + url + ")" : lab; return;
      }
      var inner = inline(n, { b: st.b || b, i: st.i || i });
      if (d) inner = wrap("~~", inner);
      if (i) inner = wrap("*", inner);
      if (b) inner = wrap("**", inner);
      out += inner;
    });
    return out;
  }
  function tidy(s) { return s.replace(/\*\*\*\*/g, "").replace(/[ \t]+\n/g, "  \n").replace(/\n +/g, "\n").replace(/(\s*\n)+$/g, "").trim(); }
  function list(el, depth) {
    var n = el.tagName === "OL" ? (parseInt(el.getAttribute("start"), 10) || 1) : 0, out = [];
    Array.prototype.forEach.call(el.children, function (li) {
      if (/^(UL|OL)$/.test(li.tagName)) { out.push(list(li, depth + 1)); return; }
      if (li.tagName !== "LI") return;
      var sub = [], own = document.createElement("div");
      li.childNodes.forEach(function (c) { if (/^(UL|OL)$/.test(c.tagName || "")) sub.push(c); else { if (own.childNodes.length && BLOCK.test(c.tagName || "")) own.appendChild(document.createTextNode(" ")); own.appendChild(c.cloneNode(true)); } });
      var text = escStart(tidy(inline(own)).replace(/\s*\n\s*/g, " "));
      if (!text && !sub.length) return;
      out.push("    ".repeat(depth) + (n ? n++ + ". " : "- ") + text);
      sub.forEach(function (s) { out.push(list(s, depth + 1)); });
    });
    return out.filter(Boolean).join("\n");
  }
  function table(el) {
    var rows = Array.prototype.map.call(el.rows, function (r) { return Array.prototype.map.call(r.cells, function (c) { return tidy(inline(c)).replace(/\s*\n\s*/g, " ").replace(/\|/g, "\\|") || " "; }); });
    if (!rows.length) return "";
    var w = Math.max.apply(null, rows.map(function (r) { return r.length; }));
    var line = function (r) { while (r.length < w) r.push(" "); return "| " + r.join(" | ") + " |"; };
    return [line(rows[0]), "|" + " --- |".repeat(w)].concat(rows.slice(1).map(line)).join("\n");
  }
  function toText(root) {
    var out = [], run = document.createElement("div");
    function flush() { if (run.childNodes.length) { var s = tidy(inline(run)); if (s) out.push(escStart(s)); } run = document.createElement("div"); }
    (function walk(el) {
      el.childNodes.forEach(function (n) {
        var t = n.tagName || "";
        if (!BLOCK.test(t)) { if (n.nodeType === 1 && n.querySelector("p,h1,h2,h3,ul,ol,table,blockquote")) { flush(); walk(n); } else run.appendChild(n.cloneNode(true)); return; }
        flush();
        if (t === "HR") out.push("---");
        else if (t === "UL" || t === "OL") out.push(list(n, 0));
        else if (t === "TABLE") out.push(table(n));
        else if (t === "PRE") { var code = n.textContent.replace(/\n\s*\n/g, "\n").trim(); if (code) out.push("```\n" + code + "\n```"); }
        else if (t === "H1" || t === "H2") { var h = plain(n); if (h) out.push("## " + h); }
        else if (/^H[3-6]$/.test(t)) { var h3 = tidy(inline(n)).replace(/\s*\n\s*/g, " "); if (h3) out.push("### " + h3); }
        else if (t === "BLOCKQUOTE") { var q = document.createElement("div"); n.childNodes.forEach(function (c) { q.appendChild(c.cloneNode(true)); q.appendChild(document.createTextNode(" ")); }); q = plain(q); if (q) out.push("> " + q); }
        else if (n.classList.contains("qa")) {
          var ps = Array.prototype.map.call(n.children, plain).filter(Boolean);
          if (ps.length > 1) out.push("Q : " + ps[0] + "\nR : " + ps.slice(1).join(" ")); else if (ps.length) out.push(escStart(esc(ps[0])));
        } else if (t === "P" && n.querySelector("ul,ol,table,blockquote,h2,h3,p,hr,.qa")) walk(n);
        else if (t === "P") { var s = tidy(inline(n)); if (s) out.push(escStart(s)); }
        else walk(n);
      });
      flush();
    })(root);
    return out.filter(Boolean).join("\n\n");
  }

  /* ---------- Collage : on ne garde que la structure utile ---------- */
  function safeHtml(html) {
    var doc = new DOMParser().parseFromString(html, "text/html"), keep = { P: "p", H1: "h2", H2: "h2", H3: "h3", H4: "h3", H5: "h3", H6: "h3", UL: "ul", OL: "ol", LI: "li", STRONG: "strong", B: "strong", EM: "em", I: "em", BLOCKQUOTE: "blockquote", TABLE: "table", THEAD: "thead", TBODY: "tbody", TR: "tr", TD: "td", TH: "th", BR: "br", HR: "hr" };
    function copy(from, to) {
      from.childNodes.forEach(function (n) {
        if (n.nodeType === 3) { to.appendChild(document.createTextNode(n.nodeValue.replace(/[\r\n\t]+/g, " "))); return; }
        if (n.nodeType !== 1 || /^(SCRIPT|STYLE|META|LINK|TITLE|IFRAME|OBJECT|SVG|NOSCRIPT)$/i.test(n.tagName)) return;
        var el = to, css = n.style || {}, tag = keep[n.tagName];
        if (tag === "strong" && css.fontWeight === "normal") tag = null; // enveloppe Google Docs
        if (n.tagName === "A") { var u = webUrl(n.getAttribute("href") || ""); if (u) { el = document.createElement("a"); el.setAttribute("href", u); to.appendChild(el); } }
        else if (tag) { el = document.createElement(tag); to.appendChild(el); }
        else if (n.tagName === "DIV" && !n.querySelector("p,div,ul,ol,h1,h2,h3,table")) { el = document.createElement("p"); to.appendChild(el); }
        else if (n.tagName === "SPAN" && (css.fontWeight === "bold" || +css.fontWeight >= 600)) { el = document.createElement("strong"); to.appendChild(el); }
        else if (n.tagName === "SPAN" && css.fontStyle === "italic") { el = document.createElement("em"); to.appendChild(el); }
        copy(n, el);
      });
    }
    var box = document.createElement("div"); copy(doc.body, box);
    box.querySelectorAll("p,h2,h3,li,strong,em,a").forEach(function (e) { if (!e.textContent.trim() && !e.querySelector("br")) e.remove(); });
    return box.innerHTML;
  }

  document.querySelectorAll("[data-writing-editor]").forEach(function (box) {
    var field = box.querySelector("textarea"), rich = box.querySelector("[data-writing-rich]"), file = box.querySelector("[data-writing-file]"), form = field.form, scope = box.closest("[data-write-scope]") || form; // plusieurs éditeurs possibles par page
    var status = scope.querySelector("[data-writing-status]"), page = box.parentNode, tools = scope.querySelector(".ae-tools"), style = scope.querySelector("[data-write-style]"), dlg = scope.querySelector("[data-writing-dialog]");
    var btn = function (n) { return scope.querySelector('[data-write-command="' + n + '"]'); };
    var initial = field.value, source = false, range = null, submitting = false, timer;
    function message(t) { status.textContent = t; status.title = t; }
    function api(url, body, json) {
      var h = { "Accept": "application/json", "X-CSRF-TOKEN": form.querySelector("[name='_token']").value }; if (json) h["Content-Type"] = "application/json";
      return fetch(url, { method: "POST", credentials: "same-origin", headers: h, body: json ? JSON.stringify(body) : body }).then(function (r) { if (!r.ok) throw r; return r.json(); });
    }

    /* Mise en route : sans JavaScript, le champ texte reste utilisable */
    rich.hidden = false; rich.contentEditable = "true"; rich.spellcheck = true; field.hidden = true;
    try { document.execCommand("defaultParagraphSeparator", false, "p"); document.execCommand("styleWithCSS", false, false); } catch (e) {}
    if (!rich.innerHTML.trim()) rich.innerHTML = "<p><br></p>";
    function emptyState() { rich.classList.toggle("empty", !rich.textContent.trim() && !rich.querySelector("img,table,hr,li,blockquote,h2,h3,.qa")); }

    function store() {
      try { sessionStorage.setItem(box.dataset.draftKey, JSON.stringify({ text: field.value, date: Date.now() })); } catch (e) {}
      message(field.value === initial ? "" : "Modifications non enregistrées");
    }
    function sync() { // le champ n'est réécrit que si l'on a modifié la page
      clearTimeout(timer); timer = null; emptyState();
      field.value = toText(rich); field.dispatchEvent(new Event("input", { bubbles: true }));
    }
    function later() { emptyState(); clearTimeout(timer); timer = setTimeout(sync, 250); message("Modifications non enregistrées"); }
    function show(text) { return api(box.dataset.previewUrl, { text: text }, true).then(function (d) { rich.innerHTML = d.editor || "<p><br></p>"; emptyState(); }); }

    /* Sélection */
    function inside() { var s = window.getSelection(); return s.rangeCount && rich.contains(s.getRangeAt(0).commonAncestorContainer); }
    function keep() { if (inside()) range = window.getSelection().getRangeAt(0).cloneRange(); }
    function back() {
      if (inside()) keep(); // la position actuelle prime sur la dernière mémorisée
      rich.focus();
      var s = window.getSelection();
      if (range && rich.contains(range.commonAncestorContainer)) { s.removeAllRanges(); s.addRange(range); }
      else if (!inside()) { var r = document.createRange(); r.selectNodeContents(rich); r.collapse(false); s.removeAllRanges(); s.addRange(r); }
    }
    function closest(sel) { var s = window.getSelection(); if (!inside()) return null; var n = s.anchorNode; n = n.nodeType === 1 ? n : n.parentNode; var f = n.closest(sel); return f && rich.contains(f) && f !== rich ? f : null; }
    function top() { var n = window.getSelection().anchorNode; while (n && n.parentNode !== rich) n = n.parentNode; return n; }
    function caret(el) { var r = document.createRange(), s = window.getSelection(); r.selectNodeContents(el); r.collapse(false); s.removeAllRanges(); s.addRange(r); keep(); }
    function exec(c, v) {
      document.execCommand(c, false, v);
      rich.querySelectorAll("p > ul, p > ol").forEach(function (l) { // Chrome place la liste dans le paragraphe : on la sort
        var p = l.parentNode, s = window.getSelection(), r = s.rangeCount ? s.getRangeAt(0).cloneRange() : null, at = r && [r.startContainer, r.startOffset];
        p.after(l); if (!p.textContent.trim() && !p.querySelector("img")) p.remove();
        if (at && l.contains(at[0])) { r.setStart(at[0], at[1]); r.collapse(true); s.removeAllRanges(); s.addRange(r); }
      });
    }
    function addAfter(el) { // bloc inséré après le paragraphe courant, suivi d'une ligne pour continuer
      back(); var cur = top();
      if (cur) { cur.after(el); if (cur.nodeType === 1 && cur.tagName === "P" && !cur.textContent.trim() && !cur.querySelector("img")) cur.remove(); } else rich.appendChild(el);
      if (!el.nextElementSibling) { var p = document.createElement("p"); p.innerHTML = "<br>"; el.after(p); }
      sync();
    }
    function state() {
      if (!inside()) return;
      keep();
      ["bold", "italic"].forEach(function (c) { try { btn(c).classList.toggle("on", document.queryCommandState(c)); } catch (e) {} });
      btn("list").classList.toggle("on", !!closest("ul")); btn("numbered").classList.toggle("on", !!closest("ol")); btn("quote").classList.toggle("on", !!closest("blockquote")); btn("link").classList.toggle("on", !!closest("a"));
      style.value = closest("h2") ? "h2" : closest("h3") ? "h3" : closest("blockquote") ? "blockquote" : "p";
    }
    document.addEventListener("selectionchange", state);

    function block(tag) {
      back();
      var q = closest("blockquote"), li = closest("li");
      if (li) exec(li.parentNode.tagName === "OL" ? "insertOrderedList" : "insertUnorderedList");
      if (q) { var p = document.createElement(tag === "blockquote" ? "p" : tag); p.innerHTML = q.innerHTML.replace(/<\/?p[^>]*>/g, " ").trim() || "<br>"; q.replaceWith(p); caret(p); }
      else exec("formatBlock", "<" + tag + ">");
      sync(); state();
    }

    /* Petite fenêtre de saisie (lien, texte alternatif) */
    function ask(label, value, check) {
      return new Promise(function (done) {
        var input = dlg.querySelector("input"), err = dlg.querySelector(".field-err"), yes = dlg.querySelector("[data-yes]"), no = dlg.querySelector("[data-no]"), result = null;
        dlg.querySelector("label").textContent = label; input.value = value || ""; err.hidden = true;
        function ok() { var e = check ? check(input.value.trim()) : ""; if (e) { err.textContent = e; err.hidden = false; return; } result = input.value.trim(); dlg.close(); }
        function key(e) { e.stopPropagation(); if (e.key === "Enter") { e.preventDefault(); ok(); } }
        function end() { yes.removeEventListener("click", ok); no.removeEventListener("click", cancel); input.removeEventListener("keydown", key); dlg.removeEventListener("close", end); done(result); }
        function cancel() { dlg.close(); }
        yes.addEventListener("click", ok); no.addEventListener("click", cancel); input.addEventListener("keydown", key); dlg.addEventListener("close", end);
        dlg.showModal(); input.select();
      });
    }
    function link() {
      keep(); var a = closest("a"), had = a ? a.getAttribute("href") : "";
      ask(a ? "Adresse du lien (videz pour le retirer)" : "Adresse du lien", had || "https://", function (v) { return (!v && a) || /^(https?:\/\/[^\s\/]+\.|mailto:.+@)/i.test(v) ? "" : "Saisissez une adresse complète, par exemple https://exemple.com"; }).then(function (v) {
        if (v === null) return; back();
        if (a) { if (v) a.setAttribute("href", v); else a.replaceWith.apply(a, Array.prototype.slice.call(a.childNodes)); }
        else if (window.getSelection().isCollapsed) { var n = document.createElement("a"); n.href = v; n.textContent = v; window.getSelection().getRangeAt(0).insertNode(n); caret(n); }
        else exec("createLink", v);
        sync();
      });
    }
    function alt(img) { return ask("Décrivez l’image pour les personnes qui ne la voient pas", img.alt).then(function (v) { back(); if (v !== null) { img.alt = v; sync(); } }); }
    function upload(f) {
      if (!f || !/^image\/(jpeg|png|webp|gif|avif)$/.test(f.type)) { message("Formats acceptés : JPG, PNG, WebP, GIF ou AVIF."); return; }
      if (f.size > 10 * 1024 * 1024) { message("Image trop lourde (10 Mo maximum)."); return; }
      var d = new FormData(); d.append("files[]", f); page.classList.add("busy"); message("Envoi de l’image…");
      api(box.dataset.uploadUrl, d).then(function (r) {
        var p = document.createElement("p"), img = document.createElement("img"); img.src = r.files[0].url; img.alt = ""; p.appendChild(img);
        addAfter(p); caret(p.nextElementSibling); return alt(img);
      }).catch(function (r) {
        var why = { 401: "Votre session a expiré : ouvrez la connexion dans un autre onglet, puis réessayez.", 403: "L’hébergeur ou vos droits bloquent cet envoi (code 403). Renommez l’image simplement, par exemple photo.jpg, puis réessayez.",
          413: "Image trop lourde pour l’hébergement.", 419: "Votre session a expiré : copiez votre texte, rechargez la page, puis réessayez.", 429: "Trop d’envois à la suite : patientez une minute." }[r && r.status];
        if (r && r.status === 422) return r.json().then(function (d) { var k = Object.keys(d.errors || {})[0]; message(k ? d.errors[k][0] : "Image refusée."); }, function () { message("Image refusée."); });
        message(why || "L’image n’a pas pu être envoyée" + (r && r.status ? " (code " + r.status + ")" : "") + ". Votre texte est conservé.");
      }).then(function () { page.classList.remove("busy"); });
    }

    function toggleSource() {
      if (!source) { if (timer) sync(); source = true; rich.hidden = true; field.hidden = false; grow(field); field.focus(); }
      else { show(field.value).then(function () { source = false; field.hidden = true; rich.hidden = false; }).catch(function () { message("Retour à la page impossible pour le moment. Votre texte est conservé."); }).then(marks); return; }
      marks();
    }
    function marks() { btn("source").setAttribute("aria-pressed", String(source)); tools.querySelectorAll("button, select").forEach(function (b) { if (b !== btn("source") && b !== btn("restore")) b.disabled = source; }); }

    function command(name) {
      if (name === "source") return toggleSource();
      if (name === "restore") {
        try { var s = JSON.parse(sessionStorage.getItem(box.dataset.draftKey) || "null"); if (s && saved) s = saved;
          if (s && window.confirm("Remplacer le texte actuel par la copie locale ?")) show(s.text).then(function () { field.value = s.text; field.dispatchEvent(new Event("input", { bubbles: true })); btn("restore").hidden = true; message("Copie restaurée. Pensez à enregistrer."); }); } catch (e) {}
        return;
      }
      back();
      if (name === "bold" || name === "italic" || name === "undo" || name === "redo") { exec(name); sync(); }
      else if (name === "list") { exec("insertUnorderedList"); sync(); }
      else if (name === "numbered") { exec("insertOrderedList"); sync(); }
      else if (name === "quote") block("blockquote");
      else if (name === "link") link();
      else if (name === "image") { keep(); file.value = ""; file.click(); }
      else if (name === "rule") { var hr = document.createElement("hr"); addAfter(hr); caret(hr.nextElementSibling); }
      else if (name === "table") { var t = document.createElement("table"); t.innerHTML = "<thead><tr><th>Titre</th><th>Titre</th></tr></thead><tbody><tr><td><br></td><td><br></td></tr><tr><td><br></td><td><br></td></tr></tbody>"; addAfter(t); caret(t.rows[0].cells[0]); }
      else if (name === "qa") { var d = document.createElement("div"); d.className = "qa"; d.innerHTML = '<p class="q">Question</p><p class="a">Réponse</p>'; addAfter(d); var r = document.createRange(); r.selectNodeContents(d.firstChild); var sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(r); }
      state();
    }
    tools.addEventListener("mousedown", function (e) { if (e.target.closest("button")) e.preventDefault(); }); // garde la sélection
    scope.querySelectorAll("[data-write-command]").forEach(function (b) { b.addEventListener("click", function () { command(b.dataset.writeCommand); }); });
    style.addEventListener("change", function () { block(style.value); });
    file.addEventListener("change", function () { upload(file.files[0]); });

    rich.addEventListener("input", later);
    rich.addEventListener("blur", function () { keep(); if (timer) sync(); });
    rich.addEventListener("click", function (e) { if (e.target.tagName === "IMG") alt(e.target); });
    rich.addEventListener("paste", function (e) {
      var c = e.clipboardData; if (!c) return; e.preventDefault();
      var html = c.getData("text/html"), text = c.getData("text/plain");
      if (!html && !text && c.files[0]) { keep(); upload(c.files[0]); return; }
      if (html && !closest("h2,h3,blockquote,td,th,.qa")) exec("insertHTML", safeHtml(html));
      else if (/\n/.test(text) && !closest("h2,h3,blockquote,li,td,th,.qa")) { var d = document.createElement("div"); text.split(/\n\s*\n|\r?\n/).forEach(function (l) { if (l.trim()) { var p = document.createElement("p"); p.textContent = l.trim(); d.appendChild(p); } }); exec("insertHTML", d.innerHTML); }
      else exec("insertText", text.replace(/\s*\n\s*/g, " "));
      sync();
    });
    rich.addEventListener("dragover", function (e) { if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, "Files") >= 0) e.preventDefault(); });
    rich.addEventListener("drop", function (e) { if (e.dataTransfer && e.dataTransfer.files.length) { e.preventDefault(); keep(); upload(e.dataTransfer.files[0]); } });
    rich.addEventListener("keydown", function (e) {
      if ((e.ctrlKey || e.metaKey) && !e.altKey && e.key.toLowerCase() === "k") { e.preventDefault(); link(); return; }
      if (e.key !== "Enter" || e.shiftKey || e.isComposing) return;
      var b = closest("h2,h3,blockquote,.qa"), cell = closest("td,th");
      if (cell) { e.preventDefault(); exec("insertLineBreak"); return; }
      if (!b) return;
      if (b.classList.contains("qa") && closest(".q")) { e.preventDefault(); caret(b.querySelector(".a") || b); return; }
      var r = window.getSelection().getRangeAt(0), end = r.cloneRange(); end.selectNodeContents(b); end.setStart(r.endContainer, r.endOffset);
      if (b.classList.contains("qa") || b.tagName === "BLOCKQUOTE" || !end.toString().trim()) { e.preventDefault(); var p = document.createElement("p"); p.innerHTML = "<br>"; b.after(p); caret(p); later(); } // sortir du bloc
    });

    field.addEventListener("input", function () { if (source) grow(field); store(); });
    form.addEventListener("submit", function () { if (!source && timer) sync(); submitting = true; }, true);
    document.addEventListener("keydown", function (e) { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "s" && !source && timer) sync(); }, true);
    window.addEventListener("beforeunload", function (e) { if (!submitting && field.value !== initial) { e.preventDefault(); e.returnValue = ""; } });

    var saved = null;
    if (box.hasAttribute("data-draft-clear")) { try { sessionStorage.removeItem(box.dataset.draftKey); } catch (e) {} }
    try { saved = JSON.parse(sessionStorage.getItem(box.dataset.draftKey) || "null"); if (saved && typeof saved.text === "string" && saved.text !== field.value) { btn("restore").hidden = false; message("Une copie locale plus récente est disponible."); } else saved = null; } catch (e) {}
    emptyState();

    /* Titre et chapeau : champs qui grandissent avec le texte */
    function grow(t) { t.style.height = "auto"; t.style.height = t.scrollHeight + "px"; }
    form.querySelectorAll("[data-grow]").forEach(function (t, i, all) {
      var fit = function () { if (/\n/.test(t.value)) t.value = t.value.replace(/\s*\n\s*/g, " "); grow(t); };
      t.addEventListener("input", fit); window.addEventListener("resize", fit); fit(); if (document.fonts) document.fonts.ready.then(fit);
      t.addEventListener("keydown", function (e) { if (e.key === "Enter" && !e.isComposing) { e.preventDefault(); if (all[i + 1]) all[i + 1].focus(); else if (!source) { var f = rich.firstElementChild; rich.focus(); if (f) { var r = document.createRange(); r.setStart(f, 0); var s = window.getSelection(); s.removeAllRanges(); s.addRange(r); } } } });
    });

    /* Volet des réglages */
    var pane = form.querySelector("[data-settings]"), veil = form.querySelector(".ae-veil"), open = form.querySelector("[data-settings-toggle]");
    if (!pane || !open) return; // la bibliothèque n'a pas ce volet
    function settings(on) { pane.hidden = veil.hidden = !on; open.setAttribute("aria-expanded", String(on)); if (on) pane.querySelector("button").focus(); else open.focus(); }
    open.addEventListener("click", function () { settings(pane.hidden); });
    form.querySelectorAll("[data-settings-close]").forEach(function (b) { b.addEventListener("click", function () { settings(false); }); });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape" && !pane.hidden && !dlg.open && !document.querySelector("[data-confirm-box]:not([hidden])")) settings(false); });
    if (!pane.hidden) veil.hidden = false;
  });
})();
