@extends('layouts.app')

@section('title', __('موجودی انبار'))
@section('page_title', __('موجودی انبار'))

@use('App\Support\Fa')

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('موجودی انبار') }}</h1>
        <p>{{ __('وضعیت لحظه‌ای موجودی کالاهای فعال؛ مرتب از نزدیک‌ترین کالا به اتمام.') }}</p>
    </div>
    @if (Route::has('documents.create'))
        <div class="actions">
                        @if (Route::has('counts.create'))
                <a class="btn btn-light" href="{{ route('counts.create') }}"><i class="bi bi-clipboard-check"></i> {{ __('شمارش موجودی') }}</a>
            @endif
            <a class="btn btn-primary" href="{{ route('documents.create', ['type' => 'purchase_receipt']) }}">
                <i class="bi bi-box-arrow-in-down"></i> {{ __('ثبت ورود کالا') }}
            </a>
        </div>
    @endif
</div>

{{-- آمار کل انبار --}}
<div class="row g-3 mb-4">
    @foreach ([
        ['bi-box-seam', 'tone-primary', $stats['physical'], __('موجودی کل'), __('از :n کالای فعال', ['n' => Fa::number($stats['products'])])],
        ['bi-bookmark-check', 'tone-info', $stats['reserved'], __('رزرو برای سفارش‌ها'), __('قابل فروش نیست')],
        ['bi-check-circle', 'tone-success', $stats['physical'] - $stats['reserved'], __('قابل فروش'), __('کل منهای رزرو')],
        ['bi-exclamation-triangle', 'tone-warning', $stats['needsReceipt'], __('نیازمند ورود کالا'), __('قابل فروش ≤ حداقل موجودی')],
    ] as [$icon, $tone, $value, $label, $note])
        <div class="col-sm-6 col-xl-3">
            <div class="card-soft stat-card h-100">
                <span class="stat-icon {{ $tone }}"><i class="bi {{ $icon }}"></i></span>
                <div>
                    <div class="stat-value">{{ Fa::number($value) }}</div>
                    <div class="stat-label">{{ $label }}</div>
                    <div class="stat-note">{{ $note }}</div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="card-soft">
    <nav class="tabs-line">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('stock.index', array_filter(['tab' => $key === 'all' ? null : $key, 'search' => $search ?: null, 'category' => $categoryId])) }}"
               @class(['active' => $tab === $key])>
                {{ __($label) }} <span class="n">{{ Fa::number($counts[$key]) }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('stock.index') }}" class="filter-bar">
        @if ($tab !== 'all')
            <input type="hidden" name="tab" value="{{ $tab }}">
        @endif
        <div class="input-icon flex-grow-1">
            <i class="bi bi-search"></i>
            <input class="form-control" name="search" value="{{ $search }}" placeholder="{{ __('جستجو در نام، برند یا SKU') }}">
        </div>
        <select class="form-select" name="category" onchange="this.form.submit()" aria-label="{{ __('دسته') }}">
            <option value="">{{ __('همه دسته‌ها') }}</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
        @if ($search !== '' || $categoryId)
            <a class="btn btn-light" href="{{ route('stock.index', $tab !== 'all' ? ['tab' => $tab] : []) }}">
                <i class="bi bi-x-lg"></i> {{ __('پاک کردن') }}
            </a>
        @endif
    </form>

    <div class="table-wrap">
        <table class="table table-modern">
            <thead>
                <tr>
                    <th>{{ __('کالا') }}</th>
                    <th class="num">{{ __('کل') }}</th>
                    <th class="num">{{ __('رزرو') }}</th>
                    <th class="num">{{ __('قابل فروش') }}</th>
                    <th class="num">{{ __('حداقل') }}</th>
                    <th>{{ __('وضعیت موجودی') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($products as $product)
                    @php
                        $available = $product->available_stock;
                        [$statusLabel, $statusClass] = match (true) {
                            $available <= 0 => [__('ناموجود'), 'badge-danger-soft'],
                            $available <= $product->min_stock => [__('کم‌موجودی'), 'badge-warning-soft'],
                            default => [__('موجود'), 'badge-success-soft'],
                        };
                        $total = max($product->physical_stock, 1);
                        $image = $product->images->first();
                    @endphp
                    <tr>
                        <td>
                            <a class="cell-product text-reset text-decoration-none" href="{{ route('products.show', $product) }}">
                                @if ($image)
                                    <span class="thumb img"><img src="{{ $image->url }}" alt="" loading="lazy"></span>
                                @else
                                    <span class="thumb empty"><i class="bi bi-box-seam"></i></span>
                                @endif
                                <span>
                                    <b>{{ $product->name }}</b>
                                    <small><span class="mono">{{ $product->sku }}</span> · {{ $product->category->name }}</small>
                                </span>
                            </a>
                        </td>
                        <td class="num">{{ Fa::number($product->physical_stock) }}</td>
                        <td class="num">{{ Fa::number($product->reserved_stock) }}</td>
                        <td class="num"><b>{{ Fa::number($available) }}</b> <small class="text-muted-2">{{ $product->unit->name }}</small></td>
                        <td class="num text-muted-2">{{ Fa::number($product->min_stock) }}</td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="stockbar m-0">
                                    <i class="av" style="width: {{ round(max($available, 0) / $total * 100) }}%"></i>
                                    <i class="rs" style="width: {{ round($product->reserved_stock / $total * 100) }}%"></i>
                                </div>
                                <span class="badge-soft {{ $statusClass }}">{{ $statusLabel }}</span>
                            </div>
                        </td>
                        <td>
                            <div class="actions justify-content-end flex-nowrap">
                                @if (Route::has('documents.create'))
                                    <a class="btn btn-light btn-sm" href="{{ route('documents.create', ['type' => 'purchase_receipt', 'product' => $product->sku]) }}">
                                        <i class="bi bi-box-arrow-in-down"></i> {{ __('ورود') }}
                                    </a>
                                @endif
                                <a class="btn btn-light btn-icon" href="{{ route('movements.index', ['product' => $product->sku]) }}"
                                   title="{{ __('گردش این کالا') }}" aria-label="{{ __('گردش :name', ['name' => $product->name]) }}">
                                    <i class="bi bi-arrow-left-right"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <div class="empty-state"><i class="bi bi-check-circle"></i>{{ __('کالایی در این بخش نیست.') }}</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card-foot">
        <span>
            @if ($products->total())
                {{ __('نمایش :from تا :to از :total کالا', ['from' => Fa::number($products->firstItem()), 'to' => Fa::number($products->lastItem()), 'total' => Fa::number($products->total())]) }}
            @endif
        </span>
        <span class="legend">
            <span><i class="av"></i>{{ __('قابل فروش') }}</span>
            <span><i class="rs"></i>{{ __('رزروشده') }}</span>
        </span>
        @include('partials.pagination', ['paginator' => $products])
    </div>
</div>
@endsection