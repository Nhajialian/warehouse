{{-- فرم مشترک ایجاد و ویرایش کالا --}}
@use('App\Support\Fa')
@use('App\Http\Requests\ProductRequest')

@php
    $isEdit = $product->exists;
    // ردیف‌های مشخصات: بعد از خطای اعتبارسنجی همان چیزی که کاربر نوشته بود، وگرنه مشخصات ذخیره‌شده
    $specRows = old('specs', $product->specifications?->map(fn ($s) => ['name' => $s->name, 'value' => $s->value])->all() ?? []);
    $removed = array_map('intval', old('remove_images', []));
    $mainImage = (int) old('main_image', $product->images?->first()?->id);
@endphp

@if ($errors->any())
    <div class="note note-danger mb-3">
        <i class="bi bi-exclamation-circle"></i>
        <span>{{ __('چند مورد نیاز به اصلاح دارد؛ فیلدهای قرمز را ببینید.') }}
            @if ($errors->has('images') || $errors->has('images.*'))
                {{ __('اگر تصویری انتخاب کرده بودید، دوباره انتخابش کنید.') }}
            @endif
        </span>
    </div>
@endif

<div class="pf-grid">
    {{-- ستون اصلی --}}
    <div class="d-flex flex-column gap-3">
        {{-- اطلاعات پایه --}}
        <div class="card-soft">
            <div class="card-head"><h2>{{ __('اطلاعات پایه') }}</h2></div>
            <div class="card-body-pad">
                <div class="mb-3">
                    <label class="form-label" for="name">{{ __('نام کالا') }}</label>
                    <input class="form-control @error('name') is-invalid @enderror" id="name" name="name"
                           value="{{ old('name', $product->name) }}" maxlength="255" required>
                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="sku">{{ __('کد کالا (SKU)') }}</label>
                        @if ($isEdit)
                            {{-- کد بعد از ثبت ثابت است؛ چون نام ندارد، همراه فرم ارسال نمی‌شود --}}
                            <input class="form-control mono" id="sku" value="{{ $product->sku }}" dir="ltr" readonly>
                            <div class="form-text">{{ __('کد کالا بعد از ثبت عوض نمی‌شود؛ سامانه‌های متصل کالا را با همین کد می‌شناسند.') }}</div>
                        @else
                            <input class="form-control mono @error('sku') is-invalid @enderror" id="sku" name="sku"
                                   value="{{ old('sku') }}" dir="ltr" maxlength="64" placeholder="DSH-012" required>
                            @error('sku') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            <div class="form-text">{{ __('یکتا؛ فقط حروف انگلیسی، عدد و خط تیره. بعد از ثبت قابل تغییر نیست.') }}</div>
                        @endif
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="brand">{{ __('برند') }} <span class="text-muted-2 small">({{ __('اختیاری') }})</span></label>
                        <input class="form-control @error('brand') is-invalid @enderror" id="brand" name="brand"
                               value="{{ old('brand', $product->brand) }}" maxlength="100">
                        @error('brand') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="category_id">{{ __('دسته‌بندی') }}</label>
                        <select class="form-select @error('category_id') is-invalid @enderror" id="category_id" name="category_id" required>
                            <option value="">{{ __('انتخاب کنید') }}</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected((int) old('category_id', $product->category_id) === $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                        @error('category_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="unit_id">{{ __('واحد شمارش') }}</label>
                        <select class="form-select @error('unit_id') is-invalid @enderror" id="unit_id" name="unit_id" required>
                            @foreach ($units as $unit)
                                <option value="{{ $unit->id }}" @selected((int) old('unit_id', $product->unit_id) === $unit->id)>{{ $unit->name }}</option>
                            @endforeach
                        </select>
                        @error('unit_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="short_description">{{ __('توضیح کوتاه') }} <span class="text-muted-2 small">({{ __('اختیاری') }})</span></label>
                    <input class="form-control @error('short_description') is-invalid @enderror" id="short_description" name="short_description"
                           value="{{ old('short_description', $product->short_description) }}" maxlength="255">
                    @error('short_description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div>
                    <label class="form-label" for="description">{{ __('توضیحات کامل') }} <span class="text-muted-2 small">({{ __('اختیاری') }})</span></label>
                    <textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description"
                              rows="6" maxlength="5000">{{ old('description', $product->description) }}</textarea>
                    @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>
        </div>

        {{-- تصاویر --}}
        <div class="card-soft">
            <div class="card-head">
                <h2>{{ __('تصاویر') }}</h2>
                <small class="text-muted-2">{{ __('تصویر اصلی در فهرست‌ها و سامانه‌های متصل نمایش داده می‌شود') }}</small>
            </div>
            <div class="card-body-pad">
                <label class="dropzone @error('images') is-invalid @enderror @error('images.*') is-invalid @enderror" id="dropzone">
                    <input type="file" name="images[]" id="images" multiple accept="image/jpeg,image/png,image/webp">
                    <i class="bi bi-cloud-arrow-up"></i>
                    <span>{{ __('تصویر را اینجا رها کنید یا') }} <b>{{ __('انتخاب فایل') }}</b></span>
                    <small>{{ __('JPG، PNG یا WEBP؛ هر تصویر حداکثر ۲ مگابایت؛ هر کالا حداکثر :max تصویر', ['max' => Fa::number(ProductRequest::MAX_IMAGES)]) }}</small>
                </label>
                @error('images') <div class="text-danger small mt-2">{{ $message }}</div> @enderror
                @foreach ($errors->get('images.*') as $messages)
                    <div class="text-danger small mt-2">{{ $messages[0] }}</div>
                @endforeach

                <div class="img-grid" id="img-grid">
                    {{-- تصاویر ذخیره‌شده --}}
                    @foreach ($product->images ?? [] as $image)
                        <div @class(['img-tile', 'removing' => in_array($image->id, $removed)])>
                            <img src="{{ $image->url }}" alt="">
                            <label class="img-main" title="{{ __('تصویر اصلی') }}">
                                <input type="radio" name="main_image" value="{{ $image->id }}" @checked($mainImage === $image->id)>
                                <span>{{ __('اصلی') }}</span>
                            </label>
                            <label class="img-del" title="{{ __('حذف این تصویر') }}">
                                <input type="checkbox" name="remove_images[]" value="{{ $image->id }}" @checked(in_array($image->id, $removed))>
                                <i class="bi bi-trash3"></i>
                            </label>
                        </div>
                    @endforeach
                    {{-- پیش‌نمایش تصاویر تازه اینجا با جاوااسکریپت اضافه می‌شود --}}
                </div>
                @if ($isEdit && $product->images->isNotEmpty())
                    <div class="form-text">{{ __('برای حذف روی سطل زباله بزنید؛ حذف بعد از «ذخیره تغییرات» انجام می‌شود.') }}</div>
                @endif
            </div>
        </div>

        {{-- مشخصات فنی --}}
        <div class="card-soft">
            <div class="card-head">
                <h2>{{ __('مشخصات فنی') }}</h2>
                <button type="button" class="btn btn-light btn-sm" id="spec-add"><i class="bi bi-plus-lg"></i> {{ __('افزودن ویژگی') }}</button>
            </div>
            <div class="card-body-pad">
                <div id="spec-list" class="d-flex flex-column gap-2">
                    @foreach ($specRows as $i => $row)
                        <div class="spec-row">
                            <div>
                                <input class="form-control @error("specs.$i.name") is-invalid @enderror" name="specs[{{ $i }}][name]"
                                       value="{{ $row['name'] ?? '' }}" placeholder="{{ __('نام ویژگی، مثل حجم') }}" maxlength="100">
                                @error("specs.$i.name") <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div>
                                <input class="form-control @error("specs.$i.value") is-invalid @enderror" name="specs[{{ $i }}][value]"
                                       value="{{ $row['value'] ?? '' }}" placeholder="{{ __('مقدار، مثل ۷۵۰ میلی‌لیتر') }}" maxlength="255">
                                @error("specs.$i.value") <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <button type="button" class="btn btn-light btn-icon spec-del" title="{{ __('حذف ویژگی') }}"><i class="bi bi-trash3"></i></button>
                        </div>
                    @endforeach
                </div>
                <div class="form-text mt-2" id="spec-empty" @if (count($specRows)) hidden @endif>{{ __('هنوز ویژگی‌ای اضافه نشده.') }}</div>
                <div class="form-text">{{ __('نام هر ویژگی در یک کالا فقط یک‌بار می‌آید.') }}</div>
            </div>
        </div>
    </div>

    {{-- ستون کناری --}}
    <div class="d-flex flex-column gap-3">
        {{-- قیمت و تخفیف --}}
        <div class="card-soft">
            <div class="card-head"><h2>{{ __('قیمت و تخفیف') }}</h2></div>
            <div class="card-body-pad">
                <div class="mb-3">
                    <label class="form-label" for="price">{{ __('قیمت') }}</label>
                    <div class="input-group has-validation">
                        <input class="form-control @error('price') is-invalid @enderror" id="price" name="price" inputmode="numeric" dir="ltr"
                               value="{{ old('price', $product->exists ? number_format((int) $product->price) : '') }}" required>
                        <span class="input-group-text">{{ __('ریال') }}</span>
                        @error('price') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
                <div>
                    <label class="form-label" for="discount_percent">{{ __('درصد تخفیف') }}</label>
                    <div class="input-group has-validation">
                        <input class="form-control @error('discount_percent') is-invalid @enderror" id="discount_percent" name="discount_percent"
                               inputmode="numeric" dir="ltr" value="{{ old('discount_percent', $product->discount_percent ?? 0) }}">
                        <span class="input-group-text">٪</span>
                        @error('discount_percent') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="form-text">{{ __('بین ۰ تا ۹۹؛ صفر یعنی بدون تخفیف.') }}</div>
                </div>
            </div>
            <div class="pd-final">
                <span>{{ __('قیمت نهایی فروش') }}</span>
                <b><span id="final-price">—</span> <small>{{ __('ریال') }}</small></b>
            </div>
        </div>

        {{-- موجودی --}}
        <div class="card-soft">
            <div class="card-head">
                <h2>{{ __('موجودی') }}</h2>
                <span class="badge-soft badge-muted-soft">{{ __('فقط خواندنی') }}</span>
            </div>
            <div class="card-body-pad">
                @if ($isEdit)
                    <div class="kv"><span>{{ __('موجودی فیزیکی') }}</span><b>{{ Fa::number($product->physical_stock) }}</b></div>
                    <div class="kv"><span>{{ __('رزروشده برای سفارش‌ها') }}</span><b class="text-info">{{ Fa::number($product->reserved_stock) }}</b></div>
                    <div class="kv mb-3"><span>{{ __('قابل فروش') }}</span><b class="text-success">{{ Fa::number($product->available_stock) }}</b></div>
                @endif
                <label class="form-label" for="min_stock">{{ __('حداقل موجودی (هشدار)') }}</label>
                <input class="form-control @error('min_stock') is-invalid @enderror" id="min_stock" name="min_stock" inputmode="numeric" dir="ltr"
                       value="{{ old('min_stock', $product->min_stock) }}" required>
                @error('min_stock') <div class="invalid-feedback">{{ $message }}</div> @enderror
                <div class="note note-info mt-3">
                    <i class="bi bi-info-circle"></i>
                    <span>{{ __('موجودی اینجا دستی عوض نمی‌شود. هر تغییر فقط با «سند ورود یا خروج» انجام می‌شود تا تاریخچه گردش کامل بماند.') }}</span>
                </div>
            </div>
        </div>

        {{-- وضعیت --}}
        <div class="card-soft">
            <div class="card-body-pad">
                <div class="switch-row border-0 p-0">
                    <span>
                        <b class="d-block">{{ __('کالا فعال است') }}</b>
                        <small class="text-muted-2">{{ __('کالای غیرفعال برای فروش نمایش داده نمی‌شود.') }}</small>
                    </span>
                    <input type="hidden" name="is_active" value="0">
                    <label class="switch">
                        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product->is_active)) aria-label="{{ __('فعال بودن کالا') }}">
                        <span></span>
                    </label>
                </div>
                @error('is_active')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
            </div>
        </div>

        <div class="note note-info">
            <i class="bi bi-arrow-repeat"></i>
            <span>{{ __('پس از ذخیره، تغییر نام، قیمت، تخفیف، تصویر یا وضعیت به‌صورت خودکار برای سامانه‌های متصل ارسال می‌شود.') }}</span>
        </div>
    </div>
</div>

{{-- قالب یک ردیف خالی مشخصات؛ با دکمه «افزودن ویژگی» کپی می‌شود --}}
<template id="spec-template">
    <div class="spec-row">
        <div><input class="form-control" data-name="name" placeholder="{{ __('نام ویژگی، مثل حجم') }}" maxlength="100"></div>
        <div><input class="form-control" data-name="value" placeholder="{{ __('مقدار، مثل ۷۵۰ میلی‌لیتر') }}" maxlength="255"></div>
        <button type="button" class="btn btn-light btn-icon spec-del" title="{{ __('حذف ویژگی') }}"><i class="bi bi-trash3"></i></button>
    </div>
</template>

@push('scripts')
<script>
(function () {
    // ---------- قیمت: جداکننده هزارگان هنگام تایپ و محاسبه قیمت نهایی ----------
    var price = document.getElementById('price');
    var discount = document.getElementById('discount_percent');
    var finalPrice = document.getElementById('final-price');
    var toLatin = function (s) {
        return String(s).replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); })
                        .replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); })
                        .replace(/[^0-9]/g, '');
    };
    function updateFinal() {
        var p = parseInt(toLatin(price.value) || '0', 10);
        var d = Math.min(99, parseInt(toLatin(discount.value) || '0', 10));
        finalPrice.textContent = p ? Math.round(p * (100 - d) / 100).toLocaleString('fa-IR') : '—';
    }
    price.addEventListener('input', function () {
        var digits = toLatin(price.value);
        price.value = digits ? parseInt(digits, 10).toLocaleString('en-US') : '';
        updateFinal();
    });
    discount.addEventListener('input', updateFinal);
    updateFinal();

    // ---------- مشخصات فنی: افزودن و حذف ردیف ----------
    var list = document.getElementById('spec-list');
    var empty = document.getElementById('spec-empty');
    var next = list.children.length;   // شماره ردیف بعدی (برای نام specs[n][...])
    function refreshEmpty() { empty.hidden = list.children.length > 0; }
    document.getElementById('spec-add').addEventListener('click', function () {
        var row = document.getElementById('spec-template').content.firstElementChild.cloneNode(true);
        row.querySelectorAll('input').forEach(function (input) {
            input.name = 'specs[' + next + '][' + input.dataset.name + ']';
        });
        next++;
        list.appendChild(row);
        row.querySelector('input').focus();
        refreshEmpty();
    });
    list.addEventListener('click', function (e) {
        var del = e.target.closest('.spec-del');
        if (del) { del.closest('.spec-row').remove(); refreshEmpty(); }
    });

    // ---------- تصاویر: علامت حذف و پیش‌نمایش تصاویر تازه ----------
    var grid = document.getElementById('img-grid');
    grid.addEventListener('change', function (e) {
        if (e.target.name === 'remove_images[]') {
            e.target.closest('.img-tile').classList.toggle('removing', e.target.checked);
        }
    });

    var input = document.getElementById('images');
    var zone = document.getElementById('dropzone');
    var picked = new DataTransfer();   // همه فایل‌های انتخاب‌شده، حتی اگر چند بار انتخاب شوند

    function renderNew() {
        grid.querySelectorAll('.img-tile.is-new').forEach(function (tile) { tile.remove(); });
        Array.from(picked.files).forEach(function (file, i) {
            var tile = document.createElement('div');
            tile.className = 'img-tile is-new';
            tile.innerHTML = '<img alt=""><span class="img-new">{{ __('تازه') }}</span>' +
                '<button type="button" class="img-del" title="{{ __('برداشتن') }}"><i class="bi bi-x-lg"></i></button>';
            tile.querySelector('img').src = URL.createObjectURL(file);
            tile.querySelector('button').addEventListener('click', function () {
                var keep = new DataTransfer();
                Array.from(picked.files).forEach(function (f, j) { if (j !== i) keep.items.add(f); });
                picked = keep;
                input.files = picked.files;
                renderNew();
            });
            grid.appendChild(tile);
        });
    }
    function addFiles(files) {
        Array.from(files).forEach(function (file) {
            if (file.type.indexOf('image/') === 0) picked.items.add(file);
        });
        input.files = picked.files;
        renderNew();
    }
    input.addEventListener('change', function () { addFiles(input.files); });
    ['dragenter', 'dragover'].forEach(function (type) {
        zone.addEventListener(type, function (e) { e.preventDefault(); zone.classList.add('over'); });
    });
    ['dragleave', 'drop'].forEach(function (type) {
        zone.addEventListener(type, function () { zone.classList.remove('over'); });
    });
    zone.addEventListener('drop', function (e) { e.preventDefault(); addFiles(e.dataTransfer.files); });
})();
</script>
@endpush