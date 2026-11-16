@extends('layouts.app')

@section('title', __('کاربران و نقش‌ها'))
@section('page_title', __('کاربران و نقش‌ها'))

@use('App\Support\Fa')

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('کاربران و نقش‌ها') }}</h1>
        <p>{{ __('هر کاربر دقیقاً یک نقش دارد. کاربر حذف نمی‌شود؛ برای قطع دسترسی، غیرفعالش کنید.') }}</p>
    </div>
    <div class="actions">
        <a class="btn btn-primary" href="{{ route('users.create') }}">
            <i class="bi bi-person-plus"></i> {{ __('کاربر جدید') }}
        </a>
    </div>
</div>

{{-- یک کارت برای هر نقش: تعداد کاربران فعال؛ کلیک روی کارت = فیلتر همان نقش --}}
<div class="row g-3 mb-4">
    @foreach ($roles as $role)
        @php $ui = $role->ui(); @endphp
        <div class="col-md-4">
            <a href="{{ route('users.index', ['role' => $roleName === $role->name ? null : $role->name]) }}"
               @class(['card-soft stat-card h-100 text-reset text-decoration-none', 'role-on' => $roleName === $role->name])>
                <span class="stat-icon {{ $ui['tone'] }}"><i class="bi {{ $ui['icon'] }}"></i></span>
                <div>
                    <div class="stat-value">{{ Fa::number($role->active_users_count) }}</div>
                    <div class="stat-label">{{ __($role->title) }}</div>
                    <div class="stat-note">
                        @if ($role->users_count > $role->active_users_count)
                            {{ __('+ :n غیرفعال', ['n' => Fa::number($role->users_count - $role->active_users_count)]) }}
                        @else
                            {{ __('کاربر فعال') }}
                        @endif
                    </div>
                </div>
            </a>
        </div>
    @endforeach
</div>

<div class="card-soft">
    <form method="GET" action="{{ route('users.index') }}" class="filter-bar">
        <div class="input-icon flex-grow-1">
            <i class="bi bi-search"></i>
            <input class="form-control" name="search" value="{{ $search }}" placeholder="{{ __('جستجو در نام یا ایمیل') }}">
        </div>
        <select class="form-select" name="role" onchange="this.form.submit()" aria-label="{{ __('نقش') }}">
            <option value="">{{ __('همه نقش‌ها') }}</option>
            @foreach ($roles as $role)
                <option value="{{ $role->name }}" @selected($roleName === $role->name)>{{ __($role->title) }}</option>
            @endforeach
        </select>
        @if ($search !== '' || $roleName !== '')
            <a class="btn btn-light" href="{{ route('users.index') }}"><i class="bi bi-x-lg"></i> {{ __('پاک کردن') }}</a>
        @endif
    </form>

    <div class="table-wrap">
        <table class="table table-modern">
            <thead>
                <tr>
                    <th>{{ __('کاربر') }}</th>
                    <th>{{ __('نقش') }}</th>
                    <th>{{ __('عضویت') }}</th>
                    <th>{{ __('فعال') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($users as $user)
                    @php
                        $ui = $user->role->ui();
                        $isMe = $user->is(auth()->user());
                        $isSystem = $user->isSystemAccount();
                    @endphp
                    <tr @class(['row-sel' => session('highlight') === $user->id, 'row-off' => ! $user->is_active])>
                        <td>
                            <div class="cell-product">
                                <span class="avatar">{{ mb_substr($user->name, 0, 1) }}</span>
                                <span>
                                    <b>
                                        {{ $user->name }}
                                        @if ($isMe)
                                            <span class="badge-soft badge-muted-soft ms-1">{{ __('شما') }}</span>
                                        @elseif ($isSystem)
                                            <span class="badge-soft badge-muted-soft ms-1">{{ __('حساب داخلی') }}</span>
                                        @endif
                                    </b>
                                    <small class="mono">{{ $user->email }}</small>
                                </span>
                            </div>
                        </td>
                        <td><span class="badge-soft {{ $ui['badge'] }}"><i class="bi {{ $ui['icon'] }}"></i> {{ __($user->role->title) }}</span></td>
                        <td class="small text-muted-2 text-nowrap">{{ Fa::date($user->created_at) }}</td>
                        <td>
                            @if ($isSystem)
                                <span class="text-muted-2 small" title="{{ __('برای ثبت خودکار سند فروش اینترنتی؛ کسی با آن وارد نمی‌شود.') }}">
                                    <i class="bi bi-lock"></i> {{ __('بدون ورود') }}
                                </span>
                            @else
                            {{-- حساب خود مدیر سیستم قابل غیرفعال شدن نیست --}}
                            <form method="POST" action="{{ route('users.toggle', [$user] + request()->only('search', 'role', 'page')) }}">
                                @csrf
                                @method('PATCH')
                                <label class="switch" @if ($isMe) title="{{ __('حساب خودتان را نمی‌توانید غیرفعال کنید.') }}" @endif>
                                    <input type="checkbox" onchange="this.form.submit()" @checked($user->is_active) @disabled($isMe)
                                           aria-label="{{ __('فعال بودن :name', ['name' => $user->name]) }}">
                                    <span></span>
                                </label>
                            </form>
                            @endif
                        </td>
                        <td>
                            <div class="actions justify-content-end flex-nowrap">
                                @unless ($isSystem)
                                    <a class="btn btn-light btn-icon" href="{{ route('users.edit', $user) }}" title="{{ __('ویرایش') }}">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                @endunless
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5">
                            <div class="empty-state"><i class="bi bi-people"></i>{{ __('کاربری با این مشخصات پیدا نشد.') }}</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card-foot">
        <span>
            @if ($users->total())
                {{ __('نمایش :from تا :to از :total کاربر', ['from' => Fa::number($users->firstItem()), 'to' => Fa::number($users->lastItem()), 'total' => Fa::number($users->total())]) }}
            @endif
        </span>
        @include('partials.pagination', ['paginator' => $users])
    </div>
</div>
@endsection