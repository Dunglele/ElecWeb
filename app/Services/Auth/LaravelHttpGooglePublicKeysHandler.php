<?php

declare(strict_types=1);

namespace App\Services\Auth;

use Illuminate\Support\Facades\Http;
use Kreait\Firebase\JWT\Action\FetchGooglePublicKeys;
use Kreait\Firebase\JWT\Action\FetchGooglePublicKeys\Handler;
use Kreait\Firebase\JWT\Contract\Keys;
use Kreait\Firebase\JWT\Error\FetchingGooglePublicKeysFailed;
use Kreait\Firebase\JWT\Keys\ExpiringKeys;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * Fetches Google's Firebase securetoken X.509 public certificates via Laravel's HTTP client,
 * honoring `Cache-Control: max-age` for downstream PSR-6 caching (`WithPsr6Cache`) and
 * supporting deterministic `Http::fake()` testing without live network calls.
 */
final readonly class LaravelHttpGooglePublicKeysHandler implements Handler
{
    public const string SECURETOKEN_CERTS_URL = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';

    public function __construct(
        private ClockInterface $clock,
        private int $timeoutSeconds = 5,
    ) {}

    public function handle(FetchGooglePublicKeys $action): Keys
    {
        $urls = $action->urls();
        $primaryUrl = in_array(self::SECURETOKEN_CERTS_URL, $urls, true)
            ? self::SECURETOKEN_CERTS_URL
            : ($urls[0] ?? self::SECURETOKEN_CERTS_URL);

        try {
            $response = Http::timeout($this->timeoutSeconds)
                ->acceptJson()
                ->get($primaryUrl);
        } catch (Throwable $e) {
            throw FetchingGooglePublicKeysFailed::because(
                "Connection to {$primaryUrl} failed: {$e->getMessage()}",
                (int) $e->getCode(),
                $e
            );
        }

        if ($response->status() !== 200) {
            throw FetchingGooglePublicKeysFailed::because(
                "Unexpected status code {$response->status()} when fetching Google public keys from {$primaryUrl}"
            );
        }

        $ttl = 0;
        if (preg_match('/max-age=(\d+)/i', (string) $response->header('Cache-Control'), $matches)) {
            $ttl = (int) $matches[1];
        }

        $decoded = $response->json();
        if (! is_array($decoded)) {
            throw FetchingGooglePublicKeysFailed::because('Unexpected non-JSON response from Google public keys endpoint.');
        }

        $keys = [];
        foreach ($decoded as $keyId => $cert) {
            if (! is_string($keyId) || $keyId === '' || ! is_string($cert)) {
                continue;
            }
            $cert = trim($cert);
            if ($cert !== '') {
                $keys[$keyId] = $cert;
            }
        }

        if ($keys === []) {
            throw FetchingGooglePublicKeysFailed::because('Google public keys endpoint returned no valid certificates.');
        }

        $now = $this->clock->now();
        $expiresAt = $ttl > 0
            ? $now->setTimestamp($now->getTimestamp() + $ttl)
            : $now->add($action->getFallbackCacheDuration()->value());

        return ExpiringKeys::withValuesAndExpirationTime($keys, $expiresAt);
    }
}
