<?php

declare(strict_types=1);

/**
 * Vercel Serverless Entrypoint for Laravel (ElecWeb HUIT).
 *
 * Vercel's serverless filesystem is read-only outside `/tmp`.
 * Ensure Laravel's runtime storage, compiled views, and bootstrap cache
 * directories exist under `/tmp` before forwarding the request.
 */
$tmpDirectories = [
    '/tmp/bootstrap/cache',
    '/tmp/storage/app/private',
    '/tmp/storage/app/public',
    '/tmp/storage/framework/cache/data',
    '/tmp/storage/framework/sessions',
    '/tmp/storage/framework/testing',
    '/tmp/storage/framework/views',
    '/tmp/storage/logs',
];

foreach ($tmpDirectories as $directory) {
    if (! is_dir($directory)) {
        @mkdir($directory, 0775, true);
    }
}

$defaults = [
    'APP_STORAGE' => '/tmp/storage',
    'APP_CONFIG_CACHE' => '/tmp/bootstrap/cache/config.php',
    'APP_EVENTS_CACHE' => '/tmp/bootstrap/cache/events.php',
    'APP_ROUTES_CACHE' => '/tmp/bootstrap/cache/routes.php',
    'APP_SERVICES_CACHE' => '/tmp/bootstrap/cache/services.php',
    'VIEW_COMPILED_PATH' => '/tmp/storage/framework/views',
    'LOG_CHANNEL' => 'stderr',
    'DB_CONNECTION' => 'mongodb',
    'SESSION_DRIVER' => 'mongodb',
    'CACHE_STORE' => 'mongodb',
    'QUEUE_CONNECTION' => 'sync',
    'MEDIA_PUBLIC_DRIVER' => 'cloudinary',
];

// Use pre-discovered bootstrap/cache/packages.php from Vercel build when present;
// fall back to /tmp so cold starts never attempt writes to the read-only bundle.
if (! is_file(__DIR__.'/../bootstrap/cache/packages.php')) {
    $defaults['APP_PACKAGES_CACHE'] = '/tmp/bootstrap/cache/packages.php';
}

foreach ($defaults as $key => $value) {
    if (getenv($key) === false || getenv($key) === '') {
        putenv("{$key}={$value}");
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}

// Normalize front-controller server variables so Symfony/Laravel does not treat
// `/api` (the Vercel function folder) as the app baseUrl and strip `/api` from
// routes like `/api/chatbot/message` or `/api/search/suggest`.
$publicPath = realpath(__DIR__.'/../public') ?: (__DIR__.'/../public');
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $publicPath.'/index.php';
$_SERVER['DOCUMENT_ROOT'] = $publicPath;

require __DIR__.'/../public/index.php';
