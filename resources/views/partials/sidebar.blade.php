@php
    // هر آیتم فقط وقتی نمایش داده می‌شود که: ۱) مسیرش وجود داشته باشد  ۲) نقش کاربر مجاز باشد.
    // وقتی در گام‌های بعد صفحه‌ها ساخته شوند، خودکار در منو ظاهر می‌شوند.
    $menu = [
        ['caption' => 'عمومی'],
        ['route' => 'dashboard',        'icon' => 'bi-speedometer2', 'label' => 'داشبورد',          'roles' => ['*']],
        ['caption' => 'انبار'],
        ['route' => 'products.index',   'icon' => 'bi-box-seam',     'label' => 'کالاها',           'roles' => ['warehouse_manager', 'warehouse_operator']],
        ['route' => 'categories.index', 'icon' => 'bi-tags',         'label' => 'دسته‌بندی‌ها',     'roles' => ['warehouse_manager']],
        ['route' => 'receipts.index',   'icon' => 'bi-box-arrow-in-down', 'label' => 'ورود کالا',   'roles' => ['warehouse_manager', 'warehouse_operator']],
        ['route' => 'issues.index',     'icon' => 'bi-box-arrow-up', 'label' => 'خروج کالا',        'roles' => ['warehouse_manager', 'warehouse_operator']],
        ['route' => 'movements.index',  'icon' => 'bi-arrow-left-right', 'label' => 'گردش موجودی',  'roles' => ['warehouse_manager', 'warehouse_operator']],
        ['route' => 'reservations.index', 'icon' => 'bi-bookmark-check', 'label' => 'رزروها',       'roles' => ['warehouse_manager']],
        ['caption' => 'مدیریت سیستم'],
        ['route' => 'users.index',      'icon' => 'bi-people',       'label' => 'کاربران و نقش‌ها',  'roles' => ['system_admin']],
        ['route' => 'api-logs.index',   'icon' => 'bi-journal-text', 'label' => 'لاگ API',          'roles' => ['system_admin']],
    ];
    $roleName = auth()->user()->role->name;
    $allowed = fn ($item) => isset($item['route'])
        && Route::has($item['route'])
        && (in_array('*', $item['roles']) || in_array($roleName, $item['roles']));
@endphp

<aside class="sidebar">
    <a href="{{ route('dashboard') }}" class="sidebar-brand">
        <span class="brand-icon"><i class="bi bi-boxes"></i></span>
        <span>
            مدیریت انبار
            <small>کنترل موجودی کالا</small>
        </span>
    </a>

    <nav class="sidebar-nav">
        @php $pendingCaption = null; @endphp
        @foreach ($menu as $item)
            @if (isset($item['caption']))
                @php $pendingCaption = $item['caption']; @endphp
            @elseif ($allowed($item))
                @if ($pendingCaption)
                    <div class="nav-caption">{{ $pendingCaption }}</div>
                    @php $pendingCaption = null; @endphp
                @endif
                <a href="{{ route($item['route']) }}"
                   class="sidebar-link {{ request()->routeIs(Str::beforeLast($item['route'], '.') . '.*') || request()->routeIs($item['route']) ? 'active' : '' }}">
                    <i class="bi {{ $item['icon'] }}"></i>
                    <span>{{ $item['label'] }}</span>
                </a>
            @endif
        @endforeach
    </nav>

    <div class="sidebar-footer">پروژه کارشناسی · ۱۴۰۵</div>
</aside>