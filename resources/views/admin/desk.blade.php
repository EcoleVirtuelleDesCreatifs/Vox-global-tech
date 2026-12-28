@extends('layouts.admin')
@section('title', 'Desk VOX')
@section('content')
@if (($running && $tab === 'sujets') || ($tab === 'retenus' && $kept->contains(fn ($t) => $t->inProgress())))<span data-reload="15" hidden></span>@endif
<div class="adm-head"><div><h1>Desk VOX</h1><p class="muted mb-0">L’actualité repérée pour vous. Rien n’est publié sans votre validation.</p></div>
  <form method="POST" action="{{ route('admin.desk.refresh') }}">@csrf<button class="btn btn-red" type="submit" @disabled($running)>{{ $running ? 'Préparation en cours…' : 'Actualiser les sujets' }}</button></form></div>
@php($next = collect(\App\Services\Desk\NewsDesk::hours())->first(fn ($h) => $h > now()->hour))
@if (setting('desk_on'))<p class="meta mb-3">Éditions à {{ collect(\App\Services\Desk\NewsDesk::hours())->map(fn ($h) => $h.' h')->join(', ', ' et ') }}. Prochaine : {{ $next ? $next.' h' : 'demain à '.\App\Services\Desk\NewsDesk::hours()[0].' h' }}.</p>@endif

<div class="kpis dk-kpis">
  <div class="kpi"><span>Titres lus en 24 h</span><strong>{{ nf($read) }}</strong></div>
  <div class="kpi"><span>Sources lisibles</span><strong>{{ $sources->where('active', true)->whereNull('error')->whereNotNull('last_ok_at')->count() }} / {{ $sources->where('active', true)->count() }}</strong></div>
  <div class="kpi"><span>Brouillons à relire</span><strong>{{ $kept->filter(fn ($t) => $t->needsReview() && $t->article_id)->count() }}</strong></div>
  <div class="kpi">@if (\App\Services\Desk\Ai::free())<span>Coût du mois</span><strong>Gratuit</strong><em>{{ $ready ? 'moteur : '.\App\Services\Desk\Ai::info()['name'] : 'moteur à connecter' }}</em>@else<span>Dépense IA du mois</span><strong>{{ nf($cost, 2) }} $</strong><em>plafond {{ nf(setting('desk_budget')) }} $</em>@endif</div>
</div>

<div class="tabs" role="group" aria-label="Sections">
  @foreach ($tabs as $k => $l)<a href="{{ route('admin.desk', $k === 'sujets' ? [] : ['onglet' => $k]) }}" @if ($tab === $k) aria-current="true" @endif>{{ $l }}@if ($k === 'sujets' && $topics->count()) ({{ $topics->count() }})@elseif ($k === 'retenus' && $kept->count()) ({{ $kept->count() }})@elseif ($k === 'sources') ({{ $sources->count() }})@endif</a>@endforeach
</div>

@switch($tab)
@case('sujets')
  @if ($running)<div class="dk-note" role="status">La veille est en cours. La page s’actualise toute seule, comptez une à trois minutes.</div>
  @elseif (! $ready)<div class="dk-note"><b>Mode simple.</b> Seuls les sujets déjà en français sont affichés, sans angle conseillé.@if (! empty($state['hidden'])) <b>{{ $state['hidden'] }} titres en anglais attendent l’IA</b> pour être traduits.@endif @can('settings')<a href="{{ route('admin.desk', ['onglet' => 'reglages']) }}">Connectez le moteur gratuit</a> pour obtenir les sujets et les articles en français.@else Un administrateur peut activer l’IA dans les réglages.@endcan</div>
  @elseif (! empty($state['note']) && $state['note'] !== 'sans-cle')<div class="dk-note warn"><b>IA indisponible.</b> {{ $state['note'] }} Les sujets ci-dessous viennent du classement simple.</div>@endif
  <p class="meta mb-3">@if ($theme)Fil rouge du jour : <b>{{ $theme }}</b>. @endif @if (! empty($state['at']))Liste préparée {{ \Illuminate\Support\Carbon::parse($state['at'])->locale('fr')->diffForHumans() }}.@endif</p>
  <div class="inbox">
  @php($ed = false)
  @forelse ($topics as $t)
    @if ($ed !== $t->edition)@php($ed = $t->edition)<h2 class="dk-ed">{{ $ed === null ? 'Sujets du jour' : 'Édition de '.$ed.' h' }}</h2>@endif
    <article class="panel dk">
      <div class="dk-top"><span class="dk-score" title="Intérêt pour vos lecteurs">{{ $t->score }}<small>/10</small></span>
        <div><p class="meta mb-1">@if ($t->isHot())<span class="dk-hot">À chaud</span> @endif @if ($t->latestAt())Repéré {{ $t->latestAt()->locale('fr')->diffForHumans() }} · @endif{{ $t->rubrique?->name ?? 'Rubrique à choisir' }} · <span class="{{ $t->mediaCount() > 1 ? 'dk-ok' : 'dk-one' }}">{{ $t->mediaCount() > 1 ? $t->mediaCount().' sources' : 'Une seule source, à confirmer' }}</span></p><h2>{{ $t->title }}</h2>@if (\App\Support\Language::isEnglish($t->title))<p class="meta mb-0 mt-1">{{ $ready ? 'Titre d’origine en anglais : « Actualiser les sujets » le propose en français.' : 'Titre d’origine en anglais. Il sera traduit dès que le moteur est connecté.' }}</p>@endif</div></div>
      @if ($t->angle)<p class="mb-2"><b>Angle :</b> {{ $t->angle }}</p>@endif
      @if ($t->why)<p class="muted mb-2">{{ $t->why }}</p>@endif
      <ul class="dk-src">@foreach ($t->sources as $s)<li><a href="{{ $s['url'] }}" target="_blank" rel="noopener noreferrer">{{ $s['name'] }}</a><span>{{ $s['title'] }}</span></li>@endforeach</ul>
      <form method="POST" action="{{ route('admin.desk.status', $t) }}" class="d-flex gap-2 flex-wrap">@csrf <button class="btn btn-red btn-sm" type="submit" formaction="{{ route('admin.desk.draft', $t) }}">Rédiger et ouvrir l’article</button><button class="btn btn-ghost btn-sm" name="status" value="retenu" type="submit">Retenir</button><button class="btn btn-ghost btn-sm" name="status" value="écarté" type="submit">Écarter</button></form>
      @include('admin.desk-edit', ['t' => $t])
    </article>
  @empty
    <div class="empty"><p>{{ $state ? 'Plus aucun sujet en attente aujourd’hui.' : 'Aucun sujet pour l’instant.' }} Cliquez sur « Actualiser les sujets » pour lancer la veille.</p></div>
  @endforelse
  </div>
  @break
@case('retenus')
  <div class="panel tx">
  @forelse ($kept as $t)
    @php($st = match (true) { $t->inProgress() => ['sched', \App\Models\NewsTopic::STEPS[$t->draft_state].'…'], $t->draft_state === 'echec' => ['dk-ko', 'Échec'], $t->article?->status === 'programmé' => ['ok', 'Programmé'], $t->needsReview() && $t->article => ['sched', 'À relire'], (bool) $t->article => ['draft', 'Brouillon'], default => ['draft', 'À écrire'] })
    <div class="tx-row dk-kept"><div><b>{{ $t->article?->title ?? $t->title }}</b><span class="meta d-block">{{ ($t->article?->rubrique ?? $t->rubrique)?->name ?? 'Sans rubrique' }}@if ($t->article) · créneau du {{ $t->article->published_at?->format('d/m à H:i') }}@else · retenu le {{ $t->updated_at->format('d/m') }}@endif @if ($t->draft_state === 'echec')<span class="dk-err d-block">{{ $t->draft_error }}</span>@endif</span></div>
      @if ($t->inProgress() && ! $t->article)<a class="mini-btn" href="{{ route('admin.desk.writing', $t) }}">Suivre</a>@endif
      <span class="status {{ $st[0] }}">{{ $st[1] }}</span>
      @if ($t->article)<a class="mini-btn {{ $t->needsReview() ? 'dk-main' : '' }}" href="{{ route('admin.articles.edit', $t->article_id) }}">{{ $t->needsReview() ? 'Relire et modifier' : 'Modifier' }}</a>@endif
      @if (! $t->inProgress() && (! $t->article || $t->draft_state === 'echec'))
        <form method="POST" action="{{ route('admin.desk.draft', $t) }}" class="inline-form">@csrf<button class="mini-btn dk-main" type="submit">{{ $t->draft_state === 'echec' ? 'Réessayer' : 'Rédiger et ouvrir l’article' }}</button></form>
      @endif
      @if (! $t->article && ! $t->inProgress())<a class="mini-btn" href="{{ route('admin.articles.create', ['sujet' => $t->id]) }}">Page vide</a>
      <form method="POST" action="{{ route('admin.desk.status', $t) }}" class="inline-form">@csrf<button class="mini-btn" name="status" value="écarté" type="submit">Écarter</button></form>
      <div class="dk-full">@include('admin.desk-edit', ['t' => $t])</div>@endif</div>
  @empty<div class="empty"><p>Les sujets que vous choisissez arrivent ici : en rédaction, à relire ou programmés. Une fois en ligne, un article se retrouve dans « Articles ».</p></div>
  @endforelse
  </div>
  <p class="note mt-2">Un brouillon de l’IA ne peut pas être publié tant que sa relecture n’est pas confirmée dans l’article.</p>
  @break
@case('sources')
  <div class="panel tx">
  @foreach ($sources as $s)
    <div class="tx-row"><div><b>{{ $s->name }}</b><span class="meta d-block dk-url">{{ $s->zone }} · {{ $s->html ? 'page du site' : 'flux' }} · {{ parse_url($s->url, PHP_URL_HOST) }}@if ($s->error) · <span class="dk-err">{{ $s->error }}</span>@endif</span></div>
      @php($st = ! $s->active ? ['draft', 'En pause'] : ($s->error ? ['sched', 'À corriger'] : ($s->last_ok_at ? ['ok', $s->items_count.' en 24 h'] : ['draft', 'Pas encore lue'])))
      <span class="status {{ $st[0] }}">{{ $st[1] }}</span>
      <form method="POST" action="{{ route('admin.desk.source.toggle', $s) }}" class="inline-form">@csrf<button class="mini-btn" type="submit" aria-label="{{ $s->active ? 'Mettre en pause' : 'Activer' }} {{ $s->name }}">{{ $s->active ? 'Pause' : 'Activer' }}</button></form>
      <form method="POST" action="{{ route('admin.desk.source.destroy', $s) }}" class="inline-form">@csrf @method('DELETE')<button class="mini-btn danger" type="submit" aria-label="Supprimer {{ $s->name }}" data-confirm="Supprimer la source {{ $s->name }} ?" data-confirm-text="Les sujets déjà retenus sont conservés.">Supprimer</button></form></div>
  @endforeach
  </div>
  <form class="panel mt-3" method="POST" action="{{ route('admin.desk.source.store') }}">@csrf<h2>Ajouter une source</h2>
    <div class="row g-3 align-items-end"><div class="col-md-4"><label class="form-label" for="ds-n">Nom</label><input id="ds-n" name="name" class="form-control" required maxlength="80" value="{{ old('name') }}"></div>
      <div class="col-md-4"><label class="form-label" for="ds-u">Adresse du site ou du flux</label><input id="ds-u" name="url" type="url" class="form-control" placeholder="https://…" required maxlength="500" value="{{ old('url') }}"></div>
      <div class="col-md-2"><label class="form-label" for="ds-z">Type</label><select id="ds-z" name="zone" class="form-select">@foreach (\App\Models\NewsSource::ZONES as $z)<option @selected(old('zone') === $z)>{{ $z }}</option>@endforeach</select></div>
      <div class="col-md-2"><button class="btn btn-ink w-100" type="submit">Ajouter</button></div></div>
    <p class="note mt-2 mb-0">L’adresse est testée avant l’ajout. Seuls le titre, le lien et un court résumé sont conservés.</p></form>
  @break
@case('reglages')
  @unless ($cron)<div class="dk-note warn"><b>Tâche automatique inactive.</b> Sans elle, les trois éditions et leurs e-mails ne partent pas seuls ; les boutons fonctionnent quand même. À ajouter une seule fois dans les tâches planifiées (cron) de votre hébergeur, chaque minute : <code>php {{ base_path('artisan') }} schedule:run</code></div>@endunless
  <form method="POST" action="{{ route('admin.desk.settings') }}" autocomplete="off" class="dk-set">@csrf @method('PUT')
    @php($A = \App\Services\Desk\Ai::class)
    <section class="panel"><h2>Moteur de rédaction</h2>
      <p class="muted">La veille, la recherche et la lecture des sources sont faites par votre site. Le moteur choisi ici sert à trier les sujets, à écrire en français et à relire les faits.</p>
      <div class="row g-3"><div class="col-md-6"><label class="form-label" for="dk-p">Moteur</label><select id="dk-p" name="desk_provider" class="form-select">@foreach ($A::PROVIDERS as $k => $p)<option value="{{ $k }}" @selected(old('desk_provider', $A::provider()) === $k)>{{ $p['label'] }}</option>@endforeach</select>
          @foreach ($A::PROVIDERS as $k => $p)<p class="note mt-1 mb-0 dk-if dk-if-{{ $k }}">@if ($k === 'local')Installez un serveur compatible, par exemple Ollama, sur une machine à vous joignable depuis Internet.@else Créez votre clé sur <a href="{{ $p['site'] }}" target="_blank" rel="noopener noreferrer">{{ parse_url($p['site'], PHP_URL_HOST) }}</a>.@if ($p['free']) Sans carte bancaire, dans la limite d’un quota quotidien. Les textes envoyés peuvent servir à améliorer le service : n’y mettez rien de confidentiel.@else Service payant, facturé à l’usage.@endif @endif</p>@endforeach</div>
        <div class="col-md-6"><label class="form-label" for="dk-k">Clé</label><input id="dk-k" name="desk_key" type="password" class="form-control" autocomplete="new-password" spellcheck="false" maxlength="300" placeholder="{{ $keyHint ? 'Enregistrée, se termine par '.$keyHint : 'Collez votre clé ici' }}">
          <p class="note mt-1 mb-0">Chiffrée, et jamais réaffichée. @if ($keyHint)Laissez vide pour la garder.@endif</p>
          @if ($ready)<p class="d-flex gap-2 mt-2 mb-0"><button class="mini-btn" type="submit" form="dk-test">Tester la connexion</button>@if (filled(setting('desk_key')))<button class="mini-btn danger" type="submit" form="dk-del" data-confirm="Supprimer la clé ?" data-confirm-text="La rédaction s’arrête, le classement simple prend le relais.">Supprimer la clé</button>@endif</p>@endif</div>
        <div class="col-md-6 dk-if dk-if-local"><label class="form-label" for="dk-u">Adresse du serveur</label><input id="dk-u" name="desk_url" type="url" class="form-control" maxlength="300" placeholder="https://mon-serveur.com/v1" value="{{ old('desk_url', setting('desk_url')) }}"></div>
        <div class="col-md-6 dk-if dk-if-local"><label class="form-label" for="dk-lm">Nom du modèle</label><input id="dk-lm" name="desk_local_model" class="form-control" maxlength="120" value="{{ old('desk_local_model', setting('desk_local_model')) }}"></div>
        <div class="col-md-6 dk-if dk-if-claude"><label class="form-label" for="dk-m">Modèle Claude</label><select id="dk-m" name="desk_model" class="form-select">@foreach ($A::MODELS as $k => $l)<option value="{{ $k }}" @selected(old('desk_model', $A::model()) === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-6 dk-if dk-if-claude"><label class="form-label" for="dk-b">Plafond de dépense par mois, en dollars</label><input id="dk-b" name="desk_budget" type="number" min="1" max="500" class="form-control" value="{{ old('desk_budget', setting('desk_budget')) }}" required><p class="note mt-1 mb-0">Déjà dépensé ce mois-ci : {{ nf($cost, 2) }} $.</p></div></div></section>
    <section class="panel"><h2>Veille et éditions</h2>
      <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="dk-on" name="desk_on" value="1" @checked(setting('desk_on'))><label class="form-check-label" for="dk-on">Lire les sources chaque heure et préparer les sujets automatiquement</label></div>
      <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" id="dk-mail" name="desk_mail" value="1" @checked(setting('desk_mail'))><label class="form-check-label" for="dk-mail">M’envoyer un e-mail pour les sujets et les brouillons prêts</label></div>
      <div class="row g-3"><div class="col-sm-6"><label class="form-label" for="dk-h">Heures des éditions</label><input id="dk-h" name="desk_hours" class="form-control" required maxlength="60" value="{{ old('desk_hours', implode(', ', \App\Services\Desk\NewsDesk::hours())) }}"><p class="note mt-1 mb-0">Séparées par des virgules, heure d’Abidjan : 7, 12, 17.</p></div>
        <div class="col-sm-6"><label class="form-label" for="dk-c">Sujets proposés par édition</label><input id="dk-c" name="desk_count" type="number" min="3" max="15" class="form-control" value="{{ old('desk_count', setting('desk_count')) }}" required></div></div>
      <h3 class="h-sm mt-4">Fil rouge de la semaine</h3>
      <div class="row g-2">@foreach (\App\Services\Desk\NewsDesk::DAYS as $i => $d)<div class="col-md-6 dk-day"><label for="dk-d{{ $i }}">{{ $d }}</label><input id="dk-d{{ $i }}" name="desk_week[]" class="form-control" maxlength="120" value="{{ old('desk_week.'.$i, setting('desk_week')[$i] ?? '') }}"></div>@endforeach</div></section>
    <section class="panel"><h2>Rédaction</h2>
      <div class="row g-3"><div class="col-sm-6 col-lg-3"><label class="form-label" for="dk-w">Longueur</label><select id="dk-w" name="desk_words" class="form-select">@foreach ([400, 600, 900, 1200] as $w)<option value="{{ $w }}" @selected((int) old('desk_words', setting('desk_words')) === $w)>{{ $w }} mots</option>@endforeach</select></div>
        <div class="col-sm-6 col-lg-3"><label class="form-label" for="dk-r">Recherches (Claude)</label><input id="dk-r" name="desk_searches" type="number" min="1" max="6" class="form-control" value="{{ old('desk_searches', setting('desk_searches')) }}" required></div>
        <div class="col-sm-6 col-lg-3"><label class="form-label" for="dk-a">Signature</label><select id="dk-a" name="desk_author" class="form-select">@foreach ($authors as $au)<option value="{{ $au->id }}" @selected((int) old('desk_author', \App\Services\Desk\Writer::authorId()) === $au->id)>{{ $au->name }}</option>@endforeach</select></div>
        <div class="col-sm-6 col-lg-3"><label class="form-label" for="dk-sl">Créneaux de publication</label><input id="dk-sl" name="desk_slots" class="form-control" value="{{ old('desk_slots', setting('desk_slots')) }}" required maxlength="120"></div>
        <div class="col-12"><div class="dk-note mb-3"><b>Toujours appliqués.</b> L’angle africain, et votre ligne éditoriale officielle ({{ \App\Services\Desk\Charter::VERSION }}) : trois piliers, style, proscriptions, distinction entre faits, annonces et opinions, objectifs des rubriques.<details class="dk-edit"><summary>Lire la charte appliquée</summary><p class="mt-2 mb-2" style="white-space:pre-line">{{ \App\Services\Desk\Charter::PILLARS }}</p><p class="mb-2" style="white-space:pre-line">{{ \App\Services\Desk\Charter::STYLE }}</p><p class="mb-0" style="white-space:pre-line">{{ \App\Services\Desk\Charter::RUBRIQUES }}</p></details></div><label class="form-label" for="dk-st">Vos consignes complémentaires</label><textarea id="dk-st" name="desk_style" rows="8" class="form-control" maxlength="4000" required>{{ old('desk_style', setting('desk_style')) }}</textarea></div>
        <div class="col-12"><label class="form-label" for="dk-l">Style appris de vos corrections</label><textarea id="dk-l" name="desk_learned" rows="5" class="form-control" maxlength="4000" placeholder="Se remplit avec le bouton ci-dessous. Vous pouvez aussi écrire vos propres règles.">{{ old('desk_learned', setting('desk_learned')) }}</textarea>
          <p class="d-flex gap-2 align-items-center flex-wrap mt-2 mb-0"><button class="mini-btn" type="submit" form="dk-learn" @disabled(! $ready || $learnable < 2)>Apprendre de mes corrections</button><span class="note">{{ $learnable }} brouillon(s) corrigé(s) puis publié(s) ; il en faut au moins 2.</span></p></div></div></section>
    <button class="btn btn-red" type="submit">Enregistrer les réglages</button></form>
  <form id="dk-test" method="POST" action="{{ route('admin.desk.key.test') }}" hidden>@csrf</form>
  <form id="dk-del" method="POST" action="{{ route('admin.desk.key.forget') }}" hidden>@csrf @method('DELETE')</form>
  <form id="dk-learn" method="POST" action="{{ route('admin.desk.learn') }}" hidden>@csrf</form>
  @break
@endswitch
@endsection
