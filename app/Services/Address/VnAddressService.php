<?php

namespace App\Services\Address;

use App\Models\Address;
use App\Models\VnAddressDataset;
use App\Models\VnAdminUnit;
use Illuminate\Support\Facades\Cache;

class VnAddressService
{
    private const CACHE_TTL_SECONDS = 86400; // 24 hours

    public function isTwoLevelEnabled(): bool
    {
        return (bool) config('commerce.vn_address_two_level_enabled', true);
    }

    public function activeDataset(): ?VnAddressDataset
    {
        return VnAddressDataset::query()
            ->where('is_active', true)
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->first();
    }

    public function normalizeSearch(string $text): string
    {
        return self::normalizeVietnameseSearch($text);
    }

    public static function normalizeVietnameseSearch(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        // Convert NFD combining marks if Normalizer is available, then strip combining marks.
        if (class_exists(\Normalizer::class)) {
            $normalized = \Normalizer::normalize($text, \Normalizer::FORM_C);
            if (is_string($normalized)) {
                $text = $normalized;
            }
        }

        $text = mb_strtolower($text, 'UTF-8');

        $map = [
            'à' => 'a', 'á' => 'a', 'ạ' => 'a', 'ả' => 'a', 'ã' => 'a',
            'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ậ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a',
            'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ặ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a',
            'è' => 'e', 'é' => 'e', 'ẹ' => 'e', 'ẻ' => 'e', 'ẽ' => 'e',
            'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ệ' => 'e', 'ể' => 'e', 'ễ' => 'e',
            'ì' => 'i', 'í' => 'i', 'ị' => 'i', 'ỉ' => 'i', 'ĩ' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ọ' => 'o', 'ỏ' => 'o', 'õ' => 'o',
            'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ộ' => 'o', 'ổ' => 'o', 'ỗ' => 'o',
            'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ợ' => 'o', 'ở' => 'o', 'ỡ' => 'o',
            'ù' => 'u', 'ú' => 'u', 'ụ' => 'u', 'ủ' => 'u', 'ũ' => 'u',
            'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ự' => 'u', 'ử' => 'u', 'ữ' => 'u',
            'ỳ' => 'y', 'ý' => 'y', 'ỵ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y',
            'đ' => 'd',
        ];

        $text = strtr($text, $map);
        $text = (string) preg_replace('/\p{Mn}+/u', '', $text);
        $text = (string) preg_replace('/[^a-z0-9\s]+/', ' ', $text);
        $text = (string) preg_replace('/\s+/', ' ', $text);

        return trim($text);
    }

    /**
     * Return active provinces for the active dataset, optionally filtered diacritic-insensitively.
     *
     * @return list<array{code: string, name: string, unit_type: ?string, postal_code: ?string}>
     */
    public function provinces(?string $q = null): array
    {
        if (! $this->isTwoLevelEnabled()) {
            return [];
        }

        $dataset = $this->activeDataset();
        if ($dataset === null) {
            return [];
        }

        $cacheKey = "vn_addresses:v:{$dataset->version}:provinces";

        /** @var list<array{code: string, name: string, unit_type: ?string, postal_code: ?string, search_text: string}> $all */
        $all = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, static function () use ($dataset): array {
            return VnAdminUnit::query()
                ->where('dataset_version', $dataset->version)
                ->where('level', 'province')
                ->where('status', 'active')
                ->orderBy('code')
                ->get(['code', 'name', 'unit_type', 'postal_code', 'search_text'])
                ->map(static fn (VnAdminUnit $u): array => [
                    'code' => (string) $u->code,
                    'name' => (string) $u->name,
                    'unit_type' => $u->unit_type,
                    'postal_code' => $u->postal_code,
                    'search_text' => (string) $u->search_text,
                ])
                ->values()
                ->all();
        });

        $needle = $this->normalizeSearch((string) $q);

        $filtered = $needle === ''
            ? $all
            : array_values(array_filter(
                $all,
                static fn (array $item): bool => str_contains($item['search_text'], $needle)
                    || str_contains(strtolower($item['code']), $needle)
            ));

        return array_map(static fn (array $item): array => [
            'code' => $item['code'],
            'name' => $item['name'],
            'unit_type' => $item['unit_type'],
            'postal_code' => $item['postal_code'],
        ], $filtered);
    }

    /**
     * Return active wards/communes/special zones for a province code, optionally filtered diacritic-insensitively.
     *
     * @return list<array{code: string, name: string, unit_type: ?string, parent_code: string, postal_code: ?string}>
     */
    public function wards(string $provinceCode, ?string $q = null): array
    {
        if (! $this->isTwoLevelEnabled()) {
            return [];
        }

        $provinceCode = trim($provinceCode);
        if ($provinceCode === '') {
            return [];
        }

        $dataset = $this->activeDataset();
        if ($dataset === null) {
            return [];
        }

        $cacheKey = "vn_addresses:v:{$dataset->version}:wards:{$provinceCode}";

        /** @var list<array{code: string, name: string, unit_type: ?string, parent_code: string, postal_code: ?string, search_text: string}> $all */
        $all = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, static function () use ($dataset, $provinceCode): array {
            return VnAdminUnit::query()
                ->where('dataset_version', $dataset->version)
                ->where('level', 'ward')
                ->where('parent_code', $provinceCode)
                ->where('status', 'active')
                ->orderBy('code')
                ->get(['code', 'name', 'unit_type', 'parent_code', 'postal_code', 'search_text'])
                ->map(static fn (VnAdminUnit $u): array => [
                    'code' => (string) $u->code,
                    'name' => (string) $u->name,
                    'unit_type' => $u->unit_type,
                    'parent_code' => (string) $u->parent_code,
                    'postal_code' => $u->postal_code,
                    'search_text' => (string) $u->search_text,
                ])
                ->values()
                ->all();
        });

        $needle = $this->normalizeSearch((string) $q);

        $filtered = $needle === ''
            ? $all
            : array_values(array_filter(
                $all,
                static fn (array $item): bool => str_contains($item['search_text'], $needle)
                    || str_contains(strtolower($item['code']), $needle)
            ));

        return array_map(static fn (array $item): array => [
            'code' => $item['code'],
            'name' => $item['name'],
            'unit_type' => $item['unit_type'],
            'parent_code' => $item['parent_code'],
            'postal_code' => $item['postal_code'],
        ], $filtered);
    }

    /**
     * Validate a `(province_code, ward_code)` pair against the live active dataset in DB.
     * Ensures both units exist, are `active`, and `ward.parent_code === province.code`.
     *
     * @return array{
     *   province_code: string,
     *   province_name: string,
     *   ward_code: string,
     *   ward_name: string,
     *   dataset_version: string,
     *   address_model: string
     * }|null
     */
    public function resolveValidPair(?string $provinceCode, ?string $wardCode): ?array
    {
        $provinceCode = trim((string) $provinceCode);
        $wardCode = trim((string) $wardCode);

        if ($provinceCode === '' || $wardCode === '') {
            return null;
        }

        $dataset = $this->activeDataset();
        if ($dataset === null) {
            return null;
        }

        $province = VnAdminUnit::query()
            ->where('dataset_version', $dataset->version)
            ->where('level', 'province')
            ->where('code', $provinceCode)
            ->where('status', 'active')
            ->first(['code', 'name']);

        if ($province === null) {
            return null;
        }

        $ward = VnAdminUnit::query()
            ->where('dataset_version', $dataset->version)
            ->where('level', 'ward')
            ->where('code', $wardCode)
            ->where('parent_code', (string) $province->code)
            ->where('status', 'active')
            ->first(['code', 'name', 'parent_code']);

        if ($ward === null || (string) $ward->parent_code !== (string) $province->code) {
            return null;
        }

        return [
            'province_code' => (string) $province->code,
            'province_name' => (string) $province->name,
            'ward_code' => (string) $ward->code,
            'ward_name' => (string) $ward->name,
            'dataset_version' => (string) $dataset->version,
            'address_model' => Address::MODEL_VN_2LEVEL,
        ];
    }

    /**
     * Clear cached provinces and wards for a given dataset version (or active dataset).
     */
    public function clearCache(?string $datasetVersion = null): void
    {
        $version = $datasetVersion ?? $this->activeDataset()?->version;
        if (! $version) {
            return;
        }

        Cache::forget("vn_addresses:v:{$version}:provinces");

        $provinceCodes = VnAdminUnit::query()
            ->where('dataset_version', $version)
            ->where('level', 'province')
            ->pluck('code');

        foreach ($provinceCodes as $code) {
            Cache::forget("vn_addresses:v:{$version}:wards:{$code}");
        }
    }
}
