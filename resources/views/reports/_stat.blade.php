{{-- کارت آمار کوچک گزارش‌ها: $icon، $tone، $value، $label، $note (اختیاری) --}}
<div class="card-soft stat-card h-100">
    <span class="stat-icon {{ $tone }}"><i class="bi {{ $icon }}"></i></span>
    <div>
        <div class="stat-value">{{ $value }}</div>
        <div class="stat-label">{{ $label }}</div>
        @if (! empty($note))
            <div class="stat-note">{{ $note }}</div>
        @endif
    </div>
</div>