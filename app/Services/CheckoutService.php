<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Order;
use App\Models\StockLedger;
use App\Models\StockReservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function __construct(private readonly CartService $carts) {}

    public function place(Cart $ownedCart, array $details, array $review): Order
    {
        return DB::transaction(function () use ($ownedCart, $details, $review): Order {
            $cart = Cart::whereKey($ownedCart->id)->lockForUpdate()->firstOrFail();
            $key = hash('sha256', 'checkout:'.$cart->id.':'.$review['token']);
            if ($existing = Order::where('idempotency_key', $key)->first()) {
                return $existing;
            }
            if ($cart->status !== 'active') {
                throw ValidationException::withMessages(['cart' => 'Giỏ hàng đã được đặt. Vui lòng kiểm tra đơn hàng.']);
            }
            $quote = $this->carts->quote($cart, true);
            if ($quote['items']->isEmpty() || $quote['warnings']) {
                throw ValidationException::withMessages(['cart' => $quote['warnings'] ?: ['Giỏ hàng đang trống.']]);
            }
            if (! hash_equals($review['fingerprint'], $quote['fingerprint'])) {
                throw ValidationException::withMessages(['cart' => 'Giỏ hàng hoặc giá đã thay đổi. Vui lòng kiểm tra tổng tiền mới và xác nhận lại.']);
            }
            $totals = $quote['totals'];
            $order = Order::create([
                'order_code' => 'EW-'.strtoupper((string) Str::ulid()),
                'user_id' => $cart->user_id,
                'guest_name' => $details['name'],
                'guest_email' => $details['email'],
                'guest_phone' => $details['phone'],
                'status' => 'pending_confirmation',
                'payment_status' => 'unpaid',
                'payment_method' => 'not_selected',
                'shipping_method' => 'standard_national',
                'currency' => 'VND',
                'subtotal_amount' => $totals['subtotal'],
                'vat_amount' => $totals['vat'],
                'shipping_fee' => $totals['shipping'],
                'grand_total' => $totals['total'],
                'pricing_snapshot_json' => $totals,
                'shipping_address_snapshot_json' => array_intersect_key($details, array_flip(['name', 'email', 'phone', 'address', 'ward', 'province'])),
                'customer_notes' => $details['notes'] ?? null,
                'idempotency_key' => $key,
            ]);

            foreach ($quote['lines'] as $line) {
                $product = $line['product'];
                $item = $line['item'];
                $price = $line['pricing'];
                $balance = $quote['balances'][$product->id];
                $orderItem = $order->items()->create([
                    'product_id' => $product->id,
                    'sku_snapshot' => $product->elecweb_sku,
                    'mpn_snapshot' => $product->mpn,
                    'product_name_snapshot' => $product->name,
                    'packaging_type_snapshot' => $product->packaging_type,
                    'quantity' => $item->quantity,
                    'unit_price_snapshot' => $price['unit_price_excl_vat'],
                    'tier_min_qty_snapshot' => $price['tier_min_qty'],
                    'vat_rate_snapshot' => $price['vat_rate'],
                    'vat_amount_snapshot' => $price['line_vat'],
                    'line_subtotal' => $price['line_subtotal'],
                    'line_total' => $price['line_total'],
                    'customer_reference' => $item->customer_reference,
                    'bin_location_snapshot' => $balance->bin_location,
                ]);
                $balance->reserved += $item->quantity;
                $balance->save();
                StockReservation::create([
                    'order_id' => $order->id, 'order_item_id' => $orderItem->id,
                    'product_id' => $product->id, 'quantity' => $item->quantity, 'status' => 'active',
                ]);
                StockLedger::create([
                    'product_id' => $product->id, 'movement_type' => 'reserve',
                    'delta_on_hand' => 0, 'delta_reserved' => $item->quantity,
                    'balance_on_hand_after' => $balance->on_hand, 'balance_reserved_after' => $balance->reserved,
                    'reference_type' => 'order_item', 'reference_id' => $orderItem->id,
                    'idempotency_guard_key' => 'reserve:'.$order->id.':'.$orderItem->id,
                    'actor_id' => $cart->user_id,
                ]);
            }
            $order->statusHistory()->create([
                'to_status' => 'pending_confirmation', 'to_payment_status' => 'unpaid',
                'actor_type' => 'customer', 'changed_by' => $cart->user_id,
                'reason' => 'Khách gửi yêu cầu đặt hàng, chờ cửa hàng xác nhận.',
            ]);
            $cart->update(['status' => 'converted']);

            return $order;
        }, 3);
    }
}
