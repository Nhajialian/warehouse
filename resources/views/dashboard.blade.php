@extends('layouts.app')

@section('title', 'داشبورد')
@section('page_title', 'داشبورد')

@use('App\Support\Fa')

@php
    // نام و رنگ هر نوع گردش موجودی
    $movementTypes = [
        'receipt' => ['ورود کالا', 'badge-success-soft'],
        'issue' => ['خروج کالا', 'badge-danger-soft'],
        'reserve' => ['رزرو سفارش', 'badge-info-soft'],
        'release' => ['آزادسازی رزرو', 'badge-muted-soft'],
        'finalize' => ['فروش اینترنتی', 'badge-warning-soft'],
        'adjustment' => ['اصلاح موجودی', 'badge-primary-soft'],
    ];

    // عدد علامت‌دار: +۴۸ یا −۲
    $signed = fn(int $n) => ($n > 0 ? '+' : ($n < 0 ? '−' : '')) . Fa::number(abs($n));
@endphp

@section('content')
    <div class="page-header">
        <div>
            <h1>سلام، {{ auth()->user()->name }}</h1>
            <p>{{ Fa::longDate(now()) }} · نقش شما: {{ auth()->user()->role->title }}</p>
        </div>

        {{-- دکمه‌های سریع؛ وقتی صفحه «سند جدید» ساخته شود خودکار نمایش داده می‌شوند --}}
        @if ($mode === 'warehouse' && Route::has('documents.create'))
            <div class="actions">
                <a class="btn btn-light" href="{{ route('documents.create', ['direction' => 'out']) }}"><i
                        class="bi bi-box-arrow-up"></i> ثبت خروج کالا</a>
                <a class="btn btn-primary" href="{{ route('documents.create', ['type' => 'purchase_receipt']) }}"><i
                        class="bi bi-box-arrow-in-down"></i> ثبت ورود کالا</a>
            </div>
        @endif
    </div>

    @if ($mode === 'warehouse')
        {{-- ================= داشبورد مدیر انبار و اپراتور ================= --}}
        <div class="row g-3 mb-4">
            @foreach ([['bi-box-seam', 'tone-primary', $stats['activeProducts'], 'کالاهای فعال', 'از ' . Fa::number($stats['allProducts']) . ' کالای ثبت‌شده', route('products.index')], ['bi-exclamation-triangle', 'tone-warning', $stats['lowStock'], 'کالاهای کم‌موجودی', 'قابل فروش ≤ حداقل موجودی', route('products.index', ['tab' => 'low'])], ['bi-bookmark-check', 'tone-info', $stats['activeReservations'], 'رزروهای فعال', Fa::number($stats['reservedQuantity']) . ' عدد کالا رزرو شده', $isManager ? route('reservations.index', ['tab' => 'active']) : null], ['bi-hourglass-split', 'tone-danger', $stats['pendingDocuments'], $isManager ? 'اسناد منتظر تأیید' : 'اسناد من در انتظار تأیید', $isManager ? 'نیاز به بررسی شما' : 'پس از تأیید مدیر اعمال می‌شود', route('documents.index', ['tab' => 'pending'])]] as [$icon, $tone, $value, $label, $note, $link])
                <div class="col-sm-6 col-xl-3">
                    {{-- اگر آدرس صفحه مقصد داده شده باشد، کل کارت لینک است --}}
                    @if ($link)<a href="{{ $link }}" class="card-soft stat-card h-100 text-decoration-none" style="color: inherit">@else<div class="card-soft stat-card h-100">@endif
                        <span class="stat-icon {{ $tone }}"><i class="bi {{ $icon }}"></i></span>
                        <div>
                            <div class="stat-value">{{ Fa::number($value) }}</div>
                            <div class="stat-label">{{ $label }}</div>
                            <div class="stat-note">{{ $note }}</div>
                        </div>
                    @if ($link)</a>@else</div>@endif
                </div>
            @endforeach
        </div>

        <div class="row g-3">
            {{-- آخرین گردش‌های موجودی --}}
            <div class="col-xl-7">
                <div class="card-soft h-100">
                    <div class="card-head">
                    <h2>آخرین گردش‌های موجودی</h2>
                    @if (Route::has('movements.index'))
                        <a href="{{ route('movements.index') }}">همه گردش‌ها</a>
                    @endif
                </div>
                    <div class="table-wrap">
                        <table class="table table-modern">
                            <thead>
                                <tr>
                                    <th>کالا</th>
                                    <th>نوع عملیات</th>
                                    <th>تغییر</th>
                                    <th>منبع</th>
                                    <th>زمان</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($movements as $m)
                                    @php
                                        [$typeLabel, $typeClass] = $movementTypes[$m->movement_type] ?? [
                                            $m->movement_type,
                                            'badge-muted-soft',
                                        ];
                                        // در رزرو و آزادسازی، موجودی رزروشده تغییر می‌کند؛ در بقیه، موجودی فیزیکی
                                        $change = in_array($m->movement_type, ['reserve', 'release'])
                                            ? $m->reserved_change
                                            : $m->on_hand_change;
                                        $source =
                                            $m->user?->name ?? ($m->apiClient ? 'API ' . $m->apiClient->name : 'سیستم');
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="cell-product">
                                                <span class="thumb"><i class="bi bi-box-seam"></i></span>
                                                <span><b>{{ $m->product->name }}</b><small
                                                        class="mono">{{ $m->product->sku }}</small></span>
                                            </div>
                                        </td>
                                        <td><span class="badge-soft {{ $typeClass }}">{{ $typeLabel }}</span></td>
                                        <td><b dir="ltr">{{ $signed($change) }}</b></td>
                                        <td class="text-muted-2">{{ $source }}</td>
                                        <td class="text-muted-2 small">{{ Fa::when($m->created_at) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5">
                                            <div class="empty-state"><i class="bi bi-arrow-left-right"></i>هنوز گردشی ثبت
                                                نشده است.</div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-xl-5 d-flex flex-column gap-3">
                {{-- هشدار کم‌موجودی --}}
                <div class="card-soft">
                    <div class="card-head">
                        <h2>هشدار کم‌موجودی</h2>
                    </div>
                    @if ($lowStockProducts->isEmpty())
                        <div class="empty-state"><i class="bi bi-check-circle"></i>همه کالاها بالاتر از حداقل موجودی هستند.
                        </div>
                    @else
                        <div class="alert-list">
                            @foreach ($lowStockProducts as $p)
                                @php $available = $p->available_stock; @endphp
                                {{-- با رفتن موس روی کالا، کادر قرمز و دکمه «ثبت ورود» ظاهر می‌شود --}}
                                <div class="alert-item is-danger">
                                    <div class="cell-product" style="min-width: 0">
                                        <span class="thumb"><i class="bi bi-box-seam"></i></span>
                                        <span><b>{{ $p->name }}</b><small>حداقل: {{ Fa::number($p->min_stock) }}
                                                {{ $p->unit?->name }}</small></span>
                                    </div>
                                    <span class="alert-right">
                                        @if (Route::has('documents.create'))
                                            <a class="btn btn-light btn-sm quick"
                                                href="{{ route('documents.create', ['type' => 'purchase_receipt', 'product' => $p->sku]) }}">
                                                <i class="bi bi-box-arrow-in-down"></i> ثبت ورود
                                            </a>
                                        @endif
                                        <span
                                            class="badge-soft {{ $available <= 0 ? 'badge-danger-soft' : 'badge-warning-soft' }}">
                                            {{ $available <= 0 ? 'ناموجود' : Fa::number($available) . ' ' . $p->unit?->name }}
                                        </span>
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- اسناد منتظر تأیید --}}
                <div class="card-soft">
                    <div class="card-head">
                        <h2>{{ $isManager ? 'منتظر تأیید شما' : 'اسناد من در انتظار تأیید' }}</h2>
                    </div>
                    @if ($pendingDocuments->isEmpty())
                        <div class="empty-state"><i class="bi bi-check-circle"></i>سندی منتظر تأیید نیست.</div>
                    @else
                        <div class="alert-list">
                            @foreach ($pendingDocuments as $doc)
                                <div class="alert-item is-info">
                                    <div>
                                        <b class="mono">{{ $doc->document_number }}</b>
                                        <div class="small text-muted-2">{{ $doc->type->name }} ·
                                            {{ Fa::number($doc->items_count) }} قلم · {{ $doc->creator->name }}</div>
                                    </div>
                                    @if (Route::has('documents.show'))
                                        <a class="btn btn-light btn-sm"
                                            href="{{ route('documents.show', $doc) }}">بررسی</a>
                                    @else
                                        <span class="text-muted-2 small">{{ Fa::when($doc->created_at) }}</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @else
        {{-- ================= داشبورد مدیر سیستم ================= --}}
        <div class="row g-3 mb-4">
            @foreach ([['bi-people', 'tone-primary', $stats['activeUsers'], 'کاربران فعال', 'حساب‌های قابل ورود', route('users.index')], ['bi-activity', 'tone-info', $stats['apiToday'], 'درخواست API امروز', 'میانگین پاسخ ' . Fa::number($stats['avgDuration']) . ' میلی‌ثانیه', route('api-logs.index')], ['bi-arrow-repeat', 'tone-success', $stats['pendingEvents'], 'رویداد در صف ارسال', 'تغییراتی که هنوز به فروشگاه نرسیده', route('api-clients.index')], ['bi-cloud-slash', 'tone-danger', $stats['failedEvents'], 'ارسال ناموفق', 'پس از ۵ تلاش ارسال نشده', route('api-clients.index')]] as [$icon, $tone, $value, $label, $note, $link])
                <div class="col-sm-6 col-xl-3">
                    {{-- اگر آدرس صفحه مقصد داده شده باشد، کل کارت لینک است --}}
                    @if ($link)<a href="{{ $link }}" class="card-soft stat-card h-100 text-decoration-none" style="color: inherit">@else<div class="card-soft stat-card h-100">@endif
                        <span class="stat-icon {{ $tone }}"><i class="bi {{ $icon }}"></i></span>
                        <div>
                            <div class="stat-value">{{ Fa::number($value) }}</div>
                            <div class="stat-label">{{ $label }}</div>
                            <div class="stat-note">{{ $note }}</div>
                        </div>
                    @if ($link)</a>@else</div>@endif
                </div>
            @endforeach
        </div>

        @if ($lastFailure)
            <div class="note note-warning mb-3">
                <i class="bi bi-exclamation-triangle"></i>
                <span>آخرین خطای ارسال به فروشگاه ({{ Fa::when($lastFailure->updated_at) }}): <span
                        class="mono">{{ \Illuminate\Support\Str::limit($lastFailure->last_error, 120) }}</span></span>
            </div>
        @endif

        <div class="row g-3">
            <div class="col-xl-7">
                <div class="card-soft h-100">
                    <div class="card-head">
                        <h2>آخرین درخواست‌های API</h2>
                                                @if (Route::has('api-logs.index'))
                            <a href="{{ route('api-logs.index') }}">همه درخواست‌ها</a>
                        @endif
                    </div>
                    <div class="table-wrap">
                        <table class="table table-modern">
                            <thead>
                                <tr>
                                    <th>جهت</th>
                                    <th>مسیر</th>
                                    <th>کد وضعیت</th>
                                    <th>زمان پاسخ</th>
                                    <th>زمان</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($apiLogs as $log)
                                    @php
                                        $code = $log->status_code;
                                        $codeClass = !$code
                                            ? 'badge-danger-soft'
                                            : ($code >= 400
                                                ? 'badge-warning-soft'
                                                : 'badge-success-soft');
                                    @endphp
                                    <tr>
                                        <td>
                                            <span
                                                class="badge-soft {{ $log->direction === 'inbound' ? 'badge-primary-soft' : 'badge-muted-soft' }}">
                                                {{ $log->direction === 'inbound' ? 'ورودی' : 'خروجی' }}
                                            </span>
                                        </td>
                                        {{-- برای درخواست‌های خروجی فقط مسیر نشان داده می‌شود، نه آدرس کامل سایت --}}
                                        <td class="mono small">{{ $log->method }}
                                            {{ \Illuminate\Support\Str::limit(parse_url($log->endpoint, PHP_URL_PATH) ?: $log->endpoint, 45) }}
                                        </td>
                                        <td><span class="badge-soft {{ $codeClass }}">{{ $code ?: 'بدون پاسخ' }}</span>
                                        </td>
                                        <td><span
                                                dir="ltr">{{ $log->duration_ms !== null ? Fa::number($log->duration_ms) . ' ms' : '—' }}</span>
                                        </td>
                                        <td class="text-muted-2 small">{{ Fa::when($log->created_at) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5">
                                            <div class="empty-state"><i class="bi bi-journal-text"></i>هنوز درخواستی ثبت
                                                نشده است.</div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-xl-5">
                <div class="card-soft">
                    <div class="card-head">
                        <h2>کاربران سامانه</h2>
                                                @if (Route::has('users.index'))
                            <a href="{{ route('users.index') }}">مدیریت کاربران</a>
                        @endif
                    </div>
                    @foreach ($users as $u)
                        <div class="list-row">
                            <div class="cell-product" style="min-width: 0">
                                <span class="avatar">{{ mb_substr($u->name, 0, 1) }}</span>
                                <span><b>{{ $u->name }}</b><small class="mono">{{ $u->email }}</small></span>
                            </div>
                            <span class="badge-soft {{ $u->is_active ? 'badge-success-soft' : 'badge-muted-soft' }}">
                                {{ $u->is_active ? $u->role->title : 'غیرفعال' }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
@endsection
