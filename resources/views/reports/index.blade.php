@extends('layouts.app')

@section('title', __('گزارش‌ها') . ' — ' . __($types[$type][0]))
@section('page_title', __('گزارش‌ها'))

@use('App\Support\Fa')

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('گزارش‌های انبار') }}</h1>
        <p>
            {{ __($types[$type][0]) }}
            @if ($types[$type][1])
                — {{ __('از :from تا امروز', ['from' => Fa::date($from)]) }}
            @else
                — {{ __('وضعیت همین لحظه') }}
            @endif
        </p>
    </div>
    <div class="actions">
        <button type="button" class="btn btn-light" onclick="window.print()"><i class="bi bi-printer"></i> {{ __('چاپ') }}</button>
        <button type="button" class="btn btn-primary" id="export-csv"><i class="bi bi-download"></i> {{ __('خروجی اکسل') }}</button>
    </div>
</div>

<div class="card-soft mb-4 report-filters">
    <nav class="report-tabs" aria-label="{{ __('نوع گزارش') }}">
        @foreach ($types as $key => [$label])
            <a href="{{ route('reports.index', array_filter(['type' => $key, 'days' => $days, 'category' => $categoryId])) }}"
               @class(['rtab', 'on' => $type === $key]) @if ($type === $key) aria-current="page" @endif>
                @if ($key === 'forecast')<i class="bi bi-stars"></i>@endif
                {{ __($label) }}
            </a>
        @endforeach
    </nav>
    <form method="GET" action="{{ route('reports.index') }}" class="filter-bar border-top">
        <input type="hidden" name="type" value="{{ $type }}">
        @if ($types[$type][1])
            <div class="seg" role="group" aria-label="{{ __('بازه زمانی') }}">
                @foreach ($ranges as $range)
                    <button name="days" value="{{ $range }}" @class(['on' => $days === $range])>{{ __(':n روز', ['n' => Fa::number($range)]) }}</button>
                @endforeach
            </div>
        @else
            <input type="hidden" name="days" value="{{ $days }}">
        @endif
        @if ($type !== 'reservations')
            <select class="form-select" name="category" onchange="this.form.submit()" aria-label="{{ __('دسته') }}">
                <option value="">{{ __('همه دسته‌ها') }}</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        @endif
    </form>
</div>

<div id="report-body" class="d-flex flex-column gap-4">
    @include('reports._' . $type)
</div>
@endsection

@push('scripts')
<script>
// خروجی اکسل: جدول اصلی همین گزارش به فایل CSV (با BOM تا اکسل فارسی را درست نشان دهد)
document.getElementById('export-csv').addEventListener('click', function () {
    var table = document.querySelector('#report-body table');
    if (!table) { alert(@json(__('این گزارش جدولی برای خروجی ندارد.'))); return; }
    var csv = Array.prototype.map.call(table.querySelectorAll('tr'), function (tr) {
        return Array.prototype.map.call(tr.children, function (cell) {
            return '"' + cell.innerText.replace(/\s+/g, ' ').trim().replace(/"/g, '""') + '"';
        }).join(',');
    }).join('\r\n');
    var link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8' }));
    link.download = @json('report-' . $type . '-' . now()->format('Y-m-d') . '.csv');
    link.click();
    URL.revokeObjectURL(link.href);
});
</script>
@endpush