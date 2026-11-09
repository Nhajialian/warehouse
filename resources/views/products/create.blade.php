@extends('layouts.app')

@section('title', __('کالای جدید'))
@section('page_title', __('کالاها'))

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('کالای جدید') }}</h1>
        <p>{{ __('کالا بعد از ذخیره با موجودی صفر ثبت می‌شود؛ موجودی اولیه را با سند ورود وارد کنید.') }}</p>
    </div>
    <div class="actions">
        <a class="btn btn-light" href="{{ route('products.index') }}">{{ __('انصراف') }}</a>
        {{-- دکمه بیرون از فرم است؛ با ویژگی form به فرم وصل می‌شود --}}
        <button class="btn btn-primary" form="product-form"><i class="bi bi-check2"></i> {{ __('افزودن کالا') }}</button>
    </div>
</div>

<form id="product-form" method="POST" action="{{ route('products.store') }}" enctype="multipart/form-data">
    @csrf
    @include('products._form')
</form>
@endsection