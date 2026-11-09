@use('App\Support\Fa')

{{-- کارت پیش‌نمایش دسته: نام و توضیح همزمان با تایپ عوض می‌شوند و تصویر کالاها آرام جابه‌جا می‌شوند --}}
<aside class="store-preview" aria-label="{{ __('پیش‌نمایش دسته') }}">
    <div class="sp-label"><i class="bi bi-eye"></i> {{ __('پیش‌نمایش دسته') }}</div>

    <div class="sp-card" id="sp-card">
        <div class="sp-stage" id="sp-stage">
            @forelse ($preview['images'] as $image)
                <img src="{{ $image['url'] }}" alt="{{ $image['name'] }}" @class(['on' => $loop->first])>
            @empty
                <div class="sp-empty">
                    <span class="ph"></span><span class="ph"></span><span class="ph"></span>
                    <small>{{ __('کالاهای این دسته اینجا دیده می‌شوند') }}</small>
                </div>
            @endforelse
        </div>

        <div class="sp-body">
            <div class="sp-title">
                <b id="sp-name">{{ $category->name ?: __('نام دسته') }}</b>
                <span class="badge-soft badge-muted-soft" id="sp-hidden"
                    @if ($category->is_active) hidden @endif>{{ __('غیرفعال') }}</span>
            </div>
            <p id="sp-desc">{{ $category->description ?: __('توضیح کوتاه دسته اینجا می‌آید.') }}</p>
            <div class="sp-meta">
                @if ($preview['active'])
                    <span>{{ __(':count کالا', ['count' => Fa::number($preview['active'])]) }}</span>
                    <span class="dot-sep"></span>
                    <span>{{ __(':count موجود', ['count' => Fa::number($preview['available'])]) }}</span>
                @else
                    <span>{{ __('هنوز کالایی ندارد') }}</span>
                @endif
            </div>
        </div>
    </div>
</aside>

@push('scripts')
    <script>
        (function() {
            const nameInput = document.getElementById('name');
            const descInput = document.getElementById('description');
            const activeInput = document.getElementById('is_active');
            const spName = document.getElementById('sp-name');
            const spDesc = document.getElementById('sp-desc');
            const spCard = document.getElementById('sp-card');
            const spHidden = document.getElementById('sp-hidden');
            const emptyName = @json(__('نام دسته'));
            const emptyDesc = @json(__('توضیح کوتاه دسته اینجا می‌آید.'));

            // نام، توضیح و وضعیت فرم را همان لحظه در کارت نشان می‌دهد
            function sync() {
                spName.textContent = nameInput.value.trim() || emptyName;
                spName.classList.toggle('ph-text', !nameInput.value.trim());
                spDesc.textContent = descInput.value.trim() || emptyDesc;
                spDesc.classList.toggle('ph-text', !descInput.value.trim());
                spCard.classList.toggle('off', !activeInput.checked);
                spHidden.hidden = activeInput.checked;
            }
            [nameInput, descInput].forEach(el => el.addEventListener('input', sync));
            activeInput.addEventListener('change', sync);
            sync();

            // تصویرها هر چند ثانیه آرام جای هم را می‌گیرند (اگر کاربر حرکت را خاموش نکرده باشد)
            const images = document.querySelectorAll('#sp-stage img');
            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            if (images.length > 1 && !reduceMotion) {
                let current = 0;
                setInterval(() => {
                    images[current].classList.remove('on');
                    current = (current + 1) % images.length;
                    images[current].classList.add('on');
                }, 2600);
            }
        })();
    </script>
@endpush
