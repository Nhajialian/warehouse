@use('App\Support\Fa')
@php $max = max($data->max('qty') ?? 0, 1); @endphp

<div class="card-soft">
    <div class="card-head">
        <h2>{{ __('مقدار جابه‌جاشده بر اساس نوع عملیات') }}</h2>
        <span class="legend"><span><i class="c-in"></i>{{ __('ورود') }}</span><span><i class="c-out"></i>{{ __('خروج') }}</span></span>
    </div>
    <div class="card-body-pad">
        @forelse ($data as $row)
            <div class="hbar">
                <span class="hb-label">
                    <i class="bi {{ $row->in ? 'bi-box-arrow-in-down text-in' : 'bi-box-arrow-up text-out' }}"></i> {{ $row->label }}
                </span>
                <span class="hb-track"><i class="{{ $row->in ? 'c-in' : 'c-out' }}" style="width: {{ round($row->qty / $max * 100) }}%"></i></span>
                <span class="hb-val">{{ Fa::number($row->qty) }} <small class="text-muted-2">{{ __('عدد') }}</small></span>
            </div>
        @empty
            <div class="empty-state"><i class="bi bi-bar-chart"></i>{{ __('در این بازه گردشی ثبت نشده.') }}</div>
        @endforelse

        @if ($data->isNotEmpty())
            <details class="tbl-view">
                <summary>{{ __('نمایش جدول') }}</summary>
                <table class="table table-modern rp-table">
                    <thead><tr><th>{{ __('نوع عملیات') }}</th><th>{{ __('جهت') }}</th><th class="num">{{ __('مقدار') }}</th></tr></thead>
                    <tbody>
                        @foreach ($data as $row)
                            <tr><td>{{ $row->label }}</td><td>{{ $row->in ? __('ورود') : __('خروج') }}</td><td class="num">{{ Fa::number($row->qty) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </details>
        @endif
    </div>
</div>