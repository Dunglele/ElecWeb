@props([
    'items' => [], // [['label' => 'Trang chủ', 'url' => '/'], ...]
])

@if (count($items) > 0)
    <nav aria-label="{{ __('ui.a11y.breadcrumb') }}" {{ $attributes->merge(['class' => 'text-[12.5px] text-[#4A5568]']) }}>
        <ol class="flex flex-wrap items-center gap-1">
            @foreach ($items as $idx => $item)
                @php $isLast = $idx === count($items) - 1; @endphp
                <li class="inline-flex items-center gap-1">
                    @if ($idx > 0)
                        <x-icon name="chevron-right" size="13" class="text-[#8C959F]" />
                    @endif
                    @if (! $isLast && ! empty($item['url']))
                        <a href="{{ $item['url'] }}" class="hover:text-[#004A85] hover:underline">
                            {{ $item['label'] }}
                        </a>
                    @else
                        <span class="font-medium text-[#1A202C]" @if ($isLast) aria-current="page" @endif>
                            {{ $item['label'] }}
                        </span>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
