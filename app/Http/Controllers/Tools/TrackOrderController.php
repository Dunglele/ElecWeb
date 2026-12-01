<?php

namespace App\Http\Controllers\Tools;

use App\Http\Controllers\Controller;
use App\Services\Tools\OrderTrackingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class TrackOrderController extends Controller
{
    public function __construct(
        private readonly OrderTrackingService $trackingService,
    ) {}

    public function index(Request $request): View
    {
        $orderCode = is_scalar($request->query('order_code')) ? trim((string) $request->query('order_code')) : '';
        $contact = is_scalar($request->query('contact')) ? trim((string) $request->query('contact')) : '';

        $order = null;
        $notFound = false;

        if ($orderCode !== '' || $contact !== '') {
            $order = $this->trackingService->lookup($orderCode, $contact);
            $notFound = $order === null;
        }

        return view('storefront.track-order', [
            'order' => $order,
            'notFound' => $notFound,
        ]);
    }
}
