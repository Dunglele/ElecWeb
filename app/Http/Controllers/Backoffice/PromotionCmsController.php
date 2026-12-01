<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\CmsContent;
use App\Models\Coupon;
use App\Models\Product;
use App\Services\Backoffice\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PromotionCmsController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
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
        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(['hero_banner', 'utility_notice', 'faq', 'guide', 'policy'])],
            'title' => ['required', 'string', 'min:2', 'max:200'],
            'slug' => ['required', 'string', 'min:2', 'max:180'],
            'summary' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'string', 'max:20000'],
            'status' => ['nullable', 'string', Rule::in(['draft', 'published'])],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $slug = Str::slug($validated['slug']);
        $status = $validated['status'] ?? 'published';

        $item = CmsContent::updateOrCreate(
            ['slug' => $slug],
            [
                'type' => $validated['type'],
                'title' => trim($validated['title']),
                'summary' => $validated['summary'] ?? null,
                'body' => $validated['body'] ?? null,
                'status' => $status,
                'sort_order' => isset($validated['sort_order']) ? (int) $validated['sort_order'] : 0,
                'published_at' => $status === 'published' ? now() : null,
                'created_by' => $request->user()->id,
            ]
        );

        $this->auditLogger->record($request->user(), 'cms', 'cms.saved', CmsContent::class, (int) $item->id, null, $item->only(['type', 'slug', 'status']), $request);

        return redirect('/admin/cms')->with('status', "Đã lưu nội dung CMS \"{$item->title}\".");
    }

    public function updateCms(Request $request, CmsContent $cmsContent): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(['hero_banner', 'utility_notice', 'faq', 'guide', 'policy'])],
            'title' => ['required', 'string', 'min:2', 'max:200'],
            'slug' => ['required', 'string', 'min:2', 'max:180', Rule::unique('cms_contents', 'slug')->ignore($cmsContent->id)],
            'summary' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'string', 'max:20000'],
            'status' => ['required', 'string', Rule::in(['draft', 'published'])],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $oldSnapshot = $cmsContent->only(['type', 'title', 'slug', 'status']);
        $newSlug = Str::slug($validated['slug']);

        $cmsContent->update([
            'type' => $validated['type'],
            'title' => trim($validated['title']),
            'slug' => $newSlug !== '' ? $newSlug : $cmsContent->slug,
            'summary' => array_key_exists('summary', $validated) ? $validated['summary'] : $cmsContent->summary,
            'body' => array_key_exists('body', $validated) ? $validated['body'] : $cmsContent->body,
            'status' => $validated['status'],
            'sort_order' => array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null
                ? (int) $validated['sort_order']
                : (int) $cmsContent->sort_order,
            'published_at' => $validated['status'] === 'published' ? ($cmsContent->published_at ?? now()) : null,
        ]);

        $this->auditLogger->record($request->user(), 'cms', 'cms.updated', CmsContent::class, (int) $cmsContent->id, $oldSnapshot, $cmsContent->only(['type', 'title', 'slug', 'status']), $request);

        return redirect('/admin/cms')->with('status', "Đã cập nhật nội dung CMS \"{$cmsContent->title}\".");
    }

    public function destroyCms(Request $request, CmsContent $cmsContent): RedirectResponse
    {
        $snapshot = $cmsContent->only(['id', 'type', 'title', 'slug', 'status']);
        $title = $cmsContent->title;
        $id = (int) $cmsContent->id;
        $cmsContent->delete();

        $this->auditLogger->record($request->user(), 'cms', 'cms.deleted', CmsContent::class, $id, $snapshot, null, $request);

        return redirect('/admin/cms')->with('status', "Đã xóa nội dung CMS \"{$title}\".");
    }
}
