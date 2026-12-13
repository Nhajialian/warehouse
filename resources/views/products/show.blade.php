@extends('layouts.app')

@section('title', $product->name)
@section('page_title', __('کالاها'))

@use('App\Support\Fa')

@php
    $available = $product->available_stock;
    [$statusLabel, $statusClass] = match (true) {
        ! $product->is_active => [__('غیرفعال'), 'badge-muted-soft'],
        $available <= 0 => [__('ناموجود'), 'badge-danger-soft'],
        $available <= $product->min_stock => [__('کم‌موجودی'), 'badge-warning-soft'],
        default => [__('موجود'), 'badge-success-soft'],
    };
    $unit = $product->unit->name;

    // عنوان فارسی نوع گردش‌ها
    $movementLabels = [
        'receipt' => __('ورود کالا'),
        'issue' => __('خروج کالا'),
        'reserve' => __('رزرو سفارش'),
        'release' => __('آزادسازی رزرو'),
        'finalize' => __('فروش نهایی'),
        'adjustment' => __('اصلاح موجودی'),
    ];
    // عدد با علامت: +۱۰ یا −۵
    $signed = fn (int $n) => ($n > 0 ? '+' : ($n < 0 ? '−' : '')) . Fa::number(abs($n));
@endphp

@section('content')
<div class="page-header">
    <div>
        <h1>{{ $product->name }}</h1>
        <p>
            <span class="mono">{{ $product->sku }}</span>
            @if ($product->brand) · {{ $product->brand }} @endif
            · <span class="badge-soft {{ $statusClass }}">{{ $statusLabel }}</span>
            @unless ($product->store_is_active)
                <span class="badge-soft badge-warning-soft">{{ __('غیرفعال در فروشگاه') }}</span>
            @endunless
        </p>
    </div>
    <div class="actions">
        <a class="btn btn-light" href="{{ route('products.index') }}">
            <i class="bi bi-arrow-right"></i> {{ __('بازگشت به کالاها') }}
        </a>
        @if (Route::has('products.edit') && auth()->user()->role->name === 'warehouse_manager')
            <a class="btn btn-primary" href="{{ route('products.edit', $product) }}">
                <i class="bi bi-pencil"></i> {{ __('ویرایش کالا') }}
            </a>
        @endif
    </div>
</div>

<div class="pd-grid">
    {{-- ستون اصلی: تصاویر، توضیحات، مشخصات --}}
    <div class="d-flex flex-column gap-3">
        <div class="card-soft pd-hero">
            <div class="pd-gallery">
                <div class="pd-stage">
                    @forelse ($product->images as $image)
                        <img src="{{ $image->url }}" alt="{{ $product->name }}" @class(['on' => $loop->first]) data-i="{{ $loop->index }}">
                    @empty
                        <div class="pd-noimg"><i class="bi bi-image"></i>{{ __('تصویری ثبت نشده') }}</div>
                    @endforelse
                </div>
                @if ($product->images->count() > 1)
                    <div class="pd-thumbs">
                        @foreach ($product->images as $image)
                            <button type="button" @class(['thumb img', 'on' => $loop->first]) data-i="{{ $loop->index }}"
                                    aria-label="{{ __('تصویر :n', ['n' => Fa::number($loop->iteration)]) }}">
                                <img src="{{ $image->url }}" alt="">
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="pd-info">
                <div class="kv"><span>{{ __('دسته') }}</span><b>{{ $product->category->name }}</b></div>
                <div class="kv"><span>{{ __('برند') }}</span><b>{{ $product->brand ?: '—' }}</b></div>
                <div class="kv"><span>{{ __('واحد شمارش') }}</span><b>{{ $unit }}</b></div>
                <div class="kv"><span>{{ __('آخرین تغییر') }}</span><b>{{ Fa::when($product->updated_at) }}</b></div>
                @if ($product->short_description)
                    <p class="pd-short">{{ $product->short_description }}</p>
                @endif
            </div>
        </div>

        @if ($product->description)
            <div class="card-soft">
                <div class="card-head"><h2>{{ __('توضیحات کامل') }}</h2></div>
                <div class="card-body-pad pd-desc">{!! nl2br(e($product->description)) !!}</div>
            </div>
        @endif

        <div class="card-soft">
            <div class="card-head"><h2>{{ __('مشخصات فنی') }}</h2></div>
            @if ($product->specifications->isNotEmpty())
                <div class="card-body-pad pt-2 pb-2">
                    @foreach ($product->specifications as $spec)
                        <div class="kv"><span>{{ $spec->name }}</span><b>{{ $spec->value }}</b></div>
                    @endforeach
                </div>
            @else
                <div class="empty-state py-4">{{ __('مشخصاتی ثبت نشده.') }}</div>
            @endif
        </div>
    </div>

    {{-- ستون کناری: قیمت، موجودی، گردش‌های اخیر --}}
    <div class="d-flex flex-column gap-3">
        <div class="card-soft">
            <div class="card-head"><h2>{{ __('قیمت') }}</h2></div>
            <div class="card-body-pad pt-2 pb-2">
                <div class="kv"><span>{{ __('قیمت پایه') }}</span><b>{{ Fa::number($product->price) }} {{ __('ریال') }}</b></div>
                <div class="kv"><span>{{ __('تخفیف') }}</span><b>{{ $product->discount_percent ? Fa::number($product->discount_percent) . '٪' : __('ندارد') }}</b></div>
            </div>
            <div class="pd-final">
                <span>{{ __('قیمت نهایی فروش') }}</span>
                <b>{{ Fa::number($product->final_price) }} <small>{{ __('ریال') }}</small></b>
            </div>
        </div>

        <div class="card-soft">
            <div class="card-head">
                <h2>{{ __('موجودی') }}</h2>
                <span class="badge-soft badge-muted-soft">{{ __('فقط با سند تغییر می‌کند') }}</span>
            </div>
            <div class="card-body-pad pt-2 pb-2">
                <div class="kv"><span>{{ __('موجودی فیزیکی') }}</span><b>{{ Fa::number($product->physical_stock) }} {{ $unit }}</b></div>
                <div class="kv"><span>{{ __('رزروشده برای سفارش‌ها') }}</span><b class="text-info">{{ Fa::number($product->reserved_stock) }}</b></div>
                <div class="kv"><span>{{ __('قابل فروش') }}</span><b class="text-success">{{ Fa::number($available) }}</b></div>
                <div class="kv"><span>{{ __('حداقل موجودی (هشدار)') }}</span><b>{{ Fa::number($product->min_stock) }}</b></div>
            </div>
        </div>

        <div class="card-soft">
            <div class="card-head">
                <h2>{{ __('گردش‌های اخیر') }}</h2>
                @if (Route::has('movements.index'))
                    <a href="{{ route('movements.index', ['product' => $product->sku]) }}">{{ __('همه گردش‌ها') }}</a>
                @endif
            </div>
            @forelse ($movements as $movement)
                <div class="pd-move">
                    <span>
                        <b>{{ $movementLabels[$movement->movement_type] ?? $movement->movement_type }}</b>
                        <small>{{ Fa::when($movement->created_at) }}</small>
                    </span>
                    <span class="text-end">
                        @if ($movement->on_hand_change)
                            <b @class(['text-success' => $movement->on_hand_change > 0, 'text-danger' => $movement->on_hand_change < 0]) dir="ltr">{{ $signed($movement->on_hand_change) }}</b>
                        @endif
                        @if ($movement->reserved_change)
                            <small>{{ __('رزرو') }} <span dir="ltr">{{ $signed($movement->reserved_change) }}</span></small>
                        @endif
                    </span>
                </div>
            @empty
                <div class="empty-state py-4">{{ __('هنوز گردشی ثبت نشده.') }}</div>
            @endforelse
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
// عوض کردن تصویر بزرگ با کلیک روی عکس‌های کوچک
document.querySelectorAll('.pd-thumbs button').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var i = btn.dataset.i;
        document.querySelectorAll('.pd-stage img, .pd-thumbs button').forEach(function (el) {
            el.classList.toggle('on', el.dataset.i === i);
        });
    });
});
</script>
@endpush