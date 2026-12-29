@extends('layouts.site', ['page' => 'plan'])
@section('content')
<div class="wrap legal"><header class="page-head"><nav class="crumbs" aria-label="Fil d’Ariane"><a href="{{ route('home') }}">Accueil</a><span>/</span><span>Plan du site</span></nav><h1>Plan du site</h1></header>
  <div class="plan">
    @foreach ($rubriques as $r)<section><h2><a href="{{ route('rubrique', $r) }}">{{ $r->name }}</a></h2><ul>@foreach ($r->liveSubs() as $s)<li><a href="{{ $r->subUrl($s) }}">{{ $s }}</a></li>@endforeach</ul></section>@endforeach
    @if ($dossiers->count())<section><h2><a href="{{ route('dossiers') }}">Dossiers spéciaux</a></h2><ul>@foreach ($dossiers as $d)<li><a href="{{ route('dossier', $d) }}">{{ $d->title }}</a></li>@endforeach</ul></section>@endif
    @if ($themes->count())<section><h2>Thématiques</h2><ul>@foreach ($themes as $t)<li><a href="{{ route('theme', $t) }}">{{ $t->name }}</a></li>@endforeach</ul></section>@endif
    @if ($countries = array_keys(\App\Support\Countries::covered()))<section><h2><a href="{{ route('pays.index') }}">La tech par pays</a></h2><ul>@foreach ($countries as $c)<li><a href="{{ \App\Support\Countries::url($c) }}">{{ \App\Support\Countries::name($c) }}</a></li>@endforeach</ul></section>@endif
    <section><h2>Le média</h2><ul>@foreach (['apropos' => 'À propos', 'charte' => 'Charte éditoriale', 'newsletter' => 'Newsletter VOX', 'bibliotheque' => 'Bibliothèque', 'proposer' => 'Proposer un talent', 'annoncer' => 'Annoncer', 'contact' => 'Contact'] as $k => $l)<li><a href="{{ route($k) }}">{{ $l }}</a></li>@endforeach</ul></section>
    <section><h2>Informations juridiques</h2><ul>@foreach (['mentions' => 'Mentions légales', 'confidentialite' => 'Politique de confidentialité', 'conditions' => 'Conditions d’utilisation'] as $k => $l)<li><a href="{{ route($k) }}">{{ $l }}</a></li>@endforeach</ul></section>
    <section class="wide"><h2>Derniers articles</h2><ul>@foreach ($recent as $a)<li><a href="{{ $a->url() }}">{{ $a->title }}</a></li>@endforeach</ul></section>
  </div></div>
@endsection
