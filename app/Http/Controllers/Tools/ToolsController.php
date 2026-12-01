<?php

namespace App\Http\Controllers\Tools;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class ToolsController extends Controller
{
    public function index(): View
    {
        return view('storefront.tools');
    }
}
