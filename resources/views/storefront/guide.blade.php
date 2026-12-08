@php
    $displayStoreName = ! empty($storeName) ? (string) $storeName : 'ElecWeb HUIT';
    $articleTitle = (string) ($article->title ?? 'Hướng dẫn kỹ thuật');
    $articleSummary = trim((string) ($article->summary ?? ''));
    $typeLabels = [
        'guide' => 'Hướng dẫn kỹ thuật',
        'tech_article' => 'Bài viết kỹ thuật',
        'faq' => 'FAQ',
        'policy' => 'Chính sách',
    ];
    $typeLabel = $typeLabels[(string) ($article->type ?? 'guide')] ?? 'Tài liệu';
@endphp

@extends('layouts.storefront', [
    'title' => $articleTitle . ' | ' . $displayStoreName,
    'canonical' => $canonical ?? url('/guides/' . rawurlencode((string) ($article->slug ?? ''))),
])

@section('content')
<div class="ew-container py-5 space-y-5 max-w-4xl">
    <div>
        <x-breadcrumb :items="[
            ['label' => 'Trang chủ', 'url' => '/'],
            ['label' => 'Hướng dẫn kỹ thuật', 'url' => '/guides'],
            ['label' => $articleTitle],
        ]" />
    </div>

    <article class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 sm:p-7 space-y-4">
        <header class="space-y-2 border-b border-[#D0D7DE] pb-4">
            <div class="flex flex-wrap items-center gap-2">
                <x-badge variant="info">{{ $typeLabel }}</x-badge>
                @if (! empty($article->published_at))
                    <span class="ew-mono text-[12px] text-[#4A5568]">
                        Xuất bản: {{ optional($article->published_at)->format('d/m/Y H:i') }}
                    </span>
                @endif
            </div>
            <h1 class="text-[22px] leading-[30px] sm:text-[26px] sm:leading-[34px] font-bold text-[#003366]">
                {{ $articleTitle }}
            </h1>
            @if ($articleSummary !== '')
                <p class="text-[14.5px] leading-[22px] text-[#4A5568]">{{ $articleSummary }}</p>
            @endif
        </header>

        @if (! empty($safeImage))
            <figure class="overflow-hidden rounded-[6px] border border-[#D0D7DE] bg-[#F4F6F9]">
                <img
                    src="{{ $safeImage }}"
                    alt="{{ $articleTitle }}"
                    decoding="async"
                    class="w-full max-h-[420px] object-cover"
                >
            </figure>
        @endif

        {{-- Safe HTML pre-sanitized by CmsReadService::sanitizeBodyHtml() (strict allowlist, no scripts/events/iframes) --}}
        <div class="ew-cms-body space-y-3 text-[14.5px] leading-[23px] text-[#1A202C] [&_h2]:mt-5 [&_h2]:text-[18px] [&_h2]:font-bold [&_h2]:text-[#003366] [&_h3]:mt-4 [&_h3]:text-[15.5px] [&_h3]:font-semibold [&_h3]:text-[#004A85] [&_ul]:list-disc [&_ul]:pl-5 [&_ol]:list-decimal [&_ol]:pl-5 [&_a]:text-[#0070C0] [&_a]:underline [&_code]:rounded-[2px] [&_code]:bg-[#F4F6F9] [&_code]:px-1 [&_code]:py-0.5 [&_code]:font-mono [&_code]:text-[13px] [&_pre]:overflow-x-auto [&_pre]:rounded-[4px] [&_pre]:bg-[#0F172A] [&_pre]:p-3 [&_pre]:text-white [&_blockquote]:border-l-4 [&_blockquote]:border-[#0070C0] [&_blockquote]:bg-[#F4F6F9] [&_blockquote]:px-3 [&_blockquote]:py-2">
            {!! $safeBodyHtml ?? '' !!}
        </div>

        @if (! empty($safeLink))
            <div class="border-t border-[#D0D7DE] pt-4">
                <x-button :href="$safeLink" variant="primary" size="md">Xem tài liệu / Liên kết liên quan →</x-button>
            </div>
        @endif
    </article>

    <div>
        <x-button href="/guides" variant="outline" size="md">← Danh sách Hướng dẫn Kỹ thuật</x-button>
    </div>
</div>
@endsection
