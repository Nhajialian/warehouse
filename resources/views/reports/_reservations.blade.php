@use('App\Support\Fa')
@use('App\Http\Controllers\ReservationController')
@php $by = $data['byStatus']; @endphp

<div class="row g-3">
    <div class="col-sm-6 col-xl-3">@include('reports._stat', ['icon' => 'bi-bookmark-check', 'tone' => 'tone-primary', 'value' => Fa::number($data['total']), 'label' => __('رزرو ثبت‌شده'), 'note' => __('در :n روز اخیر', ['n' => Fa::number($days)])])</div>
    <div class="col-sm-6 col-xl-3">@include('reports._stat', ['icon' => 'bi-check-circle', 'tone' => 'tone-success', 'value' => $data['successRate'] === null ? '—' : Fa::digits($data['successRate']) . '٪', 'label' => __('به پرداخت رسید'), 'note' => __(':n رزرو', ['n' => Fa::number($by['finalized'] ?? 0)])])</div>
    <div class="col-sm-6 col-xl-3">@include('reports._stat', ['icon' => 'bi-arrow-repeat', 'tone' => 'tone-info', 'value' => Fa::number($by['released'] ?? 0), 'label' => __('لغو شد')])</div>
    <div class="col-sm-6 col-xl-3">@include('reports._stat', ['icon' => 'bi-clock-history', 'tone' => 'tone-warning', 'value' => Fa::number($by['expired'] ?? 0), 'label' => __('منقضی شد'), 'note' => __('پرداخت نشد')])</div>
</div>

<div class="card-soft">
    <div class="card-head">
        <h2>{{ __('رزروهای اخیر') }}</h2>
        @if (Route::has('reservations.index'))
            <a href="{{ route('reservations.index', ['tab' => 'all']) }}">{{ __('همه رزروها') }}</a>
        @endif
    </div>
    <div class="table-wrap">
        <table class="table table-modern rp-table">
            <thead><tr><th>{{ __('رزرو') }}</th><th>{{ __('سفارش') }}</th><th class="num">{{ __('تعداد') }}</th><th>{{ __('ثبت') }}</th><th>{{ __('وضعیت') }}</th></tr></thead>
            <tbody>
                @forelse ($data['recent'] as $reservation)
                    @php [$label, $class, $icon] = ReservationController::STATUSES[$reservation->status]; @endphp
                    <tr>
                        <td class="mono">#{{ $reservation->id }}</td>
                        <td class="mono">{{ $reservation->external_order_id }}</td>
                        <td class="num">{{ Fa::number($reservation->items_sum_quantity) }}</td>
                        <td class="small text-muted-2 text-nowrap">{{ Fa::when($reservation->created_at) }}</td>
                        <td><span class="badge-soft {{ $class }}"><i class="bi {{ $icon }}"></i> {{ __($label) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty-state"><i class="bi bi-bookmark"></i>{{ __('در این بازه رزروی ثبت نشده.') }}</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>