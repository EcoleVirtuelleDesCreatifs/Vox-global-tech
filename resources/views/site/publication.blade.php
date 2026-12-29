@extends('layouts.site', ['page' => 'publication'])
@section('content')
@php($e = $errors->order)
@php($sell = \App\Services\Guichet::for($pub))
@php($pick = $sell === 'xpaye' ? $pub->delivery : 'fichier')
@php($plain = trim($pub->plainDescription()))
@php($long = $plain !== '' && (\App\Models\Article::summary($plain) !== preg_replace('/\s+/u', ' ', $plain) || trim((string) $pub->description) !== $plain)) {{-- un texte court et sans mise en forme est déjà lisible en haut de page --}}
<nav class="crumbs wrap bp-crumbs" aria-label="Fil d’Ariane"><a href="{{ route('home') }}">Accueil</a><span>›</span><a href="{{ route('bibliotheque') }}">Bibliothèque</a><span>›</span><span>{{ $pub->title }}</span></nav>
@include('partials.book-stage', ['p' => $pub, 'detail' => true])
<div class="wrap bp">
  <div>
    @if ($long)<section><h2>Présentation</h2><div class="prose pub-prose">{!! \App\Models\Article::renderText($pub->description) !!}</div></section>@endif
    @if ($pub->toc)<section><h2>Au sommaire</h2><ol class="bp-toc">@foreach ($pub->toc as $t)<li>{{ $t }}</li>@endforeach</ol></section>@endif
    <section><h2>Fiche technique</h2><dl class="spec"><div><dt>Type</dt><dd>{{ $pub->type }}</dd></div><div><dt>Parution</dt><dd>{{ fr_date($pub->published_on) }}</dd></div>@if ($pub->pages)<div><dt>Pages</dt><dd>{{ nf($pub->pages) }}</dd></div>@endif<div><dt>Format</dt><dd>{{ ['imprime' => 'Imprimé', 'choix' => $pub->format.' ou imprimé'][$pub->delivery] ?? $pub->format }}</dd></div></dl></section>
  </div>
  <aside class="bp-order" id="obtenir" aria-labelledby="bp-o">
    <h2 id="bp-o">{{ $sell ? 'Acheter' : ($pub->price > 0 ? 'Commander' : 'Télécharger') }}</h2><p class="bp-price">{{ fcfa($pub->price) }}</p>
    @if (session('pub_ok'))<p class="ok-t" role="status">{{ session('pub_ok') }}</p>@endif
    @if (session('pay_err'))<p class="field-err" role="alert">{{ session('pay_err') }}</p>@endif
    @if ($sell)
    @if ($sell === 'xpaye' && \App\Services\XPaye::testMode())<p class="pay-test"><b>Mode test.</b> Seule l’équipe connectée voit ce guichet. Aucun argent réel n’est débité.</p>@endif
    @php($f = fn ($k, $l, $type = 'text', $ac = '') => '<div><label class="form-label" for="b-'.$k.'">'.$l.'</label><input id="b-'.$k.'" name="'.$k.'" type="'.$type.'" class="form-control '.($e->has($k) ? 'is-bad' : '').'" value="'.e(old($k)).'" autocomplete="'.$ac.'" required>'.($e->has($k) ? '<div class="field-err">'.e($e->first($k)).'</div>' : '').'</div>')
    <form method="POST" action="{{ route('payment.start', $pub) }}" class="d-grid gap-3" novalidate>@csrf @include('partials.hp')
      <div class="bp-two">{!! $f('first_name', 'Prénom', 'text', 'given-name') !!}{!! $f('last_name', 'Nom', 'text', 'family-name') !!}</div>
      @if ($pick === 'choix')<fieldset class="pay-pick"><legend class="form-label">Format</legend>@foreach (['fichier' => 'Fichier '.$pub->format, 'imprime' => 'Livre imprimé'] as $k => $l)<label><input type="radio" name="format" value="{{ $k }}" @checked(old('format', 'fichier') === $k)> {{ $l }}</label>@endforeach</fieldset>@endif
      {!! $f('email', $pick === 'imprime' ? 'E-mail' : 'E-mail, pour recevoir le fichier', 'email', 'email') !!}
      <div><label class="form-label" for="b-country">Pays</label><select id="b-country" name="country" class="form-select" autocomplete="country">@foreach (\App\Services\Chariow::COUNTRIES as $c => [$n, $dial])<option value="{{ $c }}" @selected(old('country', 'CI') === $c)>{{ $n }} (+{{ $dial }})</option>@endforeach</select>@if ($e->has('country'))<div class="field-err">{{ $e->first('country') }}</div>@endif</div>
      {!! $f('phone', 'Téléphone', 'tel', 'tel-national') !!}
      @if (in_array($pick, ['imprime', 'choix'], true))<div class="{{ $pick === 'choix' ? 'pay-ship' : '' }}">{!! str_replace(' required', '', $f('address', 'Adresse de livraison (ville, quartier, repère)', 'text', 'street-address')) !!}</div>@endif
      <button class="btn btn-red" type="submit">Payer {{ fcfa($pub->price) }}</button>
    </form>
    <p class="bp-how">Le paiement s’ouvre à l’étape suivante. Il est traité par {{ $sell === 'xpaye' ? 'XPaye' : 'Chariow' }}, à qui ces informations sont transmises.@if ($sell === 'xpaye') Mobile Money et carte bancaire.@endif @if ($pick !== 'fichier') Pour un livre imprimé, nous vous appelons pour organiser la livraison.@endif</p>
    @else
    <form method="POST" action="{{ route('publication.get', $pub) }}" class="d-grid gap-3" novalidate>@csrf
      @if ($pub->price > 0)
        <div><label class="form-label" for="o-n">Nom</label><input id="o-n" name="name" class="form-control {{ $e->has('name') ? 'is-bad' : '' }}" value="{{ old('name') }}" autocomplete="name">@if ($e->has('name'))<div class="field-err">{{ $e->first('name') }}</div>@endif</div>
        <div><label class="form-label" for="o-e">E-mail</label><input id="o-e" name="email" type="email" class="form-control {{ $e->has('email') ? 'is-bad' : '' }}" value="{{ old('email') }}" autocomplete="email">@if ($e->has('email'))<div class="field-err">{{ $e->first('email') }}</div>@endif</div>
        <div><label class="form-label" for="o-p">Téléphone (facultatif)</label><input id="o-p" name="phone" type="tel" class="form-control" value="{{ old('phone') }}" autocomplete="tel"></div>
      @endif
      <button class="btn btn-red" type="submit">{{ $pub->price > 0 ? 'Envoyer ma commande' : 'Télécharger gratuitement' }}</button>
    </form>
    @if ($pub->price > 0)<p class="bp-how">Rien à payer maintenant : nous vous contactons pour le règlement (Mobile Money, carte ou virement) et l’envoi.</p>@endif
    @endif
  </aside>
</div>
@if ($others->count())<section class="wrap bp-others"><h2>À découvrir aussi</h2><div class="bk-more-grid" style="padding-inline:0">@foreach ($others as $p)@include('partials.book-stage', ['p' => $p, 'lead' => false])@endforeach</div></section>@endif
@endsection
