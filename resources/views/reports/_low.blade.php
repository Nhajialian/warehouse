@use('App\Support\Fa')

<div class="card-soft">
    <div class="card-head">
        <h2>{{ __('کالاهای دارای کمبود') }}</h2>
        <small class="text-muted-2">{{ __(':n کالا', ['n' => Fa::number($data->count())]) }}</small>
    </div>
    <div class="table-wrap">
        <table class="table table-modern rp-table">
            <thead>
                <tr>
                    <th>{{ __('کالا') }}</th>
                    <th class="num">{{ __('قابل فروش') }}</th>
                    <th class="num">{{ __('حداقل') }}</th>
                    <th class="num">{{ __('کمبود تا حداقل') }}</th>
                    <th>{{ __('وضعیت') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($data as $p)
                    @php $image = $p->images->first(); @endphp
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
                        <td class="num">{{ Fa::number($p->min_stock) }}</td>
                        <td class="num text-danger">{{ Fa::number(max($p->min_stock - $p->available_stock, 0)) }}</td>
                        <td>
                            @if ($p->available_stock <= 0)
                                <span class="badge-soft badge-danger-soft">{{ __('ناموجود') }}</span>
                            @else
                                <span class="badge-soft badge-warning-soft">{{ __('کم‌موجودی') }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty-state"><i class="bi bi-check-circle"></i>{{ __('کالای کم‌موجودی نداریم.') }}</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>