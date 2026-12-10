<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Serves public database-backed PNG media assets (`provider = 'database'`) directly from `media_assets.binary_data`.
 */
class MediaAssetController extends Controller
{
    public function show(Request $request, int $mediaAsset, ?string $filename = null): Response
    {
        $publicScopes = array_keys((array) config('media.public_scopes', ['product_image' => []]));

        $asset = MediaAsset::query()
            ->whereKey($mediaAsset)
            ->where('provider', 'database')
            ->whereIn('scope', $publicScopes)
            ->first();

        if ($asset === null || ! is_string($asset->binary_data) || $asset->binary_data === '') {
            abort(404);
        }

        $etag = '"'.($asset->sha256 ?: hash('sha256', $asset->binary_data)).'"';
        if ($request->header('If-None-Match') === $etag) {
            return response('', 304, [
                'ETag' => $etag,
                'Cache-Control' => 'public, max-age=31536000, immutable',
            ]);
        }

        $mimeType = filled($asset->mime_type) ? (string) $asset->mime_type : 'image/png';
        $safeFilename = basename((string) ($filename ?: ($asset->public_id ?: 'asset-'.$asset->id.'.png')));
        if (! str_ends_with(strtolower($safeFilename), '.png') && $mimeType === 'image/png') {
            $safeFilename .= '.png';
        }

        return response($asset->binary_data, 200, [
            'Content-Type' => $mimeType,
            'Content-Length' => (string) strlen($asset->binary_data),
            'Content-Disposition' => 'inline; filename="'.$safeFilename.'"',
            'ETag' => $etag,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
