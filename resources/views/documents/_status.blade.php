{{-- نشان وضعیت سند --}}
@php
    [$label, $class, $icon] = match ($status) {
        'pending_approval' => [__('در انتظار تأیید'), 'badge-warning-soft', 'bi-hourglass-split'],
        'approved' => [__('تأییدشده'), 'badge-success-soft', 'bi-check2-circle'],
        'rejected' => [__('ردشده'), 'badge-danger-soft', 'bi-x-circle'],
        default => [__('پیش‌نویس'), 'badge-muted-soft', 'bi-dash-circle'],
    };
@endphp
<span class="badge-soft {{ $class }}"><i class="bi {{ $icon }}"></i> {{ $label }}</span>