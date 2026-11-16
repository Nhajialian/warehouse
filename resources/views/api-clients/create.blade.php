@extends('layouts.app')

@section('title', __('سامانه جدید'))
@section('page_title', __('سامانه‌های متصل'))

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('سامانه جدید') }}</h1>
        <p>{{ __('بعد از ذخیره، یک توکن API ساخته و فقط یک بار نمایش داده می‌شود.') }}</p>
    </div>
    <div class="actions">
        <a class="btn btn-light" href="{{ route('api-clients.index') }}"><i class="bi bi-arrow-right"></i> {{ __('بازگشت به سامانه‌های متصل') }}</a>
    </div>
</div>

<form method="POST" action="{{ route('api-clients.store') }}" class="card-soft uf-card" novalidate>
    @csrf
    <div class="card-body-pad">
        @include('api-clients._form')
    </div>
    <div class="card-foot justify-content-end">
        <a class="btn btn-light" href="{{ route('api-clients.index') }}">{{ __('انصراف') }}</a>
        <button class="btn btn-primary"><i class="bi bi-plug"></i> {{ __('ساختن و گرفتن توکن') }}</button>
    </div>
</form>
@endsection