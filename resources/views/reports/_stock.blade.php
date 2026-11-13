@use('App\Support\Fa')
@php
    $items = $data->sum('items');
    $physical = $data->sum('physical');
    $reserved = $data->sum('reserved');
@endphp

<div class="row g-3">
    <div class="col-sm-6 col-xl-3">@include('reports._stat', ['icon' => 'bi-box-seam', 'tone' => 'tone-primary', 'value' => Fa::number($items), 'label' => __('کالای فعال')])</div>
    <div class="col-sm-6 col-xl-3">@include('reports._stat', ['icon' => 'bi-stack', 'tone' => 'tone-info', 'value' => Fa::number($physical), 'label' => __('موجودی کل')])</div>
    <div class="col-sm-6 col-xl-3">@include('reports._stat', ['icon' => 'bi-bookmark-check', 'tone' => 'tone-info', 'value' => Fa::number($reserved), 'label' => __('رزروشده')])</div>
    <div class="col-sm-6 col-xl-3">@include('reports._stat', ['icon' => 'bi-check-circle', 'tone' => 'tone-success', 'value' => Fa::number($physical - $reserved), 'label' => __('قابل فروش')])</div>
</div>

<div class="card-soft">
    <div class="card-head"><h2>{{ __('موجودی به تفکیک دسته') }}</h2><small class="text-muted-2">{{ __('لحظه فعلی') }}</small></div>
    <div class="table-wrap">
        <table class="table table-modern rp-table">
            <thead>
                <tr>
                    <th>{{ __('دسته') }}</th>
                    <th class="num">{{ __('کالاها') }}</th>
                    <th class="num">{{ __('کل') }}</th>
                    <th class="num">{{ __('رزرو') }}</th>
                    <th class="num">{{ __('قابل فروش') }}</th>
                    <th class="num">{{ __('کم‌موجودی') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data as $row)
                    <tr>
                        <td>{{ $row->name }}</td>
                        <td class="num">{{ Fa::number($row->items) }}</td>
                        <td class="num">{{ Fa::number($row->physical) }}</td>
                        <td class="num">{{ Fa::number($row->reserved) }}</td>
                        <td class="num"><b>{{ Fa::number($row->available) }}</b></td>
                        <td class="num">{{ $row->low ? Fa::number($row->low) : '—' }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td>{{ __('جمع') }}</td>
                    <td class="num">{{ Fa::number($items) }}</td>
                    <td class="num">{{ Fa::number($physical) }}</td>
                    <td class="num">{{ Fa::number($reserved) }}</td>
                    <td class="num">{{ Fa::number($physical - $reserved) }}</td>
                    <td class="num">{{ Fa::number($data->sum('low')) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>