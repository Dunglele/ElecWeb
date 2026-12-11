<?php

declare(strict_types=1);

namespace App\Services\Chatbot;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Server-side proxy service for the n8n Webhook Chatbot.
 *
 * Security invariants:
 * - Webhook URL and authentication token stay strictly server-side (never exposed to browser).
 * - Only `http://` or `https://` webhook URLs are accepted.
 * - Normalizes common n8n Webhook / AI Agent response formats into a safe text reply.
 */
class N8nChatbotService
{
    public function isEnabled(): bool
    {
        return (bool) config('services.n8n_chatbot.enabled', false);
    }

    public function hasValidWebhookUrl(): bool
    {
        $url = trim((string) config('services.n8n_chatbot.webhook_url', ''));

        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true);
    }

    /**
     * Send a user message to the configured n8n webhook and extract the assistant reply.
     *
     * @param  array<string, mixed>  $context
     * @return array{reply: string, session_id: string, metadata?: array<string, mixed>}
     */
    public function sendMessage(string $message, string $sessionId, array $context = []): array
    {
        if (! $this->isEnabled()) {
            throw new RuntimeException('Trợ lý AI hiện đang tạm tắt trên hệ thống.', 503);
        }

        if (! $this->hasValidWebhookUrl()) {
            throw new RuntimeException('Chatbot n8n chưa được cấu hình N8N_WEBHOOK_URL hợp lệ trong biến môi trường.', 503);
        }

        $webhookUrl = trim((string) config('services.n8n_chatbot.webhook_url'));
        $method = strtoupper((string) config('services.n8n_chatbot.method', 'POST'));
        $timeout = (int) config('services.n8n_chatbot.timeout_seconds', 25);
        $authHeader = trim((string) config('services.n8n_chatbot.auth_header', 'X-N8N-Webhook-Secret'));
        $authToken = (string) config('services.n8n_chatbot.auth_token', '');

        $payload = [
            'action' => 'sendMessage',
            'sessionId' => $sessionId,
            'chatInput' => $message,
            'message' => $message,
            'locale' => (string) ($context['locale'] ?? app()->getLocale()),
            'page_url' => $context['page_url'] ?? null,
            'user' => $context['user'] ?? null,
            'source' => 'elecweb_huit_storefront',
            'timestamp' => now()->toIso8601String(),
        ];

        $request = Http::timeout($timeout)
            ->acceptJson()
            ->asJson();

        if ($authHeader !== '' && $authToken !== '') {
            $request = $request->withHeaders([$authHeader => $authToken]);
        }

        try {
            $response = $method === 'GET'
                ? $request->get($webhookUrl, $payload)
                : $request->post($webhookUrl, $payload);
        } catch (ConnectionException $e) {
            Log::warning('n8n chatbot webhook connection failed', [
                'session_id' => $sessionId,
                'error' => $e->getMessage(),
            ]);

            throw new RuntimeException('Không thể kết nối tới máy chủ trợ lý AI n8n (hết thời gian chờ). Vui lòng thử lại sau.', 504, $e);
        }

        if (! $response->successful()) {
            Log::warning('n8n chatbot webhook returned non-2xx response', [
                'session_id' => $sessionId,
                'status' => $response->status(),
            ]);

            throw new RuntimeException('Trợ lý AI n8n tạm thời không phản hồi được yêu cầu. Vui lòng thử lại sau.', 502);
        }

        $decoded = $response->json();
        $reply = $this->extractReply($decoded, $response->body());

        if ($reply === '') {
            $reply = 'Tôi đã nhận được tin nhắn của bạn nhưng chưa có nội dung phản hồi từ workflow n8n. Vui lòng kiểm tra node Respond to Webhook.';
        }

        return [
            'reply' => $reply,
            'session_id' => $sessionId,
        ];
    }

    /**
     * Extract text reply from common n8n Webhook / AI Agent JSON or plain-text payloads.
     */
    private function extractReply(mixed $json, string $rawBody): string
    {
        if (is_array($json)) {
            // Unwrap n8n list-of-items responses: [{ "output": "..." }]
            if (array_is_list($json) && isset($json[0]) && is_array($json[0])) {
                $nested = $this->extractReplyFromMap($json[0]);
                if ($nested !== '') {
                    return $nested;
                }
            }

            $direct = $this->extractReplyFromMap($json);
            if ($direct !== '') {
                return $direct;
            }
        }

        if (is_string($json) && trim($json) !== '') {
            return trim($json);
        }

        $trimmedBody = trim($rawBody);
        if ($trimmedBody !== '' && ! str_starts_with($trimmedBody, '{') && ! str_starts_with($trimmedBody, '[')) {
            return $trimmedBody;
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $map
     */
    private function extractReplyFromMap(array $map): string
    {
        foreach (['output', 'reply', 'response', 'text', 'message', 'answer', 'content'] as $key) {
            if (isset($map[$key]) && is_string($map[$key]) && trim($map[$key]) !== '') {
                return trim($map[$key]);
            }
        }

        foreach (['data', 'json', 'body', 'result'] as $wrapper) {
            if (isset($map[$wrapper]) && is_array($map[$wrapper])) {
                $found = $this->extractReply($map[$wrapper], '');
                if ($found !== '') {
                    return $found;
                }
            }
        }

        return '';
    }
}
