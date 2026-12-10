<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Public Media Driver & Cloudinary Signed Upload Configuration (P9-02)
    |--------------------------------------------------------------------------
    | Server-side credentials ONLY (NEVER expose via VITE_* or commit secrets).
    | Public media scopes ONLY — private verification/PO/RMA documents ALWAYS
    | stay on the private `local` filesystem disk and are forbidden here.
    */

    'public_driver' => env('MEDIA_PUBLIC_DRIVER', 'local'), // local | database | cloudinary

    'product_images' => [
        'auto_remove_background' => (bool) env('MEDIA_AUTO_REMOVE_BG', true),
        'max_dimension' => (int) env('MEDIA_PRODUCT_MAX_DIMENSION', 800),
        'padding_ratio' => 0.06,
        'bg_fuzz_percent' => 11.0,
    ],

    'cloudinary' => [
        'cloud_name' => env('CLOUDINARY_CLOUD_NAME', ''),
        'api_key' => env('CLOUDINARY_API_KEY', ''),
        'api_secret' => env('CLOUDINARY_API_SECRET', ''),
        'folder' => trim((string) env('CLOUDINARY_FOLDER', 'elecweb-huit'), '/'),
        'upload_endpoint' => 'https://api.cloudinary.com/v1_1',
        'delivery_host' => 'res.cloudinary.com',
        'timeout_seconds' => (int) env('CLOUDINARY_TIMEOUT_SECONDS', 15),
    ],

    'validation' => [
        'max_bytes' => 5 * 1024 * 1024, // 5 MB
        'min_width' => 32,
        'min_height' => 32,
        'max_width' => 6000,
        'max_height' => 6000,
        'allowed_mimes' => [
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/avif',
        ],
    ],

    'public_scopes' => [
        'product_image' => [
            'subfolder' => 'products',
            'permissions' => ['products.create', 'products.update'],
        ],
        'cms_banner_desktop' => [
            'subfolder' => 'cms/banners/desktop',
            'permissions' => ['cms.create', 'cms.update'],
        ],
        'cms_banner_mobile' => [
            'subfolder' => 'cms/banners/mobile',
            'permissions' => ['cms.create', 'cms.update'],
        ],
        'cms_article_image' => [
            'subfolder' => 'cms/articles',
            'permissions' => ['cms.create', 'cms.update'],
        ],
    ],

    'transforms' => [
        'default_params' => 'f_auto,q_auto',
        'responsive_widths' => [400, 800, 1200, 1600],
    ],
];
