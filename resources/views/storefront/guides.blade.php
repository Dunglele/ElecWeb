@php
    $articles = is_array($articles ?? null) ? $articles : [];
    $displayStoreName = ! empty($storeName) ? (string) $storeName : 'ElecWeb HUIT';
    $typeLabels = [
        'guide' => 'Hướng dẫn kỹ thuật',
        'tech_article' => 'Bài viết kỹ thuật',
        'faq' => 'FAQ',
        'policy' => 'Chính sách',
    ];
@endphp

@extends('layouts.storefront', [
    'title' => 'Hướng dẫn kỹ thuật & Tài liệu | ' . $displayStoreName,
    'canonical' => url('/guides'),
])

@section('content')
<div class="ew-container py-5 space-y-5">
    <div>
        <x-breadcrumb :items="[['label' => 'Trang chủ', 'url' => '/'], ['label' => 'Hướng dẫn kỹ thuật & Tài liệu']]" />
        <h1 class="mt-2 text-[#003366]">Hướng dẫn Kỹ thuật, FAQ &amp; Chính sách {{ $displayStoreName }}</h1>
        <p class="mt-1 text-[13.5px] text-[#4A5568]">
            Tài liệu tham khảo thiết kế mạch, quy trình đặt hàng B2B/HUIT và câu hỏi thường gặp được xuất bản chính thức.
        </p>
    </div>

    @if (count($articles) === 0)
        <x-empty-state
            icon="file-text"
            title="Chưa có bài viết hướng dẫn nào được xuất bản"
            description="Quản trị viên có thể tạo và xuất bản bài viết kỹ thuật tại mục Nội dung CMS trong Backoffice."
            action-label="Về trang chủ"
            action-url="/"
        />
    @else
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
            @foreach ($articles as $article)
                <article class="flex flex-col justify-between rounded-[6px] border border-[#D0D7DE] bg-white p-4 hover:border-[#0070C0] transition-colors">
                    <div class="space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <x-badge variant="info">{{ $typeLabels[$article['type'] ?? 'guide'] ?? ($article['type'] ?? 'Tài liệu') }}</x-badge>
                            @if (! empty($article['published_at']))
                                <span class="ew-mono text-[11.5px] text-[#4A5568]">
                                    {{ \Illuminate\Support\Carbon::parse($article['published_at'])->format('d/m/Y') }}
                                </span>
                            @endif
                        </div>

                        @if (! empty($article['image_path']))
                            <div class="overflow-hidden rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] aspect-[16/9]">
                                <img
                                    src="{{ $article['image_path'] }}"
                                    alt="{{ $article['title'] ?? '' }}"
                                    loading="lazy"
                                    decoding="async"
                                    class="h-full w-full object-cover"
                                >
                            </div>
                        @endif

                        <h2 class="text-[16px] leading-[22px] font-bold text-[#003366]">
                            <a href="{{ $article['url'] ?? '#' }}" class="hover:text-[#0070C0] hover:underline">
                                {{ $article['title'] ?? 'Bài viết kỹ thuật' }}
                            </a>
                        </h2>

                        @if (! empty($article['summary']))
                            <p class="text-[13px] leading-[19px] text-[#4A5568]">{{ $article['summary'] }}</p>
                        @endif
                    </div>

                    <div class="mt-3 border-t border-[#D0D7DE]/70 pt-2.5">
                        <a href="{{ $article['url'] ?? '#' }}" class="inline-flex min-h-[36px] items-center text-[13px] font-semibold text-[#004A85] hover:underline">
                            Đọc tài liệu →
                        </a>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</div>
@endsection
