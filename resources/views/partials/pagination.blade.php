@if ($paginator->hasPages())
<nav class="pager" aria-label="Pagination">
  @if ($paginator->onFirstPage())
    <span class="btn btn-ghost disabled" aria-disabled="true">Précédent</span>
  @else
    <a class="btn btn-ghost" href="{{ $paginator->previousPageUrl() }}" rel="prev">Précédent</a>
  @endif
  @php($cur = $paginator->currentPage())@php($last = $paginator->lastPage())
  <span class="pager-n">@foreach (collect([1, $cur - 1, $cur, $cur + 1, $last])->filter(fn ($n) => $n >= 1 && $n <= $last)->unique()->values() as $i => $n)@if ($i && $n - $prev > 1)<span aria-hidden="true">…</span>@endif
    @if ($n === $cur)<span class="on" aria-current="page"><span class="visually-hidden">Page </span>{{ $n }}</span>@else<a href="{{ $paginator->url($n) }}" aria-label="Page {{ $n }}">{{ $n }}</a>@endif @php($prev = $n)@endforeach</span>
  @if ($paginator->hasMorePages())
    <a class="btn btn-ghost" href="{{ $paginator->nextPageUrl() }}" rel="next">Suivant</a>
  @else
    <span class="btn btn-ghost disabled" aria-disabled="true">Suivant</span>
  @endif
</nav>
@endif
