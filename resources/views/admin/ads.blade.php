@extends('layouts.admin')
@section('title', 'Publicités')
@section('content')
<div class="adm-head"><div><h1>Publicités</h1><p class="muted mb-0">{{ $slots->count() }} emplacements · {{ $running->flatten()->count() }} annonce(s) en diffusion · plusieurs annonceurs par emplacement, en carrousel minuté. La régie et l’annonceur sont prévenus par e-mail 3 jours avant la fin.</p></div>
  <a class="btn btn-red" href="{{ route('admin.ads.create') }}">Nouvelle campagne</a></div>

<form method="POST" action="{{ route('admin.ads.broadcast') }}" class="panel mb-4 d-flex flex-wrap align-items-center justify-content-between gap-2">@csrf @method('PUT')
  <input type="hidden" name="on" value="{{ setting('ads_on') ? 0 : 1 }}">
  <p class="mb-0"><strong>Diffusion sur le site :</strong> <span class="status {{ setting('ads_on') ? 'ok' : 'draft' }}">{{ setting('ads_on') ? 'Activée' : 'Désactivée' }}</span>
    <span class="muted">{{ setting('ads_on') ? 'Les campagnes en cours s’affichent.' : 'Aucune annonce n’apparaît, même si des campagnes sont en cours.' }}</span></p>
  <button class="btn {{ setting('ads_on') ? 'btn-ghost' : 'btn-red' }}" type="submit" @if (setting('ads_on')) data-confirm="Désactiver toutes les publicités du site ?" @endif>{{ setting('ads_on') ? 'Désactiver la diffusion' : 'Activer la diffusion' }}</button>
</form>

<div class="slots">
  @foreach ($slots as $s)
    @php($live = $running->get($s->code, collect()))
    <div class="slot-card">
      <div class="slot-prev sp-{{ $s->code }}"><span>{{ $s->size }}</span></div>
      <h3>{{ $s->name }}</h3><p class="meta">{{ $s->location }}</p>
      <p class="mb-2 {{ $live->isNotEmpty() ? 'ok-t' : 'muted' }}">
        @if ($live->isEmpty()) Libre{{ setting('ads_house') ? ' : « Votre publicité ici »' : '' }}
        @else {{ $live->count() }} annonce(s) en rotation · {{ $live->pluck('advertiser')->unique()->implode(', ') }}@endif
      </p>
      <button class="mini-btn" type="button" data-toggle="rot-{{ $s->code }}" aria-expanded="false" aria-controls="rot-{{ $s->code }}">Rotation : {{ $s->rotation_seconds }} s · {{ $s->rotation_order === 'priorite' ? 'priorité' : 'aléatoire' }}</button>
      <a class="mini-btn" href="{{ route('admin.ads.create', ['emplacement' => $s->code]) }}">Ajouter</a>
      <form id="rot-{{ $s->code }}" class="row g-2 mt-2" method="POST" action="{{ route('admin.ads.slot', $s) }}" hidden>@csrf @method('PUT')
        <div class="col-6"><label class="form-label" for="rs-{{ $s->code }}">Durée par annonce (s)</label><input id="rs-{{ $s->code }}" name="rotation_seconds" type="number" min="3" max="60" class="form-control" value="{{ $s->rotation_seconds }}" required></div>
        <div class="col-6"><label class="form-label" for="rm-{{ $s->code }}">Annonces max.</label><input id="rm-{{ $s->code }}" name="max_ads" type="number" min="1" max="12" class="form-control" value="{{ $s->max_ads }}" required></div>
        <div class="col-12"><label class="form-label" for="ro-{{ $s->code }}">Ordre de passage</label><select id="ro-{{ $s->code }}" name="rotation_order" class="form-select">@foreach (\App\Models\AdSlot::ORDERS as $k => $label)<option value="{{ $k }}" @selected($s->rotation_order === $k)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-12"><button class="btn btn-red btn-sm" type="submit">Enregistrer la rotation</button></div>
      </form>
    </div>
  @endforeach
</div>

<div class="panel mt-4"><h2>Chiffre d’affaires par emplacement</h2>
  @php($mx = max(1, $revenue->max('v')))
  <ul class="bars">@foreach ($revenue as $r)<li><span class="bl">{{ $r['s']->name }}</span><span class="bt"><i style="width:{{ $r['v'] / $mx * 100 }}%"></i></span><span class="bv">{{ fcfa($r['v']) }}</span></li>@endforeach</ul>
  <p class="note mb-0">Total engagé : <strong>{{ fcfa($revenue->sum('v')) }}</strong></p></div>

<div class="panel p-0 mt-4"><div class="table-wrap" tabindex="0"><table class="tbl">
  <thead><tr><th>Annonce</th><th>Emplacement</th><th>Période</th><th class="num">Poids</th><th class="num">Budget</th><th class="num">Impressions</th><th class="num">Clics</th><th class="num">CTR</th><th>État</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
  <tbody>
  @forelse ($campaigns as $c)
    @php($live = $running->get($c->slot, collect())->contains('id', $c->id))
    <tr class="{{ $c->active ? '' : 'dim' }}">
      <td><div class="ad-row">
        @if ($c->hasVisual())<img class="ad-thumb" src="{{ $c->imageUrl() }}" alt="" width="96" height="40" loading="lazy">@else<span class="ad-thumb txt" aria-hidden="true">Aa</span>@endif
        <div><strong>{{ $c->advertiser }}</strong><div class="meta">{{ \App\Models\Campaign::FORMATS[$c->format] ?? $c->format }} · {{ \Illuminate\Support\Str::limit($c->title, 60) }}@if ($c->url) · <a href="{{ $c->url }}" target="_blank" rel="noopener">destination</a>@endif</div></div>
      </div></td>
      <td>{{ $c->adSlot?->name ?? $c->slot }}</td>
      <td class="nowrap">{{ $c->starts_on?->format('d/m/Y') }} → {{ $c->ends_on?->format('d/m/Y') }}</td>
      <td class="num">{{ $c->weight }}</td>
      <td class="num">{{ nf($c->budget) }}</td><td class="num">{{ nf($c->impressions) }}@if ($c->max_impressions)<div class="meta">/ {{ nf($c->max_impressions) }}</div>@endif</td><td class="num">{{ nf($c->clicks) }}</td>
      <td class="num">{{ str_replace('.', ',', number_format($c->ctr(), 2)) }} %</td>
      <td><form method="POST" action="{{ route('admin.ads.toggle', $c) }}" class="inline-form">@csrf<button type="submit" class="status {{ $c->active ? ($live ? 'ok' : 'sched') : 'draft' }}" title="{{ $c->active && ! $live ? 'Active mais hors période ou plafond atteint' : 'Changer l’état' }}">{{ $c->active ? ($live ? 'En diffusion' : 'Active (hors période)') : 'En pause' }}</button></form></td>
      <td class="nowrap"><a class="mini-btn" href="{{ route('admin.ads.edit', $c) }}">Modifier</a>
        <form method="POST" action="{{ route('admin.ads.destroy', $c) }}" class="inline-form">@csrf @method('DELETE')<button class="mini-btn danger" type="submit" data-confirm="Supprimer la campagne {{ $c->advertiser }} ?">Supprimer</button></form></td>
    </tr>
  @empty
    <tr><td colspan="10" class="text-center muted py-4">Aucune campagne. Les espaces libres restent masqués, sauf si « Votre publicité ici » est activé dans Réglages avec un lien vers la page Annoncer.</td></tr>
  @endforelse
  </tbody></table></div></div>
@endsection
