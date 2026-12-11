@php
    $requestId = $requestId ?? (function (): string {
        try {
            $headerId = request()->header('X-Request-Id');
            if (is_string($headerId) && $headerId !== '') {
                return $headerId;
            }
        } catch (\Throwable) {
        }

        return 'ERR-' . strtoupper(substr(md5(uniqid('', true)), 0, 8));
    })();

    $title = 'Hệ thống tạm thời gián đoạn';
    $message = 'Đã xảy ra lỗi máy chủ nội bộ trong quá trình xử lý yêu cầu. Vui lòng thử tải lại trang sau giây lát.';
    try {
        $translatedTitle = __('ui.errors.500_title');
        if (is_string($translatedTitle) && $translatedTitle !== 'ui.errors.500_title') {
            $title = $translatedTitle;
        }
        $translatedMessage = __('ui.errors.500_message');
        if (is_string($translatedMessage) && $translatedMessage !== 'ui.errors.500_message') {
            $message = $translatedMessage;
        }
    } catch (\Throwable) {
    }
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>500 — {{ $title }} | ElecWeb HUIT</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="/favicon.ico" sizes="any">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            background: #F4F6F9;
            color: #1A202C;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            line-height: 1.5;
        }
        header {
            background: #003366;
            color: #FFFFFF;
            padding: 14px 20px;
            border-bottom: 3px solid #004A85;
        }
        .brand {
            max-width: 1120px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: #FFFFFF;
            font-weight: 700;
            font-size: 16px;
            letter-spacing: 0.01em;
        }
        .brand-mark {
            width: 30px;
            height: 30px;
            border-radius: 6px;
            background: #004A85;
            border: 1px solid rgba(255,255,255,0.22);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            font-weight: 800;
        }
        main {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 32px 16px;
        }
        .card {
            width: 100%;
            max-width: 560px;
            background: #FFFFFF;
            border: 1px solid #D0D7DE;
            border-radius: 8px;
            padding: 32px 28px;
            text-align: center;
            box-shadow: 0 2px 10px rgba(0, 51, 102, 0.05);
        }
        .badge-icon {
            width: 56px;
            height: 56px;
            margin: 0 auto 16px;
            border-radius: 8px;
            background: #FEF3C7;
            color: #B45309;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .code {
            margin: 0;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #B45309;
        }
        h1 {
            margin: 6px 0 0;
            font-size: 22px;
            font-weight: 700;
            color: #1A202C;
        }
        p.desc {
            margin: 10px 0 0;
            font-size: 14px;
            color: #4A5568;
        }
        .req-id {
            margin: 18px auto 0;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 12px;
            background: #F4F6F9;
            border: 1px solid #D0D7DE;
            border-radius: 4px;
            font-size: 12px;
            color: #4A5568;
        }
        .req-id code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-weight: 600;
            color: #1A202C;
        }
        .actions {
            margin-top: 24px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 9px 16px;
            border-radius: 5px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
        }
        .btn-primary {
            background: #004A85;
            color: #FFFFFF;
        }
        .btn-primary:hover {
            background: #003366;
        }
        .btn-outline {
            background: #FFFFFF;
            color: #004A85;
            border-color: #CBD5E1;
        }
        .btn-outline:hover {
            background: #EBF3FA;
        }
    </style>
</head>
<body>
    <header>
        <a href="/" class="brand">
            <span class="brand-mark">E</span>
            <span>ElecWeb HUIT</span>
        </a>
    </header>
    <main>
        <section class="card" role="alert">
            <div class="badge-icon" aria-hidden="true">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                    <line x1="12" y1="9" x2="12" y2="13"></line>
                    <line x1="12" y1="17" x2="12.01" y2="17"></line>
                </svg>
            </div>
            <p class="code">HTTP 500</p>
            <h1>{{ $title }}</h1>
            <p class="desc">{{ $message }}</p>
            <div class="req-id">
                <span>Mã yêu cầu:</span>
                <code>{{ $requestId }}</code>
            </div>
            <div class="actions">
                <a href="javascript:window.location.reload()" class="btn btn-primary">Tải lại trang</a>
                <a href="/" class="btn btn-outline">Về trang chủ</a>
            </div>
        </section>
    </main>
</body>
</html>
