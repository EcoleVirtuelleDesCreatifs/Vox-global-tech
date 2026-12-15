@extends('layouts.site', ['page' => 'mentions'])
@section('content')
<div class="wrap narrow"><header class="page-head"><h1>Mentions légales</h1></header>
  <div class="prose"><h2>Éditeur</h2><p>{{ setting('name') }}, média numérique initié par l’École Virtuelle des Créatifs (EVC). Contact : {{ setting('email_redaction') }}.</p>@if (setting('legal_entity'))<p>{{ setting('legal_entity') }}</p>@endif @if (setting('legal_director'))<p>Directeur·rice de la publication : {{ setting('legal_director') }}</p>@endif
  <h2>Hébergement</h2><p>{{ setting('legal_host') }}</p>
  <h2>Propriété intellectuelle</h2><p>L’ensemble des contenus (textes, visuels, logo) est protégé. Toute reproduction sans autorisation est interdite, à l’exception des courtes citations accompagnées d’un lien vers l’article d’origine.</p>
  <h2>Contenus sponsorisés</h2><p>Tout contenu payant est signalé par la mention « Partenariat » ou « Contenu sponsorisé ». Les talents sont présentés gratuitement.</p>
  <h2>Données personnelles</h2><p>Voir notre <a href="{{ route('confidentialite') }}">politique de confidentialité</a>.</p></div></div>
@endsection
