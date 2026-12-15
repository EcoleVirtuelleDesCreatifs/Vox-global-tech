@php
  $natives = ($runningAds ?? collect())->get('native', collect());
  $nSlot = $natives->isNotEmpty() ? \Illuminate\Support\Facades\Cache::remember('vox.slots', 3600, fn () => \App\Models\AdSlot::all()->keyBy('code'))->get('native') : null;
  $n = $nSlot ? $nSlot->arrange($natives)->first() : $natives->first();
  if ($n && setting('ads_on')) request()->attributes->set('vox.ads', [...request()->attributes->get('vox.ads', []), $n->id]);
  if ($n && setting('ads_on') && ! request()->attributes->get('vox.bot') && ! auth()->check()) { \App\Models\Campaign::whereKey($n->id)->increment('impressions'); }
@endphp
@if ($n && setting('ads_on'))
<a class="native {{ $class ?? '' }}" href="{{ route('campaign.click', $n) }}" rel="sponsored noopener" target="_blank">@if ($n->hasVisual())<img class="nat-img" src="{{ $n->imageUrl() }}" alt="{{ $n->alt }}" width="{{ $n->image_width }}" height="{{ $n->image_height }}" loading="lazy" decoding="async">@endif<span class="nat-tag">Partenaire · {{ $n->advertiser }}</span><span class="nat-t">{{ $n->title }}</span><span class="nat-cta">{{ $n->cta }} {!! svg_icon('arrow') !!}</span></a>
@endif
