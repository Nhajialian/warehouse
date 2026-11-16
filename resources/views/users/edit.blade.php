@extends('layouts.app')

@section('title', __('ویرایش کاربر'))
@section('page_title', __('کاربران و نقش‌ها'))

@use('App\Support\Fa')

@section('content')
@php $isMe = $user->is(auth()->user()); @endphp

<div class="page-header">
    <div>
        <h1>{{ __('ویرایش کاربر «:name»', ['name' => $user->name]) }}</h1>
        <p>{{ __('عضو از :date', ['date' => Fa::date($user->created_at)]) }}</p>
    </div>
    <div class="actions">
        <a class="btn btn-light" href="{{ route('users.index') }}">
            <i class="bi bi-arrow-right"></i> {{ __('بازگشت به کاربران') }}
        </a>
    </div>
</div>

<div class="uf-grid">
    <form method="POST" action="{{ route('users.update', $user) }}" class="card-soft" novalidate>
        @csrf
        @method('PUT')

        <div class="card-body-pad">
            @include('users._form')
        </div>

        <div class="card-foot justify-content-end">
            <a class="btn btn-light" href="{{ route('users.index') }}">{{ __('انصراف') }}</a>
            <button class="btn btn-primary"><i class="bi bi-check2"></i> {{ __('ذخیره تغییرات') }}</button>
        </div>
    </form>

    {{-- بازنشانی رمز: وقتی کاربر رمزش را فراموش کرده (رمز قبلی لازم نیست) --}}
    <div class="card-soft">
        <div class="card-head"><h2><i class="bi bi-key"></i> {{ __('بازنشانی رمز عبور') }}</h2></div>
        <div class="card-body-pad">
            @if ($isMe)
                <p class="small text-muted-2 mb-3">{{ __('رمز حساب خودتان را از صفحه تغییر رمز عبور و با وارد کردن رمز فعلی عوض کنید.') }}</p>
                <a class="btn btn-light w-100" href="{{ route('password.edit') }}"><i class="bi bi-key"></i> {{ __('تغییر رمز عبور') }}</a>
            @else
                <form method="POST" action="{{ route('users.password', $user) }}" novalidate>
                    @csrf
                    @method('PUT')
                    <p class="small text-muted-2">{{ __('رمز جدید را به خود کاربر بدهید. اگر جایی وارد مانده باشد، از سامانه خارج می‌شود.') }}</p>
                    <div class="mb-3">
                        <label class="form-label" for="new_password">{{ __('رمز جدید') }}</label>
                        <input class="form-control @error('new_password', 'reset') is-invalid @enderror" id="new_password" name="new_password"
                               type="password" minlength="8" required autocomplete="new-password">
                        @error('new_password', 'reset') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="new_password_confirmation">{{ __('تکرار رمز جدید') }}</label>
                        <input class="form-control" id="new_password_confirmation" name="new_password_confirmation"
                               type="password" minlength="8" required autocomplete="new-password">
                    </div>
                    <button class="btn btn-outline-primary w-100"><i class="bi bi-arrow-repeat"></i> {{ __('بازنشانی رمز') }}</button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection