@use('Illuminate\Support\Number')

@php
    $locale = app()->getLocale();
    $plans = config('plans.plans');
    $contactEmail = config('plans.contact_email', 'hello@awraq.app');

    $planName = fn (array $plan): string => $locale === 'ar' ? $plan['name_ar'] : $plan['name_en'];
    $planTagline = fn (array $plan): string => $locale === 'ar' ? ($plan['tagline_ar'] ?? '') : ($plan['tagline_en'] ?? '');

    $formatStorage = function (int $mb) use ($locale): string {
        if ($mb >= 1024) {
            $gb = $mb / 1024;
            $value = Number::format($gb, maxPrecision: $gb == (int) $gb ? 0 : 1, locale: $locale);

            return __('app.billing.storage_gb', ['value' => $value]);
        }

        return __('app.billing.storage_mb', ['value' => Number::format($mb, locale: $locale)]);
    };

    $features = [
        ['icon' => 'link', 'title' => 'feature_1_title', 'body' => 'feature_1_body'],
        ['icon' => 'templates', 'title' => 'feature_2_title', 'body' => 'feature_2_body'],
        ['icon' => 'mail', 'title' => 'feature_3_title', 'body' => 'feature_3_body'],
        ['icon' => 'inbox', 'title' => 'feature_4_title', 'body' => 'feature_4_body'],
    ];

    $steps = [
        ['title' => 'how_1_title', 'body' => 'how_1_body'],
        ['title' => 'how_2_title', 'body' => 'how_2_body'],
        ['title' => 'how_3_title', 'body' => 'how_3_body'],
    ];

    $packs = [
        ['market' => 'sa', 'title' => 'templates_sa_title', 'body' => 'templates_sa_body'],
        ['market' => 'eg', 'title' => 'templates_eg_title', 'body' => 'templates_eg_body'],
        ['market' => 'general', 'title' => 'templates_general_title', 'body' => 'templates_general_body'],
    ];
@endphp

<x-public-layout :landing="true">
    {{-- Hero --}}
    <section class="hero-surface relative overflow-hidden border-b border-slate-200/70">
        <div class="mx-auto grid max-w-7xl items-center gap-12 px-4 pb-16 pt-14 sm:px-6 lg:grid-cols-2 lg:gap-10 lg:px-8 lg:pb-24 lg:pt-20">
            <div class="max-w-xl">
                <p class="inline-flex items-center gap-2 rounded-full bg-white px-3.5 py-1.5 text-xs font-semibold text-brand-800 shadow-xs ring-1 ring-inset ring-brand-200">
                    <span class="size-1.5 rounded-full bg-amber-400" aria-hidden="true"></span>
                    {{ __('app.landing.badge') }}
                </p>

                <h1 class="mt-6 text-4xl font-bold leading-[1.35] tracking-tight text-slate-900 sm:text-5xl sm:leading-[1.3]">
                    {{ __('app.landing.hero_title') }}
                    <span class="mt-2 block text-brand-700">{{ __('app.landing.hero_highlight') }}</span>
                </h1>

                <p class="mt-6 text-base leading-8 text-slate-600 sm:text-lg">
                    {{ __('app.landing.hero_subtitle') }}
                </p>

                <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center">
                    @auth
                        <x-button :href="url('/app')" size="lg">
                            {{ __('app.nav.dashboard') }}
                            <x-icon name="arrow-left" class="size-5 ltr:rotate-180" />
                        </x-button>
                    @else
                        <x-button :href="route('register')" size="lg" class="w-full sm:w-auto">
                            {{ __('app.landing.cta_primary') }}
                            <x-icon name="arrow-left" class="size-5 ltr:rotate-180" />
                        </x-button>
                    @endauth
                    <x-button :href="route('pricing')" variant="secondary" size="lg" class="w-full sm:w-auto">
                        {{ __('app.landing.cta_secondary') }}
                    </x-button>
                </div>

                <ul class="mt-6 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-slate-500">
                    <li class="inline-flex items-center gap-2">
                        <x-icon name="check-circle" class="size-4 text-brand-600" />
                        {{ __('app.landing.no_card') }}
                    </li>
                    <li class="inline-flex items-center gap-2">
                        <x-icon name="check-circle" class="size-4 text-brand-600" />
                        {{ __('app.landing.setup_minutes') }}
                    </li>
                </ul>
            </div>

            {{-- Product preview --}}
            <div class="relative mx-auto w-full max-w-md lg:max-w-none" aria-hidden="true">
                <div class="absolute -inset-6 -z-0 rounded-[2.5rem] bg-linear-to-br from-brand-200/70 via-white to-amber-100/70 blur-2xl"></div>

                <div class="relative rounded-3xl border border-slate-200 bg-white p-2 shadow-2xl shadow-brand-950/10">
                    <div class="rounded-[1.25rem] bg-slate-50 p-5 sm:p-6">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex min-w-0 items-center gap-2.5">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-700 text-white">
                                    <x-icon name="document" class="size-5" />
                                </span>
                                <div class="min-w-0">
                                    <p class="truncate text-xs text-slate-500">{{ __('app.landing.mock_office') }}</p>
                                    <p class="truncate text-sm font-semibold text-slate-900">{{ __('app.landing.mock_request') }}</p>
                                </div>
                            </div>
                            <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-800 ring-1 ring-inset ring-amber-200">
                                <x-icon name="clock" class="size-3.5" />
                                {{ __('app.portal.due_date', ['date' => now()->addDays(5)->locale($locale)->translatedFormat('j M')]) }}
                            </span>
                        </div>

                        <div class="mt-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
                            <div class="flex items-center justify-between gap-3 text-xs">
                                <span class="font-semibold text-slate-800">{{ __('app.portal.checklist') }}</span>
                                <span class="text-slate-500">{{ __('app.portal.items_progress', ['done' => 2, 'total' => 3]) }}</span>
                            </div>

                            <div class="mt-2.5">
                                <x-progress-bar :value="67" />
                            </div>

                            <ul class="mt-4 space-y-2.5">
                                @foreach (['mock_item_1', 'mock_item_2'] as $item)
                                    <li class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50/60 px-3 py-2.5">
                                        <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-emerald-500 text-white">
                                            <x-icon name="check" class="size-3.5" />
                                        </span>
                                        <span class="min-w-0 flex-1 truncate text-sm text-slate-700">{{ __('app.landing.'.$item) }}</span>
                                        <span class="shrink-0 text-[11px] font-semibold text-emerald-700">{{ __('app.portal.done') }}</span>
                                    </li>
                                @endforeach

                                <li class="flex items-center gap-3 rounded-xl border border-slate-200 bg-white px-3 py-2.5">
                                    <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                                        <x-icon name="upload" class="size-3.5" />
                                    </span>
                                    <span class="min-w-0 flex-1 truncate text-sm text-slate-600">{{ __('app.landing.mock_item_3') }}</span>
                                    <span class="shrink-0 text-[11px] font-semibold text-brand-700">{{ __('app.portal.needs_attention') }}</span>
                                </li>
                            </ul>

                            <div class="mt-4 flex items-center justify-between gap-3 border-t border-slate-100 pt-4">
                                <span class="text-[11px] text-slate-400">{{ __('app.portal.powered_by') }}</span>
                                <span class="inline-flex items-center gap-1.5 rounded-lg bg-brand-700 px-3 py-1.5 text-xs font-semibold text-white">
                                    {{ __('app.portal.submit') }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Features --}}
    <section id="features" class="scroll-mt-24 bg-white py-20 sm:py-24">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="max-w-2xl">
                <p class="text-sm font-semibold text-brand-700">{{ __('app.landing.nav_features') }}</p>
                <h2 class="mt-2 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">{{ __('app.meta.tagline') }}</h2>
                <p class="mt-4 text-base leading-7 text-slate-600">{{ __('app.meta.description') }}</p>
            </div>

            <div class="mt-12 grid gap-5 sm:grid-cols-2">
                @foreach ($features as $feature)
                    <article class="rounded-2xl border border-slate-200 bg-slate-50/60 p-6 transition hover:border-brand-200 hover:bg-brand-50/40">
                        <span class="flex size-11 items-center justify-center rounded-xl bg-brand-700 text-white shadow-sm shadow-brand-950/15">
                            <x-icon :name="$feature['icon']" class="size-5" />
                        </span>
                        <h3 class="mt-4 text-lg font-semibold text-slate-900">{{ __('app.landing.'.$feature['title']) }}</h3>
                        <p class="mt-2 text-sm leading-7 text-slate-600">{{ __('app.landing.'.$feature['body']) }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    {{-- How it works --}}
    <section id="how" class="scroll-mt-24 border-y border-slate-200 bg-slate-50 py-20 sm:py-24">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-2xl text-center">
                <p class="text-sm font-semibold text-brand-700">{{ __('app.landing.nav_how') }}</p>
                <h2 class="mt-2 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">{{ __('app.landing.how_title') }}</h2>
            </div>

            <ol class="mt-12 grid gap-5 md:grid-cols-3">
                @foreach ($steps as $index => $step)
                    <li class="relative rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
                        <span class="flex size-10 items-center justify-center rounded-full bg-brand-700 text-sm font-bold text-white">{{ $index + 1 }}</span>
                        <h3 class="mt-4 text-lg font-semibold text-slate-900">{{ __('app.landing.'.$step['title']) }}</h3>
                        <p class="mt-2 text-sm leading-7 text-slate-600">{{ __('app.landing.'.$step['body']) }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- Audience + templates --}}
    <section id="templates" class="scroll-mt-24 bg-white py-20 sm:py-24">
        <div class="mx-auto grid max-w-7xl gap-12 px-4 sm:px-6 lg:grid-cols-2 lg:gap-16 lg:px-8">
            <div>
                <p class="text-sm font-semibold text-brand-700">{{ __('app.landing.nav_templates') }}</p>
                <h2 class="mt-2 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">{{ __('app.landing.who_title') }}</h2>

                <ul class="mt-8 space-y-4">
                    @foreach (['who_1', 'who_2', 'who_3', 'who_4'] as $who)
                        <li class="flex items-start gap-3 text-base leading-7 text-slate-700">
                            <span class="mt-1 flex size-5 shrink-0 items-center justify-center rounded-full bg-brand-100 text-brand-700">
                                <x-icon name="check" class="size-3.5" />
                            </span>
                            <span>{{ __('app.landing.'.$who) }}</span>
                        </li>
                    @endforeach
                </ul>

                @guest
                    <div class="mt-8">
                        <x-button :href="route('register')">
                            {{ __('app.landing.cta_primary') }}
                            <x-icon name="arrow-left" class="size-4 ltr:rotate-180" />
                        </x-button>
                    </div>
                @endguest
            </div>

            <div>
                <h2 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">{{ __('app.landing.templates_title') }}</h2>

                <div class="mt-8 space-y-4">
                    @foreach ($packs as $pack)
                        <article class="flex gap-4 rounded-2xl border border-slate-200 bg-slate-50/60 p-5">
                            <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-white text-brand-700 ring-1 ring-slate-200">
                                <x-icon name="templates" class="size-5" />
                            </span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-base font-semibold text-slate-900">{{ __('app.landing.'.$pack['title']) }}</h3>
                                    <x-badge variant="brand">{{ __('app.markets.'.$pack['market']) }}</x-badge>
                                </div>
                                <p class="mt-1.5 text-sm leading-7 text-slate-600">{{ __('app.landing.'.$pack['body']) }}</p>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    {{-- Pricing preview --}}
    <section id="pricing" class="scroll-mt-24 border-y border-slate-200 bg-slate-50 py-20 sm:py-24">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-2xl text-center">
                <p class="text-sm font-semibold text-brand-700">{{ __('app.landing.nav_pricing') }}</p>
                <h2 class="mt-2 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">{{ __('app.landing.pricing_title') }}</h2>
                <p class="mt-4 text-base leading-7 text-slate-600">{{ __('app.landing.pricing_subtitle') }}</p>
            </div>

            <div class="mt-12 grid gap-6 lg:grid-cols-3">
                @foreach ($plans as $key => $plan)
                    <article class="relative flex flex-col rounded-2xl border bg-white p-6 shadow-xs {{ $key === 'pro' ? 'border-brand-600 ring-2 ring-brand-600/15' : 'border-slate-200' }}">
                        @if ($key === 'pro')
                            <span class="absolute -top-3 start-6 rounded-full bg-brand-700 px-3 py-1 text-xs font-semibold text-white">{{ __('app.pricing.popular') }}</span>
                        @endif

                        <h3 class="text-lg font-semibold text-slate-900">{{ $planName($plan) }}</h3>
                        <p class="mt-1 min-h-10 text-sm leading-6 text-slate-500">{{ $planTagline($plan) }}</p>

                        <div class="mt-5 flex flex-wrap items-baseline gap-1.5">
                            <span class="text-4xl font-bold tracking-tight text-slate-900">{{ Number::format($plan['price_usd'], locale: $locale) }}</span>
                            <span class="text-sm font-semibold text-slate-500">USD</span>
                            <span class="text-sm text-slate-500">{{ __('app.billing.per_month') }}</span>
                        </div>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ __('app.pricing.also_in', ['sar' => Number::format($plan['price_sar'], locale: $locale), 'egp' => Number::format($plan['price_egp'], locale: $locale)]) }}
                        </p>

                        <ul class="mt-5 space-y-2.5 border-t border-slate-100 pt-5 text-sm text-slate-700">
                            <li class="flex items-start gap-2">
                                <x-icon name="check" class="mt-0.5 size-4 shrink-0 text-emerald-600" />
                                <span>{{ trans_choice('app.plans.users_limit', $plan['limits']['users']) }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <x-icon name="check" class="mt-0.5 size-4 shrink-0 text-emerald-600" />
                                <span>{{ trans_choice('app.plans.requests_limit', $plan['limits']['active_requests']) }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <x-icon name="check" class="mt-0.5 size-4 shrink-0 text-emerald-600" />
                                <span>{{ __('app.plans.storage_limit', ['size' => $formatStorage($plan['limits']['storage_mb'])]) }}</span>
                            </li>
                        </ul>
                    </article>
                @endforeach
            </div>

            <div class="mt-10 flex flex-col items-center gap-3 text-center">
                <x-button :href="route('pricing')" size="lg" class="w-full sm:w-auto">
                    {{ __('app.landing.pricing_cta') }}
                    <x-icon name="arrow-left" class="size-5 ltr:rotate-180" />
                </x-button>
                <p class="text-xs text-slate-500">{{ __('app.landing.pricing_note') }}</p>
            </div>
        </div>
    </section>

    {{-- Contact strip --}}
    <section class="bg-white py-12 sm:py-16">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col items-start justify-between gap-5 rounded-2xl border border-slate-200 bg-slate-50/70 p-6 sm:flex-row sm:items-center sm:p-8">
                <div>
                    <h2 class="text-xl font-bold tracking-tight text-slate-900">{{ __('app.landing.contact_title') }}</h2>
                    <p class="mt-1.5 text-sm leading-6 text-slate-600">{{ __('app.landing.contact_body', ['email' => $contactEmail]) }}</p>
                </div>
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                    <x-button :href="'mailto:'.$contactEmail" variant="secondary" dir="ltr" class="w-full sm:w-auto">
                        <x-icon name="mail" class="size-4" />
                        {{ $contactEmail }}
                    </x-button>
                    <x-button :href="route('contact')" class="w-full sm:w-auto">{{ __('app.landing.contact_cta') }}</x-button>
                </div>
            </div>
        </div>
    </section>

    {{-- Final CTA --}}
    <section class="bg-white pb-20 sm:pb-24">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="brand-gradient relative overflow-hidden rounded-3xl px-6 py-12 text-center text-white shadow-xl shadow-brand-950/20 sm:px-12 sm:py-16">
                <div class="pointer-events-none absolute -end-16 -top-20 size-64 rounded-full bg-brand-400/20 blur-3xl" aria-hidden="true"></div>
                <div class="pointer-events-none absolute -bottom-24 -start-10 size-72 rounded-full bg-amber-300/10 blur-3xl" aria-hidden="true"></div>

                <div class="relative">
                    <h2 class="mx-auto max-w-2xl text-3xl font-bold leading-snug tracking-tight sm:text-4xl">{{ __('app.landing.cta_title') }}</h2>
                    <p class="mx-auto mt-4 max-w-2xl text-base leading-8 text-brand-100/85">{{ __('app.landing.cta_body') }}</p>

                    <div class="mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row">
                        @auth
                            <x-button :href="url('/app')" variant="white" size="lg" class="w-full sm:w-auto">{{ __('app.nav.dashboard') }}</x-button>
                        @else
                            <x-button :href="route('register')" variant="white" size="lg" class="w-full sm:w-auto">
                                {{ __('app.landing.cta_primary') }}
                                <x-icon name="arrow-left" class="size-5 ltr:rotate-180" />
                            </x-button>
                            <x-button :href="route('login')" variant="outline-white" size="lg" class="w-full sm:w-auto">{{ __('app.nav.login') }}</x-button>
                        @endauth
                    </div>

                    <p class="mt-5 text-xs text-brand-100/70">{{ __('app.auth.trial_note') }}</p>
                </div>
            </div>
        </div>
    </section>
</x-public-layout>
