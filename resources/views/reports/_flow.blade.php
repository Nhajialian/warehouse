@use('App\Support\Fa')
@php
    $totalIn = $data->sum('in');
    $totalOut = $data->sum('out');
    $net = $totalIn - $totalOut;

    // نمودار ستونی دوطرفه: ورود بالای خط صفر، خروج پایین آن. محور از راست به چپ (جدیدترین روز سمت چپ)
    $W = 720; $H = 260; $padR = 44; $padL = 8; $top = 16; $bottom = 34;
    $half = ($H - $top - $bottom) / 2;
    $mid = $top + $half;
    $max = max($data->max('in'), $data->max('out'), 1);
    $nice = (int) (ceil($max / 10) * 10);
    $slot = ($W - $padR - $padL) / $data->count();
    $barW = min(18, $slot * 0.42);
    $dayLabel = fn ($date) => mb_substr(Fa::date($date), 5);   // ۰۸/۱۹
    $signed = fn ($n) => ($n > 0 ? '+' : ($n < 0 ? '−' : '')) . Fa::number(abs($n));
@endphp

<div class="row g-3">
    <div class="col-md-4">@include('reports._stat', ['icon' => 'bi-box-arrow-in-down', 'tone' => 'tone-primary', 'value' => Fa::number($totalIn), 'label' => __('جمع ورود'), 'note' => __('عدد کالا در :n روز', ['n' => Fa::number($days)])])</div>
    <div class="col-md-4">@include('reports._stat', ['icon' => 'bi-box-arrow-up', 'tone' => 'tone-warning', 'value' => Fa::number($totalOut), 'label' => __('جمع خروج'), 'note' => __('همه انواع خروج')])</div>
    <div class="col-md-4">@include('reports._stat', ['icon' => 'bi-arrow-left-right', 'tone' => 'tone-info', 'value' => $signed($net), 'label' => __('تغییر خالص موجودی'), 'note' => ''])</div>
</div>

<div class="card-soft">
    <div class="card-head">
        <h2>{{ __('ورود و خروج روزانه') }}</h2>
        <span class="legend"><span><i class="c-in"></i>{{ __('ورود') }}</span><span><i class="c-out"></i>{{ __('خروج') }}</span></span>
    </div>
    <div class="card-body-pad">
        <svg viewBox="0 0 {{ $W }} {{ $H }}" class="chart" role="img" aria-label="{{ __('نمودار ورود و خروج روزانه') }}">
            @foreach ([$nice, $nice / 2, 0, -$nice / 2, -$nice] as $v)
                @php $y = $mid - $v / $nice * $half; @endphp
                <line x1="{{ $padL }}" x2="{{ $W - $padR }}" y1="{{ $y }}" y2="{{ $y }}" stroke="{{ $v == 0 ? '#9AA6B8' : '#E6EAF0' }}" />
                <text x="{{ $W - $padR + 8 }}" y="{{ $y + 4 }}" font-size="11" fill="#5B6B82">{{ ($v < 0 ? '−' : '') . Fa::number(abs($v)) }}</text>
            @endforeach
            @foreach ($data as $i => $day)
                @php
                    $cx = $W - $padR - $slot * ($i + 0.5);
                    $hIn = $day->in / $nice * $half;
                    $hOut = $day->out / $nice * $half;
                @endphp
                <g>
                    <title>{{ Fa::date($day->date) }} — {{ __('ورود') }} {{ Fa::number($day->in) }}، {{ __('خروج') }} {{ Fa::number($day->out) }}</title>
                    <rect x="{{ $cx - $slot / 2 }}" y="{{ $top }}" width="{{ $slot }}" height="{{ $H - $top - $bottom }}" class="hit" />
                    @if ($hIn > 0)
                        <rect x="{{ $cx - $barW / 2 }}" y="{{ $mid - $hIn }}" width="{{ $barW }}" height="{{ $hIn }}" rx="3" class="bar-in" />
                    @endif
                    @if ($hOut > 0)
                        <rect x="{{ $cx - $barW / 2 }}" y="{{ $mid + 1 }}" width="{{ $barW }}" height="{{ $hOut }}" rx="3" class="bar-out" />
                    @endif
                    @if ($data->count() <= 14 || $i % 3 === 0)
                        <text x="{{ $cx }}" y="{{ $H - 12 }}" font-size="11" fill="#5B6B82" text-anchor="middle">{{ $dayLabel($day->date) }}</text>
                    @endif
                </g>
            @endforeach
        </svg>

        <details class="tbl-view">
            <summary>{{ __('نمایش جدول') }}</summary>
            <div class="table-wrap">
                <table class="table table-modern rp-table">
                    <thead><tr><th>{{ __('روز') }}</th><th class="num">{{ __('ورود') }}</th><th class="num">{{ __('خروج') }}</th><th class="num">{{ __('خالص') }}</th></tr></thead>
                    <tbody>
                        @foreach ($data->reverse() as $day)
                            <tr>
                                <td>{{ Fa::date($day->date) }}</td>
                                <td class="num">{{ Fa::number($day->in) }}</td>
                                <td class="num">{{ Fa::number($day->out) }}</td>
                                <td class="num" dir="ltr">{{ $signed($day->in - $day->out) }}</td>
                            </tr>
                        @endforeach
                        <tr class="total"><td>{{ __('جمع') }}</td><td class="num">{{ Fa::number($totalIn) }}</td><td class="num">{{ Fa::number($totalOut) }}</td><td class="num" dir="ltr">{{ $signed($net) }}</td></tr>
                    </tbody>
                </table>
            </div>
        </details>
    </div>
</div>