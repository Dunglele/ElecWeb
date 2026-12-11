<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Services\Backoffice\DashboardKpiService;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardKpiService $kpiService,
    ) {}

    public function index(): View
    {
        $data = $this->kpiService->metrics();

        return view('admin.dashboard', [
            'kpis' => $data['kpis'],
            'recentOrders' => $data['recentOrders'],
            'lowStockItems' => $data['lowStockItems'],
            'charts' => $data['charts'],
        ]);
    }
}
