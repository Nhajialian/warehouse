@extends('layouts.app')

@section('title', __('سند :number', ['number' => $document->document_number]))
@section('page_title', __('اسناد ورود و خروج'))

@use('App\Support\Fa')

@php
    $isIn = $document->type->direction === 'in';
    // برچسب طرف حساب بر اساس نوع سند
    $counterpartyLabel = match ($document->type->code) {
        'purchase_receipt' => __('تأمین‌کننده'),
        'transfer_out' => __('انبار مقصد'),
        'offline_sale', 'online_sale' => __('خریدار'),
        'internal_use' => __('واحد مصرف‌کننده'),
        default => __('طرف حساب'),
    };
@endphp

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('سند') }} <span class="mono">{{ $document->document_number }}</span></h1>
        <p class="d-flex align-items-center gap-2 flex-wrap">
            @include('documents._type', ['type' => $document->type])
            · @include('documents._status', ['status' => $document->status])
        </p>
    </div>
    <div class="actions">
        <a class="btn btn-light" href="{{ route('documents.index') }}">
            <i class="bi bi-arrow-right"></i> {{ __('بازگشت به اسناد') }}
        </a>
        @if ($isManager && $document->status === 'pending_approval')
            <button type="button" class="btn btn-danger-soft" data-bs-toggle="modal" data-bs-target="#reject-modal"
                    data-action="{{ route('documents.reject', $document) }}" data-number="{{ $document->document_number }}">
                <i class="bi bi-x-lg"></i> {{ __('رد سند') }}
            </button>
            <form method="POST" action="{{ route('documents.approve', $document) }}">
                @csrf
                <button class="btn btn-primary"><i class="bi bi-check2"></i> {{ __('تأیید و اعمال روی موجودی') }}</button>
            </form>
        @endif
    </div>
</div>

@error('reason')
    <div class="alert alert-danger border-0 shadow-sm"><i class="bi bi-exclamation-triangle me-2"></i>{{ $message }}</div>
@enderror

@if ($document->status === 'pending_approval')
    <div class="note note-warning mb-3">
        <i class="bi bi-hourglass-split"></i>
        <span>{{ __('این سند هنوز روی موجودی اعمال نشده است. موجودی فقط بعد از تأیید مدیر انبار تغییر می‌کند.') }}</span>
    </div>
@endif

<div class="pd-grid">
    {{-- اقلام سند --}}
    <div class="card-soft">
        <div class="card-head">
            <h2>{{ __('اقلام سند') }}</h2>
            <small class="text-muted-2">{{ __(':n کالا', ['n' => Fa::number($document->items->count())]) }}</small>
        </div>
        <div class="table-wrap">
            <table class="table table-modern">
                <thead>
                    <tr>
                        <th>{{ __('کالا') }}</th>
                        <th>{{ __('تعداد') }}</th>
                        @if ($document->items->whereNotNull('unit_price')->isNotEmpty())
                            <th>{{ __('قیمت واحد (ریال)') }}</th>
                        @endif
                        <th>
                            @if ($document->status === 'approved')
                                {{ __('موجودی بعد از سند') }}
                            @else
                                {{ __('موجودی فعلی') }}
                            @endif
                        </th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($document->items as $item)
                        @php $product = $item->product; $image = $product->images->first(); @endphp
                        <tr>
                            <td>
                                <a class="cell-product text-reset text-decoration-none" href="{{ route('products.show', $product) }}">
                                    @if ($image)
                                        <span class="thumb img"><img src="{{ $image->url }}" alt="" loading="lazy"></span>
                                    @else
                                        <span class="thumb empty"><i class="bi bi-box-seam"></i></span>
                                    @endif
                                    <span>
                                        <b>{{ $product->name }}</b>
                                        <small class="mono">{{ $product->sku }}</small>
                                    </span>
                                </a>
                            </td>
                            <td class="text-nowrap">
                                <b @class(['text-success' => $isIn, 'text-danger' => ! $isIn]) dir="ltr">{{ $isIn ? '+' : '−' }}{{ Fa::number($item->quantity) }}</b>
                                <small class="text-muted-2">{{ $product->unit->name }}</small>
                            </td>
                            @if ($document->items->whereNotNull('unit_price')->isNotEmpty())
                                <td class="text-nowrap">{{ $item->unit_price !== null ? Fa::number($item->unit_price) : '—' }}</td>
                            @endif
                            <td class="text-nowrap">
                                @if ($document->status === 'approved')
                                    {{ isset($after[$product->id]) ? Fa::number($after[$product->id]) : '—' }}
                                @else
                                    {{ Fa::number($product->physical_stock) }}
                                    <small class="text-muted-2">({{ __('قابل فروش :n', ['n' => Fa::number($product->available_stock)]) }})</small>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- اطلاعات سند --}}
    <div class="d-flex flex-column gap-3">
        <div class="card-soft">
            <div class="card-head"><h2>{{ __('اطلاعات سند') }}</h2></div>
            <div class="card-body-pad pt-2 pb-2">
                <div class="kv"><span>{{ __('تاریخ سند') }}</span><b>{{ Fa::date($document->document_date) }}</b></div>
                <div class="kv"><span>{{ $counterpartyLabel }}</span><b>{{ $document->counterparty ?: '—' }}</b></div>
                <div class="kv"><span>{{ __('منبع') }}</span><b>{{ $document->source === 'api' ? __('سامانه متصل (API)') : __('ثبت کاربر انبار') }}</b></div>
                <div class="kv"><span>{{ __('ثبت‌کننده') }}</span><b>{{ $document->source === 'api' ? __('سامانه (API)') : $document->creator->name }}</b></div>
                <div class="kv"><span>{{ __('زمان ثبت') }}</span><b>{{ Fa::when($document->created_at) }}</b></div>
                @if ($document->status === 'approved')
                    <div class="kv">
                        <span>{{ __('روش تأیید') }}</span>
                        <b>{{ match ($document->approval_mode) {
                            \App\Models\InventoryTransaction::APPROVAL_AUTOMATIC => __('تأیید خودکار'),
                            \App\Models\InventoryTransaction::APPROVAL_MANUAL => __('تأیید دستی مدیر'),
                            default => __('ثبت نشده'),
                        } }}</b>
                    </div>
                @endif
                @if ($document->approver)
                    @if ($document->approval_mode === \App\Models\InventoryTransaction::APPROVAL_AUTOMATIC)
                        @if ($document->source === 'manual')
                            <p class="small text-muted-2 my-1">{{ __('در تأیید خودکار، سامانه نام ثبت‌کننده را برای پیگیری نگه می‌دارد. این سند به بررسی جداگانهٔ مدیر نیاز نداشت.') }}</p>
                        @endif
                    @else
                        <div class="kv">
                            <span>{{ $document->status === 'rejected' ? __('ردکننده') : ($document->approval_mode ? __('تأییدکننده') : __('حساب ثبت‌شده برای تأیید')) }}</span>
                            <b>{{ $document->approver->name }}</b>
                        </div>
                    @endif
                    <div class="kv"><span>{{ $document->status === 'rejected' ? __('زمان رد') : __('زمان تأیید') }}</span><b>{{ Fa::when($document->approved_at) }}</b></div>
                @endif
            </div>
        </div>

        @if ($document->notes)
            <div class="card-soft">
                <div class="card-head"><h2>{{ __('توضیحات') }}</h2></div>
                <div class="card-body-pad pd-desc">{!! nl2br(e($document->notes)) !!}</div>
            </div>
        @endif
    </div>
</div>

@if ($isManager && $document->status === 'pending_approval')
    @include('documents._reject-modal')
@endif
@endsection
