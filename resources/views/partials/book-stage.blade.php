{{-- $p : publication · $lead : en grand · $detail : fiche du livre (titre principal, bouton de commande) --}}
@php
  $st = \App\Services\CoverStage::of($p);
  $detail = ! empty($detail);
  $lead = $detail || ! empty($lead);
  $text = $p->plainDescription();
  $toc = array_slice($p->toc ?? [], 0, 4);
  $what = ['Livre' => 'le livre', 'Magazine' => 'le magazine', 'E-book' => 'l’e-book', 'Rapport' => 'le rapport', 'Documentation' => 'la documentation'][$p->type] ?? 'la publication';
@endphp
<article class="bk {{ $lead ? 'bk-lead' : 'bk-tile' }} {{ $st['light'] ? 'on-light' : 'on-dark' }} {{ $st['blend'] ? 'bk-blend' : 'bk-solo' }}" style="--bk: {{ $st['bg'] }}">
  <div class="{{ $lead ? 'wrap ' : '' }}bk-in">
    <{{ $detail ? 'div' : 'a' }} class="bk-art" @unless ($detail) href="{{ $p->url() }}" tabindex="-1" aria-hidden="true" @endunless>
      @if ($p->cover)<img src="{{ $p->cover->url() }}" srcset="{{ $p->cover->srcset() }}" sizes="{{ $lead ? '(max-width: 860px) 92vw, 600px' : '(max-width: 860px) 60vw, 300px' }}" alt="{{ $detail ? ($p->cover->alt ?: 'Couverture : '.$p->title) : '' }}" width="{{ $p->cover->width ?: 900 }}" height="{{ $p->cover->height ?: 1200 }}" @if ($lead) fetchpriority="high" @else loading="lazy" @endif decoding="async">
      @else @include('partials.cover', ['p' => $p])@endif
    </{{ $detail ? 'div' : 'a' }}>
    <div class="bk-txt">
      <p class="bk-type">{{ $p->type }}@if ($p->published_on) · {{ $p->published_on->format('Y') }}@endif</p>
      @if ($detail)<h1 class="bk-title">{{ $p->title }}</h1>@else<h2 class="bk-title"><a href="{{ $p->url() }}">{{ $p->title }}</a></h2>@endif
      @if ($p->subtitle)<p class="bk-sub">{{ $p->subtitle }}</p>@endif
      @if ($text !== '')<p class="bk-desc">{{ $detail ? \App\Models\Article::summary($text) : \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', $text), $lead ? 320 : 150, '…', preserveWords: true) }}</p>@endif
      <div class="bk-buy">@if ($detail && $p->price > 0)<a class="bk-cta" href="#obtenir">{{ \App\Services\Guichet::for($p) ? 'Acheter' : 'Commander' }} {{ $what }}</a>
        @elseif ($detail)<form method="POST" action="{{ route('publication.get', $p) }}">@csrf<button class="bk-cta" type="submit">Télécharger {{ $what }}</button></form>
        @else<a class="bk-cta" href="{{ $p->url() }}">Découvrir {{ $what }}<span class="visually-hidden"> : {{ $p->title }}</span></a>@endif
        <span class="bk-price">{{ fcfa($p->price) }}</span>@if ($p->pages)<span class="bk-pages">{{ nf($p->pages) }} pages</span>@endif @if ($detail && $p->format)<span class="bk-pages">{{ ['imprime' => 'Imprimé', 'choix' => $p->format.' ou imprimé'][$p->delivery] ?? $p->format }}</span>@endif</div>
      @if ($lead && ! $detail && $toc)<ol class="bk-toc" aria-label="Premiers chapitres">@foreach ($toc as $c)<li>{{ $c }}</li>@endforeach</ol>@if (count($p->toc) > 4)<p class="bk-more">et {{ count($p->toc) - 4 }} {{ count($p->toc) > 5 ? 'autres chapitres' : 'autre chapitre' }}</p>@endif @endif
    </div>
  </div>
</article>
