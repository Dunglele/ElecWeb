<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminPermission
{
    public function handle(Request $request, Closure $next, ?string $permission = null): Response
    {
        $user = $request->user();

        if ($user === null) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect('/admin/login');
        }

        if (! $user->is_active || ! $user->isAdmin()) {
            abort(403, 'Bạn không có quyền truy cập Cổng Quản trị ElecWeb HUIT.');
        }

        if ($permission !== null && $permission !== '' && ! $user->hasPermission($permission)) {
            abort(403, "Tài khoản quản trị thiếu quyền bắt buộc: {$permission}.");
        }

        return $next($request);
    }
}
