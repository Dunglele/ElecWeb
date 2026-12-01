<?php

namespace App\Services\Tools;

use App\Models\Order;

class OrderTrackingService
{
    /**
     * Look up an order for guest tracking requiring BOTH exact order_code AND matching email or phone.
     * Strips sensitive fields so guest tracking cannot leak private addresses or internal notes.
     */
    public function lookup(string $rawOrderCode, string $rawContact): ?Order
    {
        $code = trim($rawOrderCode);
        $contact = trim($rawContact);

        if ($code === '' || $contact === '') {
            return null;
        }

        $order = Order::query()
            ->where('order_code', $code)
            ->with(['user:id,email,phone', 'items:id,order_id,sku_snapshot,mpn_snapshot,product_name_snapshot,quantity,line_total'])
            ->first();

        if ($order === null) {
            return null;
        }

        if (! $this->matchesContact($order, $contact)) {
            return null;
        }

        // Mask sensitive data before exposing to guest view
        $order->internal_notes = null;
        $order->shipping_address_snapshot_json = null;
        $order->vat_profile_snapshot_json = null;

        return $order;
    }

    private function matchesContact(Order $order, string $contact): bool
    {
        $lowerContact = strtolower($contact);
        $normalizedPhone = $this->normalizePhone($contact);

        $emails = array_filter([
            $order->guest_email ? strtolower(trim((string) $order->guest_email)) : null,
            $order->user?->email ? strtolower(trim((string) $order->user->email)) : null,
        ]);

        if (in_array($lowerContact, $emails, true)) {
            return true;
        }

        if ($normalizedPhone !== '') {
            $phones = array_filter([
                $order->guest_phone ? $this->normalizePhone((string) $order->guest_phone) : null,
                $order->user?->phone ? $this->normalizePhone((string) $order->user->phone) : null,
            ]);

            if (in_array($normalizedPhone, $phones, true)) {
                return true;
            }
        }

        return false;
    }

    private function normalizePhone(string $phone): string
    {
        return (string) preg_replace('/[^0-9]/', '', $phone);
    }
}
