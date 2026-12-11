@if ($paginator->hasPages())
    <nav class="a-pages">
        @if (! $paginator->onFirstPage())<a href="{{ $paginator->previousPageUrl() }}">‹ Previous</a>@endif
        <span class="muted small">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}">Next ›</a>@endif
    </nav>
@endif
