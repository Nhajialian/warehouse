{{-- فیلدهای مشترک فرم دسته؛ هم در create و هم در edit استفاده می‌شود --}}
<div class="mb-3">
    <label class="form-label" for="name">{{ __('نام دسته') }}</label>
    <input class="form-control @error('name') is-invalid @enderror" id="name" name="name"
           value="{{ old('name', $category->name) }}" maxlength="100" required autofocus>
    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>

<div class="mb-3">
    <label class="form-label" for="description">
        {{ __('توضیح') }} <span class="text-muted-2 small">({{ __('اختیاری') }})</span>
    </label>
    <textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description"
              rows="3" maxlength="500">{{ old('description', $category->description) }}</textarea>
    @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
    <div class="form-text">{{ __('توضیح کوتاهی درباره کالاهای این دسته.') }}</div>
</div>

<div class="switch-row">
    <span>
        <b class="d-block">{{ __('فعال') }}</b>
        <small class="text-muted-2">{{ __('اگر غیرفعال شود، کالاهای این دسته هم غیرفعال می‌شوند و ورود کالا و فروش حضوری برایشان ثبت نمی‌شود. با فعال شدن دوباره دسته برمی‌گردند.') }}</small>
    </span>
    {{-- وقتی کلید خاموش است مرورگر چیزی نمی‌فرستد؛ این فیلد مخفی مقدار ۰ را می‌فرستد --}}
    <input type="hidden" name="is_active" value="0">
    <label class="switch">
        <input type="checkbox" id="is_active" name="is_active" value="1" @checked(old('is_active', $category->is_active))
               aria-label="{{ __('فعال بودن دسته') }}">
        <span></span>
    </label>
</div>