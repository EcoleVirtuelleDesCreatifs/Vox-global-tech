@if ($p->cover)
<div class="cover has-img {{ !empty($big) ? 'big' : '' }}"><img src="{{ $p->cover->url() }}" srcset="{{ $p->cover->srcset() }}" sizes="{{ !empty($big) ? '340px' : '(max-width: 640px) 45vw, 260px' }}" alt="{{ $p->cover->alt ?: 'Couverture : '.$p->title }}" width="{{ $p->cover->width ?: 900 }}" height="{{ $p->cover->height ?: 1200 }}" loading="{{ !empty($big) ? 'eager' : 'lazy' }}" decoding="async"></div>
@else
<div class="cover c-{{ $p->color }} {{ !empty($big) ? 'big' : '' }}" role="img" aria-label="Couverture : {{ $p->title }}">
  <span class="c-type">{{ $p->type }}</span><span class="c-ring"></span>
  <span class="c-title">{{ $p->title }}</span><span class="c-sub">{{ $p->subtitle }}</span><span class="c-brand">VOX TECH GLOBAL</span>
</div>
@endif
