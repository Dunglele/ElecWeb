<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function show(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
            'redirect' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $this->authService->login(
            email: (string) $validated['email'],
            password: (string) $validated['password'],
            remember: (bool) ($validated['remember'] ?? false),
            request: $request,
        );

        $redirectTo = $this->authService->sanitizeRedirect($validated['redirect'] ?? null, '/');

        if ($result['status'] === 'two_factor_required') {
            $request->session()->put('auth.two_factor_redirect', $redirectTo);

            return redirect('/two-factor-challenge');
        }

        return redirect($redirectTo);
    }

    public function destroy(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        if ($user) {
            $this->auditLogger->log('auth.logout', 'auth', $user, null, null, null, null, $request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->flash('firebase_sign_out', true);

        if ($request->expectsJson()) {
            return response()
                ->json([
                    'ok' => true,
                    'firebase_sign_out' => true,
                    'redirect' => '/',
                ])
                ->header('X-ElecWeb-Firebase-SignOut', '1');
        }

        return redirect('/')
            ->with('firebase_sign_out', true)
            ->header('X-ElecWeb-Firebase-SignOut', '1');
    }
}
