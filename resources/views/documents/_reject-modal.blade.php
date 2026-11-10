{{-- پنجره رد سند؛ دکمه‌های «رد» آدرس فرم و شماره سند را با data-* به آن می‌دهند --}}
<div class="modal fade" id="reject-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content border-0" id="reject-form">
            @csrf
            <div class="modal-header border-0">
                <h5 class="modal-title">{{ __('رد سند') }} <span class="mono" id="reject-number"></span></h5>
                <button type="button" class="btn-close ms-0 me-auto" data-bs-dismiss="modal"
                    aria-label="{{ __('بستن') }}"></button>
            </div>
            <div class="modal-body pt-0">
                <p class="text-muted-2 small">
                    {{ __('با رد سند موجودی تغییر نمی‌کند. علت رد برای ثبت‌کننده نمایش داده می‌شود.') }}</p>
                <label class="form-label" for="reject-reason">{{ __('علت رد') }}</label>
                <textarea class="form-control" id="reject-reason" name="reason" rows="3" maxlength="500" required
                    placeholder="{{ __('مثلاً: تعداد با فاکتور خرید نمی‌خواند') }}"></textarea>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('انصراف') }}</button>
                <button class="btn btn-danger"><i class="bi bi-x-lg"></i> {{ __('رد سند') }}</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
    <script>
        document.getElementById('reject-modal').addEventListener('show.bs.modal', function(e) {
            var button = e.relatedTarget;
            document.getElementById('reject-form').action = button.dataset.action;
            document.getElementById('reject-number').textContent = button.dataset.number;
            document.getElementById('reject-reason').value = '';
        });
        document.getElementById('reject-modal').addEventListener('shown.bs.modal', function() {
            document.getElementById('reject-reason').focus();
        });
    </script>
@endpush
