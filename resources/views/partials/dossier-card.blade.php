@php($img = $d->articles->first(fn ($a) => $a->cover?->url())?->cover)
<article class="dsx-item">
  <a class="dsx-img dos t{{ $d->tone }}" href="{{ route('dossier', $d) }}" tabindex="-1" aria-hidden="true">@if ($img)<img src="{{ $img->url() }}" srcset="{{ $img->srcset() }}" sizes="(max-width: 991px) calc(100vw - 32px), 600px" alt="" width="{{ $img->width ?: 1200 }}" height="{{ $img->height ?: 750 }}" loading="{{ ! empty($eager) ? 'eager' : 'lazy' }}" decoding="async">@else<span class="dos-ring"></span>@endif</a>
  <div class="dsx-txt"><p class="kicker"><span class="type">Dossier</span><span class="sep">·</span><span>{{ $d->articles->count() }} article{{ $d->articles->count() > 1 ? 's' : '' }}</span></p>
    <h2><a href="{{ route('dossier', $d) }}">{{ $d->title }}</a></h2><p class="dsx-c">{{ $d->chapo }}</p>
    <ul>@foreach ($d->articles->take(3) as $a)<li><a href="{{ $a->url() }}">{{ $a->title }}</a></li>@endforeach</ul>
    <a class="btn btn-ink" href="{{ route('dossier', $d) }}">Lire le dossier {!! svg_icon('arrow') !!}</a></div>
</article>
