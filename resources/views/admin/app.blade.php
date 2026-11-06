<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#FFFFFF">
    <title>SMS Ark | لوحة الإدارة</title>
    @fonts
    @vite(['resources/js/admin.ts'])
</head>
<body>
    <div id="admin-app">
        <div class="admin-boot" role="status" aria-live="polite">جاري تحميل لوحة الإدارة...</div>
    </div>
    <noscript>يلزم تفعيل JavaScript لاستخدام لوحة الإدارة.</noscript>
</body>
</html>
