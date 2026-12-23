@props(['rows', 'label'])
@if ($rows->hasPages())
    @php
        $now = $rows->currentPage();
        $last = $rows->lastPage();
        $start = max(1, min($now - 1, $last - 2));
    @endphp
    <nav class="aq-pager" aria-label="{{ $label }}" data-page="{{ $now }}">
        <span>{{ $rows->firstItem() ?? 0 }}–{{ $rows->lastItem() ?? 0 }} dari {{ $rows->total() }}</span>
        <div>
            @if ($now > 1)
                <a href="{{ $rows->url(1) }}" aria-label="Halaman pertama"><i class="bi bi-chevron-double-left"></i></a>
                <a href="{{ $rows->url(min($last, $now - 1)) }}" aria-label="Sebelumnya"><i class="bi bi-chevron-left"></i></a>
            @endif
            @foreach ($rows->getUrlRange($start, min($last, $start + 2)) as $number => $url)
                <a href="{{ $url }}" aria-label="Halaman {{ $number }}" @if ($number === $now) aria-current="page" @endif>{{ $number }}</a>
            @endforeach
            @if ($now < $last)
                <a href="{{ $rows->nextPageUrl() }}" aria-label="Berikutnya"><i class="bi bi-chevron-right"></i></a>
                <a href="{{ $rows->url($last) }}" aria-label="Halaman terakhir"><i class="bi bi-chevron-double-right"></i></a>
            @endif
        </div>
    </nav>
@endif
