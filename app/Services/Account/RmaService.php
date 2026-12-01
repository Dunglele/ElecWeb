<?php

namespace App\Services\Account;

use App\Enums\RmaStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Rma;
use App\Models\RmaItem;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class RmaService
{
    public const DEFAULT_RMA_WINDOW_DAYS = 30;

    /** @var array<string, string> */
    private const REASON_MAP = [
        'wrong_part' => 'wrong_item',
        'wrong_item' => 'wrong_item',
        'damaged_shipping' => 'shipping_damage',
        'shipping_damage' => 'shipping_damage',
        'technical_defect' => 'technical_defect',
        'esd_damage' => 'esd_issue',
        'esd_issue' => 'esd_issue',
        'other' => 'other',
    ];

    /**
     * Atomically create a customer RMA inside a transaction locking Order & OrderItems FOR UPDATE.
     * Validates ownership, order status, 30-day warranty window, and cumulative returnable quantities FIRST
     * BEFORE storing any evidence files on disk, and cleans up stored files if persistence fails (zero orphans).
     *
     * @param  array<int, int>  $requestedItemQuantities  optional map of order_item_id => qty
     * @param  list<UploadedFile>  $evidenceFiles
     */
    public function createRma(
        User $user,
        string $orderCode,
        string $rawReason,
        string $description,
        array $requestedItemQuantities = [],
        array $evidenceFiles = []
    ): Rma {
        $reasonCategory = self::REASON_MAP[$rawReason] ?? 'other';
        $trimmedCode = trim($orderCode);
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($user, $trimmedCode, $reasonCategory, $description, $requestedItemQuantities, $evidenceFiles, &$storedPaths): Rma {
                /** @var ?Order $lockedOrder */
                $lockedOrder = Order::query()
                    ->where('order_code', $trimmedCode)
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->first();

                if ($lockedOrder === null) {
                    throw new InvalidArgumentException('Không tìm thấy đơn hàng thuộc tài khoản của bạn.');
                }

                if (! $lockedOrder->status->allowsRma()) {
                    throw new InvalidArgumentException('Chỉ đơn hàng đã giao (delivered/completed) mới đủ điều kiện yêu cầu đổi trả RMA.');
                }

                $windowDays = (int) config('commerce.rma_window_days', self::DEFAULT_RMA_WINDOW_DAYS);
                if ($lockedOrder->delivered_at !== null && $lockedOrder->delivered_at->lt(now()->subDays($windowDays))) {
                    throw new InvalidArgumentException("Đơn hàng đã quá thời hạn yêu cầu RMA ({$windowDays} ngày kể từ ngày giao).");
                }

                // Lock all OrderItems in deterministic order INSIDE transaction before checking cumulative RMA qty
                $lockedOrderItems = OrderItem::query()
                    ->where('order_id', $lockedOrder->id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($lockedOrderItems->isEmpty()) {
                    throw new InvalidArgumentException('Đơn hàng không có dòng linh kiện hợp lệ.');
                }

                $linesToCreate = [];
                if ($requestedItemQuantities !== []) {
                    $orderItemsById = $lockedOrderItems->keyBy('id');
                    foreach ($requestedItemQuantities as $itemId => $qty) {
                        $qtyInt = (int) $qty;
                        if ($qtyInt <= 0) {
                            continue;
                        }
                        /** @var ?OrderItem $orderItem */
                        $orderItem = $orderItemsById->get((int) $itemId);
                        if ($orderItem === null) {
                            throw new InvalidArgumentException('Dòng linh kiện không thuộc đơn hàng này.');
                        }
                        $remaining = RmaItem::remainingReturnableQuantity($orderItem);
                        if ($qtyInt > $remaining) {
                            throw new InvalidArgumentException("Số lượng đổi trả vượt quá số lượng còn lại ({$remaining}) cho mã {$orderItem->mpn_snapshot}.");
                        }
                        $linesToCreate[] = ['order_item' => $orderItem, 'quantity' => $qtyInt];
                    }
                } else {
                    foreach ($lockedOrderItems as $orderItem) {
                        $remaining = RmaItem::remainingReturnableQuantity($orderItem);
                        if ($remaining >= 1) {
                            $linesToCreate[] = ['order_item' => $orderItem, 'quantity' => 1];
                            break;
                        }
                    }
                }

                if ($linesToCreate === []) {
                    throw new InvalidArgumentException('Đơn hàng này không còn số lượng linh kiện đủ điều kiện tạo thêm RMA.');
                }

                // Store private evidence files ONLY AFTER all auth, status, window & quantity validations pass!
                foreach (array_slice($evidenceFiles, 0, 5) as $file) {
                    $path = $file->store('rma/user-'.$user->id, 'local');
                    if (is_string($path) && $path !== '') {
                        $storedPaths[] = $path;
                    }
                }

                $rma = Rma::create([
                    'rma_code' => 'RMA-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                    'order_id' => $lockedOrder->id,
                    'user_id' => $user->id,
                    'status' => RmaStatus::Submitted,
                    'reason_category' => $reasonCategory,
                    'description' => trim($description),
                    'evidence_paths_json' => $storedPaths !== [] ? $storedPaths : null,
                ]);

                foreach ($linesToCreate as $line) {
                    /** @var OrderItem $oi */
                    $oi = $line['order_item'];
                    RmaItem::create([
                        'rma_id' => $rma->id,
                        'order_item_id' => $oi->id,
                        'product_id' => $oi->product_id,
                        'quantity' => $line['quantity'],
                        'condition_status' => 'defective',
                        'restockable' => false,
                    ]);
                }

                return $rma->load(['order', 'items']);
            });
        } catch (Throwable $e) {
            // Cleanup any files stored before an unexpected DB error so zero orphan files remain on disk
            if ($storedPaths !== []) {
                Storage::disk('local')->delete($storedPaths);
            }

            throw $e;
        }
    }
}
