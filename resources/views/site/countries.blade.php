@extends('layouts.site', ['page' => 'pays'])
@section('content')
<div class="wrap"><header class="page-head"><nav class="crumbs" aria-label="Fil d’Ariane"><a href="{{ route('home') }}">Accueil</a><span>/</span><span>La tech par pays</span></nav>
  <h1>La tech africaine, pays par pays</h1><p class="lead-muted">Talents, startups, innovations et politiques numériques : retrouvez l’actualité de chaque pays couvert par la rédaction.</p></header>
  <div class="chips mb-5">@forelse ($countries as $slug => $c)<a class="chip" href="{{ \App\Support\Countries::url($slug) }}">{{ \App\Support\Countries::name($slug) }}</a>@empty<p>Les premiers pays arrivent bientôt.</p>@endforelse</div></div>
@endsection
