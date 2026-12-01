<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\Account\AccountOverviewService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class OverviewController extends Controller
{
    public function __construct(
        private readonly AccountOverviewService $overviewService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $summary = $this->overviewService->summaryFor($user);

        return view('account.overview', [
            'user' => $user,
            'tierLabel' => $summary['tierLabel'],
            'stats' => $summary['stats'],
            'recentOrders' => $summary['recentOrders'],
            'recentBoms' => $summary['recentBoms'],
        ]);
    }
}
