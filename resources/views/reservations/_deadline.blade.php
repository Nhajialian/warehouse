@use('App\Support\Fa')
{{-- مهلت پرداخت رزرو: برای رزرو فعال، دقیقه‌های باقی‌مانده و نوار؛ برای بقیه، زمان پایان --}}
@if ($reservation->status === 'active')
    @php
        $total = max($reservation->created_at->diffInMinutes($reservation->expires_at), 1);
        $left = (int) ceil(now()->diffInMinutes($reservation->expires_at, false));
    @endphp
    @if ($left > 0)
        <div @class(['deadline', 'soon' => $left <= 10])>
            <span>{{ __(':n دقیقه مانده', ['n' => Fa::number($left)]) }}</span>
            <div class="progress-line"><span style="width: {{ min(100, round($left / $total * 100)) }}%"></span></div>
        </div>
    @else
        {{-- مهلت گذشته ولی دستور زمان‌بندی‌شده هنوز اجرا نشده (هر دقیقه اجرا می‌شود) --}}
        <span class="text-warning small">{{ __('در انتظار آزادسازی خودکار') }}</span>
    @endif
@else
    <span class="text-muted-2 small text-nowrap">{{ __('پایان:') }} {{ Fa::when($reservation->finalized_at ?? $reservation->released_at) }}</span>
@endif