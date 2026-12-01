<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\DisabledOAuthAdapter;
use Illuminate\Http\RedirectResponse;

class OAuthController extends Controller
{
    public function __construct(
        private readonly DisabledOAuthAdapter $oauthAdapter,
    ) {}

    public function redirect(string $provider): RedirectResponse
    {
        // Security invariant: never fabricate OAuth authentication or HUIT verification when credentials are absent.
        if (! $this->oauthAdapter->isEnabled($provider)) {
            return redirect('/login')->withErrors([
                'oauth' => $this->oauthAdapter->disabledReason($provider),
            ]);
        }

        return redirect('/login')->withErrors([
            'oauth' => 'Cổng OAuth đã có cấu hình khóa nhưng luồng callback nhà cung cấp cần kích hoạt ở môi trường tích hợp thật.',
        ]);
    }
}
