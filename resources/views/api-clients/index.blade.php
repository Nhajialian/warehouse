@extends('layouts.app')

@section('title', __('سامانه‌های متصل'))
@section('page_title', __('سامانه‌های متصل'))

@use('App\Support\Fa')

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('سامانه‌های متصل') }}</h1>
        <p>{{ __('سایت‌هایی که از طریق API به انبار وصل‌اند. هیچ سامانه‌ای به دیتابیس انبار دسترسی مستقیم ندارد.') }}</p>
    </div>
    <div class="actions">
        @if (Route::has('api-logs.index'))
            <a class="btn btn-light" href="{{ route('api-logs.index') }}"><i class="bi bi-journal-text"></i> {{ __('لاگ API') }}</a>
        @endif
        <a class="btn btn-primary" href="{{ route('api-clients.create') }}"><i class="bi bi-plus-lg"></i> {{ __('سامانه جدید') }}</a>
    </div>
</div>

{{-- توکن تازه فقط همین یک بار نمایش داده می‌شود؛ در دیتابیس فقط هش آن ذخیره شده --}}
@if ($new = session('new_token'))
    <div class="card-soft token-reveal mb-4">
        <div class="card-body-pad">
            <div class="d-flex align-items-center gap-2 mb-2">
                <i class="bi bi-key-fill text-warning fs-5"></i>
                <b>{{ __('توکن API سامانه «:name»', ['name' => $new['client']]) }}</b>
            </div>
            <p class="small text-muted-2 mb-3">
                {{ __('همین الان کپی‌اش کنید و خصوصی به صاحب سامانه بدهید. بعد از ترک این صفحه دیگر قابل نمایش نیست؛ اگر گم شد، توکن تازه بسازید.') }}
            </p>
            <div class="input-group">
                <input class="form-control mono" id="new-token" value="{{ $new['token'] }}" readonly onclick="this.select()">
                <button class="btn btn-primary" type="button" data-copy="#new-token"><i class="bi bi-clipboard"></i> {{ __('کپی') }}</button>
            </div>
            <div class="form-text">{{ __('سامانه متصل در هر درخواست این هدر را می‌فرستد:') }} <span class="mono">Authorization: Bearer &lt;token&gt;</span></div>
        </div>
    </div>
@endif

<div class="row g-3 mb-4">
    @foreach ([
        ['bi-activity', 'tone-info', $stats['requests'], __('درخواست امروز'), __('میانگین پاسخ :n میلی‌ثانیه', ['n' => Fa::number($stats['avg'])])],
        ['bi-exclamation-octagon', 'tone-danger', $stats['errors'], __('خطای امروز'), __('کد ۴۰۰ به بالا یا بدون پاسخ')],
        ['bi-arrow-repeat', 'tone-success', $stats['pending'], __('رویداد در صف ارسال'), __('تغییراتی که هنوز نرسیده')],
        ['bi-plug', 'tone-primary', $clients->where('is_active', true)->count(), __('سامانه فعال'), __('از :n سامانه', ['n' => Fa::number($clients->count())])],
    ] as [$icon, $tone, $value, $label, $note])
        <div class="col-sm-6 col-xl-3">
            <div class="card-soft stat-card h-100">
                <span class="stat-icon {{ $tone }}"><i class="bi {{ $icon }}"></i></span>
                <div>
                    <div class="stat-value">{{ Fa::number($value) }}</div>
                    <div class="stat-label">{{ $label }}</div>
                    <div class="stat-note">{{ $note }}</div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="ac-grid">
    @forelse ($clients as $client)
        <div @class(['card-soft ac-card', 'is-sel' => session('highlight') === $client->id, 'is-off' => ! $client->is_active])>
            <div class="card-head">
                <h2><i class="bi bi-plug"></i> <span class="mono">{{ $client->name }}</span></h2>
                <form method="POST" action="{{ route('api-clients.toggle', $client) }}" class="d-flex align-items-center gap-2">
                    @csrf
                    @method('PATCH')
                    <small class="text-muted-2">{{ $client->is_active ? __('دسترسی فعال') : __('دسترسی قطع') }}</small>
                    <label class="switch">
                        <input type="checkbox" onchange="this.form.submit()" @checked($client->is_active)
                               aria-label="{{ __('دسترسی :name', ['name' => $client->name]) }}"><span></span>
                    </label>
                </form>
            </div>

            <div class="ac-body">
                <div class="ac-col">
                    <div class="ac-title"><i class="bi bi-box-arrow-in-left"></i> {{ __('درخواست‌های این سامانه به انبار') }}</div>
                    <dl class="ac-meta">
                        <dt>{{ __('آخرین درخواست') }}</dt>
                        <dd>{{ $client->last_used_at ? Fa::when($client->last_used_at) : __('هنوز درخواستی نیامده') }}</dd>
                        <dt>{{ __('امروز') }}</dt>
                        <dd>
                            {{ __(':n درخواست', ['n' => Fa::number($client->requests_today)]) }}
                            @if ($client->errors_today)
                                <span class="badge-soft badge-warning-soft ms-1">{{ __(':n خطا', ['n' => Fa::number($client->errors_today)]) }}</span>
                            @endif
                        </dd>
                        <dt>{{ __('رزرو فعال') }}</dt>
                        <dd>{{ Fa::number($client->active_reservations) }}</dd>
                    </dl>
                </div>

                <div class="ac-col">
                    <div class="ac-title"><i class="bi bi-box-arrow-right"></i> {{ __('ارسال تغییرات به این سامانه (وب‌هوک)') }}</div>
                    @if ($client->webhook_url)
                        <dl class="ac-meta">
                            <dt>{{ __('آدرس') }}</dt>
                            <dd class="mono text-truncate" title="{{ $client->webhook_url }}">{{ $client->webhook_url }}</dd>
                            <dt>{{ __('در صف') }}</dt>
                            <dd>{{ Fa::number($client->pending_events) }}</dd>
                            <dt>{{ __('ناموفق') }}</dt>
                            <dd>
                                @if ($client->failed_events)
                                    <span class="badge-soft badge-danger-soft">{{ Fa::number($client->failed_events) }}</span>
                                @else
                                    {{ Fa::number(0) }}
                                @endif
                            </dd>
                        </dl>
                        @if ($error = $lastErrors->get($client->id))
                            <div class="note note-warning small mt-2">
                                <i class="bi bi-exclamation-triangle"></i>
                                <span>{{ __('آخرین خطا') }} ({{ Fa::when($error->updated_at) }}): <span class="mono">{{ Str::limit($error->last_error, 90) }}</span></span>
                            </div>
                        @endif
                    @else
                        <p class="small text-muted-2 mb-0">{{ __('آدرس وب‌هوک تنظیم نشده؛ تغییرات کالا و موجودی برای این سامانه ارسال نمی‌شود. سامانه می‌تواند با فیلتر updated_since خودش تغییرات را بگیرد.') }}</p>
                    @endif
                </div>
            </div>

            <div class="card-foot">
                <div class="actions flex-wrap">
                    <a class="btn btn-light btn-sm" href="{{ route('api-clients.edit', $client) }}"><i class="bi bi-pencil"></i> {{ __('ویرایش و وب‌هوک') }}</a>
                    <form method="POST" action="{{ route('api-clients.token', $client) }}"
                          onsubmit="return confirm(@js(__('توکن فعلی «:name» همان لحظه از کار می‌افتد و سامانه تا توکن تازه را نگیرد وصل نمی‌شود. ادامه می‌دهید؟', ['name' => $client->name])))">
                        @csrf
                        <button class="btn btn-light btn-sm"><i class="bi bi-key"></i> {{ __('توکن تازه') }}</button>
                    </form>
                    @if ($client->failed_events)
                        <form method="POST" action="{{ route('api-clients.retry', $client) }}">
                            @csrf
                            <button class="btn btn-light btn-sm"><i class="bi bi-arrow-clockwise"></i> {{ __('ارسال دوباره ناموفق‌ها') }}</button>
                        </form>
                    @endif
                </div>
                @if (Route::has('api-logs.index'))
                    <a class="small" href="{{ route('api-logs.index', ['client' => $client->id]) }}">{{ __('لاگ این سامانه') }} <i class="bi bi-arrow-left"></i></a>
                @endif
            </div>
        </div>
    @empty
        <div class="card-soft">
            <div class="empty-state"><i class="bi bi-plug"></i>{{ __('هنوز سامانه‌ای متصل نشده.') }}</div>
        </div>
    @endforelse
</div>
@endsection

@push('scripts')
<script>
// دکمه کپی توکن
document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var input = document.querySelector(btn.dataset.copy);
        input.select();
        (navigator.clipboard ? navigator.clipboard.writeText(input.value) : Promise.reject())
            .catch(function () { document.execCommand('copy'); })
            .finally(function () { btn.innerHTML = '<i class="bi bi-check2"></i> ' + @json(__('کپی شد')); });
    });
});
</script>
@endpush