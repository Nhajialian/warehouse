@extends('layouts.app')

@section('title', 'ورود به سامانه')

@section('content')
<div class="auth-wrap">
    <section class="auth-brand">
        <div class="brand-icon"><i class="bi bi-boxes"></i></div>
        <h1>سامانه مدیریت انبار<br>و کنترل موجودی کالا</h1>
        <p>مدیریت دقیق کالاها، ورود و خروج، رزرو سفارش‌های اینترنتی و گردش موجودی، در یک پنل ساده و قابل اعتماد.</p>
        <ul>
            <li><i class="bi bi-check2-circle"></i> موجودی فیزیکی، رزروشده و قابل فروش</li>
            <li><i class="bi bi-check2-circle"></i> ثبت کامل گردش و تاریخچه تغییرات</li>
            <li><i class="bi bi-check2-circle"></i> ارتباط امن با فروشگاه اینترنتی از طریق API</li>
        </ul>
    </section>

    <section class="auth-form-side">
        <div class="auth-card">
            <h2 class="mb-1">ورود</h2>
            <p class="text-muted mb-4">برای ادامه وارد حساب خود شوید.</p>

            <form method="POST" action="{{ url('/login') }}">
                @csrf
                <div class="mb-3">
                    <label class="form-label" for="email">ایمیل</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" dir="ltr"
                           class="form-control @error('email') is-invalid @enderror" required autofocus>
                    @error('email')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label class="form-label" for="password">رمز عبور</label>
                    <div class="input-group">
                        <input id="password" type="password" name="password" dir="ltr" class="form-control" required>
                        <button type="button" class="btn btn-outline-secondary" data-toggle-password="#password" tabindex="-1">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="form-check mb-4">
                    <input type="checkbox" name="remember" value="1" class="form-check-input" id="remember">
                    <label class="form-check-label" for="remember">مرا به خاطر بسپار</label>
                </div>

                <button class="btn btn-primary w-100 py-2">ورود به سامانه</button>
            </form>
        </div>
    </section>
</div>
@endsection