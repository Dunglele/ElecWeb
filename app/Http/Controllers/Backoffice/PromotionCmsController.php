<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\CmsContent;
use App\Models\Coupon;
use App\Models\MediaAsset;
use App\Models\Product;
use App\Services\Backoffice\AuditLogger;
use App\Services\Catalog\CmsReadService;
use App\Services\Media\CloudinarySignedUploadService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use RuntimeException;

class PromotionCmsController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly CmsReadService $cmsRead,
        private readonly ?CloudinarySignedUploadService $mediaUpload = null,
    ) {}

    public function promotions(): View
    {
        $coupons = Coupon::query()->withCount('usages')->latest('id')->get();

        return view('admin.promotions.index', [
            'activeTab' => 'promotions',
            'coupons' => $coupons,
        ]);
    }

    public function storePromotion(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:64', 'unique:coupons,code'],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'discount_type' => ['required', 'string', Rule::in(['percent', 'fixed'])],
            'discount_value' => ['required', 'numeric', 'min:0.01'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'eligible_account_type' => ['nullable', 'string', Rule::in(['all', 'individual', 'huit_student', 'b2b'])],
            'applicable_category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_user_limit' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($validated['discount_type'] === 'percent' && (float) $validated['discount_value'] > 100) {
            return redirect('/admin/promotions')->withErrors(['discount_value' => 'Giảm giá theo phần trăm không được vượt quá 100%.']);
        }

        $coupon = Coupon::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'discount_type' => $validated['discount_type'],
            'discount_value' => Product::roundDecimalHalfUp((string) $validated['discount_value'], 2),
            'max_discount_amount' => isset($validated['max_discount_amount']) ? Product::roundDecimalHalfUp((string) $validated['max_discount_amount'], 2) : null,
            'eligible_account_type' => $validated['eligible_account_type'] ?? 'all',
            'applicable_category_id' => $validated['applicable_category_id'] ?? null,
            'min_order_amount' => Product::roundDecimalHalfUp((string) ($validated['min_order_amount'] ?? '0'), 2),
            'usage_limit' => $validated['usage_limit'] ?? null,
            'per_user_limit' => $validated['per_user_limit'] ?? 1,
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ]);

        $this->auditLogger->record($request->user(), 'promotions', 'coupon.created', Coupon::class, (int) $coupon->id, null, $coupon->only(['code', 'discount_type', 'discount_value', 'is_active']), $request);

        return redirect('/admin/promotions')->with('status', "Đã tạo mã khuyến mãi {$coupon->code}.");
    }

    public function updatePromotion(Request $request, Coupon $coupon): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:64', Rule::unique('coupons', 'code')->ignore($coupon->id)],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'discount_type' => ['required', 'string', Rule::in(['percent', 'fixed'])],
            'discount_value' => ['required', 'numeric', 'min:0.01'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'eligible_account_type' => ['nullable', 'string', Rule::in(['all', 'individual', 'huit_student', 'b2b'])],
            'applicable_category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_user_limit' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($validated['discount_type'] === 'percent' && (float) $validated['discount_value'] > 100) {
            return redirect('/admin/promotions')->withErrors(['discount_value' => 'Giảm giá theo phần trăm không được vượt quá 100%.']);
        }

        $oldSnapshot = $coupon->only(['code', 'name', 'discount_type', 'discount_value', 'eligible_account_type', 'is_active']);

        $coupon->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'description' => array_key_exists('description', $validated) ? $validated['description'] : $coupon->description,
            'discount_type' => $validated['discount_type'],
            'discount_value' => Product::roundDecimalHalfUp((string) $validated['discount_value'], 2),
            'max_discount_amount' => array_key_exists('max_discount_amount', $validated)
                ? ($validated['max_discount_amount'] !== null ? Product::roundDecimalHalfUp((string) $validated['max_discount_amount'], 2) : null)
                : $coupon->max_discount_amount,
            'eligible_account_type' => $validated['eligible_account_type'] ?? $coupon->eligible_account_type,
            'applicable_category_id' => array_key_exists('applicable_category_id', $validated) ? $validated['applicable_category_id'] : $coupon->applicable_category_id,
            'min_order_amount' => array_key_exists('min_order_amount', $validated)
                ? Product::roundDecimalHalfUp((string) ($validated['min_order_amount'] ?? '0'), 2)
                : $coupon->min_order_amount,
            'usage_limit' => array_key_exists('usage_limit', $validated) ? $validated['usage_limit'] : $coupon->usage_limit,
            'per_user_limit' => array_key_exists('per_user_limit', $validated) ? ($validated['per_user_limit'] ?? 1) : $coupon->per_user_limit,
            'starts_at' => array_key_exists('starts_at', $validated) ? $validated['starts_at'] : $coupon->starts_at,
            'ends_at' => array_key_exists('ends_at', $validated) ? $validated['ends_at'] : $coupon->ends_at,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : (bool) $coupon->is_active,
        ]);

        $this->auditLogger->record($request->user(), 'promotions', 'coupon.updated', Coupon::class, (int) $coupon->id, $oldSnapshot, $coupon->only(['code', 'name', 'discount_type', 'discount_value', 'eligible_account_type', 'is_active']), $request);

        return redirect('/admin/promotions')->with('status', "Đã cập nhật mã khuyến mãi {$coupon->code}.");
    }

    public function destroyPromotion(Request $request, Coupon $coupon): RedirectResponse
    {
        $code = $coupon->code;
        $hasUsage = $coupon->usages()->exists() || (int) $coupon->used_count > 0;

        if ($hasUsage) {
            $oldActive = (bool) $coupon->is_active;
            $coupon->update(['is_active' => false]);

            $this->auditLogger->record(
                $request->user(),
                'promotions',
                'coupon.deactivated',
                Coupon::class,
                (int) $coupon->id,
                ['code' => $code, 'is_active' => $oldActive],
                ['code' => $code, 'is_active' => false],
                $request
            );

            return redirect('/admin/promotions')->with('status', "Mã {$code} đã từng được sử dụng nên đã chuyển sang ngừng kích hoạt (bảo toàn lịch sử đơn hàng).");
        }

        $snapshot = $coupon->only(['id', 'code', 'name', 'discount_type', 'discount_value']);
        $id = (int) $coupon->id;
        $coupon->delete();

        $this->auditLogger->record($request->user(), 'promotions', 'coupon.deleted', Coupon::class, $id, $snapshot, null, $request);

        return redirect('/admin/promotions')->with('status', "Đã xóa mã khuyến mãi {$code}.");
    }

    public function cms(): View
    {
        $cmsItems = CmsContent::query()->latest('id')->get();

        return view('admin.promotions.index', [
            'activeTab' => 'cms',
            'cmsItems' => $cmsItems,
        ]);
    }

    public function storeCms(Request $request): RedirectResponse
    {
        $validated = $this->validateCmsRequest($request);

        try {
            $resolved = $this->resolveCmsMediaAndMetadata($request, $validated, null);
        } catch (InvalidArgumentException $e) {
            return redirect('/admin/cms')->withErrors([$resolvedField = $this->errorFieldForCms($e->getMessage()) => $e->getMessage()]);
        } catch (RuntimeException $e) {
            return redirect('/admin/cms')->withErrors(['desktop_image_file' => $e->getMessage()]);
        }

        $slug = Str::slug($validated['slug']);
        $status = $validated['status'] ?? 'published';
        $publishedAt = filled($validated['published_at'] ?? null)
            ? Carbon::parse((string) $validated['published_at'])
            : ($status === 'published' ? now() : null);

        $item = CmsContent::updateOrCreate(
            ['slug' => $slug],
            [
                'type' => $validated['type'],
                'title' => trim($validated['title']),
                'summary' => $validated['summary'] ?? null,
                'body' => $validated['body'] ?? null,
                'image_path' => $resolved['image_path'],
                'link_url' => $resolved['link_url'],
                'status' => $status,
                'sort_order' => isset($validated['sort_order']) ? (int) $validated['sort_order'] : 0,
                'published_at' => $publishedAt,
                'author_id' => $request->user()->id,
                'metadata_json' => $resolved['metadata_json'],
            ]
        );

        $this->cmsRead->resetRequestCache();

        $this->auditLogger->record($request->user(), 'cms', 'cms.saved', CmsContent::class, (int) $item->id, null, $item->only(['type', 'slug', 'status', 'image_path', 'link_url', 'author_id', 'metadata_json']), $request);

        return redirect('/admin/cms')->with('status', "Đã lưu nội dung CMS \"{$item->title}\".");
    }

    public function updateCms(Request $request, CmsContent $cmsContent): RedirectResponse
    {
        $validated = $this->validateCmsRequest($request, $cmsContent);

        try {
            $resolved = $this->resolveCmsMediaAndMetadata($request, $validated, $cmsContent);
        } catch (InvalidArgumentException $e) {
            return redirect('/admin/cms')->withErrors([$this->errorFieldForCms($e->getMessage()) => $e->getMessage()]);
        } catch (RuntimeException $e) {
            // Retain existing CMS desktop/mobile images untouched on upload failure!
            return redirect('/admin/cms')->withErrors(['desktop_image_file' => $e->getMessage()]);
        }

        $oldSnapshot = $cmsContent->only(['type', 'title', 'slug', 'status', 'image_path', 'link_url', 'metadata_json']);
        $newSlug = Str::slug($validated['slug']);

        $publishedAt = array_key_exists('published_at', $validated)
            ? (filled($validated['published_at']) ? Carbon::parse((string) $validated['published_at']) : null)
            : ($validated['status'] === 'published' ? ($cmsContent->published_at ?? now()) : null);

        $cmsContent->update([
            'type' => $validated['type'],
            'title' => trim($validated['title']),
            'slug' => $newSlug !== '' ? $newSlug : $cmsContent->slug,
            'summary' => array_key_exists('summary', $validated) ? $validated['summary'] : $cmsContent->summary,
            'body' => array_key_exists('body', $validated) ? $validated['body'] : $cmsContent->body,
            'image_path' => $resolved['image_path'],
            'link_url' => $resolved['link_url'],
            'status' => $validated['status'],
            'sort_order' => array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null
                ? (int) $validated['sort_order']
                : (int) $cmsContent->sort_order,
            'published_at' => $publishedAt,
            'author_id' => $cmsContent->author_id ?? $request->user()->id,
            'metadata_json' => $resolved['metadata_json'],
        ]);

        $this->cmsRead->resetRequestCache();

        $this->auditLogger->record($request->user(), 'cms', 'cms.updated', CmsContent::class, (int) $cmsContent->id, $oldSnapshot, $cmsContent->only(['type', 'title', 'slug', 'status', 'image_path', 'link_url', 'metadata_json']), $request);

        return redirect('/admin/cms')->with('status', "Đã cập nhật nội dung CMS \"{$cmsContent->title}\".");
    }

    public function reorderCms(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['nullable', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:cms_contents,id'],
            'items' => ['nullable', 'array', 'min:1'],
            'items.*.id' => ['required_with:items', 'integer', 'exists:cms_contents,id'],
            'items.*.sort_order' => ['required_with:items', 'integer', 'min:0', 'max:10000'],
        ]);

        $orderMap = [];
        if (! empty($validated['ids'])) {
            foreach (array_values($validated['ids']) as $idx => $id) {
                $orderMap[(int) $id] = $idx + 1;
            }
        } elseif (! empty($validated['items'])) {
            foreach ($validated['items'] as $row) {
                $orderMap[(int) $row['id']] = (int) $row['sort_order'];
            }
        } else {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Cần truyền danh sách ids hoặc items để sắp xếp lại thứ tự.'], 422);
            }

            return redirect('/admin/cms')->withErrors(['cms' => 'Cần truyền danh sách thứ tự slide CMS.']);
        }

        $oldOrders = CmsContent::query()
            ->whereIn('id', array_keys($orderMap))
            ->pluck('sort_order', 'id')
            ->all();

        DB::transaction(function () use ($orderMap): void {
            foreach ($orderMap as $id => $sortOrder) {
                CmsContent::query()->whereKey($id)->update(['sort_order' => $sortOrder]);
            }
        });

        $this->cmsRead->resetRequestCache();

        $this->auditLogger->record(
            $request->user(),
            'cms',
            'cms.reordered',
            CmsContent::class,
            null,
            ['sort_orders' => $oldOrders],
            ['sort_orders' => $orderMap],
            $request
        );

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'sort_orders' => $orderMap]);
        }

        return redirect('/admin/cms')->with('status', 'Đã cập nhật thứ tự hiển thị nội dung CMS.');
    }

    public function destroyCms(Request $request, CmsContent $cmsContent): RedirectResponse
    {
        $snapshot = $cmsContent->only(['id', 'type', 'title', 'slug', 'status']);
        $title = $cmsContent->title;
        $id = (int) $cmsContent->id;
        $cmsContent->delete();
        $this->cmsRead->resetRequestCache();

        $this->auditLogger->record($request->user(), 'cms', 'cms.deleted', CmsContent::class, $id, $snapshot, null, $request);

        return redirect('/admin/cms')->with('status', "Đã xóa nội dung CMS \"{$title}\".");
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCmsRequest(Request $request, ?CmsContent $existing = null): array
    {
        return $request->validate([
            'type' => ['required', 'string', Rule::in(['hero_banner', 'utility_notice', 'tech_article', 'guide', 'faq', 'policy'])],
            'title' => ['required', 'string', 'min:2', 'max:255'],
            'slug' => array_values(array_filter([
                'required',
                'string',
                'min:2',
                'max:180',
                $existing !== null ? Rule::unique('cms_contents', 'slug')->ignore($existing->id) : null,
            ])),
            'summary' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'string', 'max:20000'],
            'image_path' => ['nullable', 'string', 'max:500'],
            'mobile_image_path' => ['nullable', 'string', 'max:500'],
            'desktop_image_file' => ['nullable', 'file', 'max:5120'],
            'mobile_image_file' => ['nullable', 'file', 'max:5120'],
            'desktop_asset_id' => ['nullable', 'integer', 'exists:media_assets,id'],
            'mobile_asset_id' => ['nullable', 'integer', 'exists:media_assets,id'],
            'link_url' => ['nullable', 'string', 'max:500'],
            'alt' => ['nullable', 'string', 'max:255'],
            'focal_point' => ['nullable', 'string', 'max:32'],
            'cta_label' => ['nullable', 'string', 'max:80'],
            'secondary_cta_label' => ['nullable', 'string', 'max:80'],
            'secondary_cta_url' => ['nullable', 'string', 'max:500'],
            'badge_label' => ['nullable', 'string', 'max:80'],
            'status' => [$existing !== null ? 'required' : 'nullable', 'string', Rule::in(['draft', 'published', 'archived'])],
            'published_at' => ['nullable', 'date'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);
    }

    /**
     * Validate URLs/images, upload desktop/mobile banner files if provided (retaining old images on error!),
     * and merge rich `hero_banner` metadata into `metadata_json`.
     *
     * @param  array<string, mixed>  $validated
     * @return array{image_path: ?string, link_url: ?string, metadata_json: ?array<string, mixed>}
     */
    private function resolveCmsMediaAndMetadata(Request $request, array $validated, ?CmsContent $existing): array
    {
        $meta = is_array($existing?->metadata_json) ? $existing->metadata_json : [];
        $uploader = $this->mediaUpload ?? app(CloudinarySignedUploadService::class);

        // 1. Validate safe primary CTA link_url
        if (array_key_exists('link_url', $validated)) {
            $rawLink = trim((string) ($validated['link_url'] ?? ''));
            $safeLink = $rawLink !== '' ? $this->cmsRead->sanitizeSafeUrl($rawLink) : null;
            if ($rawLink !== '' && $safeLink === null) {
                throw new InvalidArgumentException('link_url: Liên kết CMS không hợp lệ (chỉ chấp nhận đường dẫn nội bộ /... hoặc http(s)://, cấm javascript:/data:).');
            }
        } else {
            $safeLink = $existing?->link_url;
        }

        // 2. Validate safe secondary CTA URL
        if (array_key_exists('secondary_cta_url', $validated)) {
            $rawSec = trim((string) ($validated['secondary_cta_url'] ?? ''));
            $safeSec = $rawSec !== '' ? $this->cmsRead->sanitizeSafeUrl($rawSec) : null;
            if ($rawSec !== '' && $safeSec === null) {
                throw new InvalidArgumentException('secondary_cta_url: Liên kết CTA phụ không hợp lệ (cấm javascript:/data:).');
            }
            $meta['secondary_cta_url'] = $safeSec;
        }

        // 3. Resolve desktop image (uploaded file > media_asset_id > image_path URL > existing)
        $safeDesktopImage = $existing?->image_path;
        if ($request->hasFile('desktop_image_file')) {
            $scope = $validated['type'] === 'hero_banner' ? 'cms_banner_desktop' : 'cms_article_image';
            $asset = $uploader->shouldUseCloudinary()
                ? $uploader->uploadPublicImage($request->file('desktop_image_file'), $scope, $request->user())['asset']
                : $uploader->storeLocalPublicImage($request->file('desktop_image_file'), $scope, $request->user());
            $safeDesktopImage = (string) $asset->secure_url;
            $meta['desktop_asset_id'] = (int) $asset->id;
            $meta['width'] = $asset->width;
            $meta['height'] = $asset->height;
        } elseif (! empty($validated['desktop_asset_id'])) {
            $asset = MediaAsset::query()->findOrFail((int) $validated['desktop_asset_id']);
            $safeDesktopImage = (string) $asset->secure_url;
            $meta['desktop_asset_id'] = (int) $asset->id;
            $meta['width'] = $asset->width;
            $meta['height'] = $asset->height;
        } elseif (array_key_exists('image_path', $validated)) {
            $rawImage = trim((string) ($validated['image_path'] ?? ''));
            $safeImage = $rawImage !== '' ? $this->cmsRead->sanitizeSafeImagePath($rawImage) : null;
            if ($rawImage !== '' && $safeImage === null) {
                throw new InvalidArgumentException('image_path: Đường dẫn ảnh CMS không hợp lệ (chỉ chấp nhận đường dẫn tương đối /... an toàn hoặc http(s)://).');
            }
            $safeDesktopImage = $safeImage;
        }

        // 4. Resolve optional mobile banner image
        if ($request->hasFile('mobile_image_file')) {
            $asset = $uploader->shouldUseCloudinary()
                ? $uploader->uploadPublicImage($request->file('mobile_image_file'), 'cms_banner_mobile', $request->user())['asset']
                : $uploader->storeLocalPublicImage($request->file('mobile_image_file'), 'cms_banner_mobile', $request->user());
            $meta['mobile_image_path'] = (string) $asset->secure_url;
            $meta['mobile_asset_id'] = (int) $asset->id;
            $meta['mobile_width'] = $asset->width;
            $meta['mobile_height'] = $asset->height;
        } elseif (! empty($validated['mobile_asset_id'])) {
            $asset = MediaAsset::query()->findOrFail((int) $validated['mobile_asset_id']);
            $meta['mobile_image_path'] = (string) $asset->secure_url;
            $meta['mobile_asset_id'] = (int) $asset->id;
        } elseif (array_key_exists('mobile_image_path', $validated)) {
            $rawMob = trim((string) ($validated['mobile_image_path'] ?? ''));
            $safeMob = $rawMob !== '' ? $this->cmsRead->sanitizeSafeImagePath($rawMob) : null;
            if ($rawMob !== '' && $safeMob === null) {
                throw new InvalidArgumentException('mobile_image_path: Đường dẫn ảnh mobile không hợp lệ.');
            }
            $meta['mobile_image_path'] = $safeMob;
        }

        // 5. Merge optional hero_banner metadata fields
        if (array_key_exists('alt', $validated)) {
            $meta['alt'] = trim((string) ($validated['alt'] ?? '')) ?: null;
        }
        if (array_key_exists('focal_point', $validated)) {
            $meta['focal_point'] = $this->cmsRead->sanitizeFocalPoint(isset($validated['focal_point']) ? (string) $validated['focal_point'] : null);
        }
        if (array_key_exists('cta_label', $validated)) {
            $meta['cta_label'] = trim((string) ($validated['cta_label'] ?? '')) ?: null;
        }
        if (array_key_exists('secondary_cta_label', $validated)) {
            $meta['secondary_cta_label'] = trim((string) ($validated['secondary_cta_label'] ?? '')) ?: null;
        }
        if (array_key_exists('badge_label', $validated)) {
            $meta['badge_label'] = trim((string) ($validated['badge_label'] ?? '')) ?: null;
        }

        $cleanMeta = array_filter($meta, static fn ($v): bool => $v !== null && $v !== '');

        return [
            'image_path' => $safeDesktopImage,
            'link_url' => $safeLink,
            'metadata_json' => $cleanMeta !== [] ? $cleanMeta : null,
        ];
    }

    private function errorFieldForCms(string $message): string
    {
        foreach (['image_path', 'mobile_image_path', 'link_url', 'secondary_cta_url'] as $field) {
            if (str_starts_with($message, $field.':')) {
                return $field;
            }
        }

        return 'desktop_image_file';
    }
}
