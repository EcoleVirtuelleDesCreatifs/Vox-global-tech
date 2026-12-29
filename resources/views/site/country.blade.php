@extends('layouts.site', ['page' => 'pays'])
@section('content')
<div class="wrap">
  <header class="page-head"><nav class="crumbs" aria-label="Fil d’Ariane"><a href="{{ route('home') }}">Accueil</a><span>/</span><a href="{{ route('pays.index') }}">La tech par pays</a><span>/</span><span>{{ $name }}</span></nav>
    <h1>La tech {{ $in }}</h1><p class="lead-muted">{{ $intro }}</p></header>
  <div class="with-side"><section><p class="count-line">{{ $articles->total() }} article{{ $articles->total() > 1 ? 's' : '' }}</p>
    <div class="list-rows">@foreach ($articles as $a)@include('partials.card', ['a' => $a, 'variant' => 'row'])@endforeach</div>{{ $articles->links() }}
    @if ($others)<nav class="more-in mt-5" aria-labelledby="pays-t"><h2 id="pays-t">Autres pays</h2><ul>@foreach ($others as $s)<li><a href="{{ \App\Support\Countries::url($s) }}">La tech {{ \App\Support\Countries::in($s) }}</a></li>@endforeach</ul></nav>@endif</section>
    @include('partials.sidebar')</div>
</div>
@endsection
