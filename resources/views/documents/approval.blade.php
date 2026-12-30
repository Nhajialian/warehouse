@extends('layouts.app')

@section('title', __('تنظیمات تأیید اسناد'))
@section('page_title', __('اسناد ورود و خروج'))

@push('styles')
<style>
    .approval-grid { display:grid; grid-template-columns:minmax(0, 1.8fr) minmax(265px, 1fr); align-items:start; gap:1.15rem; }
    .approval-row { display:flex; align-items:center; gap:.8rem; cursor:pointer; padding:.86rem 1.2rem; }
    .approval-row + .approval-row { border-top:1px solid var(--c-border-soft); }
    .approval-row:hover { background:var(--c-bg); }
    .approval-row .bi:first-child { width:2.1rem; height:2.1rem; flex-shrink:0; display:grid; place-items:center; border-radius:.72rem; font-size:1.05rem; }
    .approval-name { flex:1; font-weight:600; }
    .approval-row input { width:1.25rem; height:1.25rem; accent-color:var(--c-success); cursor:pointer; flex-shrink:0; }
    .approval-row input:checked ~ .manual-label, .approval-row input[type=checkbox]:not(:checked) ~ .auto-label { display:none; }
    .approval-row .badge-soft { order:1; min-width:6.4rem; justify-content:center; }
    .approval-row input[type=checkbox] { order:2; }
    .approval-row input:focus-visible { outline:2px solid var(--c-primary); outline-offset:3px; }
    .approval-foot { padding:.95rem 1.2rem; border-top:1px solid var(--c-border-soft); }
    .approval-help p { color:var(--c-muted); margin:.18rem 0 1rem; line-height:1.95; }
    .approval-help p:last-child { margin-bottom:0; }
    @media(max-width:850px) { .approval-grid { grid-template-columns:1fr; } }
    @media(max-width:540px) {
        .approval-row { gap:.45rem; padding:.85rem; }
        .approval-row .bi:first-child { display:none; }
        .approval-row .badge-soft { font-size:.7rem; min-width:5rem; }
        .approval-name { font-size:.83rem; }
    }
</style>
@endpush

@section('content')
<div class="page-header">
    <div>
        <h1>{{ __('تأیید خودکار اسناد') }}</h1>
        <p>{{ __('تیک هر نوع سند را بزنید تا با ثبت آن توسط اپراتور، موجودی بلافاصله به‌روز شود.') }}</p>
    </div>
    <a class="btn btn-light" href="{{ route('documents.index') }}"><i class="bi bi-arrow-right"></i> {{ __('بازگشت به اسناد') }}</a>
</div>

@if ($errors->any())
    <div class="note note-danger mb-3" role="alert">{{ $errors->first() }}</div>
@endif

<div class="approval-grid">
    <form method="POST" action="{{ route('documents.approval.update') }}" class="card-soft" id="approval-form">
        @csrf
        @method('PUT')
        <input type="hidden" name="snapshot" value="{{ $snapshot }}">
        <div class="card-head">
            <h2>{{ __('اسناد اپراتورها') }}</h2>
            <span class="text-muted-2 small">{{ __('روش تأیید') }}</span>
        </div>
        @php
            $icons = [
                'purchase_receipt' => 'box-arrow-in-down', 'offline_sale' => 'shop',
                'internal_use' => 'box-seam', 'damage' => 'exclamation-triangle',
                'transfer_out' => 'truck', 'adjustment_increase' => 'plus-circle',
                'adjustment_decrease' => 'dash-circle',
            ];
        @endphp
        @forelse ($types as $type)
            <label class="approval-row">
                <i class="bi bi-{{ $icons[$type->code] }} {{ $type->direction === 'in' ? 'badge-success-soft' : 'badge-primary-soft' }}" aria-hidden="true"></i>
                <span class="approval-name">{{ __($type->name) }}</span>
                <input type="hidden" name="automatic[{{ $type->code }}]" value="0">
                <input type="checkbox" name="automatic[{{ $type->code }}]" value="1"
                       aria-label="{{ __('تأیید خودکار :name', ['name' => $type->name]) }}" @checked(! $type->requires_approval)>
                <span class="badge-soft badge-success-soft auto-label">{{ __('خودکار') }}</span>
                <span class="badge-soft badge-warning-soft manual-label">{{ __('تأیید مدیر') }}</span>
            </label>
        @empty
            <p class="card-body-pad">{{ __('نوع سند فعالی برای تنظیم وجود ندارد.') }}</p>
        @endforelse
        @if ($types->isNotEmpty())
            <div class="actions approval-foot">
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> {{ __('ذخیره تنظیمات') }}</button>
                <button type="reset" class="btn btn-light">{{ __('لغو تغییرات') }}</button>
            </div>
        @endif
    </form>

    <aside class="d-flex flex-column gap-3">
        <div class="card-soft approval-help">
            <div class="card-head"><h2>{{ __('اثر این تنظیمات') }}</h2></div>
            <div class="card-body-pad">
                <strong>{{ __('پس از ذخیره') }}</strong>
                <p>{{ __('این انتخاب برای اسناد جدید همهٔ اپراتورها در پنل و برنامهٔ همراه است. وضعیت اسناد قبلی، حتی اسناد در انتظار، تغییر نمی‌کند.') }}</p>
                <strong>{{ __('با برداشتن تیک') }}</strong>
                <p>{{ __('سند جدید تا تأیید مدیر روی موجودی اثر ندارد. سند در انتظار، کالا را رزرو نمی‌کند.') }}</p>
                <strong>{{ __('موارد مستقل') }}</strong>
                <p>{{ __('اسناد مدیر انبار هنگام ثبت تأیید می‌شوند. فروش اینترنتی با نهایی‌سازی رزرو پس از پرداخت ثبت می‌شود.') }}</p>
            </div>
        </div>
        <div class="note note-warning">
            <i class="bi bi-exclamation-triangle"></i>
            <span>{{ __('در فروش حضوری، کالا را فقط پس از تأیید سند تحویل دهید. در هر دو حالت، خروج از موجودی رزروشده مجاز نیست.') }}</span>
        </div>
    </aside>
</div>
@endsection
