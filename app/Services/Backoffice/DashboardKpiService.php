<?php

namespace App\Services\Backoffice;

use App\Enums\OrderStatus;
use App\Enums\RfqStatus;
use App\Enums\RmaStatus;
use App\Models\InventoryBalance;
use App\Models\Order;
use App\Models\Rfq;
use App\Models\Rma;
use App\Models\UserVerification;
use Illuminate\Support\Collection;

class DashboardKpiService
{
    /**
     * @return array{
     *   kpis: array{
     *     revenue_month: string,
     *     pending_orders: int,
     *     low_stock_count: int,
     *     open_rfqs: int,
     *     open_rmas: int,
     *     pending_verifications: int
     *   },
     *   recentOrders: Collection,
     *   lowStockItems: Collection
     * }
     */
    public function metrics(): array
    {
        $monthStart = now()->startOfMonth();

        $revenueMonth = (string) (Order::query()
            ->where('created_at', '>=', $monthStart)
            ->whereNotIn('status', [
                OrderStatus::Cancelled->value,
                OrderStatus::Expired->value,
                OrderStatus::Refunded->value,
            ])
            ->where('payment_status', 'paid')
            ->sum('grand_total') ?: '0.00');

        $pendingOrders = Order::query()
            ->whereIn('status', [
                OrderStatus::PendingPayment->value,
                OrderStatus::PendingConfirmation->value,
                OrderStatus::PendingPoApproval->value,
                OrderStatus::Confirmed->value,
                OrderStatus::Picking->value,
                OrderStatus::Packed->value,
            ])
            ->count();

        $lowStockQuery = InventoryBalance::query()
            ->whereRaw([
                '$expr' => [
                    '$lte' => [
                        ['$subtract' => ['$on_hand', '$reserved']],
                        '$low_stock_threshold',
                    ],
                ],
            ])
            ->with('product:id,mpn,elecweb_sku,name');

        $lowStockCount = (clone $lowStockQuery)->count();
        $lowStockItems = $lowStockQuery
            ->get()
            ->sortBy(static fn (InventoryBalance $item): int => (int) $item->on_hand - (int) $item->reserved)
            ->take(10)
            ->values();

        $openRfqs = Rfq::query()
            ->whereIn('status', [RfqStatus::Submitted->value, RfqStatus::UnderReview->value])
            ->count();

        $openRmas = Rma::query()
            ->whereIn('status', [
                RmaStatus::Submitted->value,
                RmaStatus::UnderReview->value,
                RmaStatus::ApprovedAwaitingReturn->value,
                RmaStatus::ItemReceived->value,
                RmaStatus::Inspected->value,
            ])
            ->count();

        $pendingVerifications = UserVerification::query()
            ->where('status', 'pending')
            ->count();

        $recentOrders = Order::query()
            ->latest('id')
            ->limit(10)
            ->get();

        return [
            'kpis' => [
                'revenue_month' => $revenueMonth,
                'pending_orders' => $pendingOrders,
                'low_stock_count' => $lowStockCount,
                'open_rfqs' => $openRfqs,
                'open_rmas' => $openRmas,
                'pending_verifications' => $pendingVerifications,
            ],
            'recentOrders' => $recentOrders,
            'lowStockItems' => $lowStockItems,
        ];
    }
}
