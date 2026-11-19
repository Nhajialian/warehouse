@php
    // هر آیتم فقط وقتی نمایش داده می‌شود که: ۱) مسیرش وجود داشته باشد  ۲) نقش کاربر مجاز باشد.
    // وقتی در گام‌های بعد صفحه‌ها ساخته شوند، خودکار در منو ظاهر می‌شوند.
    $menu = [
        ['caption' => 'عمومی'],
        ['route' => 'dashboard',          'icon' => 'bi-speedometer2',       'label' => 'داشبورد',            'roles' => ['*']],
        ['caption' => 'انبار'],
        ['route' => 'products.index',     'icon' => 'bi-box-seam',           'label' => 'کالاها',             'roles' => ['warehouse_manager', 'warehouse_operator']],
        ['route' => 'stock.index',        'icon' => 'bi-clipboard-data',     'label' => 'موجودی انبار',       'roles' => ['warehouse_manager', 'warehouse_operator']],
        ['route' => 'counts.create',      'icon' => 'bi-clipboard-check',    'label' => 'شمارش موجودی',       'roles' => ['warehouse_manager', 'warehouse_operator']],
        ['route' => 'categories.index',   'icon' => 'bi-tags',               'label' => 'دسته‌بندی‌ها',       'roles' => ['warehouse_manager']],
        ['route' => 'documents.index',    'icon' => 'bi-file-earmark-text',  'label' => 'اسناد ورود و خروج',  'roles' => ['warehouse_manager', 'warehouse_operator'], 'badge' => 'pending_documents'],
        ['route' => 'movements.index',    'icon' => 'bi-arrow-left-right',   'label' => 'گردش موجودی',        'roles' => ['warehouse_manager', 'warehouse_operator']],
        ['route' => 'reservations.index', 'icon' => 'bi-bookmark-check',     'label' => 'رزروها',             'roles' => ['warehouse_manager']],
        ['route' => 'reports.index',      'icon' => 'bi-bar-chart-line',     'label' => 'گزارش‌ها',           'roles' => ['warehouse_manager']],
        ['route' => 'alerts.index',       'icon' => 'bi-bell',               'label' => 'هشدارها و بات بله',  'roles' => ['warehouse_manager'], 'badge' => 'open_alerts'],
        ['caption' => 'مدیریت سیستم'],
        ['route' => 'users.index',        'icon' => 'bi-people',             'label' => 'کاربران و نقش‌ها',   'roles' => ['system_admin']],
        ['route' => 'api-clients.index',  'icon' => 'bi-plug',               'label' => 'سامانه‌های متصل',    'roles' => ['system_admin']],
        ['route' => 'api-logs.index',     'icon' => 'bi-journal-text',       'label' => 'لاگ API',            'roles' => ['system_admin']],
    ];

    $roleName = auth()->user()->role->name;
    $allowed = fn ($item) => isset($item['route'])
        && Route::has($item['route'])
        && (in_array('*', $item['roles']) || in_array($roleName, $item['roles']));

    // تعداد اسناد منتظر تأیید؛ فقط برای مدیر انبار که تأییدکننده است
    $badges = [
        'pending_documents' => $roleName === 'warehouse_manager'
            ? \App\Models\InventoryTransaction::where('status', 'pending_approval')->count()
            : 0,
        // هشدارهای باز تأمین موجودی (نوآوری)
        'open_alerts' => $roleName === 'warehouse_manager' && Route::has('alerts.index')
            ? \App\Models\StockAlert::open()->count()
            : 0,
    ];
@endphp

<aside class="sidebar">
    <a href="{{ route('dashboard') }}" class="sidebar-brand">
        <span class="brand-icon brand-logo"><img src="{{ asset('images/logo.svg') }}" alt=""></span>
        <span>
            <b>مدیریت انبار</b>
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
                @php $count = isset($item['badge']) ? ($badges[$item['badge']] ?? 0) : 0; @endphp
                <a href="{{ route($item['route']) }}"
                   class="sidebar-link {{ request()->routeIs(Str::beforeLast($item['route'], '.') . '.*') || request()->routeIs($item['route']) ? 'active' : '' }}">
                    <i class="bi {{ $item['icon'] }}"></i>
                    <span>{{ $item['label'] }}</span>
                    @if ($count > 0)
                        <span class="count">{{ $count }}</span>
                    @endif
                </a>
            @endif
        @endforeach
    </nav>

    <div class="sidebar-footer">پروژه کارشناسی · ۱۴۰۵</div>
</aside>