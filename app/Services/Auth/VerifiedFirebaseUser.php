<?php

namespace App\Services\Auth;

readonly class VerifiedFirebaseUser
{
    public function __construct(
        public string $projectId,
        public string $uid,
        public ?string $providerSubject,
        public string $email,
        public bool $emailVerified,
        public ?string $displayName,
        public ?string $avatarUrl,
        public string $signInProvider,
        public int $authTime,
        public bool $revocationChecked = false,
    ) {}
}
