<?php

namespace App\Http\Controllers\Commerce;

use App\Http\Controllers\Controller;
use App\Services\Payments\PaymentService;
use App\Services\Payments\PaymentWebhookException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class PaymentWebhookController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
    ) {}

    public function handle(Request $request, ?string $gateway = null): JsonResponse
    {
        $gatewayCode = strtolower(trim((string) ($gateway ?: $request->input('gateway', ''))));
        $signature = (string) ($request->header('X-ElecWeb-Signature') ?: $request->input('signature', ''));
        $payload = $request->only(['order_code', 'gateway_transaction_id', 'amount', 'currency', 'status', 'metadata']);

        if ($gatewayCode === '') {
            return response()->json(['error' => 'Missing payment gateway identifier.'], 422);
        }

        try {
            $result = $this->paymentService->handleWebhook($gatewayCode, $payload, $signature);

            return response()->json($result, 200);
        } catch (PaymentWebhookException $e) {
            return response()->json(['error' => $e->getMessage()], $e->statusCode);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }
}
