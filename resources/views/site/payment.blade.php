@extends('layouts.site', ['page' => 'paiement'])
@section('content')
<div class="wrap pay">
@if ($o->test)<p class="pay-test"><b>Commande de test.</b> Aucun argent réel n’est débité. Sur la page XPaye, utilisez un numéro de test, par exemple +225 07 00 00 00 01.</p>@endif
@if (session('pay_err'))<p class="field-err" role="alert">{{ session('pay_err') }}</p>@endif
@if ($o->paid() && $o->provider === 'xpaye')
  <section class="pay-end" role="status"><h1>Merci {{ $o->first_name }}, votre achat est confirmé</h1>
    @if ($o->hasFile())<p class="lead-muted">« {{ $o->title }} » est à vous. Le lien de cette page vous est aussi envoyé à <b>{{ $o->email }}</b>.</p>
    <a class="btn btn-red" href="{{ route('payment.file', $o) }}">Télécharger mon fichier</a><p class="note">{{ max(0, \App\Models\Order::MAX_DOWNLOADS - $o->downloads) }} téléchargement(s) restant(s).</p>
    @else<p class="lead-muted">Nous préparons « {{ $o->title }} » et vous contactons au <b>{{ $o->phone }}</b> pour la livraison.</p>@if ($o->sent_at)<p>Votre livre a été envoyé le {{ fr_date($o->sent_at) }}.</p>@endif @endif
    <p>Commande VTG-{{ $o->id }}. Une question ? <a href="{{ route('contact') }}">Écrivez-nous</a>.</p></section>
@elseif ($o->status === 'remboursée')
  <section class="pay-end"><h1>Achat remboursé</h1><p class="lead-muted">Le paiement de « {{ $o->title }} » a été remboursé. Une question ? <a href="{{ route('contact') }}">Écrivez-nous</a>.</p></section>
@elseif ($o->paid())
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
  @elseif (session('pay_back'))<section class="pay-end"><p class="lead-muted">Nous vérifions votre paiement auprès du guichet. Cela prend en général moins d’une minute : ne payez pas une seconde fois.</p><p>Vous n’aviez pas terminé ? <a href="{{ $o->checkout_url }}">Reprendre le paiement</a></p></section>
  @else<section class="pay-end"><p class="lead-muted">Le paiement se fait sur la page sécurisée de {{ $o->provider === 'xpaye' ? 'XPaye' : 'Chariow' }}. Vous reviendrez ici ensuite.</p><a class="btn btn-red" href="{{ $o->checkout_url }}">Payer {{ $o->price() }}</a></section>
  @if (session('pay_go'))<script>location.assign(@json($o->checkout_url));</script>@endif
  @endif
  <p class="note" role="status">Cette page se met à jour toute seule dès que le paiement est confirmé.</p>
@endif
</div>
@endsection
