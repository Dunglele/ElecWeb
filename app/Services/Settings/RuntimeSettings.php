<?php

namespace App\Services\Settings;

use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Shared runtime configuration service reading ONLY the 5 whitelisted public/commerce settings
 * from `system_settings` with lazy caching, strict type/bounds validation, schema-safe fallbacks,
 * and explicit cache invalidation after Admin updates.
 *
 * Security invariant: NEVER reads arbitrary DB keys, secrets, credentials, or `.env` values.
 *
 * Contract for Core Cart/Checkout consumers (P7-11):
 *   app(RuntimeSettings::class)->value('esd_packaging_fee', '15000.00')
 *   app(RuntimeSettings::class)->value('cod_max_order_amount', '5000000.00')
 *   app(RuntimeSettings::class)->value('default_vat_rate', '0.1000')
 */
class RuntimeSettings
{
    public const CACHE_KEY = 'elecweb.runtime_settings.v1';

    public const CACHE_TTL_SECONDS = 300;

    /**
     * Strict whitelist of supported runtime keys, their types, defaults, and bounds.
     *
     * @var array<string, array{type: string, default: string, max_len?: int, min?: string, max?: string, scale?: int}>
     */
    public const ALLOWED_KEYS = [
        'store_name' => [
            'type' => 'string',
            'default' => 'ElecWeb HUIT',
            'max_len' => 150,
        ],
        'hotline_technical' => [
            'type' => 'string',
            'default' => '028-3816-1673',
            'max_len' => 60,
        ],
        'default_vat_rate' => [
            'type' => 'decimal',
            'default' => '0.1000',
            'min' => '0',
            'max' => '0.5',
            'scale' => 4,
        ],
        'esd_packaging_fee' => [
            'type' => 'decimal',
            'default' => '15000.00',
            'min' => '0',
            'max' => '10000000',
            'scale' => 2,
        ],
        'cod_max_order_amount' => [
            'type' => 'decimal',
            'default' => '5000000.00',
            'min' => '0',
            'max' => '1000000000',
            'scale' => 2,
        ],
    ];

    /** @var ?array<string, string> */
    private ?array $memoized = null;

    /**
     * Read a whitelisted setting by key with typed validation.
     * Precedence:
     *   1. Valid DB override in `system_settings` (cached lazily)
     *   2. Explicit `$fallback` passed by caller (e.g., Core `config('commerce.esd_packaging_fee')`)
     *   3. Built-in typed default in `ALLOWED_KEYS` (when `$fallback === null`)
     * Non-whitelisted keys ALWAYS return `$fallback` without touching DB (prevents secret disclosure).
     */
    public function value(string $key, mixed $fallback = null): mixed
    {
        if (! array_key_exists($key, self::ALLOWED_KEYS)) {
            return $fallback;
        }

        $overrides = $this->loadValidDbOverrides();
        if (array_key_exists($key, $overrides)) {
            return $overrides[$key];
        }

        return $fallback !== null ? $fallback : self::ALLOWED_KEYS[$key]['default'];
    }

    public function storeName(): string
    {
        return (string) $this->value('store_name', self::ALLOWED_KEYS['store_name']['default']);
    }

    public function hotlineTechnical(): string
    {
        return (string) $this->value('hotline_technical', self::ALLOWED_KEYS['hotline_technical']['default']);
    }

    public function defaultVatRate(): string
    {
        return (string) $this->value('default_vat_rate', self::ALLOWED_KEYS['default_vat_rate']['default']);
    }

    public function esdPackagingFee(): string
    {
        return (string) $this->value('esd_packaging_fee', self::ALLOWED_KEYS['esd_packaging_fee']['default']);
    }

    public function codMaxOrderAmount(): string
    {
        return (string) $this->value('cod_max_order_amount', self::ALLOWED_KEYS['cod_max_order_amount']['default']);
    }

    /**
     * Return all 5 whitelisted runtime settings as a safe array (zero non-public or secret keys).
     *
     * @return array{
     *   store_name: string,
     *   hotline_technical: string,
     *   default_vat_rate: string,
     *   esd_packaging_fee: string,
     *   cod_max_order_amount: string
     * }
     */
    public function publicSettings(): array
    {
        return [
            'store_name' => $this->storeName(),
            'hotline_technical' => $this->hotlineTechnical(),
            'default_vat_rate' => $this->defaultVatRate(),
            'esd_packaging_fee' => $this->esdPackagingFee(),
            'cod_max_order_amount' => $this->codMaxOrderAmount(),
        ];
    }

    /**
     * Invalidate both in-process memoization and shared Laravel cache immediately after Admin writes.
     */
    public function invalidate(): void
    {
        $this->memoized = null;
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
            // Safe fallback if cache store is unavailable
        }
    }

    /**
     * Load ONLY valid DB overrides for the 5 whitelisted keys (never pre-filled with built-in defaults,
     * so callers' `.env`/config fallbacks win whenever a DB row is missing, invalid, or table is absent).
     *
     * @return array<string, string>
     */
    private function loadValidDbOverrides(): array
    {
        if ($this->memoized !== null) {
            return $this->memoized;
        }

        try {
            $cached = Cache::remember(
                self::CACHE_KEY,
                self::CACHE_TTL_SECONDS,
                fn (): array => $this->fetchValidOverridesFromDatabase()
            );
            $this->memoized = is_array($cached) ? $cached : [];
        } catch (Throwable) {
            $this->memoized = $this->fetchValidOverridesFromDatabase();
        }

        return $this->memoized;
    }

    /**
     * @return array<string, string>
     */
    private function fetchValidOverridesFromDatabase(): array
    {
        $overrides = [];

        try {
            $rows = DB::table('system_settings')
                ->whereIn('key', array_keys(self::ALLOWED_KEYS))
                ->where('is_public', true)
                ->pluck('value', 'key')
                ->all();

            foreach (self::ALLOWED_KEYS as $key => $spec) {
                if (! array_key_exists($key, $rows)) {
                    continue;
                }
                $coerced = $this->coerceAndValidate($rows[$key], $spec);
                if ($coerced !== null) {
                    $overrides[$key] = $coerced;
                }
            }
        } catch (Throwable) {
            // Schema-safe fallback (handles missing table / DB errors without emitting extra sqlite_master query)
            return [];
        }

        return $overrides;
    }

    /**
     * @param  array{type: string, default: string, max_len?: int, min?: string, max?: string, scale?: int}  $spec
     */
    private function coerceAndValidate(mixed $raw, array $spec): ?string
    {
        if (! is_scalar($raw)) {
            return null;
        }

        $str = trim((string) $raw);
        if ($str === '') {
            return null;
        }

        if ($spec['type'] === 'string') {
            $maxLen = $spec['max_len'] ?? 150;
            $clean = preg_replace('/[\x00-\x1F\x7F]/', '', $str) ?? $str;
            if ($clean === '') {
                return null;
            }

            return mb_substr($clean, 0, $maxLen);
        }

        if ($spec['type'] === 'decimal') {
            if (! is_numeric($str)) {
                return null;
            }
            $scale = $spec['scale'] ?? 2;
            $rounded = Product::roundDecimalHalfUp($str, $scale);

            if (isset($spec['min']) && bccomp($rounded, $spec['min'], $scale) < 0) {
                return null;
            }
            if (isset($spec['max']) && bccomp($rounded, $spec['max'], $scale) > 0) {
                return null;
            }

            return $rounded;
        }

        return null;
    }
}
