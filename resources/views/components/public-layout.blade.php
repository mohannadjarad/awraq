@props(['title' => null, 'description' => null, 'landing' => false])

@php
    $locale = app()->getLocale();
    $dir = $locale === 'ar' ? 'rtl' : 'ltr';
    $pageTitle = $title ? $title.' — '.__('app.brand') : __('app.brand').' — '.__('app.meta.tagline');
    $metaDescription = $description ?: __('app.meta.description');
    $contactEmail = config('plans.contact_email', 'hello@awraq.app');
    $home = route('home');
    $onPricing = request()->routeIs('pricing');

    $navLink = 'rounded-lg px-3.5 py-2 text-sm font-medium transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600';
    $mobileLink = 'block rounded-lg px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600';
    $footerLink = 'rounded-md text-sm text-slate-600 transition hover:text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600';
    $footerHeading = 'text-xs font-semibold uppercase tracking-wide text-slate-400';
@endphp

<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $metaDescription }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ __('app.brand') }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta name="twitter:card" content="summary">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%230f766e'/%3E%3Cpath d='M11 7.5h7l4.5 4.4V24a1.5 1.5 0 0 1-1.5 1.5H11A1.5 1.5 0 0 1 9.5 24V9A1.5 1.5 0 0 1 11 7.5Z' fill='none' stroke='white' stroke-width='1.8'/%3E%3Cpath d='m13 18 2 2 4-4.2' fill='none' stroke='%23fcd34d' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fonts
</head>
<body class="min-h-screen bg-white font-sans text-slate-900 antialiased">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-[60] focus:rounded-xl focus:bg-brand-700 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white">
        {{ __('app.common.skip_to_content') }}
    </a>

    <header class="sticky top-0 z-40 border-b border-slate-200/70 bg-white/85 backdrop-blur">
        <div class="mx-auto flex h-18 max-w-7xl items-center gap-2 px-4 sm:gap-4 sm:px-6 lg:px-8">
            <x-brand href="{{ $home }}" :responsive="true" />

            <nav class="hidden flex-1 items-center justify-center gap-1 md:flex" aria-label="{{ __('app.common.menu') }}">
                <a href="{{ $home }}#features" class="{{ $navLink }} text-slate-600 hover:bg-slate-100 hover:text-slate-900">{{ __('app.landing.nav_features') }}</a>
                <a href="{{ $home }}#how" class="{{ $navLink }} text-slate-600 hover:bg-slate-100 hover:text-slate-900">{{ __('app.landing.nav_how') }}</a>
                <a href="{{ $home }}#templates" class="{{ $navLink }} text-slate-600 hover:bg-slate-100 hover:text-slate-900">{{ __('app.landing.nav_templates') }}</a>
                <a
                    href="{{ route('pricing') }}"
                    @if ($onPricing) aria-current="page" @endif
                    class="{{ $navLink }} {{ $onPricing ? 'bg-brand-50 text-brand-800' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
                >{{ __('app.landing.nav_pricing') }}</a>
            </nav>

            <div class="ms-auto flex items-center gap-1.5 sm:gap-3">
                <x-locale-switch />

                @auth
                    <x-button :href="url('/app')" size="md" class="hidden sm:inline-flex">{{ __('app.nav.dashboard') }}</x-button>
                @else
                    <a href="{{ route('login') }}" class="inline-flex items-center rounded-xl px-2.5 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 sm:px-4">
                        {{ __('app.nav.login') }}
                    </a>
                    <x-button :href="route('register')" size="md" class="hidden lg:inline-flex">
                        {{ __('app.nav.register') }}
                    </x-button>
                @endauth

                {{-- Mobile navigation (native disclosure, no JavaScript required) --}}
                <details class="relative md:hidden">
                    <summary class="inline-flex size-10 cursor-pointer list-none items-center justify-center rounded-xl text-slate-600 ring-1 ring-slate-200 transition hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 [&::-webkit-details-marker]:hidden">
                        <x-icon name="menu" class="size-5" />
                        <span class="sr-only">{{ __('app.common.menu') }}</span>
                    </summary>

                    <div class="absolute end-0 top-full z-50 mt-2 w-60 rounded-2xl border border-slate-200 bg-white p-2 shadow-xl shadow-slate-900/10">
                        <nav class="space-y-0.5" aria-label="{{ __('app.common.menu') }}">
                            @auth
                                <a href="{{ url('/app') }}" class="{{ $mobileLink }} font-semibold text-brand-800">{{ __('app.nav.dashboard') }}</a>
                            @endauth
                            <a href="{{ $home }}#features" class="{{ $mobileLink }}">{{ __('app.landing.nav_features') }}</a>
                            <a href="{{ $home }}#how" class="{{ $mobileLink }}">{{ __('app.landing.nav_how') }}</a>
                            <a href="{{ $home }}#templates" class="{{ $mobileLink }}">{{ __('app.landing.nav_templates') }}</a>
                            <a
                                href="{{ route('pricing') }}"
                                @if ($onPricing) aria-current="page" @endif
                                class="{{ $mobileLink }} {{ $onPricing ? 'bg-brand-50 text-brand-800' : '' }}"
                            >{{ __('app.landing.nav_pricing') }}</a>
                            <a
                                href="{{ route('contact') }}"
                                @if (request()->routeIs('contact')) aria-current="page" @endif
                                class="{{ $mobileLink }} {{ request()->routeIs('contact') ? 'bg-brand-50 text-brand-800' : '' }}"
                            >{{ __('app.nav.contact') }}</a>
                        </nav>

                        @guest
                            <div class="mt-2 border-t border-slate-100 px-2 pb-1 pt-3">
                                <x-button :href="route('register')" size="md" class="w-full">
                                    {{ __('app.landing.cta_primary') }}
                                </x-button>
                            </div>
                        @endguest
                    </div>
                </details>
            </div>
        </div>
    </header>

    <main id="main-content" tabindex="-1" class="focus:outline-none">
        {{ $slot }}
    </main>

    <footer class="border-t border-slate-200 bg-slate-50">
        <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
            <div class="grid gap-10 md:grid-cols-12">
                <div class="md:col-span-5">
                    <x-brand href="{{ $home }}" />
                    <p class="mt-3 max-w-sm text-sm leading-6 text-slate-500">{{ __('app.landing.footer_note') }}</p>
                    <div class="mt-4">
                        <x-locale-switch />
                    </div>
                </div>

                <nav class="md:col-span-2" aria-labelledby="footer-product-heading">
                    <h2 id="footer-product-heading" class="{{ $footerHeading }}">{{ __('app.footer.product') }}</h2>
                    <ul class="mt-4 space-y-3">
                        <li><a href="{{ $home }}#features" class="{{ $footerLink }}">{{ __('app.landing.nav_features') }}</a></li>
                        <li><a href="{{ $home }}#how" class="{{ $footerLink }}">{{ __('app.landing.nav_how') }}</a></li>
                        <li><a href="{{ $home }}#templates" class="{{ $footerLink }}">{{ __('app.landing.nav_templates') }}</a></li>
                        <li><a href="{{ route('pricing') }}" class="{{ $footerLink }}">{{ __('app.footer.pricing') }}</a></li>
                    </ul>
                </nav>

                <nav class="md:col-span-2" aria-labelledby="footer-legal-heading">
                    <h2 id="footer-legal-heading" class="{{ $footerHeading }}">{{ __('app.footer.legal') }}</h2>
                    <ul class="mt-4 space-y-3">
                        <li><a href="{{ route('legal.privacy') }}" class="{{ $footerLink }}">{{ __('app.footer.privacy') }}</a></li>
                        <li><a href="{{ route('legal.terms') }}" class="{{ $footerLink }}">{{ __('app.footer.terms') }}</a></li>
                        <li><a href="{{ route('legal.terms') }}#refunds" class="{{ $footerLink }}">{{ __('app.pricing.refund_title') }}</a></li>
                    </ul>
                </nav>

                <div class="md:col-span-3">
                    <h2 class="{{ $footerHeading }}">{{ __('app.footer.contact') }}</h2>
                    <ul class="mt-4 space-y-3">
                        <li><a href="{{ route('contact') }}" class="{{ $footerLink }}">{{ __('app.footer.contact_link') }}</a></li>
                        <li>
                            <a href="mailto:{{ $contactEmail }}" class="{{ $footerLink }} inline-flex items-center gap-2 break-all" dir="ltr">
                                <x-icon name="mail" class="size-4 shrink-0 text-slate-400" />
                                {{ $contactEmail }}
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="border-t border-slate-200/70">
            <div class="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-5 text-xs text-slate-400 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
                <p>{{ __('app.landing.footer_rights', ['year' => now()->year, 'brand' => __('app.brand')]) }}</p>
                <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
                    @auth
                        <a href="{{ url('/app') }}" class="rounded-md font-medium transition hover:text-slate-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">{{ __('app.nav.dashboard') }}</a>
                    @else
                        <a href="{{ route('login') }}" class="rounded-md font-medium transition hover:text-slate-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">{{ __('app.nav.login') }}</a>
                        <a href="{{ route('register') }}" class="rounded-md font-medium transition hover:text-slate-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">{{ __('app.nav.register') }}</a>
                    @endauth
                </div>
            </div>
        </div>
    </footer>
</body>
</html>
