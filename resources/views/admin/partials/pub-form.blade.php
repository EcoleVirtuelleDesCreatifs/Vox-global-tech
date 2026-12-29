{{-- Formulaire d'une publication, commun à l'ajout et à la modification. $p : publication ou null --}}
@php
  $id = $p?->id ?? 'n';
  $mine = (string) old('_pub') === (string) $id; // une erreur ne remplit que le formulaire envoyé
  $v = fn (string $k, $d = null) => $mine ? old($k, $d) : $d;
  $desc = (string) $v('description', $p?->description);
  $tool = fn ($cmd, $label, $svg) => '<button type="button" class="ae-t" data-write-command="'.$cmd.'" title="'.e($label).'" aria-label="'.e($label).'"><svg viewBox="0 0 24 24" aria-hidden="true">'.$svg.'</svg></button>';
@endphp
<form class="pub-form" method="POST" action="{{ $p ? route('admin.library.update', $p->id) : route('admin.library.store') }}" enctype="multipart/form-data">@csrf @if ($p)@method('PUT')@endif<input type="hidden" name="_pub" value="{{ $id }}">
  <div class="pub-cover" data-cover-box>
    <span class="form-label">Couverture du livre</span>
    <div class="pub-cover-prev" data-pub-prev @if ($p?->cover) style="background-image:url('{{ $p->cover->url() }}')" @endif>@unless ($p?->cover)<span>Aucune image : une couverture graphique est affichée</span>@endunless</div>
    <label class="btn btn-ghost btn-sm" for="pf-cv-{{ $id }}">{{ $p?->cover ? 'Changer l’image' : 'Ajouter l’image' }}</label><input id="pf-cv-{{ $id }}" name="cover_file" type="file" accept="image/jpeg,image/png,image/webp" class="visually-hidden" data-pub-cover>
    @if ($p?->cover)<div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="pf-rc-{{ $id }}" name="remove_cover" value="1"><label class="form-check-label" for="pf-rc-{{ $id }}">Retirer l’image</label></div>@endif
    <p class="note mt-2 mb-0">JPG, PNG ou WebP, 10 Mo max. Format portrait, 1 200 × 1 600 px conseillé.</p>
    @if ($mine)@error('cover_file')<div class="field-err">{{ $message }}</div>@enderror @endif
  </div>
  <div class="row g-3 align-content-start">
    <div class="col-md-6"><label class="form-label" for="pf-t-{{ $id }}">Titre</label><input id="pf-t-{{ $id }}" name="title" class="form-control" value="{{ $v('title', $p?->title) }}" required maxlength="150"></div>
    <div class="col-md-6"><label class="form-label" for="pf-s-{{ $id }}">Sous-titre</label><input id="pf-s-{{ $id }}" name="subtitle" class="form-control" value="{{ $v('subtitle', $p?->subtitle) }}" maxlength="200"></div>
    <div class="col-6 col-md-3"><label class="form-label" for="pf-ty-{{ $id }}">Type</label><select id="pf-ty-{{ $id }}" name="type" class="form-select">@foreach (\App\Models\Publication::TYPES as $t)<option @selected($v('type', $p?->type) === $t)>{{ $t }}</option>@endforeach</select></div>
    <div class="col-6 col-md-2"><label class="form-label" for="pf-p-{{ $id }}">Pages</label><input id="pf-p-{{ $id }}" name="pages" type="number" min="0" class="form-control" value="{{ $v('pages', $p?->pages ?? 0) }}"></div>
    <div class="col-6 col-md-2"><label class="form-label" for="pf-pr-{{ $id }}">Prix (FCFA)</label><input id="pf-pr-{{ $id }}" name="price" type="number" min="0" class="form-control" value="{{ $v('price', $p?->price ?? 0) }}"><span class="note">0 = gratuit</span></div>
    <div class="col-6 col-md-2"><label class="form-label" for="pf-d-{{ $id }}">Parution</label><input id="pf-d-{{ $id }}" name="published_on" type="date" class="form-control" value="{{ $v('published_on', ($p ? $p->published_on : now())?->format('Y-m-d')) }}"></div>
    <div class="col-6 col-md-3"><label class="form-label" for="pf-c-{{ $id }}">Couleur sans image</label><select id="pf-c-{{ $id }}" name="color" class="form-select">@foreach (['ink' => 'Noir', 'red' => 'Rouge', 'stone' => 'Pierre'] as $k => $l)<option value="{{ $k }}" @selected($v('color', $p?->color) === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-md-6"><label class="form-label" for="pf-dv-{{ $id }}">Ce que reçoit l’acheteur</label><select id="pf-dv-{{ $id }}" name="delivery" class="form-select">@foreach (['fichier' => 'Le fichier numérique', 'imprime' => 'Le livre imprimé', 'choix' => 'Au choix, au même prix'] as $k => $l)<option value="{{ $k }}" @selected($v('delivery', $p?->delivery ?? 'fichier') === $k)>{{ $l }}</option>@endforeach</select><p class="note mt-1 mb-0">Le fichier doit être ajouté plus bas pour être vendu avec XPaye.</p></div>
    <div class="col-md-6"><label class="form-label" for="pf-ch-{{ $id }}">Produit Chariow (vente en ligne)</label><input id="pf-ch-{{ $id }}" name="chariow_product" class="form-control" value="{{ $v('chariow_product', $p?->chariow_product) }}" maxlength="120" placeholder="prd_…" list="chariow-products" autocomplete="off">
      @if ($mine)@error('chariow_product')<div class="field-err">{{ $message }}</div>@enderror @endif
      <p class="note mt-1 mb-0">Fichiers numériques seulement. Le prix doit être le même dans Chariow. Vide : le site garde le formulaire de commande.</p></div>
    <div class="col-12"><span class="form-label d-block" id="pf-dl-{{ $id }}">Présentation</span>
      <div class="ed" data-write-scope>
        <div class="ae-tools" role="toolbar" aria-label="Mise en forme de la présentation" aria-controls="pf-r-{{ $id }}">
          <select class="ae-style" data-write-style aria-label="Style du paragraphe"><option value="p">Texte</option><option value="h2">Intertitre</option><option value="h3">Sous-titre</option><option value="blockquote">Citation</option></select><span class="ae-sep"></span>
          <button type="button" class="ae-t" data-write-command="bold" title="Gras" aria-label="Gras"><b>B</b></button><button type="button" class="ae-t" data-write-command="italic" title="Italique" aria-label="Italique"><i>I</i></button>
          {!! $tool('list', 'Liste à puces', '<path d="M9 6h12M9 12h12M9 18h12M4 6h.01M4 12h.01M4 18h.01"/>') !!}{!! $tool('numbered', 'Liste numérotée', '<path d="M10 6h11M10 12h11M10 18h11M4 4v4M3 11h2.5L3 14.500h2.500M3 17h2.500v3.500H3"/>') !!}{!! $tool('quote', 'Citation', '<path d="M5 17c2 0 4-2 4-5V7H4v5h3M15 17c2 0 4-2 4-5V7h-5v5h3"/>') !!}<span class="ae-sep"></span>
          {!! $tool('link', 'Lien', '<path d="M10 14a4 4 0 0 0 5.700 0l3-3a4 4 0 0 0-5.700-5.700l-1 1M14 10a4 4 0 0 0-5.700 0l-3 3a4 4 0 0 0 5.700 5.700l1-1"/>') !!}{!! $tool('image', 'Image', '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M4 18l5-4 3 2 4-4 4 4"/>') !!}<span class="ae-sep"></span>
          {!! $tool('undo', 'Annuler', '<path d="M9 7L4 12l5 5M4 12h10a6 6 0 0 1 6 6"/>') !!}{!! $tool('redo', 'Rétablir', '<path d="M15 7l5 5-5 5M20 12H10a6 6 0 0 0-6 6"/>') !!}
          <button type="button" class="ae-t ae-txt" data-write-command="source" aria-pressed="false" title="Afficher le texte brut">Texte brut</button><button type="button" class="ae-t ae-txt" data-write-command="restore" title="Récupérer la dernière copie locale" hidden>Restaurer</button>
        </div>
        <div data-writing-editor data-preview-url="{{ route('admin.articles.preview') }}" data-upload-url="{{ route('admin.media.store') }}" data-draft-key="vox.editor.pub.{{ auth()->id() }}.{{ $id }}" @if (session('ok')) data-draft-clear @endif>
          <div id="pf-r-{{ $id }}" class="ae-body prose" data-writing-rich role="textbox" aria-multiline="true" aria-labelledby="pf-dl-{{ $id }}" data-placeholder="Présentez la publication : à qui elle s’adresse, ce qu’elle apporte…" hidden>{!! \App\Models\Article::editorHtml($desc) !!}</div>
          <textarea name="description" rows="8" maxlength="20000" class="ae-source" aria-labelledby="pf-dl-{{ $id }}">{{ $desc }}</textarea>
          <input type="file" accept="image/jpeg,image/png,image/webp,image/gif,image/avif" data-writing-file hidden>
        </div>
        <p class="note px-3 pb-2 mb-0" data-writing-status role="status"></p>
        <dialog class="ae-dialog" data-writing-dialog aria-labelledby="pf-dg-{{ $id }}"><label class="form-label" for="pf-di-{{ $id }}" id="pf-dg-{{ $id }}"></label><input id="pf-di-{{ $id }}" class="form-control" type="text" autocomplete="off"><p class="field-err" hidden></p><div class="d-flex gap-2 justify-content-end mt-3"><button type="button" class="btn btn-ghost btn-sm" data-no>Annuler</button><button type="button" class="btn btn-red btn-sm" data-yes>Valider</button></div></dialog>
      </div></div>
    <div class="col-md-6"><label class="form-label" for="pf-toc-{{ $id }}">Sommaire (une ligne par chapitre)</label><textarea id="pf-toc-{{ $id }}" name="toc" rows="5" class="form-control">{{ $v('toc', implode("\n", $p?->toc ?? [])) }}</textarea></div>
    <div class="col-md-6"><label class="form-label" for="pf-f-{{ $id }}">{{ $p?->file_path ? 'Remplacer le fichier' : 'Fichier' }} (PDF, EPUB ou ZIP, 50 Mo max.)</label><input id="pf-f-{{ $id }}" name="file" type="file" accept=".pdf,.epub,.zip" class="form-control"><p class="note mt-1">Accessible seulement par lien signé.</p></div>
    <div class="col-12 d-flex gap-2"><button class="btn btn-red" type="submit">{{ $p ? 'Enregistrer' : 'Ajouter' }}</button><button class="btn btn-ghost" type="button" data-toggle="{{ $p ? 'ed-'.$p->id : 'new-pub' }}">Annuler</button></div>
  </div>
</form>
