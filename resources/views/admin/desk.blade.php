@extends('layouts.admin')
@section('title', 'Desk VOX')
@section('content')
@if ($running)<meta http-equiv="refresh" content="15">@endif
<div class="adm-head"><div><h1>Desk VOX</h1><p class="muted mb-0">L’actualité repérée pour vous. Rien n’est publié sans votre validation.</p></div>
  <form method="POST" action="{{ route('admin.desk.refresh') }}">@csrf<button class="btn btn-red" type="submit" @disabled($running)>{{ $running ? 'Préparation en cours…' : 'Actualiser les sujets' }}</button></form></div>

<div class="kpis dk-kpis">
  <div class="kpi"><span>Titres lus en 24 h</span><strong>{{ nf($read) }}</strong></div>
  <div class="kpi"><span>Sources lisibles</span><strong>{{ $sources->where('active', true)->whereNull('error')->whereNotNull('last_ok_at')->count() }} / {{ $sources->where('active', true)->count() }}</strong></div>
  <div class="kpi"><span>Sujets à écrire</span><strong>{{ $kept->whereNull('article_id')->count() }}</strong></div>
  <div class="kpi"><span>Dépense IA du mois</span><strong>{{ nf($cost, 2) }} $</strong><em>plafond {{ nf(setting('desk_budget')) }} $</em></div>
</div>

<div class="tabs" role="group" aria-label="Sections">
  @foreach ($tabs as $k => $l)<a href="{{ route('admin.desk', $k === 'sujets' ? [] : ['onglet' => $k]) }}" @if ($tab === $k) aria-current="true" @endif>{{ $l }}@if ($k === 'sujets' && $topics->count()) ({{ $topics->count() }})@elseif ($k === 'retenus' && $kept->count()) ({{ $kept->count() }})@elseif ($k === 'sources') ({{ $sources->count() }})@endif</a>@endforeach
</div>

@switch($tab)
@case('sujets')
  @if ($running)<div class="dk-note" role="status">La veille est en cours. La page s’actualise toute seule, comptez une à trois minutes.</div>
  @elseif (! $ready)<div class="dk-note"><b>Mode simple.</b> Les sujets sont classés automatiquement, dans leur langue d’origine et sans angle conseillé. Ajoutez la clé <code>ANTHROPIC_API_KEY</code> dans le fichier <code>.env</code> pour activer l’IA.</div>
  @elseif (! empty($state['note']) && $state['note'] !== 'sans-cle')<div class="dk-note warn"><b>IA indisponible.</b> {{ $state['note'] }} Les sujets ci-dessous viennent du classement simple.</div>@endif
  <p class="meta mb-3">Fil rouge du jour : <b>{{ $theme }}</b>@if (! empty($state['at'])) · préparé {{ \Illuminate\Support\Carbon::parse($state['at'])->locale('fr')->diffForHumans() }}@endif</p>
  <div class="inbox">
  @forelse ($topics as $t)
    <article class="panel dk">
      <div class="dk-top"><span class="dk-score" title="Intérêt pour vos lecteurs">{{ $t->score }}<small>/10</small></span>
        <div><p class="meta mb-1">{{ $t->rubrique?->name ?? 'Rubrique à choisir' }} · <span class="{{ $t->mediaCount() > 1 ? 'dk-ok' : 'dk-one' }}">{{ $t->mediaCount() > 1 ? $t->mediaCount().' sources' : 'Une seule source, à confirmer' }}</span></p><h2>{{ $t->title }}</h2></div></div>
      @if ($t->angle)<p class="mb-2"><b>Angle :</b> {{ $t->angle }}</p>@endif
      @if ($t->why)<p class="muted mb-2">{{ $t->why }}</p>@endif
      <ul class="dk-src">@foreach ($t->sources as $s)<li><a href="{{ $s['url'] }}" target="_blank" rel="noopener noreferrer">{{ $s['name'] }}</a><span>{{ $s['title'] }}</span></li>@endforeach</ul>
      <form method="POST" action="{{ route('admin.desk.status', $t) }}" class="d-flex gap-2">@csrf<button class="btn btn-ink btn-sm" name="status" value="retenu" type="submit">Retenir</button><button class="btn btn-ghost btn-sm" name="status" value="écarté" type="submit">Écarter</button></form>
    </article>
  @empty
    <div class="empty"><p>{{ $state ? 'Plus aucun sujet en attente aujourd’hui.' : 'Aucun sujet pour l’instant.' }} Cliquez sur « Actualiser les sujets » pour lancer la veille.</p></div>
  @endforelse
  </div>
  @break
@case('retenus')
  <div class="panel tx">
  @forelse ($kept as $t)
    <div class="tx-row dk-kept"><div><b>{{ $t->title }}</b><span class="meta d-block">{{ $t->rubrique?->name ?? 'Sans rubrique' }} · {{ $t->mediaCount() }} source(s) · retenu le {{ $t->updated_at->format('d/m') }}</span></div>
      @if ($t->article)<a class="mini-btn" href="{{ route('admin.articles.edit', $t->article_id) }}">Ouvrir l’article</a>@else<a class="mini-btn" href="{{ route('admin.articles.create', ['sujet' => $t->id]) }}">Écrire</a>
      <form method="POST" action="{{ route('admin.desk.status', $t) }}" class="inline-form">@csrf<button class="mini-btn" name="status" value="proposé" type="submit">Remettre</button></form>@endif</div>
  @empty<div class="empty"><p>Les sujets que vous retenez arrivent ici, prêts à être écrits.</p></div>
  @endforelse
  </div>
  @break
@case('sources')
  <div class="panel tx">
  @foreach ($sources as $s)
    <div class="tx-row"><div><b>{{ $s->name }}</b><span class="meta d-block dk-url">{{ $s->zone }} · {{ parse_url($s->url, PHP_URL_HOST) }}@if ($s->error) · <span class="dk-err">{{ $s->error }}</span>@endif</span></div>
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
  <form class="panel" method="POST" action="{{ route('admin.desk.settings') }}">@csrf @method('PUT')
    <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" id="dk-on" name="desk_on" value="1" @checked(setting('desk_on'))><label class="form-check-label" for="dk-on">Lire les sources chaque heure et préparer les sujets à 7 h</label></div>
    <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" id="dk-mail" name="desk_mail" value="1" @checked(setting('desk_mail'))><label class="form-check-label" for="dk-mail">Envoyer les sujets par e-mail chaque matin</label></div>
    <div class="row g-3"><div class="col-md-4"><label class="form-label" for="dk-c">Nombre de sujets par jour</label><input id="dk-c" name="desk_count" type="number" min="3" max="15" class="form-control" value="{{ old('desk_count', setting('desk_count')) }}" required></div>
      <div class="col-md-4"><label class="form-label" for="dk-b">Plafond IA par mois, en dollars</label><input id="dk-b" name="desk_budget" type="number" min="1" max="500" class="form-control" value="{{ old('desk_budget', setting('desk_budget')) }}" required></div></div>
    <p class="note mt-3">Clé API Claude : <b>{{ $ready ? 'enregistrée' : 'absente' }}</b>. Elle se place uniquement dans le fichier <code>.env</code> du serveur. Une fois le plafond atteint, l’IA s’arrête et le classement simple prend le relais.</p>
    <button class="btn btn-red" type="submit">Enregistrer</button></form>
  @break
@endswitch
@endsection
