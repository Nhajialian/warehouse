@extends('layouts.app')

@section('title', __('کالاها'))
@section('page_title', __('کالاها'))

@use('App\Support\Fa')

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('کالاها') }}</h1>
        <p>{{ __('اطلاعات پایه، قیمت و موجودی همه کالاهای انبار.') }}</p>
    </div>
    {{-- دکمه «کالای جدید» فقط برای مدیر انبار، و فقط وقتی صفحه‌اش ساخته شده باشد --}}
    @if (Route::has('products.create') && auth()->user()->role->name === 'warehouse_manager')
        <div class="actions">
            <a class="btn btn-primary" href="{{ route('products.create') }}">
                <i class="bi bi-plus-lg"></i> {{ __('کالای جدید') }}
            </a>
        </div>
    @endif
</div>

<div class="card-soft">
    {{-- زبانه‌های وضعیت؛ جستجو و دسته انتخاب‌شده حفظ می‌شوند --}}
    <nav class="tabs-line">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('products.index', array_filter(['tab' => $key === 'all' ? null : $key, 'search' => $search ?: null, 'category' => $categoryId])) }}"
               @class(['active' => $tab === $key])>
                {{ __($label) }} <span class="n">{{ Fa::number($counts[$key]) }}</span>
            </a>
        @endforeach
    </nav>

    {{-- جستجو و فیلتر دسته --}}
    <form method="GET" action="{{ route('products.index') }}" class="filter-bar">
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
            <a class="btn btn-light" href="{{ route('products.index', $tab !== 'all' ? ['tab' => $tab] : []) }}">
                <i class="bi bi-x-lg"></i> {{ __('پاک کردن') }}
            </a>
        @endif
    </form>

    <div class="table-wrap">
        <table class="table table-modern">
            <thead>
                <tr>
                    <th>{{ __('کالا') }}</th>
                    <th>{{ __('دسته') }}</th>
                    <th>{{ __('قیمت (ریال)') }}</th>
                    <th>{{ __('موجودی') }}</th>
                    <th>{{ __('وضعیت') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($products as $product)
                    @php
                        $available = $product->available_stock;
                        // وضعیت: غیرفعال ← ناموجود ← کم‌موجودی ← موجود
                        [$statusLabel, $statusClass] = match (true) {
                            ! $product->is_active => [__('غیرفعال'), 'badge-muted-soft'],
                            $available <= 0 => [__('ناموجود'), 'badge-danger-soft'],
                            $available <= $product->min_stock => [__('کم‌موجودی'), 'badge-warning-soft'],
                            default => [__('موجود'), 'badge-success-soft'],
                        };
                        // نوار موجودی: سهم قابل فروش و رزروشده از کل موجودی فیزیکی
                        $total = max($product->physical_stock, 1);
                        $image = $product->images->first();
                    @endphp
                    <tr @class(['row-sel' => session('highlight') === $product->id, 'row-off' => ! $product->is_active])>
                        <td>
                            <a class="cell-product text-reset text-decoration-none" href="{{ route('products.show', $product) }}">
                                @if ($image)
                                    <span class="thumb img"><img src="{{ $image->url }}" alt="" loading="lazy"></span>
                                @else
                                    <span class="thumb empty"><i class="bi bi-box-seam"></i></span>
                                @endif
                                <span>
                                    <b>{{ $product->name }}</b>
                                    @unless ($product->store_is_active)
                                        <span class="badge-soft badge-warning-soft" title="{{ __('فروشگاه این کالا را در سایت خودش غیرفعال کرده است') }}">{{ __('غیرفعال در فروشگاه') }}</span>
                                    @endunless
                                    <small>
                                        <span class="mono">{{ $product->sku }}</span>
                                        @if ($product->brand) · {{ $product->brand }} @endif
                                    </small>
                                </span>
                            </a>
                        </td>
                        <td class="text-nowrap">{{ $product->category->name }}</td>
                        <td class="text-nowrap">
                            @if ($product->discount_percent > 0)
                                <span class="price-old">{{ Fa::number($product->price) }}</span>
                                <span class="d-flex align-items-center gap-2">
                                    <b>{{ Fa::number($product->final_price) }}</b>
                                    <span class="badge-soft badge-danger-soft" dir="ltr">−{{ Fa::number($product->discount_percent) }}٪</span>
                                </span>
                            @else
                                <b>{{ Fa::number($product->price) }}</b>
                            @endif
                        </td>
                        <td class="text-nowrap">
                            <div class="stock-nums">
                                <span>{{ __('قابل فروش') }} <b>{{ Fa::number($available) }}</b></span>
                                <span>{{ __('رزرو') }} {{ Fa::number($product->reserved_stock) }}</span>
                                <span>{{ __('کل') }} {{ Fa::number($product->physical_stock) }}</span>
                            </div>
                            <div class="stockbar">
                                <i class="av" style="width: {{ round($available / $total * 100) }}%"></i>
                                <i class="rs" style="width: {{ round($product->reserved_stock / $total * 100) }}%"></i>
                            </div>
                        </td>
                        <td><span class="badge-soft {{ $statusClass }}">{{ $statusLabel }}</span></td>
                        <td>
                            <div class="actions justify-content-end flex-nowrap">
                                <a class="btn btn-light btn-icon" href="{{ route('products.show', $product) }}"
                                   title="{{ __('جزئیات') }}"><i class="bi bi-eye"></i></a>
                                @if (Route::has('products.edit') && auth()->user()->role->name === 'warehouse_manager')
                                    <a class="btn btn-light btn-icon" href="{{ route('products.edit', $product) }}"
                                       title="{{ __('ویرایش') }}"><i class="bi bi-pencil"></i></a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <div class="empty-state">
                                <i class="bi bi-search"></i>{{ __('کالایی با این شرایط پیدا نشد.') }}
                            </div>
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