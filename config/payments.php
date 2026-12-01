<?php

/**
 * Payment Gateways & OAuth External Adapters Configuration.
 *
 * Security invariants:
 * - Mock/sandbox adapters are explicitly labeled `[MOCK]` and NEVER claim real bank settlement.
 * - Dev webhook simulator endpoints (if any) are strictly disabled outside local/testing.
 * - OAuth providers remain explicitly disabled until real Client ID & Secret are configured.
 */
return [
    'mode' => env('ELECWEB_PAYMENT_MODE', 'mock'), // mock | sandbox | production

    'allow_dev_simulator' => (bool) env('ELECWEB_ALLOW_PAYMENT_SIMULATOR', false),

    'gateways' => [
        'vietqr' => [
            'enabled' => true,
            'label' => 'Chuyển khoản ngân hàng qua VietQR (Khuyên dùng)',
            'webhook_secret' => env('VIETQR_WEBHOOK_SECRET', ''),
            'bank_name' => env('VIETQR_BANK_NAME', '[MOCK] Vietcombank HUIT Sandbox'),
            'account_number' => env('VIETQR_ACCOUNT_NUMBER', '0000000000'),
            'account_name' => env('VIETQR_ACCOUNT_NAME', 'ELECWEB HUIT [MOCK]'),
            'bin' => env('VIETQR_BANK_BIN', '970436'),
        ],
        'vnpay' => [
            'enabled' => true,
            'label' => 'Cổng thanh toán VNPAY (ATM / Visa / Mastercard / QR)',
            'webhook_secret' => env('VNPAY_HASH_SECRET', ''),
            'tmn_code' => env('VNPAY_TMN_CODE', ''),
            'endpoint' => env('VNPAY_ENDPOINT', ''),
        ],
        'momo' => [
            'enabled' => true,
            'label' => 'Ví điện tử MoMo',
            'webhook_secret' => env('MOMO_SECRET_KEY', ''),
            'partner_code' => env('MOMO_PARTNER_CODE', ''),
            'endpoint' => env('MOMO_ENDPOINT', ''),
        ],
        'cod' => [
            'enabled' => true,
            'label' => 'Thanh toán khi nhận hàng (COD)',
        ],
    ],

    'oauth' => [
        'google' => [
            'enabled' => filled(env('GOOGLE_CLIENT_ID')) && filled(env('GOOGLE_CLIENT_SECRET')),
            'client_id' => env('GOOGLE_CLIENT_ID'),
            'client_secret' => env('GOOGLE_CLIENT_SECRET'),
            'redirect' => env('GOOGLE_REDIRECT_URI'),
        ],
        'microsoft_huit' => [
            'enabled' => filled(env('MICROSOFT_HUIT_CLIENT_ID')) && filled(env('MICROSOFT_HUIT_CLIENT_SECRET')),
            'client_id' => env('MICROSOFT_HUIT_CLIENT_ID'),
            'client_secret' => env('MICROSOFT_HUIT_CLIENT_SECRET'),
            'tenant' => env('MICROSOFT_HUIT_TENANT_ID', 'common'),
            'redirect' => env('MICROSOFT_HUIT_REDIRECT_URI'),
        ],
    ],
];
