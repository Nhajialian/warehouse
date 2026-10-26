@extends('layouts.app')

@section('title', 'داشبورد')
@section('page_title', 'داشبورد')

@section('content')
<div class="page-header">
    <div>
        <h1>سلام {{ auth()->user()->name }} 👋</h1>
        <p>نقش شما: {{ auth()->user()->role->title }}</p>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card-soft stat-card">
            <div class="stat-icon tone-teal"><i class="bi bi-box-seam"></i></div>
            <div>
                <div class="stat-value">{{ number_format($productCount) }}</div>
                <div class="stat-label">کالاهای فعال</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card-soft stat-card">
            <div class="stat-icon tone-amber"><i class="bi bi-exclamation-triangle"></i></div>
            <div>
                <div class="stat-value">{{ number_format($lowStockCount) }}</div>
                <div class="stat-label">کالاهای کم‌موجودی</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card-soft stat-card">
            <div class="stat-icon tone-blue"><i class="bi bi-bookmark-check"></i></div>
            <div>
                <div class="stat-value">{{ number_format($activeReservations) }}</div>
                <div class="stat-label">رزروهای فعال</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card-soft stat-card">
            <div class="stat-icon tone-rose"><i class="bi bi-tags"></i></div>
            <div>
                <div class="stat-value">{{ number_format($categoryCount) }}</div>
                <div class="stat-label">دسته‌بندی‌های فعال</div>
            </div>
        </div>
    </div>
</div>

<div class="card-soft">
    <div class="card-head">شروع کار</div>
    <div class="empty-state">
        <i class="bi bi-rocket-takeoff"></i>
        بخش‌های سامانه به‌تدریج به منوی کناری اضافه می‌شوند.
    </div>
</div>
@endsection