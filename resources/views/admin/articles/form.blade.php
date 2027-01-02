@extends('layouts.admin')
@section('title', $a->exists ? 'Modifier l’article' : 'Nouvel article')
@section('content')
@php
  $st = $a->exists ? $a->effectiveStatus() : 'brouillon';
  $canPublish = auth()->user()->canDo('publish');
  $text = old('text', $a->bodyToText());
  $cover = $a->cover?->url();
  $tool = fn ($cmd, $label, $svg) => '<button type="button" class="ae-t" data-write-command="'.$cmd.'" title="'.e($label).'" aria-label="'.e($label).'"><svg viewBox="0 0 24 24" aria-hidden="true">'.$svg.'</svg></button>';
  $inSettings = $errors->any() && ! $errors->hasAny(['title', 'chapo', 'text', 'cover_file', 'desk_ok']);
@endphp
<form class="ae" method="POST" action="{{ $a->exists ? route('admin.articles.update', $a->id) : route('admin.articles.store') }}" enctype="multipart/form-data" novalidate data-editor data-siteurl="{{ url('/article') }}">
  @csrf @if ($a->exists) @method('PUT') @endif
  @if ($topic)<input type="hidden" name="sujet" value="{{ $topic->id }}">@endif
  <div class="ae-head">
    <div class="ae-bar">
      <a href="{{ route('admin.articles') }}" class="ae-back" aria-label="Tous les articles"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg><span>Articles</span></a>
      <span class="status {{ $st === 'publié' ? 'ok' : ($st === 'programmé' ? 'sched' : 'draft') }}">{{ \App\Models\Article::STATUSES[$st] ?? $st }}</span>
      <span class="ae-state" data-writing-status role="status"></span>
      <div class="ae-actions">
        <button class="btn btn-ghost btn-sm" type="button" data-settings-toggle aria-expanded="{{ $inSettings ? 'true' : 'false' }}" aria-controls="ae-settings">Réglages</button>
        @if ($a->exists)<a class="btn btn-ghost btn-sm ae-wide" href="{{ $a->url() }}" target="_blank">Aperçu</a>@endif
        <button class="btn {{ $canPublish ? 'btn-ghost' : 'btn-red' }} btn-sm" type="submit" name="action" value="save">Enregistrer</button>
        @if ($canPublish)<button class="btn {{ $a->exists && $st !== 'publié' && $a->published_at?->isFuture() ? 'btn-ghost' : 'btn-red' }} btn-sm" type="submit" name="action" value="publish">{{ $st === 'publié' ? 'Mettre à jour' : ($a->exists && $a->published_at?->isFuture() ? 'Programmer' : 'Publier') }}</button>@if ($a->exists && $st !== 'publié' && $a->published_at?->isFuture())<button class="btn btn-red btn-sm" type="submit" name="action" value="publish_now">Publier maintenant</button>@endif @endif
      </div>
    </div>
    <div class="ae-tools" role="toolbar" aria-label="Mise en forme du contenu" aria-controls="e-rich">
      <select class="ae-style" data-write-style aria-label="Style du paragraphe"><option value="p">Texte</option><option value="h2">Intertitre</option><option value="h3">Sous-titre</option><option value="blockquote">Citation</option></select>
      <span class="ae-sep"></span>
      <button type="button" class="ae-t" data-write-command="bold" title="Gras (Ctrl/Cmd + B)" aria-label="Gras"><b>B</b></button>
      <button type="button" class="ae-t" data-write-command="italic" title="Italique (Ctrl/Cmd + I)" aria-label="Italique"><i>I</i></button>
      {!! $tool('list', 'Liste à puces', '<path d="M9 6h12M9 12h12M9 18h12M4 6h.01M4 12h.01M4 18h.01"/>') !!}
      {!! $tool('numbered', 'Liste numérotée', '<path d="M10 6h11M10 12h11M10 18h11M4 4v4M3 11h2.5L3 14.500h2.500M3 17h2.500v3.500H3"/>') !!}
      {!! $tool('quote', 'Citation', '<path d="M5 17c2 0 4-2 4-5V7H4v5h3M15 17c2 0 4-2 4-5V7h-5v5h3"/>') !!}
      <span class="ae-sep"></span>
      {!! $tool('link', 'Lien (Ctrl/Cmd + K)', '<path d="M10 14a4 4 0 0 0 5.700 0l3-3a4 4 0 0 0-5.700-5.700l-1 1M14 10a4 4 0 0 0-5.700 0l-3 3a4 4 0 0 0 5.700 5.700l1-1"/>') !!}
      {!! $tool('image', 'Image', '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M4 18l5-4 3 2 4-4 4 4"/>') !!}
      {!! $tool('table', 'Tableau', '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M3 14.500h18M9 5v14M15 5v14"/>') !!}
      {!! $tool('rule', 'Séparation', '<path d="M4 12h16"/>') !!}
      <button type="button" class="ae-t ae-txt" data-write-command="qa" data-show-type="interview" title="Ajouter une question et sa réponse">Q/R</button>
      <span class="ae-sep"></span>
      {!! $tool('undo', 'Annuler', '<path d="M9 7L4 12l5 5M4 12h10a6 6 0 0 1 6 6"/>') !!}
      {!! $tool('redo', 'Rétablir', '<path d="M15 7l5 5-5 5M20 12H10a6 6 0 0 0-6 6"/>') !!}
      <button type="button" class="ae-t ae-txt" data-write-command="source" aria-pressed="false" title="Afficher le texte brut">Texte brut</button>
      <button type="button" class="ae-t ae-txt" data-write-command="restore" title="Récupérer la dernière copie locale" hidden>Restaurer</button>
    </div>
  </div>

  @if ($desk)@php($chk = collect($desk->checks['items'] ?? []))
  <details class="dk-chk" @if ($desk->needsReview()) open @endif @if ($desk->inProgress()) data-poll="{{ route('admin.desk.writing', $desk) }}" data-state="{{ $desk->draft_state }}" data-swap=".dk-chk" @endif><summary><b>Contrôle du Desk VOX</b><span class="meta">@if ($desk->reviewed_at)relu le {{ $desk->reviewed_at->format('d/m/Y à H:i') }}@elseif ($desk->inProgress())en cours…@elseif ($desk->draft_state === 'echec')non terminé@else{{ $chk->where('state', 'ko')->count() }} point(s) à vérifier, {{ $chk->where('state', 'one')->count() }} à confirmer, {{ $chk->where('state', 'ok')->count() }} confirmé(s)@endif</span></summary>
    @if ($desk->inProgress())<p class="muted" role="status">Vous pouvez déjà relire et corriger. Le résultat s’affichera ici tout seul ; la publication sera possible ensuite.</p>
    @elseif ($desk->draft_state === 'echec')<p class="dk-err">Le contrôle automatique n’a pas abouti : {{ $desk->draft_error }} Vérifiez les faits vous-même, ou relancez-le depuis Desk VOX › Brouillons.</p>@endif
    @if ($desk->weakSources())<p class="dk-err">Une seule source et aucune source officielle : confirmez l’information ailleurs avant de publier.</p>@endif
    <ul>@foreach ($chk as $c)<li class="{{ $c['state'] }}"><span class="dk-st">{{ ['ok' => 'Confirmé', 'one' => 'Une source', 'ko' => 'À vérifier'][$c['state']] }}</span><div>{{ $c['text'] }}@if ($c['note'])<span class="meta d-block">{{ $c['note'] }}</span>@endif</div>@if ($c['url'])<a href="{{ $c['url'] }}" target="_blank" rel="noopener noreferrer">Source</a>@endif</li>@endforeach</ul>
    @if (count($desk->notes['pages'] ?? []))<p class="meta mb-2">Pages trouvées : @foreach (collect($desk->notes['pages'])->take(12) as $p)<a href="{{ $p['url'] }}" target="_blank" rel="noopener noreferrer">{{ parse_url($p['url'], PHP_URL_HOST) }}</a>{{ $loop->last ? '' : ', ' }}@endforeach</p>@endif
    @if ($desk->needsReview())<details class="dk-edit mb-2"><summary>Rappel de la charte avant publication</summary><ol class="dk-rules"><li>Identifier l’origine de l’information.</li><li>Vérifier l’identité et la crédibilité des sources.</li><li>Contrôler les dates, chiffres, documents et déclarations.</li><li>Recouper les faits essentiels avec des sources indépendantes.</li><li>Vérifier l’authenticité et le contexte des images.</li><li>Solliciter les personnes concernées en cas d’allégation sensible.</li><li>Signaler les incertitudes qui subsistent.</li><li>Faire valider le contenu selon votre circuit interne.</li></ol></details>@endif
    @if ($desk->needsReview() && ! $desk->inProgress())<label class="dk-okbox"><input type="checkbox" class="form-check-input" name="desk_ok" value="1" @checked(old('desk_ok'))> <span>{{ $desk->weakSources() ? 'J’ai relu cet article et confirmé l’information auprès d’une autre source.' : 'J’ai relu cet article et vérifié les points signalés.' }}</span></label>
    <p class="meta mb-0">Obligatoire pour publier. Pensez aussi à ajouter une image de couverture.</p>@endif
  </details>@endif
  <div class="ae-page">
    <div class="ae-cover {{ $cover ? 'has' : '' }}" data-cover-box>
      <div class="cover-prev" data-cover-prev @if ($cover) style="background-image:url('{{ $cover }}')" @endif></div>
      <input type="file" id="e-cf" name="cover_file" accept="image/*" class="visually-hidden" data-cover-input>
      <label for="e-cf" class="ae-cover-add"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M4 18l5-4 3 2 4-4 4 4"/></svg><span data-cover-label>{{ $cover ? 'Changer l’image' : 'Ajouter une image de couverture' }}</span></label>
      <input type="checkbox" id="e-rc" name="remove_cover" value="1" hidden><button type="button" class="ae-cover-x" data-cover-remove aria-label="Retirer la couverture">×</button>
    </div>
    @error('cover_file')<div class="field-err">{{ $message }}</div>@enderror
    <label class="visually-hidden" for="e-t">Titre</label>
    <textarea id="e-t" name="title" rows="1" class="ae-title" data-grow data-single placeholder="Titre" required maxlength="200">{{ old('title', $a->title) }}</textarea>
    @error('title')<div class="field-err">{{ $message }}</div>@enderror
    <label class="visually-hidden" for="e-c">Chapeau</label>
    <textarea id="e-c" name="chapo" rows="1" class="ae-chapo" data-grow data-single placeholder="Chapeau : résumez l’article en une ou deux phrases" maxlength="600">{{ old('chapo', $a->chapo) }}</textarea>
    @error('chapo')<div class="field-err">{{ $message }}</div>@enderror
    <div data-writing-editor data-preview-url="{{ route('admin.articles.preview') }}" data-upload-url="{{ route('admin.media.store') }}" data-draft-key="vox.editor.{{ auth()->id() }}.{{ $a->id ?: 'nouveau' }}">
      <div id="e-rich" class="ae-body prose" data-writing-rich role="textbox" aria-multiline="true" aria-label="Contenu de l’article" data-placeholder="Écrivez ici…" hidden>{!! \App\Models\Article::editorHtml($text) !!}</div>
      <label class="visually-hidden" for="e-x">Contenu en texte brut</label>
      <textarea id="e-x" name="text" rows="20" maxlength="100000" class="ae-source" data-words="e-wc">{{ $text }}</textarea>
      <input type="file" accept="image/jpeg,image/png,image/webp,image/gif,image/avif" data-writing-file hidden>
    </div>
    @error('text')<div class="field-err">{{ $message }}</div>@enderror
    <p class="ae-count"><span id="e-wc">0</span> mots · ~<span data-read>1</span> min de lecture</p>
  </div>

  <div class="ae-veil" data-settings-close hidden></div>
  <aside class="ae-settings" id="ae-settings" aria-label="Réglages de l’article" data-settings @if (! $inSettings) hidden @endif>
    <div class="ae-settings-h"><h2>Réglages</h2><button type="button" class="ae-t" data-settings-close aria-label="Fermer les réglages"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>
    <div class="d-grid gap-3">
      <div><span class="form-label d-block">Statut</span><span class="status {{ $st === 'publié' ? 'ok' : ($st === 'programmé' ? 'sched' : 'draft') }}">{{ \App\Models\Article::STATUSES[$st] ?? $st }}</span>
        @if ($a->exists)<span class="meta ms-2">{{ nf($a->views) }} lectures · {{ $comments }} commentaire(s)</span>@endif
        <p class="note mt-2 mb-0">Avec une date future, « Publier » programme l’article : il paraîtra seul ce jour-là.@unless ($canPublish) Votre rôle permet d’enregistrer des brouillons ; un rédacteur les publiera.@endunless</p></div>
      <div class="row g-2"><div class="col-7"><label class="form-label" for="e-d">Date de publication</label><input id="e-d" name="date" type="date" class="form-control" value="{{ old('date', $a->published_at?->format('Y-m-d')) }}"></div>
        <div class="col-5"><label class="form-label" for="e-h">Heure</label><input id="e-h" name="time" type="time" class="form-control" value="{{ old('time', $a->published_at?->format('H:i')) }}"></div></div>
      <div><label class="form-label" for="e-ty">Type de contenu</label><select id="e-ty" name="type" class="form-select" data-type-select>@foreach (['article' => 'Article', 'interview' => 'Interview écrite', 'portrait' => 'Portrait', 'projet' => 'Innovation documentée', 'dossier' => 'Dossier / enquête', 'factcheck' => 'Fact-check'] as $k => $l)<option value="{{ $k }}" @selected(old('type', $a->type) === $k)>{{ $l }}</option>@endforeach</select></div>
      <div><label class="form-label" for="e-na">Nature du contenu</label><select id="e-na" name="nature" class="form-select">@foreach (\App\Models\Article::NATURES as $n)<option @selected(old('nature', $a->nature) === $n)>{{ $n }}</option>@endforeach</select><p class="note mt-1 mb-0">La charte impose de distinguer faits, opinions, annonces et hypothèses.</p></div>
      <div><label class="form-label" for="e-r">Rubrique</label><select id="e-r" name="rubrique_id" class="form-select" data-rub-select>@foreach ($rubriques as $r)<option value="{{ $r->id }}" data-subs='@json($r->subs ?? [])' @selected(old('rubrique_id', $a->rubrique_id) == $r->id)>{{ $r->name }}</option>@endforeach</select></div>
      <div><label class="form-label" for="e-s">Sous-rubrique</label><select id="e-s" name="sub" class="form-select" data-sub-select data-current="{{ old('sub', $a->sub) }}"><option value="">Aucune</option></select></div>
      <div><label class="form-label" for="e-th">Thématique</label><select id="e-th" name="theme_id" class="form-select"><option value="">—</option>@foreach ($themes as $t)<option value="{{ $t->id }}" @selected(old('theme_id', $a->theme_id) == $t->id)>{{ $t->name }}</option>@endforeach</select></div>
      <div class="row g-2"><div class="col-6"><label class="form-label" for="e-rg">Région</label><select id="e-rg" name="region" class="form-select">@foreach (\App\Models\Article::REGIONS as $r)<option @selected(old('region', $a->region) === $r)>{{ $r }}</option>@endforeach</select></div><div class="col-6"><label class="form-label" for="e-co">Pays</label><input id="e-co" name="country" class="form-control" value="{{ old('country', $a->country) }}"></div></div>
      <div><label class="form-label" for="e-a">Auteur</label><select id="e-a" name="author_id" class="form-select"><option value="">La rédaction</option>@foreach ($authors as $au)<option value="{{ $au->id }}" @selected(old('author_id', $a->author_id) == $au->id)>{{ $au->name }}</option>@endforeach</select></div>
      <div><label class="form-label" for="e-tg">Mots-clés</label><input id="e-tg" name="tags" class="form-control" value="{{ old('tags', implode(', ', $a->tags ?? [])) }}" placeholder="séparés par des virgules"></div>
      <div>@if ($media->count())<label class="form-label" for="e-cv">Couverture depuis la médiathèque</label><select id="e-cv" name="cover_id" class="form-select"><option value="">Choisir une image</option>@foreach ($media as $m)<option value="{{ $m->id }}" data-url="{{ $m->url() }}" @selected(old('cover_id', $a->cover_id) == $m->id)>{{ $m->name }}</option>@endforeach</select>@endif
        @if ($a->cover)<p class="note mt-2 mb-0">{{ $a->cover->width }} × {{ $a->cover->height }} px · {{ ko($a->cover->size) }}<br><a href="{{ route('admin.media', ['m' => $a->cover_id]) }}">Modifier le texte alternatif, le crédit et la légende</a></p>@endif</div>
      <div class="form-check"><input class="form-check-input" type="checkbox" id="e-u" name="is_featured" value="1" @checked(old('is_featured', $a->is_featured))><label class="form-check-label" for="e-u">Mettre à la une</label></div>
      <div class="form-check"><input class="form-check-input" type="checkbox" id="e-sp" name="is_sponsored" value="1" @checked(old('is_sponsored', $a->is_sponsored))><label class="form-check-label" for="e-sp">Contenu sponsorisé (mention « Partenariat »)</label></div>
      <input type="hidden" name="indexable" value="0"><div class="form-check"><input class="form-check-input" type="checkbox" id="e-ix" name="indexable" value="1" @checked(old('indexable', ! $a->noindex))><label class="form-check-label" for="e-ix">Proposer cet article à Google</label></div>
      @if ($a->noindex)<p class="note mb-2">Brève courte, masquée de Google pour l’instant. Enrichissez-la (contexte ivoirien, chiffres, citation, photo propre), puis cochez cette case.</p>@endif
      <div class="mb-2"><label class="form-label" for="e-ev">Date de l’information (facultatif)</label><input id="e-ev" type="date" name="event_date" class="form-control" value="{{ old('event_date', $a->event_date?->format('Y-m-d')) }}"><p class="note mb-0">À remplir si l’événement est plus ancien que la mise en ligne.</p></div>
      <div class="fiche-edit">
        <h2 class="h-sm">Référencement (SEO) et partage</h2>
        @if ($seoIssues)<ul class="note mb-3 ps-3">@foreach ($seoIssues as [$lv, $txt])<li class="{{ $lv >= 3 ? 'dk-err' : '' }}">{{ $txt }}</li>@endforeach</ul><p class="note">Liste mise à jour à chaque enregistrement.</p>
        @elseif ($seoIssues !== null)<p class="note dk-ok">Rien à signaler pour le référencement.</p>@endif
        <div class="row g-3">
          <div class="col-12"><label class="form-label" for="e-sl">Adresse de la page</label><input id="e-sl" name="slug" class="form-control" value="{{ old('slug', $a->slug) }}" placeholder="générée depuis le titre" pattern="[a-z0-9-]*">@error('slug')<div class="field-err">{{ $message }}</div>@enderror</div>
          <div class="col-12"><label class="form-label" for="e-st">Titre pour Google</label><input id="e-st" name="seo_title" class="form-control" value="{{ old('seo_title', $a->seo_title) }}" maxlength="70" placeholder="{{ $a->title }}" data-counter="60"><div class="char-c" data-for="e-st">0 / 60</div></div>
          <div class="col-12"><label class="form-label" for="e-sd">Description pour Google</label><textarea id="e-sd" name="seo_description" rows="2" class="form-control" maxlength="300" placeholder="{{ $a->chapo }}" data-counter="155">{{ old('seo_description', $a->seo_description) }}</textarea><div class="char-c" data-for="e-sd">0 / 155</div></div>
        </div>
        <div class="serp" aria-label="Aperçu dans Google"><span class="serp-url">{{ parse_url(config('app.url'), PHP_URL_HOST) }} › article › <span data-serp-url>{{ $a->slug ?: 'nouvel-article' }}</span></span><span class="serp-t"><span data-serp-t>{{ $a->seoTitle() ?: 'Titre de l’article' }}</span> | {{ setting('name') }}</span><span class="serp-d" data-serp-d>{{ $a->seoDescription() ?: 'Description de l’article.' }}</span></div>
        @if ($a->exists)<p class="form-label mt-3 mb-1">Aperçu au partage (WhatsApp, Facebook, LinkedIn, X)</p>
        <div class="share-pv"><img src="{{ \App\Services\OgImage::shareUrl($a) }}" alt="Image affichée lors du partage" width="1200" height="630" loading="lazy"><div><span>{{ parse_url(config('app.url'), PHP_URL_HOST) }}</span><b>{{ $a->seoTitle() }}</b><small>{{ $a->seoDescription() }}</small></div></div>
        <p class="note mt-2 mb-0">Après un changement d’image, enregistrez pour mettre l’aperçu à jour. Déjà partagé avec l’ancien aperçu ? Actualisez-le sur <a href="https://developers.facebook.com/tools/debug/?q={{ urlencode($a->url()) }}" target="_blank" rel="noopener">Facebook</a> ou <a href="https://www.linkedin.com/post-inspector/inspect/{{ urlencode($a->url()) }}" target="_blank" rel="noopener">LinkedIn</a>.</p>@endif
        @if ($a->exists)<p class="form-label mt-3 mb-1">Visuels réseaux sociaux <span class="meta">· gabarit {{ $a->rubrique?->name ?? 'VOX' }}</span></p>
        <div class="social-pv">@foreach (\App\Services\SocialCard::FORMATS as $f => [$fl, $fw, $fh])
          <a href="{{ route('admin.articles.social', [$a->id, $f, 'dl' => 1, 'v' => substr(md5($a->updated_at), 0, 6)]) }}" title="Télécharger : {{ $fl }} ({{ $fw }}×{{ $fh }})"><img src="{{ route('admin.articles.social', [$a->id, $f, 'v' => substr(md5($a->updated_at), 0, 6)]) }}" alt="Visuel {{ $fl }}" width="{{ $fw }}" height="{{ $fh }}" loading="lazy"><span>{{ strtok($fl, ' ') }}<small>{{ $fw }}×{{ $fh }}</small></span></a>@endforeach</div>
        <p class="note mt-2 mb-0">Cliquez sur un format pour le télécharger. Photo de couverture, titre, nature et date sont repris de l’article ; enregistrez après un changement pour mettre les visuels à jour.</p>@endif
        <p class="note mt-2 mb-0">Généré automatiquement : image de partage 1200×630, données structurées NewsArticle{{ $a->type === 'interview' ? ' + FAQ' : '' }}{{ $a->type === 'factcheck' ? ' + ClaimReview' : '' }}, version Markdown pour les IA, ping IndexNow à la publication.</p>
      </div>
      <div class="fiche-edit"><label class="form-label" for="e-so">Sources (une par ligne)</label><textarea id="e-so" name="sources_text" rows="3" class="form-control" placeholder="Entretien avec…, rapport…, document…">{{ old('sources_text', implode("\n", $a->sources ?? [])) }}</textarea><p class="note mb-0">Les articles sourcés sont mieux cités par les moteurs de réponse IA.</p></div>
      <div class="fiche-edit" data-show-type="projet"><h2 class="h-sm">Fiche de l’innovation</h2>
        <div class="row g-2">@foreach (['statut' => 'Statut', 'porteur' => 'Porteur', 'pays' => 'Pays', 'domaine' => 'Domaine', 'debut' => 'Début', 'licence' => 'Licence'] as $k => $l)<div class="col-sm-6"><label class="form-label" for="fi-{{ $k }}">{{ $l }}</label><input id="fi-{{ $k }}" name="fiche[{{ $k }}]" class="form-control" value="{{ old('fiche.'.$k, $a->fiche[$k] ?? '') }}"></div>@endforeach</div></div>
      <div class="fiche-edit" data-show-type="factcheck"><h2 class="h-sm">Verdict du fact-check</h2>
        <div class="row g-2"><div class="col-sm-6"><label class="form-label" for="vd-l">Verdict</label><select id="vd-l" name="verdict[label]" class="form-select"><option value="">—</option>@foreach (['Faux', 'Trompeur', 'Exagéré', 'Imprécis', 'Plutôt vrai', 'Vrai'] as $v)<option @selected(old('verdict.label', $a->verdict['label'] ?? '') === $v)>{{ $v }}</option>@endforeach</select></div>
          <div class="col-12"><label class="form-label" for="vd-t">Explication</label><input id="vd-t" name="verdict[text]" class="form-control" value="{{ old('verdict.text', $a->verdict['text'] ?? '') }}"></div></div></div>
      <details class="fiche-edit" @if ($a->startup) open @endif><summary class="h-sm">Fiche startup (facultatif)</summary>
        <div class="row g-2 mt-1">@foreach (['secteur' => 'Secteur', 'pays' => 'Pays', 'creation' => 'Création', 'stade' => 'Stade', 'equipe' => 'Équipe'] as $k => $l)<div class="col-sm-6"><label class="form-label" for="su-{{ $k }}">{{ $l }}</label><input id="su-{{ $k }}" name="startup[{{ $k }}]" class="form-control" value="{{ old('startup.'.$k, $a->startup[$k] ?? '') }}"></div>@endforeach</div></details>
      @if ($canPublish && $st !== 'brouillon')<button class="btn btn-ghost" type="submit" name="action" value="unpublish">Repasser en brouillon</button>@endif
      @if ($a->exists && (auth()->user()->canDo('edit-others')))<button class="btn btn-ghost danger-t" type="submit" form="del-art" data-confirm="Supprimer définitivement cet article ?">Supprimer l’article</button>@endif
    </div>
  </aside>
  <dialog class="ae-dialog" data-writing-dialog aria-labelledby="ae-dl"><label class="form-label" for="ae-di" id="ae-dl"></label><input id="ae-di" class="form-control" type="text" autocomplete="off"><p class="field-err" hidden></p><div class="d-flex gap-2 justify-content-end mt-3"><button type="button" class="btn btn-ghost btn-sm" data-no>Annuler</button><button type="button" class="btn btn-red btn-sm" data-yes>Valider</button></div></dialog>
  <script src="{{ asset('assets/js/editor.js') }}?v={{ filemtime(public_path('assets/js/editor.js')) }}" defer></script>
</form>
@if ($a->exists)<form id="del-art" method="POST" action="{{ route('admin.articles.destroy', $a->id) }}" hidden>@csrf @method('DELETE')</form>@endif
@endsection
