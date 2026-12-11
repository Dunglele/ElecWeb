<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Chatbot\N8nChatbotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

class N8nChatbotController extends Controller
{
    public function __construct(
        private readonly N8nChatbotService $chatbot,
    ) {}

    public function send(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:2000'],
            'session_id' => ['nullable', 'string', 'regex:/^[A-Za-z0-9\-_]{8,120}$/'],
            'page_url' => ['nullable', 'string', 'max:500'],
        ]);

        $message = trim((string) $validated['message']);
        if ($message === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Vui lòng nhập nội dung câu hỏi.',
            ], 422);
        }

        $sessionId = $validated['session_id'] ?? null;
        if (! is_string($sessionId) || $sessionId === '') {
            $sessionId = (string) $request->session()->get('elecweb.n8n_chat_session_id', '');
            if ($sessionId === '') {
                $sessionId = 'ew-'.Str::lower(Str::random(20));
                $request->session()->put('elecweb.n8n_chat_session_id', $sessionId);
            }
        }

        $user = $request->user();
        $context = [
            'locale' => app()->getLocale(),
            'page_url' => isset($validated['page_url']) ? trim((string) $validated['page_url']) : $request->headers->get('referer'),
            'user' => $user !== null ? [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'account_type' => (string) ($user->account_type ?? 'individual'),
            ] : null,
        ];

        try {
            $result = $this->chatbot->sendMessage($message, $sessionId, $context);
        } catch (RuntimeException $e) {
            $status = in_array((int) $e->getCode(), [502, 503, 504], true) ? (int) $e->getCode() : 502;

            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
                'session_id' => $sessionId,
            ], $status);
        }

        return response()->json([
            'ok' => true,
            'reply' => $result['reply'],
            'session_id' => $result['session_id'],
        ]);
    }
}
