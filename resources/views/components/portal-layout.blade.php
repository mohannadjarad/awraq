@props([
    'title' => null,
    'office' => null,
    'locale' => 'ar',
    'switchUrls' => [],
])

@php
    $locale = in_array($locale, ['ar', 'en'], true) ? $locale : 'ar';
    $dir = $locale === 'ar' ? 'rtl' : 'ltr';
    $pageTitle = filled($title)
        ? __('app.portal.page_title', ['title' => $title])
        : __('app.portal.brand').' — '.__('app.brand');
    $officeName = $office?->name;
    $brandColor = (string) ($office?->brand_color ?? '');
    $brandColor = preg_match('/^#[0-9a-fA-F]{6}$/', $brandColor) === 1 ? $brandColor : '#0f766e';
    $logoUrl = $office?->logoUrl();
    $switchUrls = is_array($switchUrls) ? $switchUrls : [];
@endphp

<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $pageTitle }}</title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%230f766e'/%3E%3Cpath d='M11 7.5h7l4.5 4.4V24a1.5 1.5 0 0 1-1.5 1.5H11A1.5 1.5 0 0 1 9.5 24V9A1.5 1.5 0 0 1 11 7.5Z' fill='none' stroke='white' stroke-width='1.8'/%3E%3Cpath d='m13 18 2 2 4-4.2' fill='none' stroke='%23fcd34d' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fonts
    @livewireStyles
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900 antialiased">
    <a href="#portal-main" class="sr-only focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-[60] focus:rounded-xl focus:bg-brand-700 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white">
        {{ __('app.common.skip_to_content') }}
    </a>

    <div class="h-1.5 w-full" style="background-color: {{ $brandColor }}" aria-hidden="true"></div>

    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-4 py-3.5 sm:px-6">
            <div class="flex min-w-0 items-center gap-3">
                @if ($logoUrl)
                    <img src="{{ $logoUrl }}" alt="{{ $officeName }}" class="h-10 max-w-28 shrink-0 object-contain">
                @else
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl text-white" style="background-color: {{ $brandColor }}" aria-hidden="true">
                        <x-icon name="document" class="size-5" />
                    </span>
                @endif

                <div class="min-w-0">
                    <p class="truncate text-sm font-bold leading-5 text-slate-900">{{ $officeName ?: __('app.brand') }}</p>
                    <p class="truncate text-xs leading-4 text-slate-500">{{ __('app.portal.brand') }}</p>
                </div>
            </div>

            @if ($switchUrls !== [])
                <nav aria-label="{{ __('app.portal.language_switch') }}" class="flex shrink-0 items-center gap-1 rounded-xl bg-slate-100 p-1 text-xs font-semibold">
                    <a
                        href="{{ $switchUrls['ar'] ?? '#' }}"
                        lang="ar"
                        @if ($locale === 'ar') aria-current="true" @endif
                        class="inline-flex min-h-9 items-center rounded-lg px-2.5 transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 {{ $locale === 'ar' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-800' }}"
                    >{{ __('app.common.arabic') }}</a>
                    <a
                        href="{{ $switchUrls['en'] ?? '#' }}"
                        lang="en"
                        @if ($locale === 'en') aria-current="true" @endif
                        class="inline-flex min-h-9 items-center rounded-lg px-2.5 transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 {{ $locale === 'en' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-800' }}"
                    >{{ __('app.common.english') }}</a>
                </nav>
            @endif
        </div>
    </header>

    <main id="portal-main" class="mx-auto max-w-3xl px-4 py-6 sm:px-6 sm:py-8">
        {{ $slot }}
    </main>

    <footer class="mx-auto max-w-3xl px-4 pb-8 sm:px-6">
        <p class="text-center text-xs leading-5 text-slate-400">{{ __('app.portal.powered_by') }}</p>
    </footer>

    @livewireScripts
</body>
</html>
