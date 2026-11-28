{{--
    Pagination footer. Include with: @include('admin.partials.pager', ['items' => $records])
    Uses the app's own unstyled pagination partial (admin.partials.pagination) so the
    panel's CSS drives it (Laravel ships no "simple-default" view).
--}}
@if ($items->hasPages())
<div class="pager">
    <span>Page {{ $items->currentPage() }} of {{ $items->lastPage() }} &middot; {{ number_format($items->total()) }} records</span>
    <nav>{{ $items->links('admin.partials.pagination') }}</nav>
</div>
@endif