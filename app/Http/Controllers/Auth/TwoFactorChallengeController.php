<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TwoFactorChallengeController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('auth.two_factor_user_id')) {
            return redirect('/login');
        }

        return view('auth.two-factor');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:12'],
        ]);

        $this->authService->verifyTwoFactorChallenge((string) $validated['code'], $request);
        $redirect = $this->authService->sanitizeRedirect((string) $request->session()->pull('auth.two_factor_redirect', '/'));

        return redirect($redirect);
    }
}
