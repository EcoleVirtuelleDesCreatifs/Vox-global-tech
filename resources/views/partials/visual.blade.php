@php($hue = $a->hue())
@if ($a->cover && $a->cover->url())
<div class="art-visual has-img {{ $size ?? '' }}"><img src="{{ $a->cover->url() }}" alt="{{ $a->cover->alt ?: $a->title }}" srcset="{{ $a->cover->srcset() }}" sizes="{{ match ($size ?? '') { 'hero' => '(max-width: 1344px) calc(100vw - 32px), 1248px', 'big' => '(max-width: 767px) calc(100vw - 32px), (max-width: 1199px) 65vw, 760px', default => '(max-width: 640px) calc(100vw - 32px), (max-width: 1024px) 50vw, 480px' } }}" loading="{{ ($size ?? '') === 'hero' ? 'eager' : 'lazy' }}" fetchpriority="{{ ($size ?? '') === 'hero' ? 'high' : 'auto' }}" decoding="async" width="{{ $a->cover->width ?: 1200 }}" height="{{ $a->cover->height ?: 750 }}"></div>
@else
<div class="art-visual v{{ $hue }} {{ $size ?? '' }}" role="img" aria-label="Illustration : {{ $a->title }}"><span class="ring"></span><span class="lbl">{{ $a->theme?->name }}</span></div>
@endif
