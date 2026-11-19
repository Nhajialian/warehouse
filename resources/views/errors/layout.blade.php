{{-- قالب مشترک صفحه‌های خطا. متغیرها: $code (مثل ۴۰۴)، $title، $message، $icon --}}
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    {{-- لوگو در تب مرورگر --}}
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <meta name="theme-color" content="#5B21B6">
    <link href="{{ asset('vendor/bootstrap/bootstrap.rtl.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/vazirmatn/Vazirmatn-font-face.css') }}" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}" rel="stylesheet">
</head>
<body>
<div class="error-page">
    <div>
        <div class="error-code">{{ $code }}</div>
        <h3 class="mt-3"><i class="bi {{ $icon }}"></i> {{ $title }}</h3>
        <p class="text-muted">{{ $message }}</p>
        <a href="{{ url('/') }}" class="btn btn-primary mt-2">بازگشت به داشبورد</a>
    </div>
</div>
</body>
</html>
