@extends('layouts.app')

@section('title', __('شمارش موجودی'))
@section('page_title', __('شمارش موجودی'))

@use('App\Support\Fa')

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('شمارش موجودی') }}</h1>
        <p>{{ __('عدد شمارش‌شده هر کالا را وارد کنید. سامانه اختلاف را حساب می‌کند و برای مغایرت‌ها سند اصلاح موجودی می‌سازد.') }}</p>
        <div class="stepper mt-2">
            <span class="s now"><i>۱</i>{{ __('شمارش') }}</span>
            <span class="line"></span>
            @if ($autoDecrease && $autoIncrease)
                <span class="s"><i>۲</i>{{ __('اصلاح فوری موجودی') }}</span>
            @elseif ($autoDecrease || $autoIncrease)
                <span class="s"><i>۲</i>{{ __('ثبت جداگانهٔ کسری و اضافه') }}</span>
            @else
                <span class="s"><i>۲</i>{{ __('تأیید مدیر انبار') }}</span>
                <span class="line"></span>
                <span class="s"><i>۳</i>{{ __('اصلاح موجودی') }}</span>
            @endif
        </div>
    </div>
    @if ($category)
        <div class="actions">
            <button class="btn btn-primary" form="count-form"><i class="bi bi-clipboard-check"></i> {{ __('ثبت شمارش') }}</button>
        </div>
    @endif
</div>

@if ($errors->any())
    <div class="note note-danger mb-3">
        <i class="bi bi-exclamation-circle"></i>
        <span>{{ $errors->first('counts') ?: __('چند ردیف نیاز به اصلاح دارد؛ ردیف‌های قرمز را ببینید.') }}</span>
    </div>
@endif

@if (! $category)
    <div class="card-soft"><div class="empty-state"><i class="bi bi-box-seam"></i>{{ __('هنوز کالایی برای شمارش وجود ندارد.') }}</div></div>
@else
<div class="pf-grid">
    <div class="card-soft">
        <div class="filter-bar">
            {{-- عوض کردن دسته، صفحه را با کالاهای آن دسته باز می‌کند --}}
            <form method="GET" action="{{ route('counts.create') }}">
                <select class="form-select" name="category" onchange="this.form.submit()" aria-label="{{ __('دسته‌ای که شمارش می‌شود') }}">
                    @foreach ($categories as $c)
                        <option value="{{ $c->id }}" @selected($c->id === $category->id)>{{ $c->name }} ({{ Fa::number($c->products_count) }})</option>
                    @endforeach
                </select>
            </form>
            <div class="input-icon flex-grow-1">
                <i class="bi bi-search"></i>
                <input class="form-control" id="count-search" placeholder="{{ __('پیدا کردن کالا در این دسته') }}" autocomplete="off">
            </div>
        </div>

        <form id="count-form" method="POST" action="{{ route('counts.store') }}">
            @csrf
            <input type="hidden" name="category_id" value="{{ $category->id }}">
            <input type="hidden" name="initial_stock" value="{{ old('initial_stock', $products->pluck('physical_stock', 'id')->toJson()) }}">
            <div class="table-wrap">
                <table class="table table-modern doc-lines">
                    <thead>
                        <tr>
                            <th>{{ __('کالا') }}</th>
                            <th class="num">{{ __('موجودی سامانه') }}</th>
                            <th>{{ __('شمارش‌شده') }}</th>
                            <th>{{ __('مغایرت') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($products as $product)
                            @php
                                $error = $errors->first("counts.{$product->id}");
                                $image = $product->images->first();
                            @endphp
                            <tr data-row data-name="{{ $product->name }} {{ $product->sku }}" data-physical="{{ $product->physical_stock }}"
                                data-reserved="{{ $product->reserved_stock }}" @class(['line-error' => $error])>
                                <td>
                                    <span class="cell-product">
                                        @if ($image)
                                            <span class="thumb img"><img src="{{ $image->url }}" alt="" loading="lazy"></span>
                                        @else
                                            <span class="thumb empty"><i class="bi bi-box-seam"></i></span>
                                        @endif
                                        <span><b>{{ $product->name }}</b><small class="mono">{{ $product->sku }}</small>@unless ($product->is_active)<small class="text-warning">{{ __('غیرفعال') }}</small>@endunless</span>
                                    </span>
                                </td>
                                <td class="num">
                                    <b>{{ Fa::number($product->physical_stock) }}</b> <small class="text-muted-2">{{ $product->unit->name }}</small>
                                    @if ($product->reserved_stock)
                                        <small class="d-block text-muted-2">{{ __('رزرو :n', ['n' => Fa::number($product->reserved_stock)]) }}</small>
                                    @endif
                                </td>
                                <td>
                                    <div class="qty-cell">
                                        <input class="form-control count-input @if ($error) is-invalid @endif" name="counts[{{ $product->id }}]"
                                               value="{{ old("counts.{$product->id}") }}" inputmode="numeric" dir="ltr" placeholder="—"
                                               aria-label="{{ __('شمارش :name', ['name' => $product->name]) }}">
                                        <small>{{ $product->unit->name }}</small>
                                    </div>
                                    @if ($error)
                                        <div class="text-danger small mt-1">{{ $error }}</div>
                                    @endif
                                </td>
                                <td class="diff-cell"><span class="text-muted-2 small">{{ __('شمارش نشده') }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body-pad border-top">
                <label class="form-label" for="notes">{{ __('توضیحات') }} <span class="text-muted-2 small">({{ __('اختیاری') }})</span></label>
                <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="1000"
                          placeholder="{{ __('مثلاً: شمارش پایان ماه، قفسه B') }}">{{ old('notes') }}</textarea>
            </div>
        </form>
    </div>

    {{-- ستون کناری: خلاصه زنده --}}
    <div class="d-flex flex-column gap-3">
        <div class="card-soft">
            <div class="card-head"><h2>{{ __('نتیجه شمارش') }}</h2><small class="text-muted-2">{{ $category->name }}</small></div>
            <div class="card-body-pad">
                <div class="progress-line"><span id="count-bar" style="width: 0%"></span></div>
                <p class="small text-muted-2 mt-2 mb-2" id="count-progress"></p>
                <div class="kv"><span>{{ __('برابر با سامانه') }}</span><b id="sum-equal">۰</b></div>
                <div class="kv"><span>{{ __('کسری') }}</span><b class="text-danger" id="sum-short">۰</b></div>
                <div class="kv"><span>{{ __('اضافی') }}</span><b class="text-success" id="sum-over">۰</b></div>
            </div>
        </div>

        <div class="card-soft">
            <div class="card-head"><h2>{{ __('روش تأیید اصلاحات') }}</h2></div>
            <div class="card-body-pad py-2">
                @foreach ([__('افزایش موجودی') => $autoIncrease, __('کاهش موجودی') => $autoDecrease] as $label => $immediate)
                    <div class="kv">
                        <span>{{ $label }}</span>
                        <span class="badge-soft {{ $immediate ? 'badge-success-soft' : 'badge-warning-soft' }}">
                            {{ $immediate ? __('تأیید خودکار') : __('تأیید مدیر') }}
                        </span>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="note note-info">
            <i class="bi bi-info-circle"></i>
            <span>
                {{ __('کسری و اضافه با دو سند جداگانه ثبت می‌شوند.') }}
                {{ __('کالایی که خانه‌اش خالی بماند، شمارش‌نشده حساب می‌شود و تغییری نمی‌کند.') }}
            </span>
        </div>

        <div class="note note-warning" id="reserve-warning" hidden>
            <i class="bi bi-exclamation-triangle"></i>
            <span id="reserve-warning-text"></span>
        </div>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
(function () {
    var rows = Array.prototype.slice.call(document.querySelectorAll('[data-row]'));
    if (!rows.length) return;

    var fa = function (n) { return Number(n || 0).toLocaleString('fa-IR'); };
    var signed = function (n) { return (n > 0 ? '+' : '−') + fa(Math.abs(n)); };
    var t = {
        notCounted: @json(__('شمارش نشده')),
        equal: @json(__('برابر')),
        short: @json(__('کسری')),
        over: @json(__('اضافه')),
        progress: @json(__(':a از :b کالای این دسته شمارش شده')),
        items: @json(__('کالا')),
        units: @json(__('عدد')),
        underReserve: @json(__('شمارش «:name» از رزرو فعالش کمتر است؛ این ردیف ثبت نمی‌شود تا سفارش‌های رزروشده بررسی شوند.'))
    };

    function update() {
        var counted = 0, equal = 0, shortN = 0, shortQ = 0, overN = 0, overQ = 0, under = null;

        rows.forEach(function (row) {
            var input = row.querySelector('.count-input');
            var cell = row.querySelector('.diff-cell');
            // ارقام فارسی را لاتین می‌کنیم و غیرعدد را حذف
            var value = input.value.replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); }).replace(/[^0-9]/g, '');
            if (input.value !== value) input.value = value;

            row.classList.remove('row-diff');
            if (value === '') {
                cell.innerHTML = '<span class="text-muted-2 small">' + t.notCounted + '</span>';
                return;
            }

            counted++;
            var diff = Number(value) - Number(row.dataset.physical);
            if (diff === 0) {
                equal++;
                cell.innerHTML = '<span class="badge-soft badge-success-soft"><i class="bi bi-check2"></i> ' + t.equal + '</span>';
            } else {
                row.classList.add('row-diff');
                if (diff < 0) { shortN++; shortQ -= diff; } else { overN++; overQ += diff; }
                cell.innerHTML = '<b dir="ltr" class="' + (diff < 0 ? 'text-danger' : 'text-success') + '">' + signed(diff) + '</b> ' +
                    '<span class="text-muted-2 small">' + (diff < 0 ? t.short : t.over) + '</span>';
            }
            if (Number(value) < Number(row.dataset.reserved) && !under) under = row.dataset.name;
        });

        document.getElementById('count-progress').textContent = t.progress.replace(':a', fa(counted)).replace(':b', fa(rows.length));
        document.getElementById('count-bar').style.width = (counted / rows.length * 100) + '%';
        document.getElementById('sum-equal').textContent = fa(equal) + ' ' + t.items;
        document.getElementById('sum-short').textContent = shortN ? fa(shortN) + ' ' + t.items + '، ' + fa(shortQ) + ' ' + t.units : '۰';
        document.getElementById('sum-over').textContent = overN ? fa(overN) + ' ' + t.items + '، ' + fa(overQ) + ' ' + t.units : '۰';
        document.getElementById('reserve-warning').hidden = !under;
        document.getElementById('reserve-warning-text').textContent = under ? t.underReserve.replace(':name', under) : '';
    }

    rows.forEach(function (row) { row.querySelector('.count-input').addEventListener('input', update); });

    // جستجو فقط ردیف‌ها را پنهان می‌کند؛ عددهای واردشده از بین نمی‌روند
    var norm = function (s) { return String(s || '').toLowerCase().replace(/ي/g, 'ی').replace(/ك/g, 'ک'); };
    document.getElementById('count-search').addEventListener('input', function (e) {
        var q = norm(e.target.value.trim());
        rows.forEach(function (row) { row.hidden = q !== '' && !norm(row.dataset.name).includes(q); });
    });

    // Enter در خانه شمارش به خانه بعدی می‌رود (شمارش سریع با صفحه‌کلید)
    rows.forEach(function (row, i) {
        row.querySelector('.count-input').addEventListener('keydown', function (e) {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            var next = rows.slice(i + 1).find(function (r) { return !r.hidden; });
            if (next) next.querySelector('.count-input').focus();
        });
    });

    update();
})();
</script>
@endpush