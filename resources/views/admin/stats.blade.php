@extends('layouts.admin')
@section('title', 'Statistiques')
@section('content')
@php
  use App\Support\Chart; use App\Services\Analytics;
  $delta = fn ($v, $suffix = ' %', $inv = false) => $v === null ? '<em>—</em>' : '<em class="'.((($v >= 0) xor $inv) ? 'up' : 'down').'">'.($v >= 0 ? '+' : '').$v.$suffix.'</em>';
  $dur = fn ($s) => intdiv($s, 60).' min '.str_pad($s % 60, 2, '0', STR_PAD_LEFT);
  $srcLabels = ['social' => 'Réseaux sociaux', 'search' => 'Moteurs de recherche', 'direct' => 'Accès direct', 'newsletter' => 'Newsletter', 'referral' => 'Sites référents', 'ai' => 'Assistants IA (ChatGPT, Perplexity…)'];
  $devLabels = ['mobile' => 'Mobile', 'desktop' => 'Ordinateur', 'tablet' => 'Tablette'];
  $hoursMax = max(1, ...array_values($hours));
  $bars = function (array $rows, callable $label, callable $value) { // liste à barres
      $m = max(1, ...array_column($rows, 'n') ?: [1]);

      return '<ul class="bars">'.implode('', array_map(fn ($x) => '<li><span class="bl" title="'.e(strip_tags($label($x))).'">'.$label($x).'</span><span class="bt"><i style="width:'.round($x['n'] / $m * 100, 1).'%"></i></span><span class="bv">'.$value($x).'</span></li>', $rows)).($rows ? '' : '<li class="muted d-block">Pas encore de données.</li>').'</ul>';
  };
  $pct = fn ($x) => $x['pct'].' %';
  $num = fn ($x) => nf($x['n']);
@endphp
<div class="adm-head"><div><h1>Statistiques</h1><p class="muted mb-0"><span class="live-dot"></span>{{ $realtime }} visiteur(s) en ce moment · données actualisées à {{ $at }}, robots exclus.</p></div>
  <div class="d-flex gap-2 align-items-center flex-wrap"><div class="seg" role="group" aria-label="Période">@foreach ([7, 30, 90, 365] as $x)<a href="{{ route('admin.stats', ['periode' => $x]) }}" class="btn-seg" aria-current="{{ $p === $x ? 'true' : 'false' }}">{{ $x === 365 ? '1 an' : $x.' jours' }}</a>@endforeach</div>
  <a class="btn btn-ghost" href="{{ route('admin.stats.export', ['periode' => $p]) }}">{!! svg_icon('dl') !!} Export CSV</a></div></div>
<div class="kpis">
  <div class="kpi"><span>Visites</span><strong>{{ nf($s['visits']) }}</strong>{!! $delta($s['delta_visits']) !!}</div>
  <div class="kpi"><span title="Par respect de la vie privée, un lecteur est compté une fois par jour">Visiteurs par jour, cumulés</span><strong>{{ nf($s['uniques']) }}</strong>{!! $delta($s['delta_uniques']) !!}</div>
  <div class="kpi"><span>Pages vues</span><strong>{{ nf($s['pages']) }}</strong><em>{{ str_replace('.', ',', $s['pages_per_visit']) }} par visite</em></div>
  <div class="kpi"><span>Temps de lecture moyen</span><strong>{{ $dur($s['avg_duration']) }}</strong>{!! $delta($s['delta_duration'], ' s') !!}</div>
  <div class="kpi"><span title="Visites limitées à une seule page">Visites d’une seule page</span><strong>{{ $s['bounce'] }} %</strong>{!! $delta($s['delta_bounce'], ' pt', true) !!}</div>
</div>
<p class="note mt-n2 mb-3">Évolution par rapport aux {{ $p === 365 ? '12 mois' : $p.' jours' }} précédents.</p>
<div class="adm-grid stats">
  <section class="panel span-3"><h2>Visites sur {{ $p === 365 ? 'un an' : $p.' jours' }}</h2><div class="chart-box tall">{!! Chart::line(array_column($daily, 'label'), [['label' => 'Visites', 'values' => array_column($daily, 'v')], ['label' => 'Visiteurs', 'values' => array_column($daily, 'u'), 'class' => 'line2']], 300) !!}</div>
    <div class="vx-legend"><span><i style="background:var(--red)"></i>Visites</span><span><i style="background:var(--ink)"></i>Visiteurs</span></div></section>

  <section class="panel"><h2>D’où viennent les lecteurs</h2>{!! $bars($sources, fn ($x) => e($srcLabels[$x['k']] ?? $x['k']), $pct) !!}</section>
  <section class="panel"><h2>Pays</h2>{!! $bars($countries, fn ($x) => e(Analytics::countryName($x['k'] === 'Inconnu' ? null : $x['k'])), $pct) !!}</section>
  <section class="panel"><h2>Appareils</h2>{!! $bars($devices, fn ($x) => e($devLabels[$x['k']] ?? $x['k']), $pct) !!}
    <h2 class="mt-4">Sites référents</h2>{!! $bars(array_slice($referrers, 0, 4), fn ($x) => e($x['k']), $num) !!}</section>

  <section class="panel span-2"><h2>Articles les plus lus</h2>
    <ol class="top-arts">@forelse ($top as $t)<li><span class="art-thumb">@if ($t['thumb'])<img src="{{ $t['thumb'] }}" alt="" width="92" height="58" loading="lazy" decoding="async">@endif</span>
      <div><a href="{{ $t['url'] }}" target="_blank">{{ $t['title'] }}</a><span class="meta d-block">{{ $t['rub'] }} · {{ $dur($t['duration']) }} de lecture · {{ $t['scroll'] }} % de la page parcourue</span></div><strong>{{ nf($t['n']) }}</strong></li>@empty<li class="muted">Pas encore de données.</li>@endforelse</ol></section>
  <div class="stack">
    <section class="panel"><h2>Heures de lecture</h2><div class="chart-box short">{!! Chart::bars(array_map(fn ($h) => $h.'h', array_keys($hours)), array_values($hours), 170, $hoursMax * .8, true, 300) !!}</div>
      @if (max($hours))<p class="note mb-0">Pic vers {{ array_search(max($hours), $hours) }} h : un bon moment pour publier.</p>@endif</section>
    <section class="panel"><h2>Lectures par rubrique</h2>{!! $bars($byRub, fn ($x) => e($x['k']), $num) !!}</section>
    <section class="panel"><h2>Recherches sur le site</h2>{!! $bars($searches, fn ($x) => e($x['k']).($x['zero'] ? ' <span class="pill-k ai">0 résultat</span>' : ''), $num) !!}
      <p class="note mb-0 mt-2">Une recherche sans résultat est une idée de sujet.</p></section>
  </div>

  <section class="panel span-3" id="geo"><h2>Robots et assistants IA</h2>
    @php($groups = collect($bots)->groupBy(fn ($b) => in_array($b['kind'], ['ai', 'search'], true) ? $b['kind'] : 'other'))
    <p class="muted">Ces passages ne sont pas comptés dans l’audience. Ils montrent si Google et les assistants IA lisent bien vos articles.</p>
    <div class="bot-cols">@foreach (['search' => 'Moteurs de recherche', 'ai' => 'Assistants IA', 'other' => 'Réseaux sociaux et outils'] as $k => $l)<div><h3>{{ $l }} <span class="meta">{{ nf($groups->get($k, collect())->sum('n')) }}</span></h3>
      <ul class="plain">@forelse ($groups->get($k, collect())->take(6) as $b)<li><span>{{ $b['bot'] }}<span class="meta d-block">{{ \Illuminate\Support\Carbon::parse($b['last'])->diffForHumans() }}</span></span><span class="num">{{ nf($b['n']) }}</span></li>@empty<li class="muted">Aucun passage pour l’instant.</li>@endforelse</ul></div>@endforeach</div></section>
</div>
@endsection
