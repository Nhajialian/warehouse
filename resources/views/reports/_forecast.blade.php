@use('App\Support\Fa')
@use('App\Services\ReportService')
@php
    $urgent = $data->filter(fn ($r) => $r->daysLeft <= ReportService::URGENT_DAYS);
    $soon = $data->filter(fn ($r) => $r->daysLeft > ReportService::URGENT_DAYS && $r->daysLeft <= ReportService::COVER_DAYS);
@endphp

<div class="row g-3">
    <div class="col-md-4">@include('reports._stat', ['icon' => 'bi-exclamation-octagon', 'tone' => 'tone-danger', 'value' => Fa::number($urgent->count()), 'label' => __('سفارش فوری'), 'note' => __('تا :n روز دیگر تمام می‌شود', ['n' => Fa::number(ReportService::URGENT_DAYS)])])</div>
    <div class="col-md-4">@include('reports._stat', ['icon' => 'bi-hourglass-split', 'tone' => 'tone-warning', 'value' => Fa::number($soon->count()), 'label' => __('به‌زودی'), 'note' => __('کمتر از :n روز موجودی', ['n' => Fa::number(ReportService::COVER_DAYS)])])</div>
    <div class="col-md-4">@include('reports._stat', ['icon' => 'bi-graph-up-arrow', 'tone' => 'tone-primary', 'value' => Fa::number($data->count()), 'label' => __('کالای دارای فروش یا مصرف'), 'note' => __('در :n روز اخیر', ['n' => Fa::number($days)])])</div>
</div>

<div class="note note-info">
    <i class="bi bi-stars"></i>
    <span>
        {{ __('سامانه از روی خروج واقعی :n روز اخیر (فروش اینترنتی، فروش حضوری، مصرف و ضایعات) میانگین خروج روزانه هر کالا را حساب می‌کند و پیش‌بینی می‌کند موجودی قابل فروش چند روز دیگر تمام می‌شود.', ['n' => Fa::number($days)]) }}
        {{ __('مقدار پیشنهادی، موجودی را برای :c روز آینده کافی می‌کند. اصلاح‌های شمارش در این محاسبه نیستند.', ['c' => Fa::number(ReportService::COVER_DAYS)]) }}
    </span>
</div>

<div class="card-soft">
    <div class="card-head">
        <h2>{{ __('پیش‌بینی اتمام و پیشنهاد سفارش') }}</h2>
        <small class="text-muted-2">{{ __('مرتب از نزدیک‌ترین به اتمام') }}</small>
    </div>
    <div class="table-wrap">
        <table class="table table-modern rp-table">
            <thead>
                <tr>
                    <th>{{ __('کالا') }}</th>
                    <th class="num">{{ __('قابل فروش') }}</th>
                    <th class="num">{{ __('میانگین خروج روزانه') }}</th>
                    <th>{{ __('تا اتمام') }}</th>
                    <th class="num">{{ __('پیشنهاد سفارش') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($data as $row)
                    @php
                        $p = $row->product;
                        $image = $p->images->first();
                        [$label, $class] = match (true) {
                            $row->daysLeft < 1 => [__('تمام شده'), 'badge-danger-soft'],
                            $row->daysLeft <= ReportService::URGENT_DAYS => [__('حدود :n روز', ['n' => Fa::number(floor($row->daysLeft))]), 'badge-danger-soft'],
                            $row->daysLeft <= ReportService::COVER_DAYS => [__('حدود :n روز', ['n' => Fa::number(floor($row->daysLeft))]), 'badge-warning-soft'],
                            default => [__('بیش از :n روز', ['n' => Fa::number(ReportService::COVER_DAYS)]), 'badge-success-soft'],
                        };
                    @endphp
                    <tr>
                        <td>
                            <a class="cell-product text-reset text-decoration-none" href="{{ route('products.show', $p) }}">
                                @if ($image)
                                    <span class="thumb img"><img src="{{ $image->url }}" alt="" loading="lazy"></span>
                                @else
                                    <span class="thumb empty"><i class="bi bi-box-seam"></i></span>
                                @endif
                                <span><b>{{ $p->name }}</b><small class="mono">{{ $p->sku }}</small></span>
                            </a>
                        </td>
                        <td class="num"><b>{{ Fa::number($p->available_stock) }}</b> <small class="text-muted-2">{{ $p->unit->name }}</small></td>
                        <td class="num">{{ $row->daily < 0.1 ? '< ۰٫۱' : str_replace('.', '٫', Fa::digits(rtrim(rtrim(number_format($row->daily, 1), '0'), '.'))) }}</td>
                        <td><span class="badge-soft {{ $class }}">{{ $label }}</span></td>
                        <td class="num">
                            @if ($row->suggest > 0)
                                <b class="text-primary">{{ Fa::number($row->suggest) }}</b> <small class="text-muted-2">{{ $p->unit->name }}</small>
                            @else
                                <span class="text-muted-2">—</span>
                            @endif
                        </td>
                        <td>
                            @if ($row->suggest > 0 && Route::has('documents.create'))
                                <a class="btn btn-light btn-sm text-nowrap" href="{{ route('documents.create', ['type' => 'purchase_receipt', 'product' => $p->sku, 'qty' => $row->suggest]) }}">
                                    <i class="bi bi-box-arrow-in-down"></i> {{ __('ثبت ورود') }}
                                </a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <div class="empty-state"><i class="bi bi-graph-up"></i>{{ __('در این بازه خروجی ثبت نشده؛ برای پیش‌بینی، سامانه به سابقه فروش یا مصرف نیاز دارد.') }}</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>