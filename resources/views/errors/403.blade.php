@include('errors.layout', [
    'code' => '۴۰۳', 'icon' => 'bi-shield-lock', 'title' => 'عدم دسترسی',
    'message' => $exception->getMessage() ?: 'نقش شما به این بخش دسترسی ندارد.',
])
