<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>عدم دسترسی</title>
    <link href="{{ asset('vendor/bootstrap/bootstrap.rtl.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/vazirmatn/Vazirmatn-font-face.css') }}" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}" rel="stylesheet">
</head>
<body>
<div class="error-page">
    <div>
        <div class="error-code">۴۰۳</div>
        <h3 class="mt-3">عدم دسترسی</h3>
        <p class="text-muted">{{ $exception->getMessage() ?: 'شما به این بخش دسترسی ندارید.' }}</p>
        <a href="{{ url('/') }}" class="btn btn-primary mt-2">بازگشت به داشبورد</a>
    </div>
</div>
</body>
</html>