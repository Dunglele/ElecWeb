<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#3b82f6">
    <title>{{ config('app.name', 'ElecWeb') }} - Linh kiện điện tử chính hãng</title>
    
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|jetbrains-mono:400,500" rel="stylesheet" />

    <!-- Meta Description for SEO -->
    <meta name="description" content="ElecWeb - Nhà phân phối linh kiện điện tử uy tín, chuyên cung cấp linh kiện chính hãng cho doanh nghiệp sản xuất và kỹ sư.">
    
    @viteReactRefresh
    @vite(['resources/js/index.css', 'resources/js/main.jsx'])
</head>
<body class="antialiased">
    <div id="app"></div>
</body>
</html>
