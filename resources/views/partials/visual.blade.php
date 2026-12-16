@php
  $hue = $a->hue();
  $seen = request()->attributes->get('vox.covers', []);
  $repeat = ($size ?? '') !== 'hero' && $a->cover_id && in_array($a->cover_id, $seen, true); // une même photo n'apparaît qu'une fois par page
  if ($a->cover_id) request()->attributes->set('vox.covers', [...$seen, $a->cover_id]);
@endphp
@if (! $repeat && $a->cover && $a->cover->url())
<div class="art-visual has-img {{ $size ?? '' }}" @if (($size ?? '') === 'hero') style="--r: {{ $a->cover->width ?: 1200 }} / {{ $a->cover->height ?: 750 }}" @endif>@if (($size ?? '') === 'hero')<img class="hero-bg" src="{{ $a->cover->thumb() }}" alt="" aria-hidden="true" decoding="async">@endif<img src="{{ $a->cover->url() }}" alt="{{ $a->cover->alt ?: $a->title }}" srcset="{{ $a->cover->srcset() }}" sizes="{{ match ($size ?? '') { 'hero' => '(max-width: 1344px) calc(100vw - 32px), 1248px', 'big' => '(max-width: 767px) calc(100vw - 32px), (max-width: 1199px) 65vw, 760px', default => '(max-width: 640px) calc(100vw - 32px), (max-width: 1024px) 50vw, 480px' } }}" loading="{{ ($size ?? '') === 'hero' ? 'eager' : 'lazy' }}" fetchpriority="{{ ($size ?? '') === 'hero' ? 'high' : 'auto' }}" decoding="async" width="{{ $a->cover->width ?: 1200 }}" height="{{ $a->cover->height ?: 750 }}"></div>
@elseif ($repeat)
<div class="art-visual art-geo g{{ $hue }} {{ $size ?? '' }}" aria-hidden="true"><span class="geo-c">{{ $a->country && $a->country !== 'International' ? $a->country : ($a->theme?->name ?? $a->rubrique?->name) }}</span><span class="geo-t">{{ $a->theme?->name }}</span></div>
@else
<div class="art-visual v{{ $hue }} {{ $size ?? '' }}" role="img" aria-label="Illustration : {{ $a->title }}"><span class="ring"></span><span class="lbl">{{ $a->theme?->name }}</span></div>
@endif
