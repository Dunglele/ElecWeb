<?php

namespace App\Services\Media;

use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use MongoDB\Driver\Exception\BulkWriteException;
use RuntimeException;

/**
 * Backend-signed Cloudinary Upload API service (P9-02).
 *
 * Security & Reliability Invariants:
 * - Public media scopes ONLY (`product_image`, `cms_banner_desktop`, `cms_banner_mobile`, `cms_article_image`).
 *   Private HUIT/B2B verifications, PO PDFs, and RMA evidence are explicitly forbidden.
 * - Magic-byte + finfo MIME verification (`JPG|PNG|WebP|AVIF`), max bytes, and pixel dimension validation.
 * - Official Cloudinary server-side SHA-1 parameter signature via Laravel Http client (no client secrets).
 * - Idempotency key is strictly bound to `(actor_id, scope, client_key)` and verifies file `sha256`:
 *   identical retry replays the existing asset; reusing the same key with a different file throws 409 Conflict;
 *   concurrent DB unique collisions resolve cleanly without 500.
 * - Network timeouts / `ConnectionException` / non-2xx responses throw `RuntimeException` -> HTTP 503 while
 *   retaining any existing Product/CMS image untouched.
 */
class CloudinarySignedUploadService
{
    public function __construct(
        private readonly CloudinaryUrlHelper $urlHelper,
    ) {}

    public function isConfigured(): bool
    {
        return $this->cloudName() !== ''
            && $this->apiKey() !== ''
            && $this->apiSecret() !== '';
    }

    public function shouldUseCloudinary(): bool
    {
        return strtolower((string) config('media.public_driver', 'local')) === 'cloudinary';
    }

    /**
     * Validate an uploaded public image and perform a signed upload to Cloudinary.
     *
     * @return array{asset: MediaAsset, replayed: bool}
     */
    public function uploadPublicImage(
        UploadedFile $file,
        string $scope,
        User $actor,
        ?string $idempotencyKey = null
    ): array {
        $scopeConfig = $this->assertAllowedPublicScope($scope);
        $inspection = $this->inspectAndValidateImage($file);

        $rawClientKey = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? mb_substr(trim($idempotencyKey), 0, 128)
            : null;
        $scopedKey = $rawClientKey !== null
            ? $this->buildScopedIdempotencyKey((int) $actor->id, $scope, $rawClientKey)
            : null;

        if ($scopedKey !== null) {
            $replayed = $this->resolveExistingIdempotentAsset($scopedKey, $scope, (int) $actor->id, $inspection['sha256']);
            if ($replayed !== null) {
                return ['asset' => $replayed, 'replayed' => true];
            }
        }

        if (! $this->isConfigured()) {
            throw new RuntimeException('Cloudinary chưa được cấu hình thông tin xác thực máy chủ (CLOUDINARY_CLOUD_NAME / API_KEY / API_SECRET). Vui lòng giữ nguyên ảnh cũ hoặc chuyển driver public media sang local.');
        }

        $timestamp = now()->timestamp;
        $baseFolder = trim((string) config('media.cloudinary.folder', 'elecweb-huit'), '/');
        $folder = trim($baseFolder.'/'.$scopeConfig['subfolder'], '/');
        $publicId = $this->generatePublicId($scope, $inspection['sha256'], $scopedKey);

        // Official Cloudinary Upload API signature:
        // Alphabetically sorted signed parameters (excluding file, cloud_name, resource_type, api_key) + api_secret -> sha1
        $signedParams = [
            'folder' => $folder,
            'overwrite' => 'false',
            'public_id' => $publicId,
            'timestamp' => (string) $timestamp,
            'unique_filename' => 'false',
        ];
        $signature = $this->signParameters($signedParams, $this->apiSecret());

        $endpoint = rtrim((string) config('media.cloudinary.upload_endpoint', 'https://api.cloudinary.com/v1_1'), '/')
            .'/'.rawurlencode($this->cloudName()).'/image/upload';
        $timeout = max(5, (int) config('media.cloudinary.timeout_seconds', 15));

        $binary = file_get_contents((string) $file->getRealPath());
        if ($binary === false) {
            throw new InvalidArgumentException('Không thể đọc dữ liệu ảnh đã tải lên.');
        }

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->attach('file', $binary, $this->safeFilename($file, $inspection['format']))
                ->post($endpoint, array_merge($signedParams, [
                    'api_key' => $this->apiKey(),
                    'signature' => $signature,
                ]));
        } catch (ConnectionException $e) {
            throw new RuntimeException('Kết nối tới Cloudinary bị gián đoạn hoặc quá thời gian chờ (ảnh cũ được giữ nguyên).', 0, $e);
        }

        if (! $response->successful()) {
            $apiError = (string) data_get($response->json(), 'error.message', 'Cloudinary trả về mã lỗi HTTP '.$response->status());
            throw new RuntimeException('Tải ảnh lên Cloudinary thất bại (ảnh cũ được giữ nguyên): '.$apiError);
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            throw new RuntimeException('Phản hồi từ Cloudinary không phải JSON hợp lệ.');
        }

        $secureUrl = trim((string) ($payload['secure_url'] ?? ''));
        if (! str_starts_with($secureUrl, 'https://') || ! $this->urlHelper->isCloudinaryUrl($secureUrl)) {
            throw new RuntimeException('Cloudinary không trả về secure_url HTTPS hợp lệ trên domain phân phối tin cậy.');
        }

        $returnedPublicId = trim((string) ($payload['public_id'] ?? ''));
        if ($returnedPublicId === '') {
            throw new RuntimeException('Phản hồi Cloudinary thiếu trường public_id.');
        }

        try {
            $asset = MediaAsset::create([
                'provider' => 'cloudinary',
                'scope' => $scope,
                'public_id' => mb_substr($returnedPublicId, 0, 255),
                'asset_id' => isset($payload['asset_id']) ? mb_substr((string) $payload['asset_id'], 0, 128) : null,
                'version' => isset($payload['version']) ? mb_substr((string) $payload['version'], 0, 64) : null,
                'secure_url' => mb_substr($secureUrl, 0, 500),
                'width' => isset($payload['width']) && is_numeric($payload['width']) ? (int) $payload['width'] : $inspection['width'],
                'height' => isset($payload['height']) && is_numeric($payload['height']) ? (int) $payload['height'] : $inspection['height'],
                'bytes' => isset($payload['bytes']) && is_numeric($payload['bytes']) ? (int) $payload['bytes'] : $inspection['bytes'],
                'format' => isset($payload['format']) ? mb_substr(strtolower((string) $payload['format']), 0, 32) : $inspection['format'],
                'mime_type' => $inspection['mime'],
                'sha256' => $inspection['sha256'],
                'idempotency_key' => $scopedKey,
                'uploaded_by' => $actor->id,
                'metadata_json' => [
                    'resource_type' => (string) ($payload['resource_type'] ?? 'image'),
                    'original_filename' => mb_substr((string) $file->getClientOriginalName(), 0, 180),
                    'etag' => isset($payload['etag']) ? (string) $payload['etag'] : null,
                    'folder' => $folder,
                    'client_idempotency_key' => $rawClientKey,
                ],
            ]);
        } catch (QueryException|BulkWriteException $e) {
            // Handle concurrent race on unique `idempotency_key` cleanly
            if ($scopedKey !== null) {
                $existing = $this->resolveExistingIdempotentAsset($scopedKey, $scope, (int) $actor->id, $inspection['sha256']);
                if ($existing !== null) {
                    return ['asset' => $existing, 'replayed' => true];
                }
            }

            throw $e;
        }

        return ['asset' => $asset, 'replayed' => false];
    }

    /**
     * Upload raw processed image bytes (e.g. background-removed PNG) directly to Cloudinary
     * via signed server-side upload and persist ONLY metadata + HTTPS `secure_url` in `media_assets`.
     *
     * @param  array<string, mixed>  $extraMetadata
     */
    public function uploadRawPublicImageBinary(
        string $binary,
        string $scope,
        string $slugHint,
        ?User $actor = null,
        string $format = 'png',
        string $mimeType = 'image/png',
        ?int $width = null,
        ?int $height = null,
        array $extraMetadata = [],
        bool $overwrite = true
    ): MediaAsset {
        $scopeConfig = $this->assertAllowedPublicScope($scope);

        if ($binary === '') {
            throw new InvalidArgumentException('Dữ liệu nhị phân ảnh rỗng, không thể tải lên Cloudinary.');
        }

        $maxBytes = (int) config('media.validation.max_bytes', 5 * 1024 * 1024);
        if (strlen($binary) > $maxBytes) {
            throw new InvalidArgumentException('Ảnh vượt quá giới hạn dung lượng 5MB để tải lên Cloudinary.');
        }

        if (! $this->isConfigured()) {
            throw new RuntimeException('Cloudinary chưa được cấu hình thông tin xác thực máy chủ (CLOUDINARY_CLOUD_NAME / API_KEY / API_SECRET).');
        }

        $sha256 = hash('sha256', $binary);
        $cleanSlug = Str::slug($slugHint);
        if ($cleanSlug === '') {
            $cleanSlug = 'asset-'.substr($sha256, 0, 12);
        }
        $cleanSlug = mb_substr($cleanSlug, 0, 80);

        $timestamp = now()->timestamp;
        $baseFolder = trim((string) config('media.cloudinary.folder', 'elecweb-huit'), '/');
        $folder = trim($baseFolder.'/'.$scopeConfig['subfolder'], '/');
        $publicId = $cleanSlug.'-'.substr($sha256, 0, 8);

        $signedParams = [
            'folder' => $folder,
            'overwrite' => $overwrite ? 'true' : 'false',
            'public_id' => $publicId,
            'timestamp' => (string) $timestamp,
            'unique_filename' => 'false',
        ];
        $signature = $this->signParameters($signedParams, $this->apiSecret());

        $endpoint = rtrim((string) config('media.cloudinary.upload_endpoint', 'https://api.cloudinary.com/v1_1'), '/')
            .'/'.rawurlencode($this->cloudName()).'/image/upload';
        $timeout = max(5, (int) config('media.cloudinary.timeout_seconds', 15));

        $cleanExt = preg_replace('/[^a-z0-9]/', '', strtolower($format)) ?: 'png';

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->attach('file', $binary, $cleanSlug.'.'.$cleanExt)
                ->post($endpoint, array_merge($signedParams, [
                    'api_key' => $this->apiKey(),
                    'signature' => $signature,
                ]));
        } catch (ConnectionException $e) {
            throw new RuntimeException('Kết nối tới Cloudinary bị gián đoạn hoặc quá thời gian chờ.', 0, $e);
        }

        if (! $response->successful()) {
            $apiError = (string) data_get($response->json(), 'error.message', 'Cloudinary trả về mã lỗi HTTP '.$response->status());
            throw new RuntimeException('Tải ảnh lên Cloudinary thất bại: '.$apiError);
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            throw new RuntimeException('Phản hồi từ Cloudinary không phải JSON hợp lệ.');
        }

        $secureUrl = trim((string) ($payload['secure_url'] ?? ''));
        if (! str_starts_with($secureUrl, 'https://') || ! $this->urlHelper->isCloudinaryUrl($secureUrl)) {
            throw new RuntimeException('Cloudinary không trả về secure_url HTTPS hợp lệ trên domain phân phối tin cậy.');
        }

        $returnedPublicId = trim((string) ($payload['public_id'] ?? ''));
        if ($returnedPublicId === '') {
            throw new RuntimeException('Phản hồi Cloudinary thiếu trường public_id.');
        }

        return MediaAsset::updateOrCreate(
            [
                'provider' => 'cloudinary',
                'public_id' => mb_substr($returnedPublicId, 0, 255),
            ],
            [
                'scope' => $scope,
                'asset_id' => isset($payload['asset_id']) ? mb_substr((string) $payload['asset_id'], 0, 128) : null,
                'version' => isset($payload['version']) ? mb_substr((string) $payload['version'], 0, 64) : null,
                'secure_url' => mb_substr($secureUrl, 0, 500),
                'width' => isset($payload['width']) && is_numeric($payload['width']) ? (int) $payload['width'] : $width,
                'height' => isset($payload['height']) && is_numeric($payload['height']) ? (int) $payload['height'] : $height,
                'bytes' => isset($payload['bytes']) && is_numeric($payload['bytes']) ? (int) $payload['bytes'] : strlen($binary),
                'format' => isset($payload['format']) ? mb_substr(strtolower((string) $payload['format']), 0, 32) : $cleanExt,
                'mime_type' => $mimeType,
                'sha256' => $sha256,
                'idempotency_key' => null,
                'uploaded_by' => $actor?->id,
                'metadata_json' => array_merge([
                    'resource_type' => (string) ($payload['resource_type'] ?? 'image'),
                    'etag' => isset($payload['etag']) ? (string) $payload['etag'] : null,
                    'folder' => $folder,
                ], $extraMetadata),
            ]
        );
    }

    /**
     * Store a validated public image on local `public` disk and record a `MediaAsset` row
     * (used when `MEDIA_PUBLIC_DRIVER=local`). Still enforces exact same MIME/magic/size/dimension guards!
     */
    public function storeLocalPublicImage(UploadedFile $file, string $scope, User $actor): MediaAsset
    {
        $scopeConfig = $this->assertAllowedPublicScope($scope);
        $inspection = $this->inspectAndValidateImage($file);

        $storedRelative = $file->store($scopeConfig['subfolder'], 'public');
        if (! is_string($storedRelative) || $storedRelative === '') {
            throw new RuntimeException('Không thể lưu tệp ảnh cục bộ.');
        }

        return MediaAsset::create([
            'provider' => 'local',
            'scope' => $scope,
            'public_id' => $storedRelative,
            'asset_id' => null,
            'version' => null,
            'secure_url' => '/storage/'.$storedRelative,
            'width' => $inspection['width'],
            'height' => $inspection['height'],
            'bytes' => $inspection['bytes'],
            'format' => $inspection['format'],
            'mime_type' => $inspection['mime'],
            'sha256' => $inspection['sha256'],
            'idempotency_key' => null,
            'uploaded_by' => $actor->id,
            'metadata_json' => [
                'original_filename' => mb_substr((string) $file->getClientOriginalName(), 0, 180),
            ],
        ]);
    }

    /**
     * Generate official Cloudinary SHA-1 signature for signed upload parameters.
     *
     * @param  array<string, string>  $params
     */
    public function signParameters(array $params, string $apiSecret): string
    {
        $filtered = [];
        foreach ($params as $key => $val) {
            if (in_array($key, ['file', 'cloud_name', 'resource_type', 'api_key'], true)) {
                continue;
            }
            if ($val === '') {
                continue;
            }
            $filtered[$key] = $val;
        }

        ksort($filtered, SORT_STRING);
        $pairs = [];
        foreach ($filtered as $key => $val) {
            $pairs[] = "{$key}={$val}";
        }

        return sha1(implode('&', $pairs).$apiSecret);
    }

    /**
     * Strict public scope whitelist — explicitly rejects any private document scope.
     *
     * @return array{subfolder: string, permissions: list<string>}
     */
    public function assertAllowedPublicScope(string $scope): array
    {
        $scopes = (array) config('media.public_scopes', []);
        if (! array_key_exists($scope, $scopes) || ! is_array($scopes[$scope])) {
            throw new InvalidArgumentException("Phạm vi tải ảnh '{$scope}' không thuộc danh sách media công khai được phép (tài liệu riêng tư HUIT/B2B/PO/RMA tuyệt đối không đẩy lên Cloudinary).");
        }

        return $scopes[$scope];
    }

    /**
     * Validate file size, magic bytes, finfo MIME type, and image pixel dimensions.
     *
     * @return array{mime: string, format: string, width: ?int, height: ?int, bytes: int, sha256: string}
     */
    public function inspectAndValidateImage(UploadedFile $file): array
    {
        if (! $file->isValid()) {
            throw new InvalidArgumentException('Tệp ảnh tải lên không hợp lệ hoặc bị gián đoạn.');
        }

        $path = $file->getRealPath();
        if ($path === false || ! is_readable($path)) {
            throw new InvalidArgumentException('Không thể đọc tệp ảnh tạm trên máy chủ.');
        }

        $bytes = (int) filesize($path);
        $maxBytes = (int) config('media.validation.max_bytes', 5 * 1024 * 1024);
        if ($bytes <= 0 || $bytes > $maxBytes) {
            throw new InvalidArgumentException('Dung lượng ảnh phải lớn hơn 0 và không vượt quá '.(int) round($maxBytes / 1048576).' MB.');
        }

        $handle = fopen($path, 'rb');
        $header = $handle ? (string) fread($handle, 32) : '';
        if ($handle) {
            fclose($handle);
        }

        $magic = $this->detectMagicImageType($header);
        if ($magic === null) {
            throw new InvalidArgumentException('Chữ ký byte (magic bytes) của tệp không phải ảnh JPG, PNG, WebP hoặc AVIF hợp lệ.');
        }

        $allowedMimes = (array) config('media.validation.allowed_mimes', ['image/jpeg', 'image/png', 'image/webp', 'image/avif']);
        if (! in_array($magic['mime'], $allowedMimes, true)) {
            throw new InvalidArgumentException("Định dạng ảnh '{$magic['mime']}' không được cho phép.");
        }

        $finfoMime = (string) ($file->getMimeType() ?? '');
        if ($finfoMime !== '' && ! in_array($finfoMime, array_merge($allowedMimes, ['application/octet-stream']), true)) {
            if (! ($magic['format'] === 'avif' && str_contains($finfoMime, 'octet-stream'))) {
                throw new InvalidArgumentException("MIME thực tế '{$finfoMime}' không khớp ảnh hợp lệ.");
            }
        }

        $minW = (int) config('media.validation.min_width', 32);
        $minH = (int) config('media.validation.min_height', 32);
        $maxW = (int) config('media.validation.max_width', 6000);
        $maxH = (int) config('media.validation.max_height', 6000);

        $width = null;
        $height = null;
        $sizeInfo = @getimagesize($path);
        if (is_array($sizeInfo) && isset($sizeInfo[0], $sizeInfo[1])) {
            $width = (int) $sizeInfo[0];
            $height = (int) $sizeInfo[1];
        } elseif ($magic['format'] !== 'avif') {
            throw new InvalidArgumentException('Không thể đọc kích thước ảnh (tệp ảnh có thể bị hỏng).');
        }

        if ($width !== null && $height !== null) {
            if ($width < $minW || $height < $minH) {
                throw new InvalidArgumentException("Kích thước ảnh ({$width}×{$height}px) quá nhỏ; tối thiểu {$minW}×{$minH}px.");
            }
            if ($width > $maxW || $height > $maxH) {
                throw new InvalidArgumentException("Kích thước ảnh ({$width}×{$height}px) vượt giới hạn tối đa {$maxW}×{$maxH}px.");
            }
        }

        $sha256 = hash_file('sha256', $path) ?: hash('sha256', $header.(string) $bytes);

        return [
            'mime' => $magic['mime'],
            'format' => $magic['format'],
            'width' => $width,
            'height' => $height,
            'bytes' => $bytes,
            'sha256' => $sha256,
        ];
    }

    private function buildScopedIdempotencyKey(int $actorId, string $scope, string $rawClientKey): string
    {
        return hash('sha256', "actor:{$actorId}|scope:{$scope}|key:{$rawClientKey}");
    }

    private function resolveExistingIdempotentAsset(string $scopedKey, string $scope, int $actorId, string $fileSha256): ?MediaAsset
    {
        $existing = MediaAsset::query()->where('idempotency_key', $scopedKey)->first();
        if ($existing === null) {
            return null;
        }

        if (
            (string) $existing->scope !== $scope
            || (int) $existing->uploaded_by !== $actorId
            || (string) $existing->sha256 !== $fileSha256
        ) {
            throw new MediaIdempotencyConflictException('Khóa idempotency_key này đã được sử dụng cho một tệp ảnh khác. Vui lòng tạo khóa mới cho nội dung khác.');
        }

        return $existing;
    }

    /**
     * @return ?array{mime: string, format: string}
     */
    private function detectMagicImageType(string $header): ?array
    {
        if (strlen($header) < 12) {
            return null;
        }

        // JPEG: FF D8 FF
        if (str_starts_with($header, "\xFF\xD8\xFF")) {
            return ['mime' => 'image/jpeg', 'format' => 'jpg'];
        }

        // PNG: 89 50 4E 47 0D 0A 1A 0A
        if (str_starts_with($header, "\x89PNG\r\n\x1A\n")) {
            return ['mime' => 'image/png', 'format' => 'png'];
        }

        // WebP: RIFF....WEBP
        if (substr($header, 0, 4) === 'RIFF' && substr($header, 8, 4) === 'WEBP') {
            return ['mime' => 'image/webp', 'format' => 'webp'];
        }

        // AVIF: ISO BMFF ftyp box with avif or avis brand
        if (substr($header, 4, 4) === 'ftyp' && in_array(substr($header, 8, 4), ['avif', 'avis'], true)) {
            return ['mime' => 'image/avif', 'format' => 'avif'];
        }

        return null;
    }

    private function generatePublicId(string $scope, string $sha256, ?string $scopedKey): string
    {
        if ($scopedKey !== null) {
            // Deterministic per (actor, scope, key, content) so retries with overwrite=false stay safe
            return Str::slug($scope).'-'.substr(hash('sha256', $scopedKey.':'.$sha256), 0, 24);
        }

        return Str::slug($scope).'-'.substr($sha256, 0, 16).'-'.strtolower(Str::random(6));
    }

    private function safeFilename(UploadedFile $file, string $format): string
    {
        $base = Str::slug(pathinfo((string) $file->getClientOriginalName(), PATHINFO_FILENAME));
        if ($base === '') {
            $base = 'elecweb-image';
        }

        return mb_substr($base, 0, 80).'.'.$format;
    }

    private function cloudName(): string
    {
        return trim((string) config('media.cloudinary.cloud_name', ''));
    }

    private function apiKey(): string
    {
        return trim((string) config('media.cloudinary.api_key', ''));
    }

    private function apiSecret(): string
    {
        return trim((string) config('media.cloudinary.api_secret', ''));
    }
}
