@props(['title' => null])

@php
    $locale = app()->getLocale();
    $dir = $locale === 'ar' ? 'rtl' : 'ltr';
    $pageTitle = $title ? $title.' — '.__('app.brand') : __('app.brand').' — '.__('app.meta.tagline');
@endphp

<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ __('app.meta.description') }}">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%230f766e'/%3E%3Cpath d='M11 7.5h7l4.5 4.4V24a1.5 1.5 0 0 1-1.5 1.5H11A1.5 1.5 0 0 1 9.5 24V9A1.5 1.5 0 0 1 11 7.5Z' fill='none' stroke='white' stroke-width='1.8'/%3E%3Cpath d='m13 18 2 2 4-4.2' fill='none' stroke='%23fcd34d' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fonts
    @livewireStyles
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900 antialiased">
    <div class="flex min-h-screen">
        <aside class="auth-panel relative hidden w-[46%] max-w-2xl flex-col justify-between overflow-hidden p-10 text-white lg:flex xl:p-14">
            <div class="pointer-events-none absolute -end-24 -top-24 size-72 rounded-full bg-brand-500/20 blur-3xl" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -bottom-28 -start-16 size-80 rounded-full bg-amber-400/10 blur-3xl" aria-hidden="true"></div>

            <div class="relative">
                <x-brand href="{{ url('/') }}" variant="light" />
            </div>

            <div class="relative max-w-lg">
                <p class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-brand-100 ring-1 ring-inset ring-white/15">
                    <span class="size-1.5 rounded-full bg-amber-300" aria-hidden="true"></span>
                    {{ __('app.landing.badge') }}
                </p>

                <p class="mt-6 text-3xl font-bold leading-[1.35] tracking-tight xl:text-4xl">
                    {{ __('app.landing.hero_title') }}
                    <span class="mt-1 block text-brand-300">{{ __('app.landing.hero_highlight') }}</span>
                </p>

                <p class="mt-5 text-base leading-8 text-brand-100/80">
                    {{ __('app.landing.hero_subtitle') }}
                </p>

                <ul class="mt-8 space-y-3.5 text-sm leading-6 text-brand-50/90">
                    @foreach (['feature_1_title', 'feature_2_title', 'feature_3_title'] as $feature)
                        <li class="flex items-start gap-3">
                            <span class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-brand-400/20 text-brand-200">
                                <x-icon name="check" class="size-3.5" />
                            </span>
                            <span>{{ __('app.landing.'.$feature) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="relative flex flex-wrap items-center justify-between gap-4 text-xs text-brand-100/70">
                <span>{{ __('app.auth.trial_note') }}</span>
                <x-locale-switch variant="on-dark" />
            </div>
        </aside>

        <main class="flex min-w-0 flex-1 flex-col">
            <header class="flex items-center justify-between gap-4 px-5 py-5 sm:px-8 lg:hidden">
                <x-brand href="{{ url('/') }}" />
                <x-locale-switch />
            </header>

            <div class="flex flex-1 items-center justify-center px-5 pb-10 pt-2 sm:px-8 lg:py-12">
                <div class="w-full max-w-md">
                    {{ $slot }}
                </div>
            </div>

            <footer class="px-5 pb-6 text-center text-xs leading-5 text-slate-400 sm:px-8">
                {{ __('app.landing.footer_note') }}
            </footer>
        </main>
    </div>

    @livewireScripts
</body>
</html>
