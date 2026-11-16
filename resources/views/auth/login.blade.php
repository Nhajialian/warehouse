@extends('layouts.app')

@section('title', 'ورود به سامانه')

@section('content')
    <div class="login">
        {{-- پس‌زمینه: چند لکه رنگی محو و ثابت + شبکه نقطه‌ای --}}
        <div class="mesh" aria-hidden="true">
            <span class="soft s1"></span><span class="soft s2"></span><span class="soft s3"></span><span class="dots"></span>
        </div>

        <div class="login-inner">

            {{-- ستون فرم ورود (در راست‌به‌چپ، سمت راست صفحه) --}}
            <div class="login-form-col">
                <form method="POST" action="{{ url('/login') }}" class="login-card glass" novalidate>
                    @csrf

                    <div class="login-brand">
                        <span class="brand-icon"><i class="bi bi-boxes"></i></span>
                        <span><b>مدیریت انبار</b><small>کنترل موجودی کالا</small></span>
                    </div>

                    <div>
                        <h2>خوش آمدید</h2>
                        <p class="sub">برای ادامه، با ایمیل و رمز عبور وارد شوید.</p>
                    </div>

                    <div>
                        <label class="form-label" for="email">ایمیل</label>
                        <div class="input-icon">
                            <i class="bi bi-envelope"></i>
                            <input id="email" type="email" name="email" value="{{ old('email') }}" dir="ltr"
                                class="form-control @error('email') is-invalid @enderror" autocomplete="username" required
                                autofocus>
                        </div>
                        @error('email')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>

                    <div>
                        <label class="form-label" for="password">رمز عبور</label>
                        <div class="input-icon">
                            <i class="bi bi-lock"></i>
                            <input id="password" type="password" name="password" dir="ltr"
                                class="form-control @error('password') is-invalid @enderror"
                                style="padding-inline-end: 2.5rem" autocomplete="current-password" required>
                            <button type="button" class="pw-toggle" data-toggle-password="#password" tabindex="-1"
                                aria-label="نمایش رمز">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        @error('password')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="login-row">
                        <div class="form-check">
                            <input type="checkbox" name="remember" value="1" class="form-check-input" id="remember">
                            <label class="form-check-label" for="remember">مرا به خاطر بسپار</label>
                        </div>
                        <span class="secure"><i class="bi bi-shield-check"></i> اتصال امن</span>
                    </div>

                    <button type="submit" class="btn-login">ورود به سامانه <i class="bi bi-arrow-left"></i></button>

                    <div class="login-note">
                        <i class="bi bi-people"></i>
                        <span>دسترسی هر کاربر بر اساس نقش او تعیین می‌شود: مدیر انبار، اپراتور انبار یا مدیر سیستم. حساب‌ها
                            را فقط مدیر سیستم می‌سازد.</span>
                    </div>
                </form>

                <div class="login-foot">پروژه کارشناسی مهندسی کامپیوتر · ۱۴۰۵</div>
            </div>

            {{-- ستون معرفی: کارت‌های نمونه که منطق سامانه را نشان می‌دهند (فقط تزئینی) --}}
            <div class="login-scene">
                <span class="chip-api glass"><span class="live-dot"></span> اتصال به فروشگاه اینترنتی از طریق API</span>
                <h1>انبار شما،<br><span class="grad-text">همیشه به‌روز.</span></h1>
                <p class="lead">ورود و خروج کالا، رزرو سفارش‌های فروشگاه اینترنتی و گردش موجودی، همه در یک پنل و با ثبت
                    کامل تاریخچه.</p>

                <div class="scene-cards" aria-hidden="true">
                    <div class="g-card glass">
                        <div class="g-head">
                            <div><small>موجودی لحظه‌ای</small><b>شامپو بدن صحت</b></div> <span class="live-pill"><span
                                    class="live-dot"></span> نمونه</span>
                        </div>
                        <div class="g-nums">
                            <div><small>فیزیکی</small><b>۱۲۰</b></div>
                            <div><small>رزروشده</small><b style="color: var(--c-info)">۳۰</b></div>
                            <div><small>قابل فروش</small><b style="color: var(--c-success)">۹۰</b></div>
                        </div>
                        <div class="g-bar"><i></i></div>
                        <div class="g-foot"><span>قابل فروش = فیزیکی − رزروشده</span><span class="mono">BDW-001</span>
                        </div>
                    </div>

                    <div class="g-card glass g-chart">
                        <div class="g-head">
                            <div><small>گردش ۷ روز اخیر</small><b>ورود و خروج کالا</b></div>
                        </div>
                        <div class="bars">
                            @foreach ([[40, 22], [28, 30], [52, 18], [20, 36], [46, 24], [34, 28], [58, 16]] as $i => [$in, $out])
                                <span>
                                    <i class="in"
                                        style="height: {{ $in }}%; animation-delay: {{ $i / 10 }}s"></i>
                                    <i class="out"
                                        style="height: {{ $out }}%; animation-delay: {{ $i / 10 }}s"></i>
                                </span>
                            @endforeach
                        </div>
                        <div class="days">
                            <span>ش</span><span>ی</span><span>د</span><span>س</span><span>چ</span><span>پ</span><span>ج</span>
                        </div>
                        <div class="g-legend"><span><i style="background: #34B97A"></i>ورود</span><span><i
                                    style="background: #F07E8E"></i>خروج</span></div>
                    </div>

                    <div class="scene-toasts">
                        <div class="g-toast glass">
                            <span class="ic ic-green"><i class="bi bi-box-arrow-in-down"></i></span>
                            <span><b>ورود کالا تأیید شد</b><small>سند WH-000014 · ۴۸ بطری</small></span>
                        </div>
                        <div class="g-toast glass">
                            <span class="ic ic-blue"><i class="bi bi-bookmark-check"></i></span>
                            <span><b>رزرو جدید از فروشگاه</b><small>سفارش ۱۰۴۲ · ۲ عدد</small></span>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
@endsection
