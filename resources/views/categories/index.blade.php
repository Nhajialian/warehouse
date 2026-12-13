@extends('layouts.app')

@section('title', __('دسته‌بندی‌ها'))
@section('page_title', __('دسته‌بندی‌ها'))

@use('App\Support\Fa')

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('دسته‌بندی‌ها') }}</h1>
        <p>{{ __('گروه‌بندی کالاهای انبار.') }}</p>
    </div>
    <div class="actions">
        {{-- نمایش یا پنهان کردن دسته‌های غیرفعال (پیش‌فرض: پنهان) --}}
        <a class="btn btn-light" href="{{ route('categories.index', $showInactive ? [] : ['show_inactive' => 1]) }}">
            <i class="bi {{ $showInactive ? 'bi-eye-slash' : 'bi-eye' }}"></i>
            {{ $showInactive ? __('پنهان کردن غیرفعال‌ها') : __('نمایش غیرفعال‌ها') }}
        </a>
        <a class="btn btn-primary" href="{{ route('categories.create') }}">
            <i class="bi bi-plus-lg"></i> {{ __('دسته جدید') }}
        </a>
    </div>
</div>

<div class="card-soft">
    <div class="table-wrap">
        <table class="table table-modern">
            <thead>
                <tr>
                    <th>{{ __('دسته') }}</th>
                    <th class="text-center">{{ __('کالاها') }}</th>
                    <th class="text-center">{{ __('کم‌موجودی') }}</th>
                    <th>{{ __('فعال') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($categories as $category)
                    {{-- دسته‌ای که همین الان ذخیره شده، کم‌رنگ آبی می‌شود --}}
                    <tr @class(['row-sel' => session('highlight') === $category->id, 'row-off' => ! $category->is_active])>
                        <td>
                            <div class="cat-cell">
                                {{-- عکس کوچک سه کالای اول دسته، و تعداد بقیه --}}
                                @if ($category->products_count)
                                    <div class="thumb-stack">
                                        @foreach ($category->products as $product)
                                            @php $image = $product->images->first(); @endphp
                                            @if ($image)
                                                <span class="thumb img"><img src="{{ $image->url }}" alt="{{ $product->name }}" loading="lazy"></span>
                                            @else
                                                <span class="thumb empty"><i class="bi bi-box-seam"></i></span>
                                            @endif
                                        @endforeach
                                        @if ($category->products_count > 3)
                                            <span class="thumb more">+{{ Fa::number($category->products_count - 3) }}</span>
                                        @endif
                                    </div>
                                @else
                                    <span class="thumb empty"><i class="bi bi-tags"></i></span>
                                @endif

                                <span>
                                    <b>{{ $category->name }}</b>
                                    @unless ($category->store_is_active)
                                        <span class="badge-soft badge-warning-soft" title="{{ __('فروشگاه این دسته را در سایت خودش غیرفعال کرده است') }}">{{ __('غیرفعال در فروشگاه') }}</span>
                                    @endunless
                                    @if ($category->description)
                                        <span class="d-block small text-muted-2">{{ $category->description }}</span>
                                    @endif
                                </span>
                            </div>
                        </td>
                        <td class="text-center">{{ Fa::number($category->products_count) }}</td>
                        <td class="text-center">
                            @if ($category->low_stock_count)
                                <span class="badge-soft badge-warning-soft">{{ Fa::number($category->low_stock_count) }}</span>
                            @else
                                <span class="text-muted-2">—</span>
                            @endif
                        </td>
                        <td>
                            <form method="POST" action="{{ route('categories.toggle', $category) }}">
                                @if ($showInactive)<input type="hidden" name="show_inactive" value="1">@endif
                                @csrf
                                @method('PATCH')
                                <label class="switch">
                                    <input type="checkbox" onchange="this.form.submit()" @checked($category->is_active)
                                           aria-label="{{ __('فعال بودن :name', ['name' => $category->name]) }}">
                                    <span></span>
                                </label>
                            </form>
                        </td>
                        <td>
                            <div class="actions justify-content-end flex-nowrap">
                                @if (Route::has('products.index'))
                                    <a class="btn btn-light btn-icon" href="{{ route('products.index', ['category' => $category->id]) }}"
                                       title="{{ __('کالاهای این دسته') }}"><i class="bi bi-box-seam"></i></a>
                                @endif
                                <a class="btn btn-light btn-icon" href="{{ route('categories.edit', $category) }}"
                                   title="{{ __('ویرایش') }}"><i class="bi bi-pencil"></i></a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5">
                            <div class="empty-state">
                                <i class="bi bi-tags"></i>{{ __('هنوز دسته‌ای ثبت نشده.') }}
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection