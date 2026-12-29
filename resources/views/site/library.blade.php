@extends('layouts.site', ['page' => 'bibliotheque'])
@section('content')
<header class="wrap bk-head">
  <div><nav class="crumbs" aria-label="Fil d’Ariane"><a href="{{ route('home') }}">Accueil</a><span>›</span><span>Bibliothèque</span></nav><h1>Bibliothèque</h1></div>
  @if ($types->count() > 1)<div class="chips" role="group" aria-label="Type de publication">
    <a class="chip" href="{{ route('bibliotheque') }}" aria-current="{{ $type ? 'false' : 'true' }}">Tout</a>
    @foreach ($types as $t)<a class="chip" href="{{ route('bibliotheque', ['type' => $t]) }}" aria-current="{{ $type === $t ? 'true' : 'false' }}">{{ $t }}</a>@endforeach
  </div>@endif
</header>
@if ($pubs->isEmpty())
  <div class="wrap"><div class="empty"><p>Aucune publication de ce type pour l’instant.</p></div></div>
@else
  @include('partials.book-stage', ['p' => $pubs->first(), 'lead' => true])
  @if ($pubs->count() > 1)<section class="wrap bk-more-grid" aria-label="Autres publications">@foreach ($pubs->skip(1) as $p)@include('partials.book-stage', ['p' => $p, 'lead' => false])@endforeach</section>@endif
@endif
@endsection
