<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use App\Services\Backoffice\AuditLogger;
use App\Services\Media\CloudinarySignedUploadService;
use App\Services\Media\CloudinaryUrlHelper;
use App\Services\Media\MediaIdempotencyConflictException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class MediaUploadController extends Controller
{
    public function __construct(
        private readonly CloudinarySignedUploadService $uploadService,
        private readonly CloudinaryUrlHelper $urlHelper,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user === null || ! $user->is_active || ! $user->isAdmin()) {
            abort(403, 'Chỉ tài khoản quản trị mới có quyền tải ảnh lên.');
        }

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:5120'],
            'scope' => ['required', 'string', 'max:48'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ]);

        $scope = trim((string) $validated['scope']);

        try {
            $scopeConfig = $this->uploadService->assertAllowedPublicScope($scope);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => ['scope' => [$e->getMessage()]],
            ], 422);
        }

        // Scope-specific RBAC check (e.g., product_image -> products.create|products.update; cms_* -> cms.create|cms.update)
        $hasScopePerm = false;
        foreach ($scopeConfig['permissions'] as $perm) {
            if ($user->hasPermission($perm)) {
                $hasScopePerm = true;
                break;
            }
        }
        if (! $hasScopePerm) {
            abort(403, 'Tài khoản quản trị không đủ quyền cho phạm vi ảnh này.');
        }

        $idempotencyKey = $validated['idempotency_key']
            ?? ($request->header('X-Idempotency-Key') ?: null);

        try {
            $result = $this->uploadService->uploadPublicImage(
                $request->file('file'),
                $scope,
                $user,
                is_string($idempotencyKey) ? $idempotencyKey : null
            );
        } catch (MediaIdempotencyConflictException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => 'idempotency_conflict',
            ], 409);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => ['file' => [$e->getMessage()]],
            ], 422);
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => $this->uploadService->isConfigured() ? 'cloudinary_upload_failed' : 'cloudinary_unavailable',
            ], 503);
        }

        /** @var MediaAsset $asset */
        $asset = $result['asset'];
        $replayed = (bool) $result['replayed'];

        if (! $replayed) {
            $this->auditLogger->record(
                $user,
                'media',
                'media.uploaded',
                MediaAsset::class,
                (int) $asset->id,
                null,
                $asset->only(['provider', 'scope', 'public_id', 'asset_id', 'version', 'secure_url', 'width', 'height']),
                $request
            );
        }

        return response()->json([
            'asset' => [
                'id' => (int) $asset->id,
                'provider' => (string) $asset->provider,
                'scope' => (string) $asset->scope,
                'public_id' => $asset->public_id,
                'asset_id' => $asset->asset_id,
                'version' => $asset->version,
                'secure_url' => (string) $asset->secure_url,
                'optimized_url' => $this->urlHelper->transformUrl((string) $asset->secure_url),
                'srcset' => $this->urlHelper->buildSrcset((string) $asset->secure_url),
                'width' => $asset->width,
                'height' => $asset->height,
                'bytes' => $asset->bytes,
                'format' => $asset->format,
            ],
            'replayed' => $replayed,
        ], $replayed ? 200 : 201);
    }
}
