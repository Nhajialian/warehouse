@extends('layouts.app')

@section('title', __('ویرایش سامانه متصل'))
@section('page_title', __('سامانه‌های متصل'))

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('ویرایش سامانه «:name»', ['name' => $client->name]) }}</h1>
        <p>{{ __('توکن API از اینجا عوض نمی‌شود؛ برای آن از دکمه «توکن تازه» در فهرست استفاده کنید.') }}</p>
    </div>
    <div class="actions">
        <a class="btn btn-light" href="{{ route('api-clients.index') }}"><i class="bi bi-arrow-right"></i> {{ __('بازگشت به سامانه‌های متصل') }}</a>
    </div>
</div>

<form method="POST" action="{{ route('api-clients.update', $client) }}" class="card-soft uf-card" novalidate>
    @csrf
    @method('PUT')
    <div class="card-body-pad">
        @include('api-clients._form')
    </div>
    <div class="card-foot justify-content-end">
        <a class="btn btn-light" href="{{ route('api-clients.index') }}">{{ __('انصراف') }}</a>
        <button class="btn btn-primary"><i class="bi bi-check2"></i> {{ __('ذخیره تغییرات') }}</button>
    </div>
</form>
@endsection