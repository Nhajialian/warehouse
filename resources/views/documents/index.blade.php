@extends('layouts.app')

@section('title', __('اسناد ورود و خروج'))
@section('page_title', __('اسناد ورود و خروج'))

@use('App\Support\Fa')

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('اسناد ورود و خروج') }}</h1>
        <p>
            @if ($isManager)
                {{ __('روش تأیید اسناد اپراتورها را برای هر نوع عملیات تعیین کنید.') }}
            @else
                {{ __('روش تأیید به نوع سند بستگی دارد. قبل از تحویل کالا، تأیید سند را بررسی کنید.') }}
            @endif
        </p>
    </div>
    @if (Route::has('documents.create'))
        <div class="actions">
            @if ($isManager)
                <a class="btn btn-light" href="{{ route('documents.approval.edit') }}">
                    <i class="bi bi-sliders"></i> {{ __('تنظیمات تأیید') }}
                </a>
            @endif
            <a class="btn btn-light" href="{{ route('documents.create', ['direction' => 'out']) }}">
                <i class="bi bi-box-arrow-up"></i> {{ __('ثبت خروج کالا') }}
            </a>
            <a class="btn btn-primary" href="{{ route('documents.create', ['type' => 'purchase_receipt']) }}">
                <i class="bi bi-box-arrow-in-down"></i> {{ __('ثبت ورود کالا') }}
            </a>
        </div>
    @endif
</div>

@error('reason')
    <div class="alert alert-danger border-0 shadow-sm"><i class="bi bi-exclamation-triangle me-2"></i>{{ $message }}</div>
@enderror

<div class="card-soft">
    <nav class="tabs-line">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('documents.index', array_filter(['tab' => $key, 'search' => $search ?: null])) }}" @class(['active' => $tab === $key])>
                {{ __($label) }} <span class="n">{{ Fa::number($counts[$key]) }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('documents.index') }}" class="filter-bar">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="input-icon flex-grow-1">
            <i class="bi bi-search"></i>
            <input class="form-control" name="search" value="{{ $search }}" placeholder="{{ __('جستجو در شماره سند یا طرف حساب') }}">
        </div>
        @if ($search !== '')
            <a class="btn btn-light" href="{{ route('documents.index', ['tab' => $tab]) }}"><i class="bi bi-x-lg"></i> {{ __('پاک کردن') }}</a>
        @endif
    </form>

    <div class="table-wrap">
        <table class="table table-modern">
            <thead>
                <tr>
                    <th>{{ __('شماره سند') }}</th>
                    <th>{{ __('نوع عملیات') }}</th>
                    <th>{{ __('طرف حساب') }}</th>
                    <th>{{ __('تاریخ') }}</th>
                    <th>{{ __('اقلام') }}</th>
                    <th>{{ __('ثبت‌کننده') }}</th>
                    <th>{{ __('وضعیت') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                 @forelse ($documents as $document)
                    <tr @class(['row-sel' => session('highlight') === $document->id])>
                        <td class="text-nowrap"><a class="mono fw-semibold text-reset text-decoration-none" href="{{ route('documents.show', $document) }}">{{ $document->document_number }}</a></td>
                        <td class="text-nowrap">@include('documents._type', ['type' => $document->type])</td>
                        <td>{{ $document->counterparty ?: '—' }}</td>
                        <td class="text-nowrap">{{ Fa::date($document->document_date) }}</td>
                        <td class="text-nowrap">
                            {{ Fa::number($document->items_count) }}
                            <small class="text-muted-2">({{ __(':n عدد', ['n' => Fa::number($document->items_sum_quantity)]) }})</small>
                        </td>
                        <td class="text-nowrap">{{ $document->source === 'api' ? __('سامانه (API)') : $document->creator->name }}</td>
                        <td class="text-nowrap">@include('documents._status', ['status' => $document->status])</td>
                        <td>
                            <div class="actions justify-content-end flex-nowrap">
                                @if ($isManager && $document->status === 'pending_approval')
                                    <form method="POST" action="{{ route('documents.approve', $document) }}">
                                        @csrf
                                        <button class="btn btn-success-soft btn-sm"><i class="bi bi-check2"></i> {{ __('تأیید') }}</button>
                                    </form>
                                    <button type="button" class="btn btn-danger-soft btn-sm" data-bs-toggle="modal" data-bs-target="#reject-modal"
                                            data-action="{{ route('documents.reject', $document) }}" data-number="{{ $document->document_number }}">
                                        {{ __('رد') }}
                                    </button>
                                @endif
                                <a class="btn btn-light btn-icon" href="{{ route('documents.show', $document) }}" title="{{ __('جزئیات') }}"><i class="bi bi-eye"></i></a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8">
                            <div class="empty-state">
                                <i class="bi bi-inbox"></i>
                                {{ $tab === 'pending' ? __('سندی در انتظار تأیید نیست.') : __('سندی پیدا نشد.') }}
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card-foot">
        <span>
            @if ($documents->total())
                {{ __('نمایش :from تا :to از :total سند', ['from' => Fa::number($documents->firstItem()), 'to' => Fa::number($documents->lastItem()), 'total' => Fa::number($documents->total())]) }}
            @endif
        </span>
        @include('partials.pagination', ['paginator' => $documents])
    </div>
</div>

@if ($isManager)
    @include('documents._reject-modal')
@endif
@endsection