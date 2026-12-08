<?php

namespace App\Providers;

use App\Services\Auth\FirebaseIdTokenVerifierInterface;
use App\Services\Auth\KreaitFirebaseIdTokenVerifier;
use Illuminate\Support\ServiceProvider;

class FirebaseAuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            FirebaseIdTokenVerifierInterface::class,
            KreaitFirebaseIdTokenVerifier::class,
        );
    }
}
