<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AdminLoginController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        if ($request->user()?->isAdmin()) {
            return redirect('/admin/orders');
        }

        return view('auth.admin-login');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $this->authService->loginAdmin(
            email: (string) $validated['email'],
            password: (string) $validated['password'],
            remember: (bool) ($validated['remember'] ?? false),
            request: $request,
        );

        return redirect('/admin/orders');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            $this->auditLogger->log('admin.logout', 'auth', $user, null, null, null, null, $request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/admin/login');
    }
}
