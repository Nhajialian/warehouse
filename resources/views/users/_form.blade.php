{{-- فیلدهای مشترک فرم کاربر؛ هم در create و هم در edit --}}
@php $isMe = $user->exists && $user->is(auth()->user()); @endphp

<div class="row g-3 mb-3">
    <div class="col-md-6">
        <label class="form-label" for="name">{{ __('نام و نام خانوادگی') }}</label>
        <input class="form-control @error('name') is-invalid @enderror" id="name" name="name"
               value="{{ old('name', $user->name) }}" maxlength="100" required autofocus>
        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="email">{{ __('ایمیل') }}</label>
        <input class="form-control mono @error('email') is-invalid @enderror" id="email" name="email" type="email"
               value="{{ old('email', $user->email) }}" maxlength="150" required autocomplete="off">
        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
        <div class="form-text">{{ __('کاربر با همین ایمیل وارد سامانه می‌شود.') }}</div>
    </div>
</div>

{{-- نقش: هر کاربر دقیقاً یک نقش --}}
<div class="mb-3">
    <span class="form-label d-block">{{ __('نقش') }}</span>
    @if ($isMe)
        {{-- فیلد غیرفعال ارسال نمی‌شود؛ نقش فعلی را مخفی می‌فرستیم (سرور هم تغییرش را رد می‌کند) --}}
        <input type="hidden" name="role_id" value="{{ $user->role_id }}">
    @endif
    <div class="role-pick">
        @foreach ($roles as $role)
            @php $ui = $role->ui(); @endphp
            <label @class(['role-opt', 'is-invalid' => $errors->has('role_id')])>
                <input type="radio" name="role_id" value="{{ $role->id }}" @checked((int) old('role_id', $user->role_id) === $role->id) @disabled($isMe)>
                <span class="role-box">
                    <span class="stat-icon {{ $ui['tone'] }}"><i class="bi {{ $ui['icon'] }}"></i></span>
                    <b>{{ __($role->title) }}</b>
                    <small>{{ __($ui['desc']) }}</small>
                </span>
            </label>
        @endforeach
    </div>
    @error('role_id') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
    @if ($isMe)
        <div class="form-text">{{ __('نقش حساب خودتان قابل تغییر نیست.') }}</div>
    @endif
</div>

@unless ($user->exists)
    {{-- رمز اولیه؛ بعداً فقط با «بازنشانی رمز» یا خود کاربر از صفحه «تغییر رمز عبور» عوض می‌شود --}}
    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <label class="form-label" for="password">{{ __('رمز عبور اولیه') }}</label>
            <input class="form-control @error('password') is-invalid @enderror" id="password" name="password" type="password"
                   minlength="8" required autocomplete="new-password">
            @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
            <div class="form-text">{{ __('حداقل ۸ کاراکتر. آن را به خود کاربر بدهید تا بعد از ورود عوضش کند.') }}</div>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="password_confirmation">{{ __('تکرار رمز عبور') }}</label>
            <input class="form-control" id="password_confirmation" name="password_confirmation" type="password"
                   minlength="8" required autocomplete="new-password">
        </div>
    </div>
@endunless

<div class="switch-row">
    <span>
        <b class="d-block">{{ __('حساب فعال') }}</b>
        <small class="text-muted-2">{{ __('کاربر غیرفعال نمی‌تواند وارد شود و اگر وارد باشد، همان لحظه از سامانه خارج می‌شود. سوابقش باقی می‌ماند.') }}</small>
    </span>
    @if ($isMe)
        <input type="hidden" name="is_active" value="1">
        <label class="switch" title="{{ __('حساب خودتان را نمی‌توانید غیرفعال کنید.') }}">
            <input type="checkbox" checked disabled aria-label="{{ __('فعال بودن حساب') }}"><span></span>
        </label>
    @else
        <input type="hidden" name="is_active" value="0">
        <label class="switch">
            <input type="checkbox" id="is_active" name="is_active" value="1" @checked(old('is_active', $user->is_active))
                   aria-label="{{ __('فعال بودن حساب') }}"><span></span>
        </label>
    @endif
</div>
@error('is_active') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror