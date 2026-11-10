@extends('layouts.app')

@section('title', __('گردش موجودی'))
@section('page_title', __('گردش موجودی'))

@use('App\Support\Fa')

@php
    // تغییر با علامت و رنگ: +۴۸ سبز، −۲ قرمز، صفر خط تیره
    $change = fn (int $n) => $n === 0
        ? '<span class="text-muted-2">—</span>'
        : '<b dir="ltr" class="' . ($n > 0 ? 'text-success' : 'text-danger') . '">' . ($n > 0 ? '+' : '−') . Fa::number(abs($n)) . '</b>';
@endphp

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('گردش موجودی') }}</h1>
        <p>{{ __('دفتر همه تغییرات موجودی و رزرو. هر ردیف فقط اضافه می‌شود و قابل ویرایش یا حذف نیست.') }}</p>
    </div>
</div>

<div class="card-soft">
    <form method="GET" action="{{ route('movements.index') }}" class="filter-bar">
        @if ($product)
            <input type="hidden" name="product" value="{{ $product->sku }}">
        @endif
        <div class="input-icon flex-grow-1">
            <i class="bi bi-search"></i>
            <input class="form-control" name="search" value="{{ $search }}" placeholder="{{ __('کالا، SKU، شماره سند یا شماره سفارش') }}">
        </div>
        <select class="form-select" name="kind" onchange="this.form.submit()" aria-label="{{ __('نوع عملیات') }}">
            <option value="">{{ __('همه عملیات') }}</option>
            @foreach ($kinds as $key => $label)
                <option value="{{ $key }}" @selected($kind === $key)>{{ __($label) }}</option>
            @endforeach
        </select>
        <select class="form-select" name="source" onchange="this.form.submit()" aria-label="{{ __('منبع') }}">
            <option value="">{{ __('همه منابع') }}</option>
            <option value="user" @selected($source === 'user')>{{ __('کاربران پنل') }}</option>
            <option value="api" @selected($source === 'api')>{{ __('سامانه‌های متصل (API)') }}</option>
        </select>
        <select class="form-select" name="period" onchange="this.form.submit()" aria-label="{{ __('بازه زمانی') }}">
            <option value="">{{ __('همه تاریخ‌ها') }}</option>
            @foreach ($periods as $key => $label)
                <option value="{{ $key }}" @selected($period === (string) $key)>{{ __($label) }}</option>
            @endforeach
        </select>
        @if ($filtered)
            <a class="btn btn-light" href="{{ route('movements.index') }}"><i class="bi bi-x-lg"></i> {{ __('پاک کردن') }}</a>
        @endif
    </form>

    {{-- وقتی فقط گردش یک کالا نمایش داده می‌شود --}}
    @if ($product)
        <div class="filter-chip-row">
            <span class="filter-chip">
                <i class="bi bi-funnel"></i>
                {{ __('فقط گردش «:name»', ['name' => $product->name]) }}
                <span class="mono">{{ $product->sku }}</span>
                <a href="{{ route('movements.index', request()->except(['product', 'page'])) }}" aria-label="{{ __('حذف فیلتر کالا') }}"><i class="bi bi-x-lg"></i></a>
            </span>
            <span class="text-muted-2 small">
                {{ __('موجودی فعلی: کل :p · رزرو :r', ['p' => Fa::number($product->physical_stock), 'r' => Fa::number($product->reserved_stock)]) }}
            </span>
        </div>
    @endif

    <div class="table-wrap">
        <table class="table table-modern">
            <thead>
                <tr>
                    <th>{{ __('زمان') }}</th>
                    <th>{{ __('کالا') }}</th>
                    <th>{{ __('عملیات') }}</th>
                    <th class="num">{{ __('تغییر کل') }}</th>
                    <th class="num">{{ __('تغییر رزرو') }}</th>
                    <th class="num">{{ __('مانده (کل / رزرو)') }}</th>
                    <th>{{ __('مرجع') }}</th>
                    <th>{{ __('انجام‌دهنده') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($movements as $m)
                    @php
                        [$kindLabel, $kindClass] = $m->kindLabel();
                        $document = $m->transaction;
                        $image = $m->product->images->first();
                    @endphp
                    <tr>
                        <td class="text-muted-2 small text-nowrap">{{ Fa::when($m->created_at) }}</td>
                        <td>
                            <a class="cell-product text-reset text-decoration-none" href="{{ route('products.show', $m->product) }}">
                                @if ($image)
                                    <span class="thumb img"><img src="{{ $image->url }}" alt="" loading="lazy"></span>
                                @else
                                    <span class="thumb empty"><i class="bi bi-box-seam"></i></span>
                                @endif
                                <span><b>{{ $m->product->name }}</b><small class="mono">{{ $m->product->sku }}</small></span>
                            </a>
                        </td>
                        <td><span class="badge-soft {{ $kindClass }}">{{ $kindLabel }}</span></td>
                        <td class="num">{!! $change($m->on_hand_change) !!}</td>
                        <td class="num">{!! $change($m->reserved_change) !!}</td>
                        <td class="num">{{ Fa::number($m->on_hand_after) }} <span class="text-muted-2">/ {{ Fa::number($m->reserved_after) }}</span></td>
                        <td class="text-nowrap">
                            @if ($document && $canOpenDocument($document))
                                <a class="mono small" href="{{ route('documents.show', $document) }}">{{ $document->document_number }}</a>
                            @elseif ($document)
                                <span class="mono small">{{ $document->document_number }}</span>
                            @endif
                            @if ($m->reservation)
                                <small class="d-block text-muted-2">{{ __('سفارش') }} <span class="mono">{{ $m->reservation->external_order_id }}</span></small>
                            @endif
                        </td>
                        <td class="small text-nowrap">
                            @if ($m->user)
                                <i class="bi bi-person"></i> {{ $m->user->name }}
                            @elseif ($m->kind() === 'expire')
                                <i class="bi bi-clock-history"></i> {{ __('زمان‌بندی خودکار') }}
                            @elseif ($m->apiClient)
                                <i class="bi bi-cloud-arrow-up"></i> {{ $m->apiClient->name }}
                            @else
                                {{ __('سیستم') }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8">
                            <div class="empty-state"><i class="bi bi-search"></i>{{ __('گردشی با این فیلترها پیدا نشد.') }}</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card-foot">
        <span>
            @if ($movements->total())
                {{ __('نمایش :from تا :to از :total ردیف', ['from' => Fa::number($movements->firstItem()), 'to' => Fa::number($movements->lastItem()), 'total' => Fa::number($movements->total())]) }}
            @endif
        </span>
        <span class="text-muted-2 small"><i class="bi bi-lock"></i> {{ __('سوابق قفل‌اند؛ اصلاح فقط با سند جدید') }}</span>
        @include('partials.pagination', ['paginator' => $movements])
    </div>
</div>
@endsection