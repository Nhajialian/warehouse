{{-- نوع عملیات با نشانه ورود یا خروج --}}
<span class="doc-type">
    @if ($type->direction === 'in')
        <i class="bi bi-box-arrow-in-down text-success" title="{{ __('ورود') }}"></i>
    @else
        <i class="bi bi-box-arrow-up text-danger" title="{{ __('خروج') }}"></i>
    @endif
    {{ __($type->name) }}
</span>