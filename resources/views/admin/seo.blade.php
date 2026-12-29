@extends('layouts.admin')
@section('title', 'Référencement')
@section('content')
<div class="adm-head"><div><h1>Référencement</h1><p class="muted mb-0">Ce qu’il reste à améliorer pour que Google comprenne et propose vos articles.</p></div>
  <a class="btn btn-ghost" href="https://search.google.com/search-console" target="_blank" rel="noopener">Ouvrir Search Console</a></div>
<div class="kpis dk-kpis">
  <div class="kpi"><span>Proposés à Google</span><strong>{{ nf($total) }}</strong>@if ($hidden)<em>{{ nf($hidden) }} brève(s) masquée(s)</em>@endif</div>
  <div class="kpi"><span>Sans défaut notable</span><strong>{{ nf($good) }}</strong></div>
  <div class="kpi"><span>Contenus courts</span><strong>{{ nf($short) }}</strong><em>moins de {{ \App\Services\SeoAudit::SHORT }} mots</em></div>
  <div class="kpi"><span>Pages pays dans Google</span><strong>{{ nf($countries) }}</strong><em><a href="{{ route('pays.index') }}" target="_blank">voir les pages</a></em></div>
</div>
@unless (setting('google_verification'))<div class="dk-note warn"><b>Google Search Console.</b> Le code de vérification n’est pas renseigné dans <a href="{{ route('admin.settings') }}">Réglages</a>. Si vous avez validé le site autrement (DNS), ignorez ce message.</div>@endunless
@if ($pairs)
<section class="panel mb-3"><h2>Doublons</h2><p class="muted">Deux pages presque identiques se font concurrence. Gardez la meilleure : l’autre repasse en brouillon et son adresse renvoie vers celle que vous gardez.</p>
  @foreach ($pairs as $pair)<div class="tx-row dk-kept"><div>
    @foreach ($pair as $k => $a)<form method="POST" action="{{ route('admin.seo.merge') }}" class="d-flex gap-2 align-items-center flex-wrap mb-2">@csrf<input type="hidden" name="garder" value="{{ $a->id }}"><input type="hidden" name="retirer" value="{{ $pair[1 - $k]->id }}"><button class="mini-btn" type="submit" data-confirm="Garder cet article ?" data-confirm-text="L’autre sera retiré du site et redirigé vers celui-ci.">Garder</button><span><a href="{{ $a->url() }}" target="_blank">{{ $a->title }}</a><span class="meta d-block">{{ fr_date($a->published_at) }} · {{ $a->wordCount() }} mots · {{ nf($a->views) }} lectures</span></span></form>@endforeach
  </div></div>@endforeach
</section>
@endif
<section class="panel tx"><h2>À améliorer en priorité</h2>
  @forelse ($rows as $r)
  <div class="tx-row dk-kept"><div><b>{{ $r['a']->title }}</b><span class="meta d-block">{{ $r['a']->rubrique?->name }} · {{ nf($r['a']->views) }} lectures</span>
    <ul class="mb-0 mt-1">@foreach ($r['issues'] as [$lv, $txt])<li class="{{ $lv >= 3 ? 'dk-err' : ($lv === 1 ? 'muted' : '') }}">{{ $txt }}</li>@endforeach</ul></div>
    <a class="mini-btn" href="{{ route('admin.articles.edit', $r['a']->id) }}">Modifier</a></div>
  @empty<div class="empty"><p>Rien à signaler.</p></div>@endforelse
</section>
<p class="note mt-2">Google n’impose aucun nombre de mots : la longueur signale seulement les articles qui apportent peu. Un contenu original et utile compte plus que tout le reste.</p>
@endsection
