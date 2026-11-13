@use('App\Support\Fa')
@php $max = max($data['top']->max('out_qty') ?? 0, 1); @endphp

<div class="row g-4">
    <div class="col-lg-6">
        <div class="card-soft h-100">
            <div class="card-head">
                <h2>{{ __('پرگردش‌ترین‌ها') }}</h2>
                <small class="text-muted-2">{{ __('بیشترین خروج در :n روز', ['n' => Fa::number($days)]) }}</small>
            </div>
            <div class="card-body-pad">
                @forelse ($data['top'] as $p)
                    <div class="hbar">
                        <span class="hb-label">{{ $p->name }}</span>
                        <span class="hb-track"><i class="c-one" style="width: {{ round($p->out_qty / $max * 100) }}%"></i></span>
                        <span class="hb-val">{{ Fa::number($p->out_qty) }}</span>
                    </div>
                @empty
                    <div class="empty-state"><i class="bi bi-bar-chart"></i>{{ __('در این بازه خروجی ثبت نشده.') }}</div>
                @endforelse
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card-soft h-100">
            <div class="card-head">
                <h2>{{ __('کم‌گردش‌ترین‌ها') }}</h2>
                <small class="text-muted-2">{{ __('کمترین خروج؛ موجودی راکد') }}</small>
            </div>
            @foreach ($data['bottom'] as $p)
                @php $image = $p->images->first(); @endphp
                <div class="pd-move">
                    <span class="cell-product">
                        @if ($image)
                            <span class="thumb img"><img src="{{ $image->url }}" alt="" loading="lazy"></span>
                        @else
                            <span class="thumb empty"><i class="bi bi-box-seam"></i></span>
                        @endif
                        <span><b>{{ $p->name }}</b><small>{{ __('موجودی :n', ['n' => Fa::number($p->physical_stock)]) }}</small></span>
                    </span>
                    @if ($p->out_qty)
                        <span class="small text-nowrap">{{ __(':n عدد', ['n' => Fa::number($p->out_qty)]) }}</span>
                    @else
                        <span class="badge-soft badge-muted-soft">{{ __('بدون خروج') }}</span>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>

{{-- جدول کامل برای خروجی اکسل --}}
<details class="tbl-view">
    <summary>{{ __('نمایش جدول') }}</summary>
    <div class="card-soft mt-2">
        <table class="table table-modern rp-table">
            <thead><tr><th>{{ __('گروه') }}</th><th>{{ __('کالا') }}</th><th>SKU</th><th class="num">{{ __('خروج در بازه') }}</th><th class="num">{{ __('موجودی') }}</th></tr></thead>
            <tbody>
                @foreach ([__('پرگردش') => $data['top'], __('کم‌گردش') => $data['bottom']] as $group => $products)
                    @foreach ($products as $p)
                        <tr><td>{{ $group }}</td><td>{{ $p->name }}</td><td class="mono">{{ $p->sku }}</td><td class="num">{{ Fa::number($p->out_qty) }}</td><td class="num">{{ Fa::number($p->physical_stock) }}</td></tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>
</details>