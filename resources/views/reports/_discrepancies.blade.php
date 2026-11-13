@use('App\Support\Fa')
@php
    $short = $data->where('diff', '<', 0)->sum(fn ($i) => -$i->diff);
    $over = $data->where('diff', '>', 0)->sum('diff');
@endphp

<div class="row g-3">
    <div class="col-md-4">@include('reports._stat', ['icon' => 'bi-clipboard-check', 'tone' => 'tone-primary', 'value' => Fa::number($data->unique('product_id')->count()), 'label' => __('کالای دارای مغایرت'), 'note' => __('در شمارش‌های :n روز اخیر', ['n' => Fa::number($days)])])</div>
    <div class="col-md-4">@include('reports._stat', ['icon' => 'bi-box-arrow-up', 'tone' => 'tone-warning', 'value' => Fa::number($short), 'label' => __('جمع کسری'), 'note' => __('عدد')])</div>
    <div class="col-md-4">@include('reports._stat', ['icon' => 'bi-box-arrow-in-down', 'tone' => 'tone-info', 'value' => Fa::number($over), 'label' => __('جمع اضافه'), 'note' => __('عدد')])</div>
</div>

<div class="card-soft">
    <div class="card-head"><h2>{{ __('مغایرت‌های شمارش') }}</h2><small class="text-muted-2">{{ __('از اسناد اصلاح موجودی') }}</small></div>
    <div class="table-wrap">
        <table class="table table-modern rp-table">
            <thead>
                <tr>
                    <th>{{ __('تاریخ') }}</th>
                    <th>{{ __('کالا') }}</th>
                    <th class="num">{{ __('مغایرت') }}</th>
                    <th>{{ __('سند اصلاح') }}</th>
                    <th>{{ __('وضعیت سند') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($data as $item)
                    @php
                        $document = $item->transaction;
                        $image = $item->product->images->first();
                    @endphp
                    <tr>
                        <td class="small text-muted-2 text-nowrap">{{ Fa::date($document->created_at) }}</td>
                        <td>
                            <span class="cell-product">
                                @if ($image)
                                    <span class="thumb img"><img src="{{ $image->url }}" alt="" loading="lazy"></span>
                                @else
                                    <span class="thumb empty"><i class="bi bi-box-seam"></i></span>
                                @endif
                                <span><b>{{ $item->product->name }}</b><small class="mono">{{ $item->product->sku }}</small></span>
                            </span>
                        </td>
                        <td class="num">
                            <b dir="ltr" class="{{ $item->diff < 0 ? 'text-danger' : 'text-success' }}">{{ ($item->diff < 0 ? '−' : '+') . Fa::number(abs($item->diff)) }}</b>
                            <small class="text-muted-2">{{ $item->diff < 0 ? __('کسری') : __('اضافه') }}</small>
                        </td>
                        <td><a class="mono small" href="{{ route('documents.show', $document) }}">{{ $document->document_number }}</a></td>
                        <td>@include('documents._status', ['status' => $document->status])</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty-state"><i class="bi bi-clipboard-check"></i>{{ __('در این بازه مغایرتی ثبت نشده.') }}</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>