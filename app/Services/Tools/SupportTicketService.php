<?php

namespace App\Services\Tools;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SupportTicketService
{
    /** @var list<string> */
    public const ALLOWED_TOPICS = [
        'part_replacement',
        'bom_order',
        'vat_b2b',
        'huit_lab',
        'esd_rma',
    ];

    /**
     * Persist a technical support inquiry in `support_tickets` and return its generated ticket code.
     *
     * @param  array{name: string, email: string, phone?: ?string, topic: string, mpn?: ?string, message: string}  $payload
     */
    public function createTicket(array $payload, ?User $user = null): string
    {
        $ticketCode = 'SUP-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
        $topic = (string) $payload['topic'];
        $mpn = isset($payload['mpn']) && trim((string) $payload['mpn']) !== ''
            ? mb_substr(trim((string) $payload['mpn']), 0, 120)
            : null;

        $subject = $mpn !== null
            ? "[{$topic}] Tư vấn mã linh kiện {$mpn}"
            : "[{$topic}] Yêu cầu hỗ trợ kỹ thuật ElecWeb HUIT";

        DB::table('support_tickets')->insert([
            'ticket_code' => $ticketCode,
            'user_id' => $user?->id,
            'name' => mb_substr(trim((string) $payload['name']), 0, 150),
            'email' => mb_substr(trim((string) $payload['email']), 0, 190),
            'phone' => isset($payload['phone']) ? mb_substr(trim((string) $payload['phone']), 0, 32) : null,
            'topic' => $topic,
            'related_mpn' => $mpn,
            'subject' => mb_substr($subject, 0, 200),
            'message' => trim((string) $payload['message']),
            'status' => 'open',
            'assigned_to' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $ticketCode;
    }
}
