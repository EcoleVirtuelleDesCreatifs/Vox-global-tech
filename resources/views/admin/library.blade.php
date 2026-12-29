@extends('layouts.admin')
@section('title', 'Bibliothèque')
@section('content')
<div class="adm-head"><div><h1>Bibliothèque</h1><p class="muted mb-0">{{ $pubs->count() }} publication(s) · {{ nf($pubs->sum('downloads')) }} téléchargement(s). Magazines, livres, e-books, rapports et documentations ; les fichiers gratuits se téléchargent par un lien signé temporaire (10 min) ; les publications payantes génèrent une commande et un e-mail de confirmation.</p></div>
  <button class="btn btn-red" type="button" data-toggle="new-pub">Nouvelle publication</button></div>

<div class="panel mb-4" id="new-pub" @if (! $errors->any() || ! in_array(old('_pub'), [null, 'n'], true)) hidden @endif><h2>Nouvelle publication</h2>
  @include('admin.partials.pub-form', ['p' => null])</div>

@foreach ($pubs as $p)
<div class="panel mb-4 pub-panel" id="ed-{{ $p->id }}" @if (! $errors->any() || (string) old('_pub') !== (string) $p->id) hidden @endif><h2>Modifier « {{ $p->title }} »</h2>
  @include('admin.partials.pub-form', ['p' => $p])</div>
@endforeach

<div class="panel p-0"><div class="table-wrap" tabindex="0"><table class="tbl">
  <thead><tr><th>Couverture</th><th>Titre</th><th>Type</th><th>Parution</th><th class="num">Pages</th><th>Fichier</th><th class="num">Téléch.</th><th class="num">Prix (FCFA)</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
  <tbody>
  @forelse ($pubs as $p)
    <tr>
      <td style="width:72px">@include('partials.cover', ['p' => $p])</td>
      <td><a href="{{ $p->url() }}" target="_blank"><strong>{{ $p->title }}</strong></a><div class="meta">{{ $p->subtitle }}</div></td>
      <td>{{ $p->type }}</td><td class="nowrap">{{ $p->published_on?->format('d/m/Y') }}</td><td class="num">{{ $p->pages }}</td>
      <td>@if ($p->file_path)<span class="status ok">{{ $p->format }}</span>@else<span class="status draft" title="Aucun fichier : le lecteur recevra un e-mail de confirmation sans lien">Aucun</span>@endif</td>
      <td class="num">{{ nf($p->downloads) }}</td>
      <td class="num"><form method="POST" action="{{ route('admin.library.update', $p->id) }}" class="d-flex gap-1 justify-content-end">@csrf @method('PUT')<input type="hidden" name="price_only" value="1"><input type="hidden" name="_pub" value="prix"><label class="visually-hidden" for="pp-{{ $p->id }}">Prix</label><input id="pp-{{ $p->id }}" name="price" type="number" min="0" step="500" class="form-control form-control-sm num-in" value="{{ $p->price }}"><button class="mini-btn" type="submit">OK</button></form></td>
      <td class="nowrap"><button class="mini-btn" type="button" data-toggle="ed-{{ $p->id }}">Modifier</button>
        <form method="POST" action="{{ route('admin.library.destroy', $p->id) }}" class="inline-form">@csrf @method('DELETE')<button class="mini-btn danger" type="submit" data-confirm="Supprimer « {{ $p->title }} » et son fichier ?">Supprimer</button></form></td>
    </tr>
  @empty
    <tr><td colspan="9" class="text-center muted py-4">La bibliothèque est vide.</td></tr>
  @endforelse
  </tbody></table></div></div>
<datalist id="chariow-products">@foreach ($products as $x)<option value="{{ $x['id'] }}">{{ $x['name'] }}</option>@endforeach</datalist>
<script src="{{ asset('assets/js/editor.js') }}?v={{ filemtime(public_path('assets/js/editor.js')) }}" defer></script>
@endsection
