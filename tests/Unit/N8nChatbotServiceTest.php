<?php

namespace Tests\Unit;

use App\Services\Chatbot\N8nChatbotService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class N8nChatbotServiceTest extends TestCase
{
    public function test_it_rejects_when_disabled(): void
    {
        config()->set('services.n8n_chatbot.enabled', false);
        config()->set('services.n8n_chatbot.webhook_url', 'https://n8n.example.com/webhook/chat');

        $service = app(N8nChatbotService::class);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(503);

        $service->sendMessage('Hello', 'ew-session-12345');
    }

    public function test_it_rejects_invalid_or_missing_webhook_url(): void
    {
        config()->set('services.n8n_chatbot.enabled', true);
        config()->set('services.n8n_chatbot.webhook_url', '');

        $service = app(N8nChatbotService::class);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(503);

        $service->sendMessage('Hello', 'ew-session-12345');
    }

    public function test_it_sends_webhook_payload_with_auth_header_and_parses_n8n_array_output(): void
    {
        config()->set('services.n8n_chatbot.enabled', true);
        config()->set('services.n8n_chatbot.webhook_url', 'https://n8n.example.com/webhook/elecweb-ai');
        config()->set('services.n8n_chatbot.method', 'POST');
        config()->set('services.n8n_chatbot.auth_header', 'X-N8N-Webhook-Secret');
        config()->set('services.n8n_chatbot.auth_token', 'super-secret-token');

        Http::fake([
            'https://n8n.example.com/webhook/elecweb-ai' => Http::response([
                ['output' => 'STM32F407VGT6 hiện còn hàng sẵn kho tại ElecWeb HUIT.'],
            ], 200),
        ]);

        $service = app(N8nChatbotService::class);
        $result = $service->sendMessage('Tìm STM32F407VGT6', 'ew-session-abc12345', [
            'locale' => 'vi',
            'page_url' => 'https://elecweb.vercel.app/',
        ]);

        $this->assertSame('STM32F407VGT6 hiện còn hàng sẵn kho tại ElecWeb HUIT.', $result['reply']);
        $this->assertSame('ew-session-abc12345', $result['session_id']);

        Http::assertSent(static function (Request $request): bool {
            return $request->url() === 'https://n8n.example.com/webhook/elecweb-ai'
                && $request->hasHeader('X-N8N-Webhook-Secret', 'super-secret-token')
                && $request['sessionId'] === 'ew-session-abc12345'
                && $request['chatInput'] === 'Tìm STM32F407VGT6'
                && $request['message'] === 'Tìm STM32F407VGT6';
        });
    }
}
