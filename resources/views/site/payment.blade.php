@extends('layouts.site', ['page' => 'paiement'])
@section('content')
<div class="wrap pay">
@if ($o->paid())
  <section class="pay-end" role="status"><h1>Merci {{ $o->first_name }}, votre achat est confirmé</h1>
    <p class="lead-muted">« {{ $o->title }} » est à vous. Chariow, notre guichet de paiement, vous donne accès au fichier : consultez l’adresse <b>{{ $o->email }}</b>, y compris les courriers indésirables.</p>
    <p>Rien reçu ? <a href="{{ route('contact') }}">Écrivez-nous</a>, nous vérifierons votre commande.</p>
    <a class="btn btn-ink" href="{{ route('bibliotheque') }}">Retour à la bibliothèque</a></section>
@elseif (! $o->pending())
  <section class="pay-end"><h1>Le paiement n’a pas abouti</h1><p class="lead-muted">La commande de « {{ $o->title }} » n’est pas confirmée. Si votre compte a été débité, écrivez-nous avant de recommencer.</p>
    <p class="d-flex gap-2 flex-wrap">@if ($pub)<a class="btn btn-red" href="{{ $pub->url() }}#obtenir">Réessayer</a>@endif<a class="btn btn-ghost" href="{{ route('contact') }}">Nous écrire</a></p></section>
@else
  <div data-pay-state="{{ route('payment.state', $o) }}" hidden></div>
  <header class="pay-head"><div><h1>Paiement</h1><p class="mb-0">{{ $o->title }}</p></div><p class="bp-price mb-0">{{ $o->price() }}</p></header>
  @if ($o->embedded)<iframe class="pay-frame" src="{{ $o->checkout_url }}" title="Guichet de paiement Chariow" allow="payment *; clipboard-write *" referrerpolicy="strict-origin-when-cross-origin"></iframe>
  <p class="pay-alt">Le guichet ne s’affiche pas, ou votre opérateur demande d’ouvrir son application ? <a href="{{ $o->checkout_url }}" target="_blank" rel="noopener">Ouvrez la page de paiement</a> et gardez celle-ci ouverte.</p>
  @else<section class="pay-end"><p class="lead-muted">Le paiement se fait sur la page sécurisée de Chariow. Vous reviendrez ici ensuite.</p><a class="btn btn-red" href="{{ $o->checkout_url }}">Payer {{ $o->price() }}</a></section>@endif
  <p class="note" role="status">Cette page se met à jour toute seule dès que le paiement est confirmé.</p>
@endif
</div>
@endsection
