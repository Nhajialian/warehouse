@extends('layouts.app')

@section('title', __('ویرایش کالا'))
@section('page_title', __('کالاها'))

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('ویرایش کالا') }}</h1>
        <p>{{ $product->name }} · <span class="mono">{{ $product->sku }}</span></p>
    </div>
    <div class="actions">
        <a class="btn btn-light" href="{{ route('products.show', $product) }}">{{ __('انصراف') }}</a>
        <button class="btn btn-primary" form="product-form"><i class="bi bi-check2"></i> {{ __('ذخیره تغییرات') }}</button>
    </div>
</div>

<form id="product-form" method="POST" action="{{ route('products.update', $product) }}" enctype="multipart/form-data">
    @csrf
    @method('PUT')
    @include('products._form')
</form>
@endsection