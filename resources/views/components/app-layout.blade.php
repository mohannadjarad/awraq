@use('Illuminate\Support\Facades\Route')

@props(['title' => null])

@php
    $user = auth()->user();
    $office = $user?->office;
    $locale = app()->getLocale();
    $dir = $locale === 'ar' ? 'rtl' : 'ltr';
    $initials = mb_substr(trim((string) $user?->name), 0, 1);
    $pageTitle = ($title ? $title.' — ' : '').__('app.brand');

    $navItems = [
        ['label' => __('app.nav.dashboard'), 'icon' => 'home', 'route' => 'app.dashboard', 'active' => request()->routeIs('app.dashboard')],
        ['label' => __('app.nav.requests'), 'icon' => 'document', 'route' => 'app.requests.index', 'active' => request()->routeIs('app.requests.*')],
        ['label' => __('app.nav.clients'), 'icon' => 'users', 'route' => 'app.clients.index', 'active' => request()->routeIs('app.clients.*')],
        ['label' => __('app.nav.templates'), 'icon' => 'templates', 'route' => 'app.templates.index', 'active' => request()->routeIs('app.templates.*')],
        ['label' => __('app.nav.billing'), 'icon' => 'billing', 'route' => 'app.billing.index', 'active' => request()->routeIs('app.billing.*')],
    ];

    $settingsItems = [
        ['label' => __('app.nav.office_settings'), 'icon' => 'building', 'route' => 'app.settings.office', 'active' => request()->routeIs('app.settings.office')],
        ['label' => __('app.nav.profile'), 'icon' => 'user', 'route' => 'app.settings.profile', 'active' => request()->routeIs('app.settings.profile')],
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $pageTitle }}</title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%230f766e'/%3E%3Cpath d='M11 7.5h7l4.5 4.4V24a1.5 1.5 0 0 1-1.5 1.5H11A1.5 1.5 0 0 1 9.5 24V9A1.5 1.5 0 0 1 11 7.5Z' fill='none' stroke='white' stroke-width='1.8'/%3E%3Cpath d='m13 18 2 2 4-4.2' fill='none' stroke='%23fcd34d' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fonts
    @livewireStyles
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900 antialiased">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-[60] focus:rounded-xl focus:bg-brand-700 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white">
        {{ __('app.common.skip_to_content') }}
    </a>

    <div
        class="min-h-screen lg:grid lg:grid-cols-[17rem_minmax(0,1fr)]"
        x-data="{ sidebarOpen: false }"
        @keydown.escape.window="sidebarOpen = false"
    >
        <div
            x-show="sidebarOpen"
            x-cloak
            @click="sidebarOpen = false"
            class="fixed inset-0 z-40 bg-slate-900/50 backdrop-blur-xs lg:hidden"
            aria-hidden="true"
        ></div>

        <aside
            id="app-sidebar"
            class="fixed inset-y-0 start-0 z-50 flex w-72 max-w-[85vw] flex-col border-e border-slate-200 bg-white shadow-xl transition-transform duration-200 ease-out lg:sticky lg:top-0 lg:z-auto lg:h-screen lg:w-72 lg:max-w-none lg:translate-x-0 lg:shadow-none"
            :class="sidebarOpen ? 'translate-x-0' : '{{ $dir === 'rtl' ? 'translate-x-full' : '-translate-x-full' }}'"
            aria-label="{{ __('app.common.menu') }}"
        >
            <div class="flex h-16 shrink-0 items-center justify-between gap-2 border-b border-slate-100 px-5">
                <x-brand :href="route('app.dashboard')" />
                <button
                    type="button"
                    class="inline-flex size-9 items-center justify-center rounded-xl text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 lg:hidden"
                    @click="sidebarOpen = false"
                    aria-label="{{ __('app.common.close') }}"
                >
                    <x-icon name="close" class="size-5" />
                </button>
            </div>

            @if ($office)
                <div class="mx-4 mt-4 flex items-center gap-3 rounded-2xl border border-slate-200 bg-slate-50/80 px-3.5 py-3">
                    @if ($office->logoUrl())
                        <img src="{{ $office->logoUrl() }}" alt="" class="size-10 shrink-0 rounded-xl bg-white object-contain p-1 ring-1 ring-slate-200">
                    @else
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-700 text-sm font-bold text-white">
                            {{ mb_substr(trim((string) $office->name), 0, 1) }}
                        </span>
                    @endif
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-slate-900">{{ $office->name }}</p>
                        <p class="truncate text-xs text-slate-500">{{ $office->country ? __('app.countries.'.$office->country) : '' }}</p>
                    </div>
                </div>
            @endif

            <nav class="flex-1 space-y-6 overflow-y-auto px-4 py-5" aria-label="{{ __('app.common.menu') }}">
                <div class="space-y-1">
                    <p class="px-3 pb-1 text-[11px] font-semibold tracking-wider text-slate-400">{{ __('app.common.menu') }}</p>

                    @foreach ($navItems as $item)
                        @php $href = Route::has($item['route']) ? route($item['route']) : null; @endphp
                        <x-nav-link :href="$href" :active="$item['active']" :icon="$item['icon']">
                            {{ $item['label'] }}
                        </x-nav-link>
                    @endforeach
                </div>

                <div class="space-y-1">
                    <p class="px-3 pb-1 text-[11px] font-semibold tracking-wider text-slate-400">{{ __('app.nav.settings') }}</p>

                    @foreach ($settingsItems as $item)
                        @php $href = Route::has($item['route']) ? route($item['route']) : null; @endphp
                        <x-nav-link :href="$href" :active="$item['active']" :icon="$item['icon']">
                            {{ $item['label'] }}
                        </x-nav-link>
                    @endforeach
                </div>
            </nav>

            @if ($office)
                <div class="shrink-0 p-4">
                    <div class="rounded-2xl border border-slate-200 bg-slate-50/80 p-4">
                        @if ($office->isReadOnly())
                            <p class="flex items-start gap-2 text-xs leading-5 text-rose-700">
                                <x-icon name="alert" class="mt-0.5 size-4 shrink-0" />
                                <span>{{ $office->hasExpiredPlan() ? __('app.billing.plan_ended_notice') : __('app.billing.read_only_notice') }}</span>
                            </p>
                        @elseif ($office->isOnTrial())
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-800">
                                    <x-icon name="sparkles" class="size-4" />
                                    {{ __('app.plans.trial') }}
                                </span>
                                <span class="text-[11px] text-slate-500">
                                    {{ $office->trial_ends_at?->locale($locale)->translatedFormat('j M Y') }}
                                </span>
                            </div>
                            <p class="mt-2 text-xs leading-5 text-slate-600">
                                {{ __('app.billing.trial_days_left', ['days' => $office->trialDaysLeft()]) }}
                            </p>
                        @else
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold text-slate-600">{{ __('app.plans.current') }}</span>
                                <x-badge variant="brand">{{ $office->planName() }}</x-badge>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </aside>

        <div class="flex min-h-screen min-w-0 flex-col">
            <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/85 backdrop-blur">
                <div class="flex h-16 items-center gap-3 px-4 sm:px-6 lg:px-8">
                    <button
                        type="button"
                        class="inline-flex size-10 shrink-0 items-center justify-center rounded-xl text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 lg:hidden"
                        @click="sidebarOpen = true"
                        :aria-expanded="sidebarOpen"
                        aria-controls="app-sidebar"
                        aria-label="{{ __('app.common.menu') }}"
                    >
                        <x-icon name="menu" class="size-5" />
                    </button>

                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-slate-900">{{ $title ?? __('app.dashboard.title') }}</p>
                        <p class="hidden truncate text-xs text-slate-500 sm:block">{{ $office?->name }}</p>
                    </div>

                    <x-locale-switch />

                    <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                        <button
                            type="button"
                            @click="open = !open"
                            class="flex items-center gap-2 rounded-xl p-1.5 transition hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                            :aria-expanded="open"
                            aria-haspopup="true"
                            aria-label="{{ __('app.common.account') }}"
                        >
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-700 text-sm font-bold text-white">{{ $initials }}</span>
                            <span class="hidden min-w-0 text-start sm:block">
                                <span class="block max-w-32 truncate text-sm font-semibold text-slate-800">{{ $user?->name }}</span>
                                <span class="block text-xs text-slate-500">{{ $user?->role?->label() }}</span>
                            </span>
                            <x-icon name="chevron-down" class="hidden size-4 text-slate-400 sm:block" />
                        </button>

                        <div
                            x-show="open"
                            x-cloak
                            x-transition
                            class="absolute end-0 z-50 mt-2 w-64 rounded-2xl border border-slate-200 bg-white p-2 shadow-xl shadow-slate-900/10"
                            role="menu"
                        >
                            <div class="border-b border-slate-100 px-3 pb-3 pt-2">
                                <p class="truncate text-sm font-semibold text-slate-900">{{ $user?->name }}</p>
                                <p class="truncate text-xs text-slate-500">{{ $user?->email }}</p>
                            </div>

                            <div class="space-y-0.5 py-1">
                                <a href="{{ route('app.settings.profile') }}" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-slate-700 transition hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600" role="menuitem">
                                    <x-icon name="user" class="size-4 text-slate-400" />
                                    {{ __('app.nav.profile') }}
                                </a>
                                @if ($user?->isOwner())
                                    <a href="{{ route('app.settings.office') }}" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-slate-700 transition hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600" role="menuitem">
                                        <x-icon name="building" class="size-4 text-slate-400" />
                                        {{ __('app.nav.office_settings') }}
                                    </a>
                                @endif
                            </div>

                            <div class="border-t border-slate-100 pt-1">
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-rose-600 transition hover:bg-rose-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-600" role="menuitem">
                                        <x-icon name="logout" class="size-4" />
                                        {{ __('app.nav.logout') }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div class="border-b border-amber-200 bg-amber-50">
                    <div class="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-3 text-sm text-amber-900 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
                        <p class="flex items-start gap-2">
                            <x-icon name="alert" class="mt-0.5 size-4 shrink-0 text-amber-600" />
                            <span>{{ __('app.auth.verify_notice') }}</span>
                        </p>
                        <form method="POST" action="{{ route('verification.send') }}" class="shrink-0">
                            @csrf
                            <button type="submit" class="rounded-lg bg-amber-900/5 px-3 py-1.5 text-xs font-semibold text-amber-900 ring-1 ring-inset ring-amber-300 transition hover:bg-amber-900/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-700">
                                {{ __('app.settings.resend_verification') }}
                            </button>
                        </form>
                    </div>
                </div>
            @endif

            <main id="main-content" class="flex-1">
                <div class="mx-auto w-full max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
                    @if (session('success'))
                        <div class="mb-6">
                            <x-alert variant="success" dismissible>{{ session('success') }}</x-alert>
                        </div>
                    @endif

                    @if (session('error'))
                        <div class="mb-6">
                            <x-alert variant="error" dismissible>{{ session('error') }}</x-alert>
                        </div>
                    @endif

                    {{ $slot }}
                </div>
            </main>

            <footer class="border-t border-slate-200/70 px-4 py-5 text-center text-xs text-slate-400 sm:px-6 lg:px-8">
                {{ __('app.landing.footer_note') }}
            </footer>
        </div>
    </div>

    @livewireScripts
</body>
</html>
