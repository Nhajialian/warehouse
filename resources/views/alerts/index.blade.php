@extends('layouts.app')

@section('title', __('هشدارها و بات بله'))
@section('page_title', __('هشدارها و بات بله'))

@use('App\Support\Fa')
@use('App\Models\StockAlert')
@use('App\Http\Controllers\StockAlertController')

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('هشدارهای تأمین موجودی') }}</h1>
        <p>{{ __('سامانه کمبود موجودی و سفارش‌هایی را که فروشگاه به خاطر کمبود از دست داده تشخیص می‌دهد و به مدیر انبار در بله خبر می‌دهد. هشدار با ورود کالا خودکار رفع می‌شود.') }}</p>
    </div>
    <div class="actions">
        <a class="btn btn-light" href="{{ route('reports.index', ['type' => 'forecast']) }}"><i class="bi bi-graph-up-arrow"></i> {{ __('پیش‌بینی اتمام') }}</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">@include('reports._stat', ['icon' => 'bi-bell', 'tone' => 'tone-warning', 'value' => Fa::number($stats['open']), 'label' => __('هشدار باز'), 'note' => __('تا ورود کالا باز می‌ماند')])</div>
    <div class="col-md-4">@include('reports._stat', ['icon' => 'bi-cart-x', 'tone' => 'tone-danger', 'value' => Fa::number($stats['lost']), 'label' => __('تقاضای ازدست‌رفته (عدد)'), 'note' => __('مشتری خواست ولی موجود نبود')])</div>
    <div class="col-md-4">@include('reports._stat', ['icon' => 'bi-check2-circle', 'tone' => 'tone-success', 'value' => Fa::number($stats['resolved30']), 'label' => __('رفع‌شده در ۳۰ روز'), 'note' => __('با ثبت ورود کالا')])</div>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card-soft mb-3">
            <div class="card-head">
                <h2>{{ __('هشدارهای باز') }}</h2>
                <small class="text-muted-2">{{ __('اول تقاضای ازدست‌رفته') }}</small>
            </div>
            <div class="table-wrap">
                <table class="table table-modern">
                    <thead>
                        <tr>
                            <th>{{ __('کالا') }}</th>
                            <th>{{ __('نوع') }}</th>
                            <th class="num">{{ __('قابل فروش الان') }}</th>
                            <th>{{ __('جزئیات') }}</th>
                            <th>{{ __('از') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($open as $alert)
                            @php $p = $alert->product; $image = $p->images->first(); @endphp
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
                                <td>
                                    @if ($alert->type === StockAlert::LOST_DEMAND)
                                        <span class="badge-soft badge-danger-soft"><i class="bi bi-cart-x"></i> {{ __($alert->label()) }}</span>
                                    @else
                                        <span class="badge-soft badge-warning-soft"><i class="bi bi-exclamation-triangle"></i> {{ __($alert->label()) }}</span>
                                    @endif
                                </td>
                                <td class="num"><b>{{ Fa::number($p->available_stock) }}</b> <small class="text-muted-2">{{ __('از حداقل :n', ['n' => Fa::number($p->min_stock)]) }}</small></td>
                                <td class="small alert-detail">
                                    @if ($alert->type === StockAlert::LOST_DEMAND)
                                        {{ __(':h سفارش رد شد؛ :q عدد کم بود', ['h' => Fa::number($alert->hits), 'q' => Fa::number($alert->lost_quantity)]) }}
                                    @else
                                        {{ __('هنگام هشدار: :n', ['n' => Fa::number($alert->available_at_alert)]) }}
                                    @endif
                                </td>
                                <td class="small text-nowrap">{{ Fa::when($alert->created_at) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <div class="empty-state"><i class="bi bi-check2-circle"></i>{{ __('هشدار بازی وجود ندارد.') }}</div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($resolved->isNotEmpty())
            <div class="card-soft">
                <div class="card-head"><h2>{{ __('آخرین هشدارهای رفع‌شده') }}</h2></div>
                <div class="table-wrap">
                    <table class="table table-modern">
                        <tbody>
                            @foreach ($resolved as $alert)
                                <tr>
                                    <td><b>{{ $alert->product->name }}</b> <small class="mono text-muted-2">{{ $alert->product->sku }}</small></td>
                                    <td><span class="badge-soft badge-muted-soft">{{ __($alert->label()) }}</span></td>
                                    <td class="small text-muted-2">{{ __('رفع: :t', ['t' => Fa::when($alert->resolved_at)]) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>

    <div class="col-lg-4">
        <div class="card-soft bale-card">
            <div class="card-head">
                <h2><i class="bi bi-send"></i> {{ __('بات بله') }}</h2>
                @if ($user->bale_chat_id)
                    <span class="badge-soft badge-success-soft">{{ __('وصل است') }}</span>
                @else
                    <span class="badge-soft badge-muted-soft">{{ __('وصل نیست') }}</span>
                @endif
            </div>
            <div class="card-body-pad">
                @if (! $baleEnabled)
                    <div class="note note-warning small mb-0">
                        <i class="bi bi-exclamation-triangle"></i>
                        <span>{{ __('بات بله هنوز روی سرور تنظیم نشده است (BALE_BOT_TOKEN در فایل .env). هشدارها در همین صفحه دیده می‌شوند.') }}</span>
                    </div>
                @elseif ($user->bale_chat_id)
                    <p class="small mb-3">{{ __('هشدارهای کمبود و تقاضای ازدست‌رفته به بله شما فرستاده می‌شود. در بات می‌توانید کم‌موجودها، هشدارها و پیش‌بینی اتمام را ببینید و ورود کالا ثبت کنید.') }}</p>
                    <form method="POST" action="{{ route('alerts.bale-unlink') }}"
                          onsubmit="return confirm(@js(__('اتصال بله قطع شود؟')))">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-light btn-sm"><i class="bi bi-x-circle"></i> {{ __('قطع اتصال') }}</button>
                    </form>
                @elseif ($code = session('bale_code'))
                    <p class="small mb-2">{{ __('این کد را در بات بله بفرستید:') }}</p>
                    <div class="bale-code mono" id="bale-code">{{ $code }}</div>
                    <ol class="small text-muted-2 mt-3 mb-2 ps-3">
                        <li>
                            {{ __('بات را در بله باز کنید') }}
                            @if ($botUsername)
                                (<a href="https://ble.ir/{{ $botUsername }}" target="_blank" rel="noopener" class="mono">{{ '@'.$botUsername }}</a>)
                            @endif
                        </li>
                        <li>{{ __('دکمه شروع را بزنید و کد ۶ رقمی را بفرستید.') }}</li>
                    </ol>
                    <div class="form-text">{{ __('کد فقط :n دقیقه و یک بار اعتبار دارد و دیگر نمایش داده نمی‌شود.', ['n' => Fa::number(StockAlertController::LINK_CODE_MINUTES)]) }}</div>
                @else
                    <p class="small mb-3">{{ __('حساب خود را به بات بله وصل کنید تا هشدارها را همان لحظه در گوشی ببینید.') }}</p>
                    <form method="POST" action="{{ route('alerts.bale-code') }}">
                        @csrf
                        <button class="btn btn-primary"><i class="bi bi-key"></i> {{ __('ساخت کد اتصال') }}</button>
                    </form>
                @endif
            </div>
        </div>

        <div class="note note-info small mt-3">
            <i class="bi bi-shield-lock"></i>
            <span>{{ __('امنیت: کد اتصال یک‌بارمصرف است و فقط هش آن ذخیره می‌شود؛ فقط مدیر انبار فعال به بات دسترسی دارد و ثبت ورود کالا در بات با دکمه تأیید انجام می‌شود.') }}</span>
        </div>
    </div>
</div>
@endsection
