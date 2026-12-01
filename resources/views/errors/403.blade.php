@php
    $requestId = $requestId ?? request()->header('X-Request-Id') ?? ('REQ-' . strtoupper(substr(md5(uniqid('', true)), 0, 8)));
@endphp

@extends('layouts.storefront', [
    'title' => '403 — ' . __('ui.errors.403_title'),
    'noindex' => true,
])

@section('content')
<div class="ew-container py-12">
    <section class="mx-auto max-w-xl rounded-[6px] border border-[#D0D7DE] bg-white p-6 sm:p-8 text-center">
        <div class="mx-auto mb-4 inline-flex h-14 w-14 items-center justify-center rounded-[6px] bg-[#FEE2E2] text-[#B91C1C]">
            <x-icon name="lock" size="28" />
        </div>

        <p class="ew-mono text-[13px] font-bold uppercase tracking-wider text-[#B91C1C]">HTTP 403</p>
        <h1 class="mt-1 text-[#1A202C]">{{ __('ui.errors.403_title') }}</h1>
        <p class="mt-2 text-[14px] text-[#4A5568]">{{ __('ui.errors.403_message') }}</p>

        <div class="mt-4 inline-flex items-center gap-2 rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] px-3 py-1.5 text-[12px] text-[#4A5568]">
            <span>{{ __('ui.errors.request_id') }}:</span>
            <code class="ew-mono font-semibold text-[#1A202C]">{{ $requestId }}</code>
        </div>

        <div class="mt-6 flex flex-wrap items-center justify-center gap-2.5">
            <x-button href="/" variant="primary" size="md">{{ __('ui.actions.back_home') }}</x-button>
            <x-button href="/login" variant="outline" size="md">{{ __('ui.header.login_register') }}</x-button>
            <x-button href="/support" variant="ghost" size="md">{{ __('ui.actions.contact_support') }}</x-button>
        </div>
    </section>
</div>
@endsection
