{{-- فیلدهای مشترک فرم سامانه متصل؛ هم در create و هم در edit --}}
<div class="mb-3">
    <label class="form-label" for="name">{{ __('نام سامانه') }}</label>
    <input class="form-control mono @error('name') is-invalid @enderror" id="name" name="name" dir="ltr"
           value="{{ old('name', $client->name) }}" maxlength="100" required autofocus placeholder="online-store">
    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    <div class="form-text">{{ __('نام کوتاه لاتین (حروف کوچک، عدد و خط تیره)؛ در لاگ‌ها با همین نام دیده می‌شود.') }}</div>
</div>

<div class="ac-section">
    <div class="ac-title"><i class="bi bi-box-arrow-right"></i> {{ __('ارسال تغییرات به این سامانه (وب‌هوک) — اختیاری') }}</div>
    <p class="small text-muted-2">{{ __('هر وقت اطلاعات، قیمت یا موجودی قابل فروش کالایی عوض شود، انبار آن را به این آدرس می‌فرستد. این آدرس و توکن را صاحب سامانه مقابل می‌دهد.') }}</p>

    <div class="mb-3">
        <label class="form-label" for="webhook_url">{{ __('آدرس وب‌هوک') }}</label>
        <input class="form-control mono @error('webhook_url') is-invalid @enderror" id="webhook_url" name="webhook_url" dir="ltr"
               value="{{ old('webhook_url', $client->webhook_url) }}" maxlength="500" placeholder="https://example.ir/api/warehouse/events">
        @error('webhook_url') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="mb-3">
        <label class="form-label" for="webhook_token">{{ __('توکن سامانه مقابل') }}</label>
        <input class="form-control mono @error('webhook_token') is-invalid @enderror" id="webhook_token" name="webhook_token" dir="ltr"
               type="password" maxlength="500" autocomplete="off"
               placeholder="{{ $client->webhook_token ? __('تنظیم شده — برای تغییر، توکن تازه را بنویسید') : '' }}">
        @error('webhook_token') <div class="invalid-feedback">{{ $message }}</div> @enderror
        <div class="form-text">{{ __('رمزنگاری‌شده ذخیره می‌شود و دیگر نمایش داده نمی‌شود. اگر خالی بماند، توکن فعلی حفظ می‌شود.') }}</div>
    </div>

    @if ($client->exists && $client->webhook_url)
        <div class="form-check mb-3">
            <input type="hidden" name="clear_webhook" value="0">
            <input class="form-check-input" type="checkbox" id="clear_webhook" name="clear_webhook" value="1" @checked(old('clear_webhook'))>
            <label class="form-check-label" for="clear_webhook">{{ __('حذف وب‌هوک (دیگر تغییرات برای این سامانه ارسال نشود)') }}</label>
        </div>
    @endif
</div>

<div class="switch-row">
    <span>
        <b class="d-block">{{ __('دسترسی فعال') }}</b>
        <small class="text-muted-2">{{ __('اگر خاموش شود، درخواست‌های این سامانه با خطای ۴۰۳ رد می‌شوند؛ توکن عوض نمی‌شود.') }}</small>
    </span>
    <input type="hidden" name="is_active" value="0">
    <label class="switch">
        <input type="checkbox" id="is_active" name="is_active" value="1" @checked(old('is_active', $client->is_active))
               aria-label="{{ __('فعال بودن دسترسی') }}"><span></span>
    </label>
</div>