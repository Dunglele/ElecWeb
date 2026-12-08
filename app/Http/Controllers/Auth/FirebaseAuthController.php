<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\FirebaseAuthException;
use App\Services\Auth\FirebaseAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FirebaseAuthController extends Controller
{
    public function __construct(
        private readonly FirebaseAuthService $firebaseAuthService,
    ) {}

    public function config(): JsonResponse
    {
        return response()->json($this->firebaseAuthService->publicConfig());
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_token' => ['required', 'string', 'min:20', 'max:8192'],
            'remember' => ['nullable', 'boolean'],
            'redirect' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $result = $this->firebaseAuthService->authenticateWithIdToken(
                idToken: (string) $validated['id_token'],
                remember: (bool) ($validated['remember'] ?? false),
                redirect: $validated['redirect'] ?? null,
                request: $request,
            );

            return response()->json($result, 200);
        } catch (FirebaseAuthException $e) {
            return response()->json([
                'status' => 'error',
                'code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], $e->httpStatus);
        }
    }

    public function link(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'id_token' => ['required', 'string', 'min:20', 'max:8192'],
        ]);

        $user = $request->user();
        if (! $user) {
            return response()->json([
                'status' => 'error',
                'code' => 'unauthenticated',
                'message' => 'Vui lòng đăng nhập trước khi liên kết Google.',
            ], 401);
        }

        try {
            $identity = $this->firebaseAuthService->linkToAuthenticatedUser(
                user: $user,
                currentPassword: (string) $validated['current_password'],
                idToken: (string) $validated['id_token'],
                request: $request,
            );

            return response()->json([
                'status' => 'linked',
                'provider' => $identity->provider,
                'email' => $identity->email,
            ], 200);
        } catch (FirebaseAuthException $e) {
            return response()->json([
                'status' => 'error',
                'code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], $e->httpStatus);
        }
    }

    public function unlink(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
        ]);

        $user = $request->user();
        if (! $user) {
            return response()->json([
                'status' => 'error',
                'code' => 'unauthenticated',
                'message' => 'Vui lòng đăng nhập trước khi hủy liên kết Google.',
            ], 401);
        }

        try {
            $this->firebaseAuthService->unlinkFromAuthenticatedUser(
                user: $user,
                currentPassword: (string) $validated['current_password'],
                request: $request,
            );

            return response()->json([
                'status' => 'unlinked',
                'provider' => FirebaseAuthService::PROVIDER,
            ], 200);
        } catch (FirebaseAuthException $e) {
            return response()->json([
                'status' => 'error',
                'code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], $e->httpStatus);
        }
    }
}
