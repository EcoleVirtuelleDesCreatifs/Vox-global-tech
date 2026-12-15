@extends('layouts.site', ['page' => 'dossiers'])
@section('content')
<header class="rh rh-c"><div class="wrap rh-in"><nav class="crumbs light" aria-label="Fil d’Ariane"><a href="{{ route('home') }}">Accueil</a><span>/</span><span>Dossiers spéciaux</span></nav>
  <h1>Dossiers spéciaux</h1><p class="rh-promise">Pour comprendre en profondeur les sujets qui transforment la technologie et la société.</p></div></header>
<div class="wrap dsx">
  @forelse ($dossiers as $d)
    @php($img = $d->articles->first(fn ($a) => $a->cover?->url())?->cover)
    <article class="dsx-item {{ $loop->first ? 'first' : '' }}">
      <a class="dsx-img dos t{{ $d->tone }}" href="{{ route('dossier', $d) }}" tabindex="-1" aria-hidden="true">@if ($img)<img src="{{ $img->url() }}" srcset="{{ $img->srcset() }}" sizes="(max-width: 991px) calc(100vw - 32px), 600px" alt="" width="{{ $img->width ?: 1200 }}" height="{{ $img->height ?: 750 }}" loading="{{ $loop->first ? 'eager' : 'lazy' }}" decoding="async">@else<span class="dos-ring"></span>@endif</a>
      <div class="dsx-txt"><p class="kicker"><span class="type">Dossier</span><span class="sep">·</span><span>{{ $d->articles->count() }} article{{ $d->articles->count() > 1 ? 's' : '' }}</span></p>
        <h2><a href="{{ route('dossier', $d) }}">{{ $d->title }}</a></h2><p class="dsx-c">{{ $d->chapo }}</p>
        <ul>@foreach ($d->articles->take(3) as $a)<li><a href="{{ $a->url() }}">{{ $a->title }}</a></li>@endforeach</ul>
        <a class="btn btn-ink" href="{{ route('dossier', $d) }}">Lire le dossier {!! svg_icon('arrow') !!}</a></div>
    </article>
  @empty<div class="empty"><p>Le premier dossier arrive bientôt.</p></div>
  @endforelse
  @if ($themes->count())
  <section class="dsx-themes"><header class="bh small"><div><h2>Explorer par thématique</h2></div></header>
    <div class="dsx-grid">@foreach ($themes as $t)<a href="{{ route('theme', $t) }}"><b>{{ $t->name }}</b><span>{{ nf($t->articles_count) }} article{{ $t->articles_count > 1 ? 's' : '' }}</span></a>@endforeach</div></section>
  @endif
</div>
@endsection
