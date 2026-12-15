@php
  $slotInfo = \Illuminate\Support\Facades\Cache::remember('vox.slots', 3600, fn () => \App\Models\AdSlot::all()->keyBy('code'));
  $s = $slotInfo[$pos] ?? null;
  $ads = $s ? $s->arrange(($runningAds ?? collect())->get($pos, collect())) : collect();
  $c = $ads->first();
  if ($c) request()->attributes->set('vox.ads', [...request()->attributes->get('vox.ads', []), $c->id]);
  if ($c && ! request()->attributes->get('vox.bot') && ! auth()->check()) { \App\Models\Campaign::whereKey($c->id)->increment('impressions'); }
  $px = $s?->pixels();
  $hasImg = $ads->contains(fn ($a) => $a->hasVisual());
@endphp
@if (setting('ads_on') && $s && ($ads->isNotEmpty() || setting('ads_house')))
<aside class="ad ad-{{ $pos }} {{ $hasImg ? 'has-img' : '' }}" aria-label="Espace publicitaire {{ $s->name }}" @if ($px) style="--ar: {{ $px[0] }} / {{ $px[1] }}" @endif>
  <span class="ad-tag">Publicité</span>
  @if ($ads->isNotEmpty())
    <div class="ad-rot" @if ($ads->count() > 1) data-ad-rotate="{{ $s->rotation_seconds }}" data-view="{{ route('campaign.view') }}" @endif>
      @foreach ($ads as $i => $a)
        <div class="ad-slide" data-c="{{ $a->id }}" @if ($i) inert @endif>
          @if ($a->hasVisual())
            <a class="ad-img" href="{{ route('campaign.click', $a) }}" rel="sponsored noopener" target="_blank">
              <picture>
                @if ($a->image_mobile_path)<source media="(max-width: 767.98px)" srcset="{{ $a->imageUrl(true) }}">@endif
                <img src="{{ $a->imageUrl() }}" alt="{{ $a->alt }} — {{ $a->advertiser }}" width="{{ $a->image_width }}" height="{{ $a->image_height }}" loading="lazy" decoding="async">
              </picture>
            </a>
          @else
            <a class="ad-live" href="{{ route('campaign.click', $a) }}" rel="sponsored noopener" target="_blank"><span class="adv">{{ $a->advertiser }}</span><span class="ad-title">{{ $a->title }}</span><span class="ad-cta">{{ $a->cta }}</span></a>
          @endif
        </div>
      @endforeach
    </div>
    @if ($ads->count() > 1)
      <button type="button" class="ad-pause" data-ad-pause aria-label="Mettre en pause le défilement des annonces"><svg viewBox="0 0 12 12" width="10" height="10" aria-hidden="true" focusable="false"><path fill="currentColor" d="M2 1h3v10H2zM7 1h3v10H7z"/></svg></button>
    @endif
  @else
    <a class="ad-empty" href="{{ route('annoncer') }}"><span>Votre publicité ici</span><small>{{ $s->name }} · {{ $s->size }}</small></a>
  @endif
</aside>
@endif
