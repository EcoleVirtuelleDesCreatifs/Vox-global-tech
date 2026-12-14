(function () {
  "use strict";
  document.querySelectorAll("[data-writing-editor]").forEach(function (box) {
    var field = box.querySelector("textarea"), form = field.form, preview = box.querySelector("[data-writing-preview]"), status = box.querySelector("[data-writing-status]");
    var initial = field.value, history = [initial], cursor = 0, timer, controller, revision = 0, submitting = false, replaying = false;
    function message(text) { status.textContent = text; }
    function updatePreview() {
      if (preview.hidden) return;
      if (controller) controller.abort();
      controller = new AbortController();
      var version = ++revision;
      fetch(box.dataset.previewUrl, { method: "POST", credentials: "same-origin", signal: controller.signal, headers: { "Content-Type": "application/json", "Accept": "application/json", "X-CSRF-TOKEN": form.querySelector("[name='_token']").value }, body: JSON.stringify({ text: field.value }) })
        .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
        .then(function (data) { if (version === revision) { preview.innerHTML = data.html; message("Aperçu actualisé. Pensez à enregistrer l’article."); } })
        .catch(function (e) { if (e.name !== "AbortError") message("Aperçu indisponible. Votre texte reste dans l’éditeur ; vous pouvez l’enregistrer."); });
    }
    function changed() {
      if (!replaying && history[cursor] !== field.value) {
        history = history.slice(0, cursor + 1); history.push(field.value);
        if (history.length > 100) history.shift();
        cursor = history.length - 1;
      }
      try { sessionStorage.setItem(box.dataset.draftKey, JSON.stringify({ text: field.value, date: Date.now() })); } catch (e) {}
      clearTimeout(timer); timer = setTimeout(updatePreview, 400);
    }
    function insert(before, after, fallback) {
      var start = field.selectionStart, end = field.selectionEnd, selected = field.value.slice(start, end) || fallback || "texte";
      field.setRangeText(before + selected + (after || ""), start, end, "select");
      field.focus(); field.dispatchEvent(new Event("input", { bubbles: true }));
    }
    function replay(step) {
      var next = cursor + step; if (next < 0 || next >= history.length) return;
      cursor = next; replaying = true; field.value = history[cursor]; field.dispatchEvent(new Event("input", { bubbles: true })); replaying = false; field.focus();
    }
    function safeUrl(label) {
      var value = window.prompt(label, "https://");
      if (!value) return null;
      try { var url = new URL(value, location.origin); if (!/^https?:$/.test(url.protocol)) throw new Error(); return url.href.replace(/[()\\]/g, function (c) { return "%" + c.charCodeAt(0).toString(16).toUpperCase(); }); }
      catch (e) { message("Utilisez une adresse web commençant par http ou https."); return null; }
    }
    function command(name) {
      if (name === "bold") insert("**", "**");
      else if (name === "italic") insert("*", "*");
      else if (name === "heading") insert("\n\n## ", "\n\n", "Un intertitre clair");
      else if (name === "quote") insert("\n\n> ", "\n\n", "Citation — Auteur");
      else if (name === "list" || name === "numbered") {
        var selected = field.value.slice(field.selectionStart, field.selectionEnd) || "Premier élément\nDeuxième élément";
        var lines = selected.split("\n").map(function (line, i) { return (name === "list" ? "- " : (i + 1) + ". ") + line; }).join("\n");
        field.setRangeText("\n\n" + lines + "\n\n", field.selectionStart, field.selectionEnd, "select"); field.dispatchEvent(new Event("input", { bubbles: true })); field.focus();
      } else if (name === "link") { var url = safeUrl("Adresse du lien"); if (url) insert("[", "](" + url + ")", "Texte du lien"); }
      else if (name === "image") { var image = safeUrl("Adresse de l’image (copiez son URL depuis la médiathèque)"); if (image) { var alt = window.prompt("Décrivez l’image pour les personnes qui ne la voient pas", ""); if (alt) insert("\n\n![", "](" + image + ")\n\n", alt.replace(/[\[\]]/g, "")); } }
      else if (name === "table") insert("\n\n", "\n\n", "| Sujet | Explication |\n| --- | --- |\n| Exemple | Explication simple |");
      else if (name === "rule") insert("\n\n", "\n\n", "---");
      else if (name === "undo") replay(-1);
      else if (name === "redo") replay(1);
      else if (name === "replace") {
        var find = window.prompt("Texte à rechercher (respect des majuscules)"); if (!find) return;
        var replacement = window.prompt("Remplacer toutes les occurrences par", ""); if (replacement === null) return;
        var count = field.value.split(find).length - 1;
        field.value = field.value.split(find).join(replacement); field.dispatchEvent(new Event("input", { bubbles: true })); message(count + " remplacement(s) effectué(s).");
      } else if (name === "preview") {
        preview.hidden = !preview.hidden; box.classList.toggle("with-preview", !preview.hidden);
        box.querySelector("[data-write-command='preview']").setAttribute("aria-pressed", String(!preview.hidden)); updatePreview();
      } else if (name === "fullscreen") {
        if (document.fullscreenElement === box) document.exitFullscreen();
        else if (box.requestFullscreen) box.requestFullscreen().catch(function () { message("Le plein écran n’est pas disponible dans ce navigateur."); });
      } else if (name === "restore") {
        try { var saved = JSON.parse(sessionStorage.getItem(box.dataset.draftKey) || "null"); if (!saved || typeof saved.text !== "string") { message("Aucune copie locale disponible dans cet onglet."); return; }
          if (window.confirm("Remplacer le texte actuel par la dernière copie locale ?")) { field.value = saved.text; field.dispatchEvent(new Event("input", { bubbles: true })); message("Copie locale restaurée. Enregistrez pour la conserver sur le site."); }
        } catch (e) { message("La copie locale n’est pas disponible."); }
      }
    }
    box.querySelectorAll("[data-write-command]").forEach(function (button) { button.addEventListener("click", function () { command(button.dataset.writeCommand); }); });
    field.addEventListener("input", changed);
    form.addEventListener("submit", function () { submitting = true; });
    window.addEventListener("beforeunload", function (e) { if (!submitting && field.value !== initial) { e.preventDefault(); e.returnValue = ""; } });
    field.addEventListener("keydown", function (e) {
      if (!(e.ctrlKey || e.metaKey) || e.altKey) return;
      var commands = { b: "bold", i: "italic", z: e.shiftKey ? "redo" : "undo", y: "redo" }, key = e.key.toLowerCase();
      if (commands[key]) { e.preventDefault(); command(commands[key]); }
      if (key === "s") { e.preventDefault(); e.stopPropagation(); form.requestSubmit(form.querySelector("button[name='action'][value='save']")); }
    });
    try { var saved = JSON.parse(sessionStorage.getItem(box.dataset.draftKey) || "null"); if (saved && saved.text !== field.value) message("Une copie locale est disponible. Le bouton « Restaurer » permet de la récupérer sans écraser automatiquement ce formulaire."); } catch (e) {}
  });
})();
