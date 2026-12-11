<?php

namespace App\Services\Backoffice;

use App\Enums\OrderStatus;
use App\Enums\RfqStatus;
use App\Enums\RmaStatus;
use App\Models\Category;
use App\Models\InventoryBalance;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Rfq;
use App\Models\Rma;
use App\Models\User;
use App\Models\UserVerification;
use Carbon\Carbon;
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
     *     pending_verifications: int,
     *     total_customers: int,
     *     total_orders_month: int,
     *     avg_order_value: string
     *   },
     *   recentOrders: Collection,
     *   lowStockItems: Collection,
     *   charts: array<string, mixed>
     * }
     */
    public function metrics(): array
    {
        $monthStart = now()->startOfMonth();
        $excludedStatuses = [
            OrderStatus::Cancelled->value,
            OrderStatus::Expired->value,
            OrderStatus::Refunded->value,
        ];

        $paidMonthOrders = Order::query()
            ->where('created_at', '>=', $monthStart)
            ->whereNotIn('status', $excludedStatuses)
            ->where('payment_status', 'paid')
            ->get(['grand_total', 'created_at']);

        $revenueMonthNum = 0.0;
        foreach ($paidMonthOrders as $ord) {
            $revenueMonthNum += (float) $ord->grand_total;
        }
        $revenueMonth = number_format($revenueMonthNum, 2, '.', '');
        $paidMonthCount = $paidMonthOrders->count();
        $avgOrderValue = $paidMonthCount > 0
            ? number_format($revenueMonthNum / $paidMonthCount, 2, '.', '')
            : '0.00';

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

        $totalCustomers = User::query()->count();

        $recentOrders = Order::query()
            ->with('user:id,name,email,account_type')
            ->latest('id')
            ->limit(10)
            ->get();

        $charts = $this->buildChartDatasets($excludedStatuses);

        return [
            'kpis' => [
                'revenue_month' => $revenueMonth,
                'pending_orders' => $pendingOrders,
                'low_stock_count' => $lowStockCount,
                'open_rfqs' => $openRfqs,
                'open_rmas' => $openRmas,
                'pending_verifications' => $pendingVerifications,
                'total_customers' => $totalCustomers,
                'total_orders_month' => Order::query()->where('created_at', '>=', $monthStart)->count(),
                'avg_order_value' => $avgOrderValue,
            ],
            'recentOrders' => $recentOrders,
            'lowStockItems' => $lowStockItems,
            'charts' => $charts,
        ];
    }

    /**
     * Build Chart.js datasets directly from live MongoDB collections.
     *
     * @param  list<string>  $excludedStatuses
     * @return array<string, mixed>
     */
    private function buildChartDatasets(array $excludedStatuses): array
    {
        // 1. Revenue & Order count over the last 14 days
        $days = 14;
        $startDay = now()->subDays($days - 1)->startOfDay();
        $dailyLabels = [];
        $dailyRevenue = [];
        $dailyOrderCounts = [];

        for ($i = 0; $i < $days; $i++) {
            $d = (clone $startDay)->addDays($i);
            $key = $d->format('Y-m-d');
            $dailyLabels[$key] = $d->format('d/m');
            $dailyRevenue[$key] = 0.0;
            $dailyOrderCounts[$key] = 0;
        }

        $allOrders = Order::query()
            ->get(['id', 'status', 'payment_status', 'payment_method', 'grand_total', 'created_at']);

        $statusBuckets = [
            'Hoàn tất / Đã giao' => 0,
            'Đang vận chuyển' => 0,
            'Đang soạn / Đóng gói' => 0,
            'Chờ xác nhận / PO' => 0,
            'Hủy / Hết hạn' => 0,
        ];

        $paymentBuckets = [
            'Chuyển khoản' => 0,
            'VNPay' => 0,
            'MoMo' => 0,
            'COD' => 0,
            'Công nợ PO B2B' => 0,
        ];

        $validOrderIds = [];

        foreach ($allOrders as $ord) {
            $statusVal = $ord->status instanceof OrderStatus ? $ord->status->value : (string) $ord->status;

            if (in_array($statusVal, [OrderStatus::Completed->value, OrderStatus::Delivered->value], true)) {
                $statusBuckets['Hoàn tất / Đã giao']++;
            } elseif ($statusVal === OrderStatus::Shipped->value) {
                $statusBuckets['Đang vận chuyển']++;
            } elseif (in_array($statusVal, [OrderStatus::Confirmed->value, OrderStatus::Picking->value, OrderStatus::Packed->value], true)) {
                $statusBuckets['Đang soạn / Đóng gói']++;
            } elseif (in_array($statusVal, [OrderStatus::PendingPayment->value, OrderStatus::PendingConfirmation->value, OrderStatus::PendingPoApproval->value], true)) {
                $statusBuckets['Chờ xác nhận / PO']++;
            } else {
                $statusBuckets['Hủy / Hết hạn']++;
            }

            $pm = strtolower((string) $ord->payment_method);
            match ($pm) {
                'vnpay' => $paymentBuckets['VNPay']++,
                'momo' => $paymentBuckets['MoMo']++,
                'cod' => $paymentBuckets['COD']++,
                'po_credit', 'po' => $paymentBuckets['Công nợ PO B2B']++,
                default => $paymentBuckets['Chuyển khoản']++,
            };

            if (! in_array($statusVal, $excludedStatuses, true)) {
                $validOrderIds[] = (int) $ord->id;
            }

            if ($ord->created_at !== null) {
                $dayKey = Carbon::parse($ord->created_at)->format('Y-m-d');
                if (array_key_exists($dayKey, $dailyOrderCounts)) {
                    $dailyOrderCounts[$dayKey]++;
                    if (! in_array($statusVal, $excludedStatuses, true) && (string) $ord->payment_status === 'paid') {
                        $dailyRevenue[$dayKey] += (float) $ord->grand_total;
                    }
                }
            }
        }

        // 2. Top selling products & revenue by root/child category from valid OrderItems
        $topSkuQty = [];
        $topSkuRev = [];
        $catRevenue = [];

        if ($validOrderIds !== []) {
            $items = OrderItem::query()
                ->whereIn('order_id', $validOrderIds)
                ->get(['product_id', 'mpn_snapshot', 'quantity', 'line_total']);

            $productCatMap = Product::query()->pluck('category_id', 'id')->all();
            $catNameMap = Category::query()->pluck('name', 'id')->all();

            foreach ($items as $item) {
                $mpn = (string) ($item->mpn_snapshot ?: ('SKU-'.$item->product_id));
                $qty = (int) $item->quantity;
                $rev = (float) $item->line_total;

                $topSkuQty[$mpn] = ($topSkuQty[$mpn] ?? 0) + $qty;
                $topSkuRev[$mpn] = ($topSkuRev[$mpn] ?? 0.0) + $rev;

                $catId = $productCatMap[(int) $item->product_id] ?? null;
                $catLabel = $catId !== null && isset($catNameMap[$catId]) ? (string) $catNameMap[$catId] : 'Khác';
                $catRevenue[$catLabel] = ($catRevenue[$catLabel] ?? 0.0) + $rev;
            }
        }

        arsort($topSkuRev);
        $topSkus = array_slice($topSkuRev, 0, 6, true);
        $topSkuLabels = array_keys($topSkus);
        $topSkuRevenues = array_map(static fn (float $v): int => (int) round($v), array_values($topSkus));
        $topSkuQuantities = array_map(static fn (string $k): int => (int) ($topSkuQty[$k] ?? 0), $topSkuLabels);

        arsort($catRevenue);
        $topCats = array_slice($catRevenue, 0, 6, true);

        // 3. Customer account type distribution
        $accountBuckets = [
            'Sinh viên / Lab HUIT' => 0,
            'Doanh nghiệp B2B' => 0,
            'Cá nhân / Kỹ sư' => 0,
        ];
        foreach (User::query()->get(['account_type']) as $u) {
            $type = (string) ($u->account_type ?: 'individual');
            if (in_array($type, ['huit_student', 'huit_lecturer', 'huit_lab'], true)) {
                $accountBuckets['Sinh viên / Lab HUIT']++;
            } elseif ($type === 'b2b') {
                $accountBuckets['Doanh nghiệp B2B']++;
            } else {
                $accountBuckets['Cá nhân / Kỹ sư']++;
            }
        }

        return [
            'revenue_14d' => [
                'labels' => array_values($dailyLabels),
                'revenue' => array_map(static fn (float $v): int => (int) round($v), array_values($dailyRevenue)),
                'orders' => array_values($dailyOrderCounts),
            ],
            'order_status' => [
                'labels' => array_keys($statusBuckets),
                'counts' => array_values($statusBuckets),
            ],
            'category_revenue' => [
                'labels' => array_keys($topCats),
                'revenue' => array_map(static fn (float $v): int => (int) round($v), array_values($topCats)),
            ],
            'top_products' => [
                'labels' => $topSkuLabels,
                'revenue' => $topSkuRevenues,
                'quantities' => $topSkuQuantities,
            ],
            'customer_types' => [
                'labels' => array_keys($accountBuckets),
                'counts' => array_values($accountBuckets),
            ],
            'payment_methods' => [
                'labels' => array_keys($paymentBuckets),
                'counts' => array_values($paymentBuckets),
            ],
        ];
    }
}
