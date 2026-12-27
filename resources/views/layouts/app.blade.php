<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'سامانه مدیریت انبار')</title>
    {{-- لوگو در تب مرورگر --}}
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <meta name="theme-color" content="#5B21B6">
    <script src="{{ asset('js/appearance.js') }}?v={{ filemtime(public_path('js/appearance.js')) }}"></script>
    <link href="{{ asset('vendor/bootstrap/bootstrap.rtl.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/vazirmatn/Vazirmatn-font-face.css') }}" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}" rel="stylesheet">
    @stack('styles')
    <link href="{{ asset('css/appearance.css') }}?v={{ filemtime(public_path('css/appearance.css')) }}" rel="stylesheet" media="screen">
</head>
<body data-page="{{ Route::currentRouteName() }}">
@section('themeSwitch')
    <button class="icon-btn theme-switch" type="button" data-theme-switch hidden
            aria-label="تغییر حالت نمایش">
        <i class="bi bi-moon-stars-fill" aria-hidden="true"></i>
        <i class="bi bi-sun-fill" aria-hidden="true"></i>
    </button>
@endsection
@auth
    <div class="app-shell">
        @include('partials.sidebar')
        <div class="sidebar-backdrop"></div>

        <div class="app-main">
            <header class="topbar">
                <button class="icon-btn d-lg-none" data-sidebar-toggle aria-label="منو">
                    <i class="bi bi-list"></i>
                </button>

                <h2 class="topbar-title">@yield('page_title', 'داشبورد')</h2>

                {{-- جستجوی کالا فقط برای نقش‌هایی که صفحه کالاها را می‌بینند (مدیر سیستم نه) --}}
                @php $canSearch = Route::has('products.index') && auth()->user()->role->name !== 'system_admin'; @endphp
                @if ($canSearch)
                    <form action="{{ route('products.index') }}" method="GET" class="topbar-search input-icon">
                        <i class="bi bi-search"></i>
                        <input class="form-control" name="search" value="{{ request('search') }}" placeholder="جستجوی نام یا کد کالا (SKU)">
                    </form>
                @endif

                @yield('themeSwitch')
                <div class="dropdown">
                    <button class="user-chip dropdown-toggle" data-bs-toggle="dropdown">
                        <span class="avatar">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
                        <span class="meta d-none d-sm-block">
                            {{ auth()->user()->name }}
                            <small class="d-block">{{ auth()->user()->role->title }}</small>
                        </span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0">
                        @if (Route::has('password.edit'))
                            <li>
                                <a class="dropdown-item" href="{{ route('password.edit') }}">
                                    <i class="bi bi-key me-2"></i>تغییر رمز عبور
                                </a>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                        @endif
                        <li>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button class="dropdown-item text-danger">
                                    <i class="bi bi-box-arrow-left me-2"></i>خروج از سامانه
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </header>

            <main class="app-content">
                @include('partials.flash')
                @yield('content')
            </main>
        </div>
    </div>
@else
    @yield('themeSwitch')
    @yield('content')
@endauth

<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}"></script>
@stack('scripts')
</body>
</html>