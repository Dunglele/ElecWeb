<?php

namespace App\Services\Auth;

interface FirebaseIdTokenVerifierInterface
{
    /**
     * Cryptographically verify a Firebase ID token and return trusted Google identity claims.
     *
     * Must enforce:
     * - RS256 signature & kid against cached Google public X.509 certificates
     * - aud === configured Firebase project ID
     * - iss === https://securetoken.google.com/{project_id}
     * - exp, iat, auth_time validity with bounded clock leeway
     * - non-empty sub (UID) <= 128 chars
     * - firebase.sign_in_provider === 'google.com'
     * - email_verified === true and valid email
     * - optional revocation / disabled account check when Admin SDK credentials are configured
     *
     * @throws FirebaseAuthException
     */
    public function verify(string $idToken): VerifiedFirebaseUser;
}
