@if($paginator->hasPages())
    <nav class="pagination" aria-label="التنقل بين الصفحات">
        @if($paginator->onFirstPage())
            <span class="page-link disabled">السابق</span>
        @else
            <a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">السابق</a>
        @endif

        @foreach($paginator->getUrlRange(max(1, $paginator->currentPage() - 2), min($paginator->lastPage(), $paginator->currentPage() + 2)) as $page => $url)
            @if($page === $paginator->currentPage())
                <span class="page-link current">{{ $page }}</span>
            @else
                <a class="page-link" href="{{ $url }}">{{ $page }}</a>
            @endif
        @endforeach

        @if($paginator->hasMorePages())
            <a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next">التالي</a>
        @else
            <span class="page-link disabled">التالي</span>
        @endif

        <span class="page-info">إجمالي {{ $paginator->total() }} · صفحة {{ $paginator->currentPage() }} من {{ $paginator->lastPage() }}</span>
    </nav>
@endif
