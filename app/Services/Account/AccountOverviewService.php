<?php

namespace App\Services\Account;

use App\Enums\OrderStatus;
use App\Enums\RfqStatus;
use App\Models\User;
use Illuminate\Support\Collection;

class AccountOverviewService
{
    /**
     * @return array{
     *   tierLabel: string,
     *   stats: array{active_orders: int, total_orders: int, saved_boms: int, pending_quotes: int},
     *   recentOrders: Collection,
     *   recentBoms: Collection
     * }
     */
    public function summaryFor(User $user): array
    {
        $activeStatuses = [
            OrderStatus::PendingPayment->value,
            OrderStatus::PendingConfirmation->value,
            OrderStatus::PendingPoApproval->value,
            OrderStatus::Confirmed->value,
            OrderStatus::Picking->value,
            OrderStatus::Packed->value,
            OrderStatus::Shipped->value,
        ];

        $stats = [
            'active_orders' => $user->orders()->whereIn('status', $activeStatuses)->count(),
            'total_orders' => $user->orders()->count(),
            'saved_boms' => $user->boms()->count(),
            'pending_quotes' => $user->rfqs()->whereIn('status', [
                RfqStatus::Submitted->value,
                RfqStatus::UnderReview->value,
                RfqStatus::Quoted->value,
            ])->count(),
        ];

        $recentOrders = $user->orders()
            ->latest('id')
            ->limit(5)
            ->get();

        $recentBoms = $user->boms()
            ->withCount('items')
            ->latest('updated_at')
            ->limit(3)
            ->get();

        return [
            'tierLabel' => $this->resolveTierLabel($user),
            'stats' => $stats,
            'recentOrders' => $recentOrders,
            'recentBoms' => $recentBoms,
        ];
    }

    public function resolveTierLabel(User $user): string
    {
        if ($user->b2b_verified_at !== null) {
            return 'Đối tác B2B — Đã xác minh';
        }

        if ($user->huit_verified_at !== null) {
            return 'Sinh viên / Lab HUIT — Đã xác minh';
        }

        return match ((string) $user->account_type) {
            'huit_student' => 'Sinh viên / GV HUIT (Chờ xác minh)',
            'b2b' => 'Doanh nghiệp B2B (Chờ xác minh)',
            default => 'Thành viên ElecWeb HUIT',
        };
    }
}
