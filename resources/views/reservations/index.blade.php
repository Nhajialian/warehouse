@extends('layouts.app')

@section('title', __('رزروها'))
@section('page_title', __('رزروها'))

@use('App\Support\Fa')

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('رزروها') }}</h1>
        <p>{{ __('رزروهایی که سامانه‌های متصل برای سفارش‌ها از طریق API ساخته‌اند.') }}</p>
    </div>
</div>

{{-- آمار کل رزروها --}}
<div class="row g-3 mb-4">
    @foreach ([
        ['active', 'tone-info', __(':n عدد کالا نگه داشته شده', ['n' => Fa::number($heldUnits)])],
        ['finalized', 'tone-success', __('پرداخت موفق')],
        ['released', 'tone-primary', __('لغو سفارش')],
        ['expired', 'tone-warning', __('پرداخت نشد')],
    ] as [$key, $tone, $note])
        <div class="col-sm-6 col-xl-3">
            <div class="card-soft stat-card h-100">
                <span class="stat-icon {{ $tone }}"><i class="bi {{ $statuses[$key][2] }}"></i></span>
                <div>
                    <div class="stat-value">{{ Fa::number($totals[$key] ?? 0) }}</div>
                    <div class="stat-label">{{ $key === 'active' ? __('رزرو فعال') : __($statuses[$key][0]) }}</div>
                    <div class="stat-note">{{ $note }}</div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="card-soft">
    <nav class="tabs-line">
        @foreach ([...array_map(fn ($s) => $s[0], $statuses), 'all' => 'همه'] as $key => $label)
            <a href="{{ route('reservations.index', array_filter(['tab' => $key === 'active' ? null : $key, 'search' => $search ?: null])) }}"
               @class(['active' => $tab === $key])>
                {{ __($label) }} <span class="n">{{ Fa::number($counts[$key] ?? 0) }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('reservations.index') }}" class="filter-bar">
        @if ($tab !== 'active')
            <input type="hidden" name="tab" value="{{ $tab }}">
        @endif
        <div class="input-icon flex-grow-1">
            <i class="bi bi-search"></i>
            <input class="form-control" name="search" value="{{ $search }}" placeholder="{{ __('شماره سفارش یا شماره رزرو') }}">
        </div>
        @if ($search !== '')
            <a class="btn btn-light" href="{{ route('reservations.index', $tab !== 'active' ? ['tab' => $tab] : []) }}"><i class="bi bi-x-lg"></i> {{ __('پاک کردن') }}</a>
        @endif
    </form>

    <div class="note note-muted mx-3 mb-3">
        <i class="bi bi-info-circle"></i>
        <span>{{ __('این صفحه فقط برای نظارت است. رزرو را فقط سامانه ثبت‌کننده سفارش نهایی یا آزاد می‌کند؛ رزروی که تا پایان مهلت پرداخت نشود، خودکار آزاد می‌شود.') }}</span>
    </div>

    <div class="table-wrap">
        <table class="table table-modern">
            <thead>
                <tr>
                    <th>{{ __('رزرو') }}</th>
                    <th>{{ __('سفارش') }}</th>
                    <th>{{ __('اقلام') }}</th>
                    <th>{{ __('ثبت') }}</th>
                    <th>{{ __('مهلت / پایان') }}</th>
                    <th>{{ __('وضعیت') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($reservations as $reservation)
                    @php
                        [$label, $class, $icon] = $statuses[$reservation->status];
                        $units = $reservation->items->sum('quantity');
                    @endphp
                    <tr>
                        <td class="text-nowrap"><b class="mono">#{{ $reservation->id }}</b></td>
                        <td>
                            <span class="mono">{{ $reservation->external_order_id }}</span>
                            <small class="d-block text-muted-2">{{ $reservation->apiClient->name }}</small>
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="thumb-stack">
                                    @foreach ($reservation->items->take(3) as $item)
                                        @if ($image = $item->product->images->first())
                                            <span class="thumb img" title="{{ $item->product->name }}"><img src="{{ $image->url }}" alt="" loading="lazy"></span>
                                        @else
                                            <span class="thumb empty" title="{{ $item->product->name }}"><i class="bi bi-box-seam"></i></span>
                                        @endif
                                    @endforeach
                                </div>
                                <small class="text-nowrap">{{ __(':c کالا، :u عدد', ['c' => Fa::number($reservation->items->count()), 'u' => Fa::number($units)]) }}</small>
                            </div>
                        </td>
                        <td class="text-muted-2 small text-nowrap">{{ Fa::when($reservation->created_at) }}</td>
                        <td>@include('reservations._deadline')</td>
                        <td><span class="badge-soft {{ $class }}"><i class="bi {{ $icon }}"></i> {{ __($label) }}</span></td>
                        <td>
                            <a class="btn btn-light btn-icon" href="{{ route('reservations.show', $reservation) }}" aria-label="{{ __('جزئیات رزرو :id', ['id' => $reservation->id]) }}">
                                <i class="bi bi-eye"></i>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <div class="empty-state"><i class="bi bi-bookmark-check"></i>{{ __('رزروی در این بخش نیست.') }}</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card-foot">
        <span>
            @if ($reservations->total())
                {{ __('نمایش :from تا :to از :total رزرو', ['from' => Fa::number($reservations->firstItem()), 'to' => Fa::number($reservations->lastItem()), 'total' => Fa::number($reservations->total())]) }}
            @endif
        </span>
        @include('partials.pagination', ['paginator' => $reservations])
    </div>
</div>
@endsection