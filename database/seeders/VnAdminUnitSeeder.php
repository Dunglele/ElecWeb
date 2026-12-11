<?php

namespace Database\Seeders;

use App\Database\MongoSequence;
use App\Models\VnAddressDataset;
use App\Models\VnAdminUnit;
use App\Services\Address\VnAddressService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Laravel\Connection as MongoLaravelConnection;
use RuntimeException;

class VnAdminUnitSeeder extends Seeder
{
    private const SOURCE_URL = 'https://github.com/thanglequoc/vietnamese-provinces-database (commit 8b78ba51)';

    private const RETRIEVED_AT = '2026-12-07 00:00:00';

    public function run(): void
    {
        $dataPath = database_path('data/vn-admin-units-2026.json');
        $metaPath = database_path('data/vn-provinces-metadata.json');

        if (! is_file($dataPath)) {
            throw new RuntimeException("Vietnam 2026 admin units dataset missing at: {$dataPath}");
        }

        $rawJson = file_get_contents($dataPath);
        if ($rawJson === false) {
            throw new RuntimeException("Unable to read dataset file: {$dataPath}");
        }

        $provinces = json_decode($rawJson, true);
        if (! is_array($provinces)) {
            throw new RuntimeException('Invalid JSON structure in vn-admin-units-2026.json');
        }

        $meta = [];
        if (is_file($metaPath)) {
            $decodedMeta = json_decode((string) file_get_contents($metaPath), true);
            if (is_array($decodedMeta)) {
                $meta = $decodedMeta;
            }
        }

        $checksum = hash_file('sha256', $dataPath) ?: hash('sha256', $rawJson);
        $version = (string) ($meta['DatasetVersion'] ?? 'v5.2.0');
        $latestDecree = (string) ($meta['LatestDecree'] ?? '388/NQ-UBTVQH16');
        $generatedAt = (string) ($meta['GeneratedAt'] ?? '2026-09-20T13:13:17Z');
        $effectiveDate = Carbon::parse($generatedAt)->toDateString();

        $now = now()->toDateTimeString();
        $rows = [];
        $provinceCount = 0;
        $wardCount = 0;

        foreach ($provinces as $prov) {
            $provCode = (string) ($prov['Code'] ?? '');
            $provName = trim((string) ($prov['FullName'] ?? ''));
            if ($provCode === '' || $provName === '') {
                continue;
            }

            $provinceCount++;
            $rows[] = [
                'code' => $provCode,
                'level' => 'province',
                'parent_code' => null,
                'name' => $provName,
                'unit_type' => $this->detectProvinceType($provName),
                'postal_code' => isset($prov['PostalCodePrefix']) ? trim((string) $prov['PostalCodePrefix']) : null,
                'search_text' => VnAddressService::normalizeVietnameseSearch($provName),
                'dataset_version' => $version,
                'status' => 'active',
                'effective_from' => $effectiveDate,
                'effective_to' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $wards = is_array($prov['Wards'] ?? null) ? $prov['Wards'] : [];
            foreach ($wards as $ward) {
                $wardCode = (string) ($ward['Code'] ?? '');
                $wardName = trim((string) ($ward['FullName'] ?? ''));
                if ($wardCode === '' || $wardName === '') {
                    continue;
                }

                $wardCount++;
                $parentCode = (string) ($ward['ProvinceCode'] ?? $provCode);
                $rows[] = [
                    'code' => $wardCode,
                    'level' => 'ward',
                    'parent_code' => $parentCode,
                    'name' => $wardName,
                    'unit_type' => $this->detectWardType($wardName),
                    'postal_code' => isset($ward['PostalCode']) ? trim((string) $ward['PostalCode']) : null,
                    'search_text' => VnAddressService::normalizeVietnameseSearch($wardName),
                    'dataset_version' => $version,
                    'status' => 'active',
                    'effective_from' => $effectiveDate,
                    'effective_to' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        // Upsert dataset metadata idempotently
        VnAddressDataset::query()->updateOrCreate(
            ['version' => $version],
            [
                'latest_decree' => $latestDecree,
                'source_url' => self::SOURCE_URL,
                'effective_date' => $effectiveDate,
                'retrieved_at' => self::RETRIEVED_AT,
                'checksum' => $checksum,
                'province_count' => $provinceCount,
                'ward_count' => $wardCount,
                'is_active' => true,
                'notes' => 'Legal root: Luật số 72/2025/QH15 & Quyết định 19/2025/QĐ-TTg (2025-07-01), updated through 2026 amendments 30/2026/QH16, 237/NQ-UBTVQH16, 36/2026/QH16, 39/2026/QH16, 388/NQ-UBTVQH16.',
            ]
        );

        // Chunked idempotent MongoDB bulkWrite (500 rows/chunk) for fast Atlas seeding
        $connection = DB::connection();
        if ($connection instanceof MongoLaravelConnection) {
            $collection = $connection->getCollection('vn_admin_units');
            $nowUtc = new UTCDateTime;
            $nextId = MongoSequence::nextBatch('vn_admin_units', count($rows));

            foreach (array_chunk($rows, 500) as $chunk) {
                $ops = [];
                foreach ($chunk as $row) {
                    $filter = [
                        'code' => $row['code'],
                        'level' => $row['level'],
                        'dataset_version' => $row['dataset_version'],
                    ];
                    $setFields = $row;
                    unset($setFields['created_at'], $setFields['updated_at']);
                    $setFields['updated_at'] = $nowUtc;

                    $ops[] = [
                        'updateOne' => [
                            $filter,
                            [
                                '$set' => $setFields,
                                '$setOnInsert' => [
                                    '_id' => $nextId++,
                                    'created_at' => $nowUtc,
                                ],
                            ],
                            ['upsert' => true],
                        ],
                    ];
                }

                if ($ops !== []) {
                    $collection->bulkWrite($ops, ['ordered' => false]);
                }
            }
        } else {
            foreach (array_chunk($rows, 500) as $chunk) {
                VnAdminUnit::query()->upsert(
                    $chunk,
                    ['code', 'level', 'dataset_version'],
                    ['parent_code', 'name', 'unit_type', 'postal_code', 'search_text', 'status', 'effective_from', 'effective_to', 'updated_at']
                );
            }
        }

        app(VnAddressService::class)->clearCache($version);
    }

    private function detectProvinceType(string $name): ?string
    {
        $lower = mb_strtolower($name, 'UTF-8');

        if (str_starts_with($lower, 'thành phố')) {
            return 'Thành phố';
        }
        if (str_starts_with($lower, 'tỉnh')) {
            return 'Tỉnh';
        }

        return null;
    }

    private function detectWardType(string $name): ?string
    {
        $lower = mb_strtolower($name, 'UTF-8');

        if (str_starts_with($lower, 'đặc khu')) {
            return 'Đặc khu';
        }
        if (str_starts_with($lower, 'phường')) {
            return 'Phường';
        }
        if (str_starts_with($lower, 'xã')) {
            return 'Xã';
        }

        return null;
    }
}
