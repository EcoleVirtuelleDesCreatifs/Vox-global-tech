@extends('layouts.site', ['page' => 'dossiers'])
@section('content')
<header class="rh rh-c"><div class="wrap rh-in"><nav class="crumbs light" aria-label="Fil d’Ariane"><a href="{{ route('home') }}">Accueil</a><span>/</span><span>Dossiers spéciaux</span></nav>
  <h1>Dossiers spéciaux</h1><p class="rh-promise">Pour comprendre en profondeur les sujets qui transforment la technologie et la société.</p></div></header>
<div class="wrap dsx">
  @forelse ($dossiers as $d)
    @include('partials.dossier-card', ['d' => $d, 'eager' => $loop->first])
  @empty<div class="empty"><p>Le premier dossier arrive bientôt.</p></div>
  @endforelse
  @if ($themes->count())
  <section class="dsx-themes"><header class="bh small"><div><h2>Explorer par thématique</h2></div></header>
    <div class="dsx-grid">@foreach ($themes as $t)<a href="{{ route('theme', $t) }}"><b>{{ $t->name }}</b><span>{{ nf($t->articles_count) }} article{{ $t->articles_count > 1 ? 's' : '' }}</span></a>@endforeach</div></section>
  @endif
</div>
@endsection
