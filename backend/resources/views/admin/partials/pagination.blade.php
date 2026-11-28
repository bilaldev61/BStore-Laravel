{{--
    Unstyled pagination links so the admin panel's own .pager CSS drives the look.
    Rendered via $items->links('admin.partials.pagination'); receives $paginator.
    Emits plain <a> / <span class="current"> / <span class="disabled"> (no <nav> wrapper,
    because callers already wrap the output in their own <nav>).
--}}
@if ($paginator->hasPages())
@if ($paginator->onFirstPage())
<span class="disabled" aria-disabled="true">&lsaquo; Prev</span>
@else
<a href="{{ $paginator->previousPageUrl() }}" rel="prev">&lsaquo; Prev</a>
@endif

@php
$current = $paginator->currentPage();
$last = $paginator->lastPage();
$window = 2;
$start = max(1, $current - $window);
$end = min($last, $current + $window);
@endphp

@if ($start > 1)
<a href="{{ $paginator->url(1) }}">1</a>
@if ($start > 2)
<span aria-hidden="true">&hellip;</span>
@endif
@endif

@for ($page = $start; $page <= $end; $page++)
    @if ($page===$current)
    <span class="current" aria-current="page">{{ $page }}</span>
    @else
    <a href="{{ $paginator->url($page) }}">{{ $page }}</a>
    @endif
    @endfor

    @if ($end < $last)
        @if ($end < $last - 1)
        <span aria-hidden="true">&hellip;</span>
        @endif
        <a href="{{ $paginator->url($last) }}">{{ $last }}</a>
        @endif

        @if ($paginator->hasMorePages())
        <a href="{{ $paginator->nextPageUrl() }}" rel="next">Next &rsaquo;</a>
        @else
        <span class="disabled" aria-disabled="true">Next &rsaquo;</span>
        @endif
        @endif