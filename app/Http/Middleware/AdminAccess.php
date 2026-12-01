<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect('/admin/login');
        }

        if (! $user->is_active || ! $user->isAdmin()) {
            abort(403, 'Bạn không có quyền truy cập Cổng Quản trị ElecWeb HUIT.');
        }

        return $next($request);
    }
}
