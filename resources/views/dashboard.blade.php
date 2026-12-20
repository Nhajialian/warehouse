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
    <style>
        .warehouse-stats .tone-pending {
            --tone: linear-gradient(135deg, #7c3aed, #a855f7);
        }

        .warehouse-stats .stat-card:has(.tone-pending) {
            --deco: rgba(124, 58, 237, .08);
        }

        @media (min-width: 1200px) and (max-width: 1535px) {
            .warehouse-stats .stat-card { padding: 1rem .75rem; gap: .6rem; }
            .warehouse-stats .stat-icon { width: 40px; height: 40px; font-size: 1.2rem; }
        }

        /* حلقه با انیمیشن رسم شدن (در مرورگرهای قدیمی فقط بدون انیمیشن نمایش داده می‌شود) */
        @property --sweep {
            syntax: '<percentage>';
            inherits: false;
            initial-value: 100%;
        }

        @keyframes donut-sweep {
            from {
                --sweep: 0%;
            }

            to {
                --sweep: 100%;
            }
        }

        .stock-card {
            position: relative;
            overflow: hidden;
        }

        .stock-card::after {
            content: "";
            position: absolute;
            width: 220px;
            height: 220px;
            left: -80px;
            top: -90px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(99, 102, 241, .13), transparent 70%);
            pointer-events: none;
        }

        .stock-summary {
            padding: 1rem 1.25rem 0;
            font-size: .9rem;
            color: #6B7280;
        }

        .stock-summary b {
            font-size: 1.05rem;
            color: #059669;
        }

        .stock-donut-wrap {
            display: flex;
            align-items: center;
            gap: 1.5rem;
            padding: 1rem 1.25rem 1.4rem;
            flex-wrap: wrap;
            justify-content: center;
        }

        .stock-donut {
            position: relative;
            width: 168px;
            height: 168px;
            flex-shrink: 0;
            display: grid;
            place-items: center;
            transition: transform .3s ease;
            filter: drop-shadow(0 8px 18px rgba(79, 70, 229, .18));
        }

        .stock-donut:hover {
            transform: scale(1.04) rotate(-3deg);
        }

        .stock-donut::before {
            content: "";
            position: absolute;
            inset: 0;
            border-radius: 50%;
            background: var(--ring);
            -webkit-mask: radial-gradient(farthest-side, transparent 66%, #000 67%), conic-gradient(#000 var(--sweep), transparent 0);
            -webkit-mask-composite: source-in;
            mask: radial-gradient(farthest-side, transparent 66%, #000 67%), conic-gradient(#000 var(--sweep), transparent 0);
            mask-composite: intersect;
            animation: donut-sweep 1.1s cubic-bezier(.22, .8, .3, 1) both;
        }

        .stock-donut-hole {
            position: relative;
            display: flex;
            flex-direction: column;
            align-items: center;
            line-height: 1.15;
        }

        .stock-donut-hole b {
            font-size: 2rem;
            background: linear-gradient(135deg, #4F46E5, #0EA5E9);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .stock-donut-hole small {
            font-size: .74rem;
            color: #6B7280;
        }

        .stock-donut-legend {
            list-style: none;
            margin: 0;
            padding: 0;
            min-width: 170px;
            flex: 1;
            display: grid;
            gap: .5rem;
        }

        .stock-donut-legend a {
            display: flex;
            align-items: center;
            gap: .6rem;
            padding: .55rem .75rem;
            border-radius: .8rem;
            text-decoration: none;
            color: inherit;
            background: var(--soft);
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .stock-donut-legend a:hover {
            transform: translateX(-4px);
            box-shadow: 0 6px 16px rgba(15, 27, 45, .08);
        }

        .stock-donut-legend .dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            flex-shrink: 0;
            background: var(--c);
            box-shadow: 0 0 0 4px var(--soft);
        }

        .stock-donut-legend .lbl {
            flex: 1;
            font-size: .9rem;
            font-weight: 500;
        }

        .stock-donut-legend .pct {
            font-size: .75rem;
            color: #6B7280;
        }

        .stock-donut-legend b {
            color: var(--c);
            font-size: 1.05rem;
            min-width: 2ch;
            text-align: end;
        }
    </style>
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
        @php
            $warehouseCards = [
                ['bi-box-seam', 'tone-primary', $stats['activeProducts'], 'کالاهای فعال',
                    'از ' . Fa::number($stats['allProducts']) . ' کالای ثبت‌شده', route('products.index')],
                ['bi-exclamation-triangle', 'tone-warning', $stats['lowOnlyStock'], 'کالاهای کم‌موجودی',
                    'تا حداقل موجودی، به‌جز ناموجودها', route('products.index', ['tab' => 'low'])],
                ['bi-dash-circle', 'tone-danger', $stats['outStock'], 'کالاهای ناموجود',
                    'موجودی قابل فروش صفر', route('products.index', ['tab' => 'out'])],
                ['bi-bookmark-check', 'tone-info', $stats['activeReservations'], 'رزروهای فعال',
                    Fa::number($stats['reservedQuantity']) . ' عدد کالا رزرو شده',
                    $isManager ? route('reservations.index', ['tab' => 'active']) : null],
                ['bi-hourglass-split', 'tone-pending', $stats['pendingDocuments'],
                    $isManager ? 'اسناد منتظر تأیید' : 'اسناد من در انتظار تأیید',
                    $isManager ? 'نیاز به بررسی شما' : 'پس از تأیید مدیر اعمال می‌شود',
                    route('documents.index', ['tab' => 'pending'])],
            ];
        @endphp
        <div class="warehouse-stats row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-xl-5 g-3 mb-4">
            @foreach ($warehouseCards as [$icon, $tone, $value, $label, $note, $link])
                <div class="col">
                    @if ($link)
                        <a href="{{ $link }}" class="card-soft stat-card h-100 text-decoration-none" style="color: inherit">
                    @else
                        <div class="card-soft stat-card h-100">
                    @endif
                        <span class="stat-icon {{ $tone }}"><i class="bi {{ $icon }}" aria-hidden="true"></i></span>
                        <div>
                            <div class="stat-value">{{ Fa::number($value) }}</div>
                            <div class="stat-label">{{ $label }}</div>
                            <div class="stat-note">{{ $note }}</div>
                        </div>
                    @if ($link)
                        </a>
                    @else
                        </div>
                    @endif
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

        {{-- در صفحه بزرگ این ستون (نمودار و هشدارها) سمت راست و بالای دید قرار می‌گیرد --}}
        <div class="col-xl-5 d-flex flex-column gap-3 order-xl-first">
            {{-- وضعیت موجودی: نمودار حلقه‌ای از سهم کالاهای موجود، کم‌موجودی و ناموجود --}}
            @php
                $total = max((int) $stats['activeProducts'], 0);
                $out = (int) $stats['outStock'];
                $low = (int) $stats['lowOnlyStock'];
                $ok = max($total - $out - $low, 0);
                $okPct = $total ? (int) round(($ok / $total) * 100) : 0;

                // [عنوان، تعداد، رنگ، رنگ پس‌زمینه ملایم، لینک]
                $parts = [
                    ['موجود', $ok, '#10B981', '#ECFDF5', route('products.index')],
                    ['کم‌موجودی', $low, '#F59E0B', '#FFFBEB', route('products.index', ['tab' => 'low'])],
                    ['ناموجود', $out, '#F43F5E', '#FFF1F2', route('products.index', ['tab' => 'out'])],
                ];

                // سهم نمایشی هر تکه؛ تکه‌های کوچک حداقل ۴٪ دیده می‌شوند (عدد واقعی در فهرست کنار نمودار است)
                $shown = array_filter($parts, fn($x) => $x[1] > 0);
                $weights = array_map(fn($x) => max(($x[1] / max($total, 1)) * 100, 4), $shown);
                $sum = array_sum($weights) ?: 1;
                $gap = count($shown) > 1 ? 1.2 : 0; // فاصله کوچک بین تکه‌ها
                $stops = [];
                $at = 0;
                foreach (array_values($shown) as $i => $x) {
                    $share = ($weights[array_keys($shown)[$i]] / $sum) * 100;
                    $end = $at + $share;
                    $stops[] = "{$x[2]} {$at}% " . ($end - $gap) . '%, transparent ' . ($end - $gap) . "% {$end}%";
                    $at = $end;
                }
                $ring = $total ? 'conic-gradient(' . implode(', ', $stops) . ')' : 'conic-gradient(#E5E7EB 0 100%)';
            @endphp
            <div class="card-soft stock-card">
                <div class="card-head">
                    <h2>وضعیت موجودی</h2>
                    <a href="{{ route('products.index') }}">همه کالاها</a>
                </div>
                @if ($total)
                    <div class="stock-summary"><b>{{ Fa::number($okPct) }}٪</b> کالاها موجودند</div>
                @endif
                <div class="stock-donut-wrap">
                    <div class="stock-donut" style="--ring: {{ $ring }}" role="img"
                        aria-label="سهم کالاهای موجود، کم‌موجودی و ناموجود">
                        <div class="stock-donut-hole">
                            <b>{{ Fa::number($total) }}</b>
                            <small>کالای فعال</small>
                        </div>
                    </div>
                    <ul class="stock-donut-legend">
                        @foreach ($parts as [$label, $count, $color, $soft, $href])
                            <li>
                                <a href="{{ $href }}"
                                    style="--c: {{ $color }}; --soft: {{ $soft }}">
                                    <span class="dot"></span>
                                    <span class="lbl">{{ $label }}
                                        @if ($total)
                                            <span class="pct">·
                                                {{ Fa::number((int) round(($count / $total) * 100)) }}٪</span>
                                        @endif
                                    </span>
                                    <b>{{ Fa::number($count) }}</b>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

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
                                    <a class="btn btn-light btn-sm" href="{{ route('documents.show', $doc) }}">بررسی</a>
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
                @if ($link)
                    <a href="{{ $link }}" class="card-soft stat-card h-100 text-decoration-none"
                    style="color: inherit">@else<div class="card-soft stat-card h-100">
                @endif
                <span class="stat-icon {{ $tone }}"><i class="bi {{ $icon }}"></i></span>
                <div>
                    <div class="stat-value">{{ Fa::number($value) }}</div>
                    <div class="stat-label">{{ $label }}</div>
                    <div class="stat-note">{{ $note }}</div>
                </div>
                @if ($link)
                </a>@else
            </div>
        @endif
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