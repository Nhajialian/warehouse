@extends('layouts.app')

@section('title', $isIssue ? __('ثبت خروج کالا') : __('ثبت ورود کالا'))
@section('page_title', $isIssue ? __('ثبت خروج کالا') : __('ثبت ورود کالا'))

@use('App\Support\Fa')

@php
    // برچسب و راهنمای «طرف حساب» برای هر نوع سند؛ برای ضایعات طرف حسابی نداریم
    $counterpartyFields = [
        'purchase_receipt' => [__('تأمین‌کننده'), __('مثلاً: پخش البرز')],
        'offline_sale' => [__('خریدار'), __('مثلاً: نام مشتری')],
        'internal_use' => [__('واحد مصرف‌کننده'), __('مثلاً: واحد نظافت')],
        'transfer_out' => [__('انبار مقصد'), __('مثلاً: انبار شعبه کرج')],
        'damage' => null,
    ];
    // برای اپراتور هیچ نوع خروجی از پیش انتخاب نمی‌شود.
    if ($isIssue && ! $isManager && ! session()->hasOldInput('type') && ! request()->filled('type')) {
        $selectedType = null;
    }
    $currentType = $types->firstWhere('code', $selectedType);
    $immediate = $currentType && ($isManager || ! $currentType->requires_approval);
    // خطاهای هر ردیف کالا (مثلاً items.0.quantity) برای نمایش زیر همان ردیف
    $lineErrors = collect($errors->getMessages())
        ->filter(fn ($m, $key) => str_starts_with($key, 'items.'))
        ->map(fn ($m) => $m[0]);
@endphp

@section('content')
<div class="page-header">
    <div>
        <h1>{{ $isIssue ? __('ثبت خروج کالا') : __('ثبت ورود کالا') }}</h1>
        <p>
            @if ($isIssue)
                {{ __('کالاهایی که از انبار خارج می‌شوند. خروج فقط از موجودی قابل فروش ممکن است؛ رزروهای سفارش‌ها دست نمی‌خورند.') }}
            @else
                {{ __('رسید کالاهایی که به انبار رسیده‌اند.') }}
            @endif
            @if ($isManager)
                {{ __('سند شما همان لحظه تأیید و روی موجودی اعمال می‌شود.') }}
            @elseif (! $isIssue)
                {{ $immediate ? __('رسید هنگام ثبت به‌صورت خودکار تأیید می‌شود.') : __('رسید بعد از تأیید مدیر انبار روی موجودی اعمال می‌شود.') }}
            @endif
        </p>
    </div>
    <div class="actions">
        <a class="btn btn-light" href="{{ route('documents.index') }}">{{ __('انصراف') }}</a>
        <button class="btn btn-primary" form="document-form">
            <i class="bi {{ $isIssue ? 'bi-box-arrow-up' : 'bi-box-arrow-in-down' }}"></i>
            {{ $isIssue ? __('ثبت سند خروج') : __('ثبت رسید ورود') }}
        </button>
    </div>
</div>

@if ($errors->any())
    <div class="note note-danger mb-3">
        <i class="bi bi-exclamation-circle"></i>
        <span>{{ $errors->first('items') ?: __('چند مورد نیاز به اصلاح دارد؛ ردیف‌های قرمز را ببینید.') }}</span>
    </div>
@endif

<form id="document-form" method="POST" action="{{ route('documents.store') }}">
    @csrf
    <div class="pf-grid">
        <div class="d-flex flex-column gap-3">
            {{-- اطلاعات سند --}}
            <div class="card-soft">
                <div class="card-head"><h2>{{ $isIssue ? __('اطلاعات خروج') : __('اطلاعات رسید') }}</h2></div>
                <div class="card-body-pad">
                    <div class="row g-3">
                        @if ($isIssue)
                            <div class="col-md-6">
                                <label class="form-label" for="type">{{ __('نوع خروج') }}</label>
                                <select class="form-select @error('type') is-invalid @enderror" id="type" name="type" required>
                                    @if (! $isManager)
                                        <option value="" @selected(! $currentType) disabled>{{ __('نوع خروج را انتخاب کنید') }}</option>
                                    @endif
                                    @foreach ($types as $type)
                                        <option value="{{ $type->code }}" data-immediate="{{ ($isManager || ! $type->requires_approval) ? '1' : '0' }}" @selected($selectedType === $type->code)>{{ __($type->name) }}</option>
                                    @endforeach
                                </select>
                                @error('type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        @else
                            <input type="hidden" name="type" value="{{ $selectedType }}">
                        @endif

                        <div class="col-md-6" id="counterparty-box">
                            <label class="form-label" for="counterparty">
                                <span id="counterparty-label">{{ $counterpartyFields[$selectedType][0] ?? __('طرف حساب') }}</span>
                                <span class="text-muted-2 small">({{ __('اختیاری') }})</span>
                            </label>
                            <input class="form-control @error('counterparty') is-invalid @enderror" id="counterparty" name="counterparty"
                                   value="{{ old('counterparty') }}" maxlength="150" placeholder="{{ $counterpartyFields[$selectedType][1] ?? '' }}">
                            @error('counterparty') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-3 col-6">
                            <label class="form-label">{{ __('تاریخ سند') }}</label>
                            <input class="form-control" value="{{ Fa::date(now()) }}" readonly>
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label">{{ __('شماره سند') }}</label>
                            <input class="form-control" value="{{ __('خودکار') }}" readonly>
                        </div>
                    </div>
                </div>
            </div>

            {{-- کالاها --}}
            <div class="card-soft">
                <div class="card-head">
                    <h2>{{ $isIssue ? __('کالاهای خروجی') : __('کالاهای رسیده') }}</h2>
                    <small class="text-muted-2" id="line-count"></small>
                </div>
                <div class="card-body-pad pb-0">
                    <div class="picker">
                        <div class="input-icon">
                            <i class="bi bi-search"></i>
                            <input class="form-control" id="picker-input" autocomplete="off"
                                   placeholder="{{ __('جستجو و افزودن کالا با نام، کد یا برند') }}">
                        </div>
                        <div class="picker-results" id="picker-results" hidden></div>
                    </div>
                </div>
                <div class="table-wrap mt-3">
                    <table class="table table-modern doc-lines">
                        <thead>
                            <tr>
                                <th>{{ __('کالا') }}</th>
                                <th>{{ __('موجودی فعلی') }}</th>
                                <th>{{ $isIssue ? __('تعداد خروج') : __('تعداد ورود') }}</th>
                                <th>{{ __('پس از اعمال سند') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="lines"></tbody>
                    </table>
                </div>
                <div class="card-foot">
                    <span class="legend">
                        <span><i class="av"></i>{{ __('قابل فروش') }}</span>
                        <span><i class="rs"></i>{{ __('رزرو سفارش‌ها') }}</span>
                        <span><i class="{{ $isIssue ? 'out' : 'in' }}"></i>{{ $isIssue ? __('خروج همین سند') : __('ورود همین رسید') }}</span>
                    </span>
                </div>
            </div>

            {{-- توضیحات --}}
            <div class="card-soft">
                <div class="card-body-pad">
                    <label class="form-label" for="notes">{{ __('توضیحات') }} <span class="text-muted-2 small">({{ __('اختیاری') }})</span></label>
                    <textarea class="form-control @error('notes') is-invalid @enderror" id="notes" name="notes" rows="3" maxlength="1000"
                              placeholder="{{ $isIssue ? __('مثلاً: علت خروج') : __('مثلاً: شماره فاکتور خرید ۸۸۲۱') }}">{{ old('notes') }}</textarea>
                    @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>
        </div>

        {{-- ستون کناری --}}
        <div class="d-flex flex-column gap-3">
            <div class="card-soft">
                <div class="card-head"><h2>{{ $isIssue ? __('خلاصه خروج') : __('خلاصه رسید') }}</h2></div>
                <div class="card-body-pad pt-2 pb-2">
                    <div class="kv"><span>{{ __('تعداد کالا') }}</span><b id="sum-lines">۰</b></div>
                    <div class="kv"><span>{{ $isIssue ? __('جمع تعداد خروج') : __('جمع تعداد ورود') }}</span>
                        <b id="sum-qty" @class(['text-success' => ! $isIssue, 'text-danger' => $isIssue]) dir="ltr">۰</b></div>
                    <div class="kv"><span>{{ __('ثبت‌کننده') }}</span><b>{{ auth()->user()->name }}</b></div>
                    <div class="kv"><span>{{ __('وضعیت بعد از ثبت') }}</span>
                        <span id="approval-status" aria-live="polite">
                            <span data-state="choose" @if ($currentType) hidden @endif>{{ __('نوع خروج را انتخاب کنید') }}</span>
                            <span data-state="immediate" @if (! $immediate) hidden @endif>
                                <span class="badge-soft badge-success-soft"><i class="bi bi-check2-circle"></i> {{ __('تأیید خودکار') }}</span>
                            </span>
                            <span data-state="pending" @if (! $currentType || $immediate) hidden @endif>
                                <span class="badge-soft badge-warning-soft"><i class="bi bi-hourglass-split"></i> {{ __('در انتظار تأیید') }}</span>
                            </span>
                        </span>
                    </div>
                </div>
            </div>

            <div class="note note-info" id="approval-note" aria-live="polite">
                <i class="bi bi-info-circle"></i>
                <span data-state="choose" @if ($currentType) hidden @endif>{{ __('قبل از ثبت، نوع خروج و تعداد کالاها را بررسی کنید.') }}</span>
                <span data-state="immediate" @if (! $immediate) hidden @endif>
                    @if ($isManager)
                        {{ __('سند شما هنگام ثبت تأیید می‌شود و موجودی بلافاصله تغییر می‌کند.') }}
                    @elseif ($isIssue)
                        {{ __('پس از ثبت موفق، موجودی فوراً کم می‌شود. کالا را فقط پس از تأیید سند تحویل دهید.') }}
                    @else
                        {{ __('پس از ثبت موفق این رسید، موجودی فوراً افزایش می‌یابد.') }}
                    @endif
                </span>
                <span data-state="pending" @if (! $currentType || $immediate) hidden @endif>
                    {{ __('این سند پس از تأیید مدیر انبار روی موجودی اعمال می‌شود.') }}
                    @if ($isIssue)
                        {{ __('تا آن زمان کالا رزرو نمی‌شود و نباید تحویل داده شود.') }}
                    @endif
                </span>
            </div>

            @if ($lowStock->isNotEmpty())
                <div class="card-soft">
                    <div class="card-head">
                        <h2>{{ __('کالاهای کم‌موجودی') }}</h2>
                        <small class="text-muted-2">{{ __('برای شارژ دوباره') }}</small>
                    </div>
                    @foreach ($lowStock as $p)
                        <div class="pd-move">
                            <span class="cell-product">
                                @if ($p['image'])
                                    <span class="thumb img"><img src="{{ $p['image'] }}" alt="" loading="lazy"></span>
                                @else
                                    <span class="thumb empty"><i class="bi bi-box-seam"></i></span>
                                @endif
                                <span>
                                    <b>{{ $p['name'] }}</b>
                                    <small>{{ __('قابل فروش :a · حداقل :m', ['a' => Fa::number($p['available']), 'm' => Fa::number($p['min'])]) }}</small>
                                </span>
                            </span>
                            <button type="button" class="btn btn-light btn-sm text-nowrap" data-add="{{ $p['id'] }}">
                                <i class="bi bi-plus-lg"></i> {{ __('افزودن') }}
                            </button>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
(function () {
    var products = @json($products);
    var lines = @json(array_values($lines));          // [{product_id, quantity}]
    var lineErrors = @json($lineErrors);              // {'items.0.quantity': '...'}
    var isIssue = @json($isIssue);
    var counterpartyFields = @json($counterpartyFields);
    var t = {
        empty: @json(__('هنوز کالایی اضافه نشده؛ از جستجوی بالا کالا را پیدا کنید.')),
        noResult: @json(__('کالایی پیدا نشد.')),
        total: @json(__('کل')),
        available: @json(__('قابل فروش')),
        inactive: @json(__('غیرفعال')),
        remove: @json(__('حذف از سند')),
        tooMuch: @json(__('بیشتر از موجودی قابل فروش است.')),
        items: @json(__('کالا'))
    };

    var byId = {};
    products.forEach(function (p) { byId[p.id] = p; });
    var fa = function (n) { return Number(n || 0).toLocaleString('fa-IR'); };
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; };
    // یکسان‌سازی «ي/ی» و «ك/ک» برای جستجو
    var norm = function (s) { return String(s || '').toLowerCase().replace(/ي/g, 'ی').replace(/ك/g, 'ک'); };

    var body = document.getElementById('lines');

    function render() {
        if (!lines.length) {
            body.innerHTML = '<tr><td colspan="5"><div class="empty-state py-4"><i class="bi bi-cart"></i>' + esc(t.empty) + '</div></td></tr>';
        } else {
            body.innerHTML = lines.map(function (line, i) {
                var p = byId[line.product_id];
                if (!p) return '';
                var qty = parseInt(line.quantity, 10) || 0;
                var after = isIssue ? p.physical - qty : p.physical + qty;
                var availAfter = isIssue ? p.available - qty : p.available + qty;
                var over = isIssue && qty > p.available;
                var total = Math.max(isIssue ? p.physical : p.physical + qty, 1);
                var avW = Math.max(0, Math.round((isIssue ? availAfter : p.available) / total * 100));
                var rsW = Math.round(p.reserved / total * 100);
                var mvW = Math.round(qty / total * 100);
                var err = lineErrors['items.' + i + '.quantity'] || lineErrors['items.' + i + '.product_id'] || (over ? t.tooMuch : '');
                var img = p.image ? '<span class="thumb img"><img src="' + esc(p.image) + '" alt=""></span>'
                                  : '<span class="thumb empty"><i class="bi bi-box-seam"></i></span>';
                return '<tr' + (err ? ' class="line-error"' : '') + '>' +
                    '<td><span class="cell-product">' + img + '<span><b>' + esc(p.name) + '</b><small><span class="mono">' + esc(p.sku) + '</span>' +
                        (p.brand ? ' · ' + esc(p.brand) : '') + (p.active ? '' : ' · ' + esc(t.inactive)) + '</small></span></span>' +
                        '<input type="hidden" name="items[' + i + '][product_id]" value="' + p.id + '"></td>' +
                    '<td class="text-nowrap"><b>' + fa(p.physical) + '</b> <small class="text-muted-2">' + esc(t.total) + '</small>' +
                        '<small class="d-block text-muted-2">' + esc(t.available) + ' ' + fa(p.available) + '</small></td>' +
                    '<td><div class="qty-cell"><input class="form-control qty' + (err ? ' is-invalid' : '') + '" name="items[' + i + '][quantity]" ' +
                        'inputmode="numeric" dir="ltr" data-i="' + i + '" value="' + esc(line.quantity) + '"><small>' + esc(p.unit) + '</small></div>' +
                        (err ? '<div class="text-danger small mt-1">' + esc(err) + '</div>' : '') + '</td>' +
                    '<td class="text-nowrap"><small class="text-muted-2">' + esc(t.total) + ' ' + fa(p.physical) + ' ← </small>' +
                        '<b class="' + (isIssue ? (over ? 'text-danger' : '') : 'text-success') + '">' + fa(after) + '</b>' +
                        '<div class="stockbar mt-1"><i class="av" style="width:' + avW + '%"></i><i class="rs" style="width:' + rsW + '%"></i>' +
                        '<i class="' + (isIssue ? 'out' : 'in') + '" style="width:' + mvW + '%"></i></div></td>' +
                    '<td><button type="button" class="btn btn-light btn-icon" data-remove="' + i + '" title="' + esc(t.remove) + '"><i class="bi bi-trash3"></i></button></td>' +
                '</tr>';
            }).join('');
        }
        summary();
    }

    function summary() {
        var qty = lines.reduce(function (s, l) { return s + (parseInt(l.quantity, 10) || 0); }, 0);
        document.getElementById('sum-lines').textContent = fa(lines.length);
        document.getElementById('sum-qty').textContent = (isIssue ? '−' : '+') + fa(qty);
        document.getElementById('line-count').textContent = fa(lines.length) + ' ' + t.items;
    }

    function addProduct(id) {
        var existing = lines.findIndex(function (l) { return String(l.product_id) === String(id); });
        if (existing === -1) {
            lines.push({ product_id: id, quantity: '' });
            lineErrors = {};   // شماره ردیف‌ها عوض شد؛ خطاهای قبلی دیگر معتبر نیستند
            existing = lines.length - 1;
            render();
        }
        var input = body.querySelector('input.qty[data-i="' + existing + '"]');
        if (input) input.focus();
    }

    // تغییر تعداد: فقط همان ردیف و خلاصه به‌روز می‌شوند تا تمرکز از خانه نپرد
    body.addEventListener('input', function (e) {
        if (!e.target.classList.contains('qty')) return;
        var i = parseInt(e.target.dataset.i, 10);
        lines[i].quantity = e.target.value.replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); }).replace(/[^0-9]/g, '');
        e.target.value = lines[i].quantity;
        delete lineErrors['items.' + i + '.quantity'];
        summary();
    });
    body.addEventListener('change', function (e) {
        if (e.target.classList.contains('qty')) render();
    });
    body.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-remove]');
        if (!btn) return;
        lines.splice(parseInt(btn.dataset.remove, 10), 1);
        lineErrors = {};
        render();
    });
    document.querySelectorAll('[data-add]').forEach(function (btn) {
        btn.addEventListener('click', function () { addProduct(parseInt(btn.dataset.add, 10)); });
    });

    // ---------- جستجوی کالا ----------
    var input = document.getElementById('picker-input');
    var results = document.getElementById('picker-results');
    function search() {
        var q = norm(input.value.trim());
        if (!q) { results.hidden = true; return; }
        var found = products.filter(function (p) {
            return norm(p.name).includes(q) || norm(p.sku).includes(q) || norm(p.brand).includes(q);
        }).slice(0, 8);
        results.innerHTML = found.length ? found.map(function (p) {
            var img = p.image ? '<span class="thumb img"><img src="' + esc(p.image) + '" alt=""></span>'
                              : '<span class="thumb empty"><i class="bi bi-box-seam"></i></span>';
            return '<button type="button" class="picker-item" data-id="' + p.id + '">' + img +
                '<span><b>' + esc(p.name) + '</b><small><span class="mono">' + esc(p.sku) + '</span> · ' +
                esc(t.available) + ' ' + fa(p.available) + '</small></span></button>';
        }).join('') : '<div class="picker-empty">' + esc(t.noResult) + '</div>';
        results.hidden = false;
    }
    input.addEventListener('input', search);
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {   // Enter فرم را نفرستد؛ اولین نتیجه اضافه شود
            e.preventDefault();
            var first = results.querySelector('.picker-item');
            if (first) first.click();
        }
        if (e.key === 'Escape') results.hidden = true;
    });
    results.addEventListener('click', function (e) {
        var item = e.target.closest('.picker-item');
        if (!item) return;
        addProduct(parseInt(item.dataset.id, 10));
        input.value = '';
        results.hidden = true;
    });
    document.addEventListener('click', function (e) {
        if (!e.target.closest('.picker')) results.hidden = true;
    });

    // ---------- برچسب طرف حساب بر اساس نوع خروج ----------
    var typeSelect = document.getElementById('type');
    function updateCounterparty() {
        var field = counterpartyFields[typeSelect ? typeSelect.value : 'purchase_receipt'];
        document.getElementById('counterparty-box').hidden = !field;
        if (field) {
            document.getElementById('counterparty-label').textContent = field[0];
            document.getElementById('counterparty').placeholder = field[1];
        } else {
            document.getElementById('counterparty').value = '';
        }
    }
    function updateDocumentType() {
        updateCounterparty();
        if (!typeSelect) return;
        var option = typeSelect.selectedOptions[0];
        var state = !option || !option.value ? 'choose'
            : (option.dataset.immediate === '1' ? 'immediate' : 'pending');
        document.querySelectorAll('#approval-status [data-state], #approval-note [data-state]').forEach(function (item) {
            item.hidden = item.dataset.state !== state;
        });
    }
    if (typeSelect) typeSelect.addEventListener('change', updateDocumentType);
    updateDocumentType();

    render();
})();
</script>
@endpush