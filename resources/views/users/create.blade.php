@extends('layouts.app')

@section('title', __('کاربر جدید'))
@section('page_title', __('کاربران و نقش‌ها'))

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('کاربر جدید') }}</h1>
        <p>{{ __('ثبت‌نام عمومی نداریم؛ همه حساب‌ها را مدیر سیستم می‌سازد.') }}</p>
    </div>
    <div class="actions">
        <a class="btn btn-light" href="{{ route('users.index') }}">
            <i class="bi bi-arrow-right"></i> {{ __('بازگشت به کاربران') }}
        </a>
    </div>
</div>

<form method="POST" action="{{ route('users.store') }}" class="card-soft uf-card" novalidate>
    @csrf

    <div class="card-body-pad">
        @include('users._form')
    </div>

    <div class="card-foot justify-content-end">
        <a class="btn btn-light" href="{{ route('users.index') }}">{{ __('انصراف') }}</a>
        <button class="btn btn-primary"><i class="bi bi-person-plus"></i> {{ __('ساختن کاربر') }}</button>
    </div>
</form>
@endsection