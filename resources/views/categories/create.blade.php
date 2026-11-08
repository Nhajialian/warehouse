@extends('layouts.app')

@section('title', __('دسته جدید'))
@section('page_title', __('دسته‌بندی‌ها'))

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('دسته جدید') }}</h1>
        <p>{{ __('دسته تازه بعد از ذخیره در فهرست دسته‌ها دیده می‌شود.') }}</p>
    </div>
    <div class="actions">
        <a class="btn btn-light" href="{{ route('categories.index') }}">
            <i class="bi bi-arrow-right"></i> {{ __('بازگشت به دسته‌بندی‌ها') }}
        </a>
    </div>
</div>

<div class="cf-grid">
    <form method="POST" action="{{ route('categories.store') }}" class="card-soft">
        @csrf

        <div class="card-body-pad">
            @include('categories._form')
        </div>

        <div class="card-foot justify-content-end">
            <a class="btn btn-light" href="{{ route('categories.index') }}">{{ __('انصراف') }}</a>
            <button class="btn btn-primary"><i class="bi bi-check2"></i> {{ __('افزودن دسته') }}</button>
        </div>
    </form>

    @include('categories._preview')
</div>
@endsection