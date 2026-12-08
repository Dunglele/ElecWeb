<?php

/**
 * ElecWeb HUIT Commerce Defaults.
 *
 * NOTE: Values below are explicit DEVELOPMENT ASSUMPTIONS until final business
 * policies are ratified (see KE_HOACH_TRIEN_KHAI.md Section 4 — Open Decisions).
 * Do not present these defaults as finalized legal/commercial policies.
 */
return [
    'currency' => env('ELECWEB_DEFAULT_CURRENCY', 'VND'),

    // VAT rate is sourced from each product's `vat_rate`; this is fallback only.
    'default_vat_rate' => env('ELECWEB_DEFAULT_VAT_RATE', '0.1000'),

    // Dev assumption: HUIT student/lab automatic discount stays 0 until policy rate is ratified.
    'huit_discount_rate' => env('ELECWEB_HUIT_DISCOUNT_RATE', '0.0000'),

    // Dev assumption: COD ceiling (5,000,000 VND).
    'cod_max_amount' => env('ELECWEB_COD_MAX_AMOUNT', '5000000.00'),

    // Dev assumption: Shipping fee table (VND).
    'shipping_fees' => [
        'huit_pickup' => env('ELECWEB_SHIPPING_HUIT_PICKUP', '0.00'),
        'standard_national' => env('ELECWEB_SHIPPING_STANDARD', '30000.00'),
        'express_hcm' => env('ELECWEB_SHIPPING_EXPRESS_HCM', '60000.00'),
    ],

    // Dev assumption: ESD safe packaging surcharge (10,000 VND).
    'esd_packaging_fee' => env('ELECWEB_ESD_PACKAGING_FEE', '10000.00'),

    // Reservation expiration TTL for unpaid online orders (minutes).
    'reservation_ttl_minutes' => (int) env('ELECWEB_RESERVATION_TTL_MINUTES', 15),

    // PO / Credit checkout is enabled ONLY for verified B2B/HUIT Lab accounts with an active
    // admin-approved credit_accounts record (default credit_limit = 0 until admin approves).
    'po_enabled' => (bool) env('ELECWEB_PO_ENABLED', true),

    // Login rate-limiting rules (P4-01: lockout countdown after 5 failed attempts).
    'auth' => [
        'max_login_attempts' => 5,
        'lockout_seconds' => 60,
    ],

    // Vietnam 2026 2-level administrative address model (Province/City -> Ward/Commune/Special Zone).
    // Rollback/feature flag: set VN_ADDRESS_TWO_LEVEL_ENABLED=false to fall back to free-text mode
    // while keeping existing legacy & 2-level addresses and frozen order snapshots readable.
    'vn_address_two_level_enabled' => (bool) env('VN_ADDRESS_TWO_LEVEL_ENABLED', true),
];
