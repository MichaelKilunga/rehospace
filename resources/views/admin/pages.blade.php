@if ($paginator->hasPages())
    <nav class="a-pages">
        @if (! $paginator->onFirstPage())<a href="{{ $paginator->previousPageUrl() }}">‹ Nyuma</a>@endif
        <span class="muted small">Ukurasa {{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}">Mbele ›</a>@endif
    </nav>
@endif
