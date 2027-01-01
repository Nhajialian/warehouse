@extends('layouts.app')

@section('title', __('لاگ API'))
@section('page_title', __('لاگ API'))

@use('App\Support\Fa')
@use('App\Http\Controllers\ApiLogController')

@section('content')
    <div class="page-header">
        <div>
            <h1>{{ __('لاگ API') }}</h1>
            <p>{{ __('همه درخواست‌های ورودی سامانه‌های متصل و وب‌هوک‌های ارسالی انبار. محتوای درخواست و توکن‌ها ذخیره نمی‌شوند.') }}
            </p>
        </div>
        @if (Route::has('api-clients.index'))
            <div class="actions">
                <a class="btn btn-light" href="{{ route('api-clients.index') }}"><i class="bi bi-plug"></i>
                    {{ __('سامانه‌های متصل') }}</a>
            </div>
        @endif
    </div>

    <div class="card-soft">
        <form method="GET" action="{{ route('api-logs.index') }}" class="filter-bar compact">
            <div class="input-icon flex-grow-1">
                <i class="bi bi-search"></i>
                <input class="form-control" name="search" value="{{ $search }}"
                    placeholder="{{ __('جستجو در مسیر یا کد خطا') }}">
            </div>
            <select class="form-select" name="client" onchange="this.form.submit()" aria-label="{{ __('سامانه') }}">
                <option value="">{{ __('همه سامانه‌ها') }}</option>
                @foreach ($clients as $c)
                    <option value="{{ $c->id }}" @selected($clientId === $c->id)>{{ $c->name }}</option>
                @endforeach
            </select>
            <select class="form-select" name="direction" onchange="this.form.submit()" aria-label="{{ __('جهت') }}">
                <option value="">{{ __('ورودی و خروجی') }}</option>
                <option value="inbound" @selected($direction === 'inbound')>{{ __('ورودی (به انبار)') }}</option>
                <option value="outbound" @selected($direction === 'outbound')>{{ __('خروجی (وب‌هوک)') }}</option>
            </select>
            <select class="form-select" name="result" onchange="this.form.submit()" aria-label="{{ __('نتیجه') }}">
                <option value="">{{ __('همه نتیجه‌ها') }}</option>
                <option value="ok" @selected($result === 'ok')>{{ __('موفق') }}</option>
                <option value="error" @selected($result === 'error')>{{ __('خطا') }}</option>
            </select>
            <select class="form-select" name="period" onchange="this.form.submit()" aria-label="{{ __('بازه') }}">
                @foreach (ApiLogController::PERIODS as $key => $label)
                    <option value="{{ $key }}" @selected($period === $key)>{{ __($label) }}</option>
                @endforeach
            </select>
            @if ($filtered)
                <a class="btn btn-light" href="{{ route('api-logs.index') }}"><i class="bi bi-x-lg"></i>
                    {{ __('پاک کردن') }}</a>
            @endif
        </form>

        <div class="table-wrap">
            <table class="table table-modern">
                <thead>
                    <tr>
                        <th>{{ __('زمان') }}</th>
                        <th>{{ __('جهت') }}</th>
                        <th>{{ __('سامانه') }}</th>
                        <th>{{ __('درخواست') }}</th>
                        <th>{{ __('نتیجه') }}</th>
                        <th class="num">{{ __('مدت') }}</th>
                        <th>{{ __('IP') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        @php
                            $code = $log->status_code;
                            $codeClass = !$code
                                ? 'badge-danger-soft'
                                : ($code >= 500
                                    ? 'badge-danger-soft'
                                    : ($code >= 400
                                        ? 'badge-warning-soft'
                                        : 'badge-success-soft'));
                            // برای وب‌هوک فقط مسیر نشان داده می‌شود، نه آدرس کامل سایت مقابل
                            $path =
                                $log->direction === 'outbound'
                                    ? (parse_url($log->endpoint, PHP_URL_PATH) ?:
                                    $log->endpoint)
                                    : $log->endpoint;
                        @endphp
                        <tr>
                            <td class="small text-nowrap">{{ Fa::date($log->created_at, true) }}</td>
                            <td>
                                @if ($log->direction === 'inbound')
                                    <span class="badge-soft badge-primary-soft"><i class="bi bi-box-arrow-in-left"></i>
                                        {{ __('ورودی') }}</span>
                                @else
                                    <span class="badge-soft badge-muted-soft"><i class="bi bi-box-arrow-right"></i>
                                        {{ __('خروجی') }}</span>
                                @endif
                            </td>
                            <td class="mono small text-nowrap">
                                {{ $log->apiClient?->name ?? (str_starts_with($log->endpoint, '/api/v1/app/') ? __('اپلیکیشن انبار') : __('ناشناس')) }}
                            </td>
                            <td class="mono small" dir="ltr">{{ $log->method }} {{ Str::limit($path, 60) }}</td>
                            <td>
                                <span class="badge-soft {{ $codeClass }}">{{ $code ?: __('بدون پاسخ') }}</span>
                                @if ($log->error_code)
                                    <small class="mono text-muted-2 d-block">{{ $log->error_code }}</small>
                                @endif
                            </td>
                            <td class="num small" dir="ltr">
                                {{ $log->duration_ms !== null ? Fa::number($log->duration_ms) . ' ms' : '—' }}</td>
                            <td class="mono small text-muted-2">{{ $log->ip_address ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty-state"><i
                                        class="bi bi-journal-text"></i>{{ __('درخواستی با این فیلترها ثبت نشده.') }}</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="card-foot">
            <span>
                @if ($logs->total())
                    {{ __('نمایش :from تا :to از :total درخواست', ['from' => Fa::number($logs->firstItem()), 'to' => Fa::number($logs->lastItem()), 'total' => Fa::number($logs->total())]) }}
                @endif
            </span>
            @include('partials.pagination', ['paginator' => $logs])
        </div>
    </div>
@endsection
