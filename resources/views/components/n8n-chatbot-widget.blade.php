@php
    $chatbotEnabled = (bool) config('services.n8n_chatbot.enabled', false);
    $chatbotTitle = (string) config('services.n8n_chatbot.title', 'Trợ lý Kỹ thuật ElecWeb AI');
    $chatbotWelcome = (string) config('services.n8n_chatbot.welcome_message', 'Xin chào! Tôi là trợ lý AI của ElecWeb HUIT. Bạn cần tra cứu mã linh kiện (MPN), tìm linh kiện thay thế hay hỗ trợ đơn hàng?');
@endphp

@if ($chatbotEnabled)
<div
    data-n8n-chatbot
    data-endpoint="/api/chatbot/message"
    data-welcome="{{ $chatbotWelcome }}"
    class="fixed bottom-5 right-5 z-40 flex flex-col items-end"
>
    {{-- Chat Panel --}}
    <section
        id="ew-n8n-chatbot-panel"
        data-chatbot-panel
        role="dialog"
        aria-label="{{ $chatbotTitle }}"
        aria-hidden="true"
        class="hidden mb-3 flex h-[min(540px,calc(100vh-110px))] w-[min(380px,calc(100vw-24px))] flex-col overflow-hidden rounded-[8px] border border-[#CBD5E1] bg-white shadow-2xl"
    >
        {{-- Header --}}
        <header class="flex items-center justify-between gap-2 bg-[#003366] px-4 py-3 text-white">
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#0070C0] text-white">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" />
                    </svg>
                    <span class="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2 border-[#003366] bg-[#16A34A]" aria-hidden="true"></span>
                </span>
                <div class="min-w-0">
                    <h2 class="truncate text-[13.5px] font-semibold leading-tight">{{ $chatbotTitle }}</h2>
                    <p class="truncate text-[11px] text-white/75">Hỗ trợ tra cứu MPN · Datasheet · Tồn kho</p>
                </div>
            </div>

            <div class="flex items-center gap-1 shrink-0">
                <button
                    type="button"
                    data-chatbot-reset
                    title="Cuộc hội thoại mới"
                    aria-label="Cuộc hội thoại mới"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-[4px] text-white/80 hover:bg-white/10 hover:text-white cursor-pointer"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                </button>
                <button
                    type="button"
                    data-chatbot-close
                    title="Đóng hộp thoại"
                    aria-label="Đóng hộp thoại"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-[4px] text-white/80 hover:bg-white/10 hover:text-white cursor-pointer"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </header>

        {{-- Messages Container --}}
        <div
            data-chatbot-messages
            role="log"
            aria-live="polite"
            class="flex-1 space-y-3 overflow-y-auto bg-[#F8FAFC] p-3.5 text-[13px] leading-[1.5]"
        ></div>

        {{-- Quick Suggestions --}}
        <div data-chatbot-quick-prompts class="flex flex-wrap gap-1.5 border-t border-[#E2E8F0] bg-white px-3 py-2">
            <button type="button" data-chatbot-prompt="Tìm vi điều khiển STM32 đang còn hàng" class="rounded-full border border-[#CBD5E1] bg-[#F4F6F9] px-2.5 py-1 text-[11.5px] text-[#003366] hover:border-[#0070C0] hover:bg-[#EBF3FA] cursor-pointer">
                STM32 sẵn kho
            </button>
            <button type="button" data-chatbot-prompt="Tư vấn linh kiện thay thế cho LM2596" class="rounded-full border border-[#CBD5E1] bg-[#F4F6F9] px-2.5 py-1 text-[11.5px] text-[#003366] hover:border-[#0070C0] hover:bg-[#EBF3FA] cursor-pointer">
                Thay thế LM2596
            </button>
            <button type="button" data-chatbot-prompt="Hướng dẫn xuất hóa đơn VAT và ưu đãi sinh viên HUIT" class="rounded-full border border-[#CBD5E1] bg-[#F4F6F9] px-2.5 py-1 text-[11.5px] text-[#003366] hover:border-[#0070C0] hover:bg-[#EBF3FA] cursor-pointer">
                VAT & Ưu đãi HUIT
            </button>
        </div>

        {{-- Composer Form --}}
        <form data-chatbot-form class="flex items-end gap-2 border-t border-[#D0D7DE] bg-white p-2.5">
            <label for="ew-n8n-chatbot-input" class="sr-only">Nhập câu hỏi gửi trợ lý AI</label>
            <textarea
                id="ew-n8n-chatbot-input"
                data-chatbot-input
                rows="1"
                maxlength="2000"
                placeholder="Nhập mã MPN hoặc câu hỏi kỹ thuật..."
                class="max-h-[100px] min-h-[38px] flex-1 resize-none rounded-[6px] border border-[#CBD5E1] px-3 py-2 text-[13px] text-[#1A202C] placeholder:text-[#64748B] focus:border-[#0070C0] focus:outline-none focus:ring-1 focus:ring-[#0070C0]"
            ></textarea>
            <button
                type="submit"
                data-chatbot-send
                aria-label="Gửi tin nhắn"
                class="inline-flex h-[38px] shrink-0 items-center justify-center rounded-[6px] bg-[#004A85] px-3.5 text-[13px] font-semibold text-white hover:bg-[#003366] disabled:cursor-not-allowed disabled:opacity-50 cursor-pointer"
            >
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z" />
                </svg>
            </button>
        </form>
    </section>

    {{-- Floating Launcher Button --}}
    <button
        type="button"
        data-chatbot-toggle
        aria-controls="ew-n8n-chatbot-panel"
        aria-expanded="false"
        aria-label="Mở {{ $chatbotTitle }}"
        class="inline-flex h-[52px] items-center gap-2 rounded-full bg-[#004A85] px-4 text-white shadow-lg ring-1 ring-white/20 transition hover:bg-[#003366] focus:outline-none focus:ring-2 focus:ring-[#0070C0] focus:ring-offset-2 cursor-pointer"
    >
        <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" />
        </svg>
        <span class="hidden sm:inline text-[13px] font-semibold">Trợ lý AI</span>
    </button>
</div>
@endif
