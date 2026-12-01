@props([
    'name' => 'info',
    'size' => '18',
])

@php
    $paths = [
        'search' => '<circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" />',
        'cart' => '<circle cx="9" cy="20" r="1.5" /><circle cx="18" cy="20" r="1.5" /><path d="M2.5 3.5h2.5l2.2 11.2a1.5 1.5 0 0 0 1.5 1.3h9.6a1.5 1.5 0 0 0 1.46-1.16L21.5 7H6" />',
        'user' => '<circle cx="12" cy="8" r="4" /><path d="M4 20c0-3.5 3.6-6 8-6s8 2.5 8 6" />',
        'menu' => '<path d="M3 6h18M3 12h18M3 18h18" />',
        'close' => '<path d="M6 6l12 12M18 6 6 18" />',
        'chevron-down' => '<path d="m6 9 6 6 6-6" />',
        'chevron-right' => '<path d="m9 6 6 6-6 6" />',
        'chevron-left' => '<path d="m15 6-6 6 6 6" />',
        'check' => '<path d="M5 13l4 4L19 7" />',
        'alert' => '<path d="M12 3 2.5 20h19L12 3z" /><path d="M12 9v5" /><circle cx="12" cy="17" r="0.8" fill="currentColor" />',
        'error' => '<circle cx="12" cy="12" r="9" /><path d="m15 9-6 6M9 9l6 6" />',
        'info' => '<circle cx="12" cy="12" r="9" /><path d="M12 11v5" /><circle cx="12" cy="8" r="0.8" fill="currentColor" />',
        'pdf' => '<path d="M6 2h8l5 5v15H6V2z" /><path d="M14 2v5h5" /><path d="M9 14h6M9 17h4" />',
        'copy' => '<rect x="9" y="9" width="11" height="11" rx="1.5" /><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1" />',
        'filter' => '<path d="M3 5h18l-7 8v5l-4 2v-7L3 5z" />',
        'bom' => '<path d="M4 5h16M4 10h16M4 15h10M4 20h10" /><path d="M18 14v6M15 17h6" />',
        'cpu' => '<rect x="6" y="6" width="12" height="12" rx="1.5" /><path d="M9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4" />',
        'package' => '<path d="M12 2 3 6.5v11L12 22l9-4.5v-11L12 2z" /><path d="M3 6.5 12 11l9-4.5M12 11v11" />',
        'truck' => '<path d="M2 6h12v10H2zM14 10h4.5l2.5 3v3h-7v-6z" /><circle cx="6.5" cy="17.5" r="1.8" /><circle cx="17.5" cy="17.5" r="1.8" />',
        'shield' => '<path d="M12 2 4 5.5v6c0 5 3.4 9.1 8 10.5 4.6-1.4 8-5.5 8-10.5v-6L12 2z" />',
        'eye' => '<path d="M2 12s3.8-6.5 10-6.5S22 12 22 12s-3.8 6.5-10 6.5S2 12 2 12z" /><circle cx="12" cy="12" r="2.8" />',
        'eye-off' => '<path d="M3 3l18 18" /><path d="M10.6 10.6a2.8 2.8 0 0 0 3.8 3.8" /><path d="M6.4 6.5C4 8 2 12 2 12s3.8 6.5 10 6.5c2 0 3.8-.5 5.3-1.4" /><path d="M14.5 5.8A9.8 9.8 0 0 1 22 12s-1.2 2.1-3.2 3.8" />',
        'dashboard' => '<rect x="3" y="3" width="8" height="8" rx="1" /><rect x="13" y="3" width="8" height="5" rx="1" /><rect x="13" y="10" width="8" height="11" rx="1" /><rect x="3" y="13" width="8" height="8" rx="1" />',
        'layers' => '<path d="M12 3 2 8l10 5 10-5-10-5z" /><path d="m2 13 10 5 10-5M2 18l10 5 10-5" />',
        'warehouse' => '<path d="M3 9.5 12 4l9 5.5V20H3V9.5z" /><path d="M8 20v-7h8v7M8 16h8" />',
        'file-text' => '<path d="M6 2h9l5 5v15H6V2z" /><path d="M15 2v5h5M9 12h6M9 16h6" />',
        'users' => '<circle cx="9" cy="8" r="3.5" /><path d="M2.5 19.5c0-3 2.9-5 6.5-5s6.5 2 6.5 5" /><circle cx="17" cy="9" r="2.5" /><path d="M17.5 14.5c2.2.4 4 1.8 4 4" />',
        'tag' => '<path d="M3 11.5V4h7.5L20 13.5 12.5 21 3 11.5z" /><circle cx="7.5" cy="8.5" r="1.2" fill="currentColor" />',
        'settings' => '<circle cx="12" cy="12" r="3" /><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1-2 2-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21h-2.8v-.2a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1-2-2 .1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3v-2.8h.2a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.8l-.1-.1 2-2 .1.1a1.7 1.7 0 0 0 1.8.3h.1a1.7 1.7 0 0 0 1-1.5V3h2.8v.2a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1 2 2-.1.1a1.7 1.7 0 0 0-.3 1.8v.1a1.7 1.7 0 0 0 1.5 1H21v2.8h-.2a1.7 1.7 0 0 0-1.4 1z" />',
        'map-pin' => '<path d="M12 21s7-6.2 7-11.5a7 7 0 1 0-14 0C5 14.8 12 21 12 21z" /><circle cx="12" cy="9.5" r="2.3" />',
        'heart' => '<path d="M12 20s-7.5-4.8-9.2-9A5.2 5.2 0 0 1 12 6.2 5.2 5.2 0 0 1 21.2 11C19.5 15.2 12 20 12 20z" />',
        'rotate-ccw' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8" /><path d="M3 3v5h5" />',
        'lock' => '<rect x="5" y="11" width="14" height="10" rx="1.5" /><path d="M8 11V7a4 4 0 1 1 8 0v4" />',
        'bell' => '<path d="M6 9a6 6 0 1 1 12 0c0 5 2 6.5 2 6.5H4s2-1.5 2-6.5z" /><path d="M10 19a2 2 0 0 0 4 0" />',
        'sidebar' => '<rect x="3" y="4" width="18" height="16" rx="1.5" /><path d="M9 4v16" />',
        'sort' => '<path d="m8 9 4-4 4 4M16 15l-4 4-4-4" />',
    ];
    $svgBody = $paths[$name] ?? $paths['info'];
@endphp

<svg
    xmlns="http://www.w3.org/2000/svg"
    width="{{ $size }}"
    height="{{ $size }}"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="1.8"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
    {{ $attributes->merge(['class' => 'inline-block shrink-0']) }}
>{!! $svgBody !!}</svg>
