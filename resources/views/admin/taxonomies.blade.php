@extends('layouts.admin')
@section('title', $tabs[$tab])
@section('content')
<div class="adm-head"><div><h1>Rubriques et dossiers</h1><p class="muted mb-0">{{ ['rubriques' => 'Les rubriques forment le menu du site, dans l’ordre ci-dessous.', 'thematiques' => 'Les thématiques classent les contenus par domaine.', 'dossiers' => 'Un dossier regroupe plusieurs articles autour d’un même sujet.', 'opportunites' => 'Emplois, formations et appels affichés dans Campus & Carrières.'][$tab] }}</p></div></div>
<div class="tabs" role="group" aria-label="Sections">
  @foreach ($tabs as $k => $l)<a href="{{ route('admin.rubriques', $k === 'rubriques' ? [] : ['onglet' => $k]) }}" @if ($tab === $k) aria-current="true" @endif>{{ $l }} ({{ $counts[$k] }})</a>@endforeach
</div>

<div class="panel tx">
@switch($tab)
@case('rubriques')
  @foreach ($rubriques as $r)
    <details class="tx-item"><summary><span class="tx-n">{{ $r->name }}</span><span class="meta tx-m">{{ $r->articles_count }} article(s) · {{ count($r->subs ?? []) }} sous-rubrique(s)</span></summary>
      <div class="tx-body">
        <form method="POST" action="{{ route('admin.rubriques.update', $r->id) }}" class="row g-3">@csrf @method('PUT')
          <div class="col-md-6"><label class="form-label" for="ru-n{{ $r->id }}">Nom</label><input id="ru-n{{ $r->id }}" name="name" class="form-control" value="{{ $r->name }}" required maxlength="60"></div>
          <div class="col-md-6"><label class="form-label" for="ru-p{{ $r->id }}">Pilier</label><input id="ru-p{{ $r->id }}" name="pillar" class="form-control" value="{{ $r->pillar }}" maxlength="60"></div>
          <div class="col-12"><label class="form-label" for="ru-m{{ $r->id }}">Promesse</label><input id="ru-m{{ $r->id }}" name="promise" class="form-control" value="{{ $r->promise }}" maxlength="200"></div>
          <div class="col-12"><label class="form-label" for="ru-d{{ $r->id }}">Description pour Google</label><textarea id="ru-d{{ $r->id }}" name="description" rows="2" class="form-control" maxlength="400">{{ $r->description }}</textarea></div>
          <div class="col-12"><label class="form-label" for="ru-s{{ $r->id }}">Sous-rubriques (séparées par des virgules)</label><textarea id="ru-s{{ $r->id }}" name="subs" rows="2" class="form-control" maxlength="600">{{ implode(', ', $r->subs ?? []) }}</textarea></div>
          <div class="col-12 d-flex gap-2 flex-wrap align-items-center"><button class="btn btn-red btn-sm" type="submit">Enregistrer</button><a class="btn btn-ghost btn-sm" href="{{ route('rubrique', $r) }}" target="_blank">Voir</a>
            <span class="tx-move"><button type="submit" form="mr-{{ $r->id }}" name="sens" value="haut" aria-label="Monter {{ $r->name }}" title="Monter" @disabled($loop->first)>↑</button><button type="submit" form="mr-{{ $r->id }}" name="sens" value="bas" aria-label="Descendre {{ $r->name }}" title="Descendre" @disabled($loop->last)>↓</button></span>
            @if ($r->articles_count)<span class="note ms-auto">Videz la rubrique pour pouvoir la supprimer.</span>@else<button class="mini-btn danger ms-auto" type="submit" form="dr-{{ $r->id }}" data-confirm="Supprimer la rubrique {{ $r->name }} ?">Supprimer</button>@endif</div>
        </form>
        <form id="mr-{{ $r->id }}" method="POST" action="{{ route('admin.rubriques.move', $r->id) }}" hidden>@csrf</form>
        <form id="dr-{{ $r->id }}" method="POST" action="{{ route('admin.rubriques.destroy', $r->id) }}" hidden>@csrf @method('DELETE')</form>
      </div></details>
  @endforeach
  <form class="tx-add" method="POST" action="{{ route('admin.rubriques.store') }}">@csrf<label for="nr" class="visually-hidden">Nouvelle rubrique</label><input id="nr" name="name" class="form-control" placeholder="Nouvelle rubrique" required maxlength="60"><button class="btn btn-ink" type="submit">Ajouter</button></form>
  @break
@case('thematiques')
  @foreach ($themes as $t)
    <div class="tx-row"><a href="{{ route('theme', $t) }}" target="_blank">{{ $t->name }}</a><span class="meta">{{ $t->articles_count }} article(s)</span>
      <form method="POST" action="{{ route('admin.themes.destroy', $t->id) }}" class="inline-form">@csrf @method('DELETE')<button class="mini-btn danger" type="submit" aria-label="Supprimer {{ $t->name }}" data-confirm="Supprimer la thématique {{ $t->name }} ?" data-confirm-text="Les articles sont conservés.">Supprimer</button></form></div>
  @endforeach
  <form class="tx-add" method="POST" action="{{ route('admin.themes.store') }}">@csrf<label for="nt" class="visually-hidden">Nouvelle thématique</label><input id="nt" name="name" class="form-control" placeholder="Nouvelle thématique" required maxlength="60"><button class="btn btn-ink" type="submit">Ajouter</button></form>
  @break
@case('dossiers')
  @foreach ($dossiers as $d)
    <details class="tx-item"><summary><span class="tx-n">{{ $d->title }}</span><span class="meta tx-m">{{ $d->articles->count() }} article(s)</span></summary>
      <div class="tx-body">
        <form method="POST" action="{{ route('admin.dossiers.update', $d->id) }}" class="d-grid gap-3" data-pick>@csrf @method('PUT')
          <div><label class="form-label" for="do-t{{ $d->id }}">Titre</label><input id="do-t{{ $d->id }}" name="title" class="form-control" value="{{ $d->title }}" required maxlength="120"></div>
          <div><label class="form-label" for="do-c{{ $d->id }}">Chapeau</label><textarea id="do-c{{ $d->id }}" name="chapo" rows="2" class="form-control" maxlength="400">{{ $d->chapo }}</textarea></div>
          <div><label class="form-label" for="do-a{{ $d->id }}">Articles du dossier</label>
            <ul class="pick-list" data-pick-list>@foreach ($d->articles as $a)<li><input type="hidden" name="articles[]" value="{{ $a->id }}"><span>{{ $a->title }}</span><button type="button" class="mini-btn" data-pick-remove aria-label="Retirer {{ $a->title }}">Retirer</button></li>@endforeach</ul>
            <div class="pick"><input id="do-a{{ $d->id }}" class="form-control" type="search" placeholder="Rechercher un article à ajouter…" autocomplete="off" data-pick-search><div class="pick-res" data-pick-results hidden></div></div></div>
          <div class="d-flex gap-2 flex-wrap align-items-center"><label class="visually-hidden" for="do-o{{ $d->id }}">Couleur</label><select id="do-o{{ $d->id }}" name="tone" class="form-select w-auto">@foreach ([0, 1, 2, 3] as $t)<option value="{{ $t }}" @selected($d->tone == $t)>Couleur {{ $t + 1 }}</option>@endforeach</select>
            <button class="btn btn-red btn-sm" type="submit">Enregistrer</button><a class="btn btn-ghost btn-sm" href="{{ route('dossier', $d) }}" target="_blank">Voir</a>
            <button class="mini-btn danger ms-auto" type="submit" form="dd-{{ $d->id }}" data-confirm="Supprimer le dossier {{ $d->title }} ?" data-confirm-text="Les articles sont conservés.">Supprimer</button></div>
        </form>
        <form id="dd-{{ $d->id }}" method="POST" action="{{ route('admin.dossiers.destroy', $d->id) }}" hidden>@csrf @method('DELETE')</form>
      </div></details>
  @endforeach
  <form class="d-grid gap-2 mt-4" method="POST" action="{{ route('admin.dossiers.store') }}">@csrf<label class="form-label mb-0" for="nd">Nouveau dossier</label><input id="nd" name="title" class="form-control" placeholder="Titre" required maxlength="120"><input name="chapo" class="form-control" placeholder="Chapeau" aria-label="Chapeau" maxlength="400"><div><button class="btn btn-ink" type="submit">Créer le dossier</button></div></form>
  <script type="application/json" id="pick-data">{!! json_encode($articles->map(fn ($a) => [$a->id, $a->title]), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
  @break
@case('opportunites')
  @forelse ($opportunities as $o)
    @php($past = $o->deadline && $o->deadline->endOfDay()->isPast())
    <div class="tx-row"><div><span class="opp-type">{{ $o->type }}</span> {{ $o->title }}<span class="meta d-block">{{ implode(' · ', array_filter([$o->organization, $o->location, $o->deadline ? 'jusqu’au '.$o->deadline->format('d/m/Y') : 'sans date limite'])) }}</span></div>@if ($past)<span class="status draft">Expirée</span>@endif
      <form method="POST" action="{{ route('admin.opps.destroy', $o) }}" class="inline-form">@csrf @method('DELETE')<button class="mini-btn danger" type="submit" aria-label="Supprimer {{ $o->title }}" data-confirm="Supprimer cette opportunité ?">Supprimer</button></form></div>
  @empty<p class="muted">Aucune opportunité pour l’instant.</p>
  @endforelse
  <h2 class="h-sm mt-4">Nouvelle opportunité</h2>
  <form class="row g-3" method="POST" action="{{ route('admin.opps.store') }}">@csrf
    <div class="col-md-4"><label class="form-label" for="op-y">Type</label><select id="op-y" name="type" class="form-select">@foreach (\App\Models\Opportunity::TYPES as $t)<option @selected(old('type') === $t)>{{ $t }}</option>@endforeach</select></div>
    <div class="col-md-8"><label class="form-label" for="op-t">Intitulé</label><input id="op-t" name="title" class="form-control" value="{{ old('title') }}" required maxlength="160"></div>
    <div class="col-md-4"><label class="form-label" for="op-o">Organisation</label><input id="op-o" name="organization" class="form-control" value="{{ old('organization') }}" maxlength="120"></div>
    <div class="col-md-4"><label class="form-label" for="op-l">Lieu</label><input id="op-l" name="location" class="form-control" value="{{ old('location') }}" maxlength="80"></div>
    <div class="col-md-4"><label class="form-label" for="op-d">Date limite</label><input id="op-d" name="deadline" type="date" class="form-control" value="{{ old('deadline') }}"></div>
    <div class="col-12"><label class="form-label" for="op-u">Lien de candidature</label><input id="op-u" name="url" type="url" class="form-control" value="{{ old('url') }}" placeholder="https://…" maxlength="250"></div>
    <div class="col-12"><button class="btn btn-ink" type="submit">Ajouter l’opportunité</button></div></form>
  @break
@endswitch
</div>
@endsection
