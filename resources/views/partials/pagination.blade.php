{{-- صفحه‌بندی ساده با اعداد فارسی؛ فقط وقتی بیش از یک صفحه داریم --}}
@use('App\Support\Fa')

@if ($paginator->hasPages())
    @php
        $current = $paginator->currentPage();
        $last = $paginator->lastPage();
        // صفحه اول، آخر، و دو صفحه دور صفحه فعلی
        $pages = collect([1, $current - 1, $current, $current + 1, $last])
            ->filter(fn ($p) => $p >= 1 && $p <= $last)->unique()->sort()->values();
    @endphp
    <nav class="pager" aria-label="{{ __('صفحه‌بندی') }}">
        <a @class(['disabled' => $paginator->onFirstPage()]) href="{{ $paginator->previousPageUrl() ?? '#' }}" aria-label="{{ __('قبلی') }}">
            <i class="bi bi-chevron-right"></i>
        </a>
        @foreach ($pages as $i => $page)
            @if ($i > 0 && $page - $pages[$i - 1] > 1)
                <span class="gap">…</span>
            @endif
            <a @class(['active' => $page === $current]) href="{{ $paginator->url($page) }}">{{ Fa::number($page) }}</a>
        @endforeach
        <a @class(['disabled' => ! $paginator->hasMorePages()]) href="{{ $paginator->nextPageUrl() ?? '#' }}" aria-label="{{ __('بعدی') }}">
            <i class="bi bi-chevron-left"></i>
        </a>
    </nav>
@endif