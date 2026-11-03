@extends('layouts.app')

@section('title', 'تغییر رمز عبور')
@section('page_title', 'تغییر رمز عبور')

@section('content')
<div class="page-header">
    <div>
        <h1>تغییر رمز عبور</h1>
        <p>برای امنیت حساب، رمز فعلی را هم وارد کنید.</p>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <form method="POST" action="{{ route('password.update') }}" class="card-soft card-body-pad d-flex flex-column gap-3">
            @csrf
            @method('PUT')

            @foreach ([
                ['current_password', 'رمز عبور فعلی', 'current-password'],
                ['password', 'رمز عبور جدید', 'new-password'],
                ['password_confirmation', 'تکرار رمز عبور جدید', 'new-password'],
            ] as [$name, $label, $autocomplete])
                <div>
                    <label class="form-label" for="{{ $name }}">{{ $label }}</label>
                    <div class="input-icon">
                        <i class="bi bi-lock"></i>
                        <input id="{{ $name }}" type="password" name="{{ $name }}" dir="ltr"
                               class="form-control @error($name) is-invalid @enderror"
                               style="padding-inline-end: 2.5rem" autocomplete="{{ $autocomplete }}" required>
                        <button type="button" class="pw-toggle" data-toggle-password="#{{ $name }}" tabindex="-1" aria-label="نمایش رمز">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                    @error($name)
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>
            @endforeach

            <div>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> ذخیره رمز جدید</button>
            </div>
        </form>
    </div>

    <div class="col-lg-6">
        <div class="note note-info">
            <i class="bi bi-shield-check"></i>
            <div>
                <b>نکته‌های امنیتی</b>
                <ul class="mb-0 mt-1 ps-3">
                    <li>رمز جدید حداقل ۸ کاراکتر باشد و با رمز فعلی فرق کند.</li>
                    <li>رمز به‌صورت هش‌شده (bcrypt) ذخیره می‌شود و هیچ‌کس، حتی مدیر سیستم، آن را نمی‌بیند.</li>
                    <li>اگر رمز را فراموش کردید، مدیر سیستم می‌تواند برایتان رمز جدید تعیین کند.</li>
                </ul>
            </div>
        </div>
    </div>
</div>
@endsection