@extends('layouts.app')

@section('title', __('ویرایش دسته'))
@section('page_title', __('دسته‌بندی‌ها'))

@use('App\Support\Fa')

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('ویرایش دسته «:name»', ['name' => $category->name]) }}</h1>
        <p>{{ __('تغییر نام، توضیح یا وضعیت این دسته.') }}</p>
    </div>
    <div class="actions">
        <a class="btn btn-light" href="{{ route('categories.index') }}">
            <i class="bi bi-arrow-right"></i> {{ __('بازگشت به دسته‌بندی‌ها') }}
        </a>
    </div>
</div>

<div class="cf-grid">
    <form method="POST" action="{{ route('categories.update', $category) }}" class="card-soft">
        @csrf
        @method('PUT')

        <div class="card-body-pad">
            @if ($category->products_count)
                <div class="note note-info mb-3">
                    <i class="bi bi-arrow-repeat"></i>
                    <span>{{ __('این دسته :count کالا دارد. بعد از ذخیره، تغییرات برای همه این کالاها به سامانه‌های متصل هم ارسال می‌شود.', ['count' => Fa::number($category->products_count)]) }}</span>
                </div>
            @endif

            @include('categories._form')
        </div>

        <div class="card-foot justify-content-end">
            <a class="btn btn-light" href="{{ route('categories.index') }}">{{ __('انصراف') }}</a>
            <button class="btn btn-primary"><i class="bi bi-check2"></i> {{ __('ذخیره تغییرات') }}</button>
        </div>
    </form>

    @include('categories._preview')
</div>
@endsection