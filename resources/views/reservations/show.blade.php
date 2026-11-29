@extends('layouts.app')

@section('title', __('رزرو #:id', ['id' => $reservation->id]))
@section('page_title', __('رزروها'))

@use('App\Support\Fa')

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('رزرو') }} <span class="mono">#{{ $reservation->id }}</span></h1>
        <p class="d-flex align-items-center gap-2 flex-wrap">
            <span class="badge-soft {{ $status[1] }}"><i class="bi {{ $status[2] }}"></i> {{ __($status[0]) }}</span>
            · {{ __('سفارش') }} <span class="mono">{{ $reservation->external_order_id }}</span>
            · {{ $reservation->apiClient->name }}
        </p>
    </div>
    <div class="actions">
        <a class="btn btn-light" href="{{ route('reservations.index') }}">
            <i class="bi bi-arrow-right"></i> {{ __('بازگشت به رزروها') }}
        </a>
    </div>
</div>

<div class="pd-grid">
    {{-- اقلام رزرو --}}
    <div class="d-flex flex-column gap-3">
        <div class="card-soft">
            <div class="card-head">
                <h2>{{ __('اقلام رزرو') }}</h2>
                <small class="text-muted-2">{{ __(':c کالا، :u عدد', ['c' => Fa::number($reservation->items->count()), 'u' => Fa::number($reservation->items->sum('quantity'))]) }}</small>
            </div>
            <div class="table-wrap">
                <table class="table table-modern">
                    <thead>
                        <tr>
                            <th>{{ __('کالا') }}</th>
                            <th class="num">{{ __('تعداد') }}</th>
                            <th class="num">{{ __('موجودی فعلی (کل / رزرو)') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($reservation->items as $item)
                            @php $image = $item->product->images->first(); @endphp
                            <tr>
                                <td>
                                    <a class="cell-product text-reset text-decoration-none" href="{{ route('products.show', $item->product) }}">
                                        @if ($image)
                                            <span class="thumb img"><img src="{{ $image->url }}" alt="" loading="lazy"></span>
                                        @else
                                            <span class="thumb empty"><i class="bi bi-box-seam"></i></span>
                                        @endif
                                        <span><b>{{ $item->product->name }}</b><small class="mono">{{ $item->product->sku }}</small></span>
                                    </a>
                                </td>
                                <td class="num"><b>{{ Fa::number($item->quantity) }}</b> <small class="text-muted-2">{{ $item->product->unit->name }}</small></td>
                                <td class="num">{{ Fa::number($item->product->physical_stock) }} <span class="text-muted-2">/ {{ Fa::number($item->product->reserved_stock) }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- تاریخچه این رزرو در دفتر گردش --}}
        <div class="card-soft">
            <div class="card-head">
                <h2>{{ __('تاریخچه') }}</h2>
                @if (Route::has('movements.index'))
                    <a href="{{ route('movements.index', ['search' => $reservation->external_order_id]) }}">{{ __('در گردش موجودی') }}</a>
                @endif
            </div>
            @foreach ($movements as $m)
                @php [$kindLabel, $kindClass] = $m->kindLabel(); @endphp
                <div class="pd-move">
                    <span class="d-flex align-items-center gap-2">
                        <span class="badge-soft {{ $kindClass }}">{{ $kindLabel }}</span>
                        <span>{{ $m->product->name }}</span>
                    </span>
                    <span class="text-muted-2 small text-nowrap">{{ Fa::when($m->created_at) }}</span>
                </div>
            @endforeach
        </div>
    </div>

    {{-- ستون کناری --}}
    <div class="d-flex flex-column gap-3">
        <div class="card-soft">
            <div class="card-head"><h2>{{ __('اطلاعات رزرو') }}</h2></div>
            <div class="card-body-pad pt-2 pb-2">
                <div class="kv"><span>{{ __('سامانه ثبت‌کننده') }}</span><b>{{ $reservation->apiClient->name }}</b></div>
                <div class="kv"><span>{{ __('شماره سفارش') }}</span><b class="mono">{{ $reservation->external_order_id }}</b></div>
                <div class="kv"><span>{{ __('ثبت') }}</span><b>{{ Fa::date($reservation->created_at, true) }}</b></div>
                @if ($reservation->status === 'active')
                    <div class="kv"><span>{{ __('مهلت پرداخت') }}</span><b>@if ($reservation->status === 'active') @include('reservations._deadline') @else {{ \App\Support\Fa::date($reservation->expires_at, true) }} @endif</b></div>
                @else
                    <div class="kv"><span>{{ __('زمان :s', ['s' => __($status[0])]) }}</span><b>{{ Fa::date($reservation->finalized_at ?? $reservation->released_at, true) }}</b></div>
                @endif
                @if ($reservation->issueDocument)
                    <div class="kv">
                        <span>{{ __('سند خروج') }}</span>
                        <a class="mono" href="{{ route('documents.show', $reservation->issueDocument) }}">{{ $reservation->issueDocument->document_number }}</a>
                    </div>
                @endif
            </div>
        </div>

        <div class="note note-muted">
            <i class="bi bi-info-circle"></i>
            <span>
                @switch($reservation->status)
                    @case('active')
                        {{ __('این تعداد از موجودی قابل فروش کم شده ولی هنوز از انبار خارج نشده است. بعد از پرداخت، سامانه متصل رزرو را نهایی می‌کند؛ اگر سفارش لغو شود یا مهلت تمام شود، آزاد می‌شود.') }}
                        @break
                    @case('finalized')
                        {{ __('پرداخت موفق بود؛ کالا با سند خروج «فروش اینترنتی» از موجودی کم شد.') }}
                        @break
                    @case('released')
                        {{ __('سفارش لغو شد و موجودی رزروشده دوباره قابل فروش شد.') }}
                        @break
                    @default
                        {{ __('سفارش تا پایان مهلت پرداخت نشد و رزرو خودکار آزاد شد.') }}
                @endswitch
            </span>
        </div>
    </div>
</div>
@endsection