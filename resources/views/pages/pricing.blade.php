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

    $coreFeatures = [
        __('app.billing.clients_unlimited'),
        __('app.billing.whatsapp_reminders'),
        __('app.billing.email_reminders'),
        __('app.billing.portal_links'),
        __('app.billing.zip_download'),
    ];

    $planFeatures = [
        'branding' => __('app.pricing.branding'),
        'audit_export' => __('app.pricing.audit_export'),
        'priority_support' => __('app.pricing.priority_support'),
    ];

    $includedInEveryPlan = [
        __('app.pricing.compare_1'),
        __('app.pricing.compare_2'),
        __('app.pricing.compare_3'),
        __('app.pricing.compare_4'),
        __('app.pricing.compare_5'),
        __('app.pricing.compare_6'),
    ];

    $faqs = [
        ['q' => 'faq_1_q', 'a' => 'faq_1_a'],
        ['q' => 'faq_2_q', 'a' => 'faq_2_a'],
        ['q' => 'faq_3_q', 'a' => 'faq_3_a'],
        ['q' => 'faq_4_q', 'a' => 'faq_4_a'],
        ['q' => 'faq_5_q', 'a' => 'faq_5_a'],
    ];
@endphp

<x-public-layout :title="__('app.pricing.title')" :description="__('app.pricing.meta_description')">
    {{-- Hero --}}
    <section class="hero-surface border-b border-slate-200/70">
        <div class="mx-auto max-w-4xl px-4 pb-12 pt-14 text-center sm:px-6 sm:pb-16 sm:pt-20 lg:px-8">
            <p class="inline-flex items-center gap-2 rounded-full bg-white px-3.5 py-1.5 text-xs font-semibold text-brand-800 shadow-xs ring-1 ring-inset ring-brand-200">
                <span class="size-1.5 rounded-full bg-amber-400" aria-hidden="true"></span>
                {{ __('app.brand') }} · {{ __('app.pricing.badge') }}
            </p>
            <h1 class="mt-6 text-3xl font-bold leading-snug tracking-tight text-slate-900 sm:text-4xl">{{ __('app.pricing.title') }}</h1>
            <p class="mx-auto mt-5 max-w-2xl text-base leading-8 text-slate-600 sm:text-lg">{{ __('app.pricing.subtitle') }}</p>
            <ul class="mt-6 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-sm text-slate-500">
                <li class="inline-flex items-center gap-2">
                    <x-icon name="check-circle" class="size-4 text-brand-600" />
                    {{ __('app.landing.no_card') }}
                </li>
                <li class="inline-flex items-center gap-2">
                    <x-icon name="check-circle" class="size-4 text-brand-600" />
                    {{ __('app.pricing.trial_note') }}
                </li>
            </ul>
        </div>
    </section>

    {{-- Plans --}}
    <section id="plans" class="scroll-mt-24 bg-white py-16 sm:py-20" aria-labelledby="plans-heading">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <h2 id="plans-heading" class="sr-only">{{ __('app.pricing.title') }}</h2>

            <div class="grid gap-6 lg:grid-cols-3">
                @foreach ($plans as $key => $plan)
                    <article class="relative flex flex-col rounded-2xl border bg-white p-6 shadow-xs sm:p-7 {{ $key === 'pro' ? 'border-brand-600 ring-2 ring-brand-600/15' : 'border-slate-200' }}" aria-labelledby="plan-{{ $key }}-name">
                        @if ($key === 'pro')
                            <span class="absolute -top-3 start-6 rounded-full bg-brand-700 px-3 py-1 text-xs font-semibold text-white">{{ __('app.pricing.popular') }}</span>
                        @endif

                        <h3 id="plan-{{ $key }}-name" class="text-lg font-semibold text-slate-900">{{ $planName($plan) }}</h3>
                        <p class="mt-1 min-h-10 text-sm leading-6 text-slate-500">{{ $planTagline($plan) }}</p>

                        <div class="mt-5 flex flex-wrap items-baseline gap-1.5">
                            <span class="text-4xl font-bold tracking-tight text-slate-900">{{ Number::format($plan['price_usd'], locale: $locale) }}</span>
                            <span class="text-sm font-semibold text-slate-500">USD</span>
                            <span class="text-sm text-slate-500">{{ __('app.billing.per_month') }}</span>
                        </div>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ __('app.pricing.also_in', ['sar' => Number::format($plan['price_sar'], locale: $locale), 'egp' => Number::format($plan['price_egp'], locale: $locale)]) }}
                        </p>
                        <p class="mt-2 text-xs leading-5 text-slate-500">{{ __('app.plans.billed_annually') }}</p>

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

                        <div class="mt-5 border-t border-slate-100 pt-5">
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('app.pricing.features') }}</p>
                            <ul class="mt-3 space-y-2.5 text-sm">
                                @foreach ($coreFeatures as $feature)
                                    <li class="flex items-start gap-2 text-slate-700">
                                        <x-icon name="check" class="mt-0.5 size-4 shrink-0 text-emerald-600" />
                                        <span>{{ $feature }}</span>
                                    </li>
                                @endforeach

                                @foreach ($planFeatures as $featureKey => $featureLabel)
                                    @php $included = (bool) ($plan['features'][$featureKey] ?? false); @endphp
                                    <li class="flex items-start gap-2 {{ $included ? 'text-slate-700' : 'text-slate-400' }}">
                                        <x-icon :name="$included ? 'check' : 'close'" class="mt-0.5 size-4 shrink-0 {{ $included ? 'text-emerald-600' : 'text-slate-300' }}" />
                                        <span>
                                            {{ $featureLabel }}
                                            @unless ($included)
                                                <span class="text-xs">({{ __('app.pricing.not_included') }})</span>
                                            @endunless
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>

                        <div class="mt-7 flex flex-1 items-end">
                            @auth
                                <x-button :href="url('/app')" class="w-full">{{ __('app.nav.dashboard') }}</x-button>
                            @else
                                <x-button :href="route('register')" class="w-full">
                                    {{ __('app.pricing.choose') }}
                                    <x-icon name="arrow-left" class="size-4 ltr:rotate-180" />
                                </x-button>
                            @endauth
                        </div>
                    </article>
                @endforeach
            </div>

            <p class="mt-6 text-center text-xs leading-5 text-slate-500">{{ __('app.pricing.currency_note') }}</p>
        </div>
    </section>

    {{-- What is included / payments / refunds --}}
    <section class="border-y border-slate-200 bg-slate-50 py-16 sm:py-20" aria-label="{{ __('app.pricing.compare_title') }}">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="grid gap-6 lg:grid-cols-3">
                <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs sm:p-7">
                    <span class="flex size-11 items-center justify-center rounded-xl bg-brand-700 text-white shadow-sm shadow-brand-950/15">
                        <x-icon name="check-circle" class="size-5" />
                    </span>
                    <h2 class="mt-4 text-lg font-semibold text-slate-900">{{ __('app.pricing.compare_title') }}</h2>
                    <ul class="mt-4 space-y-3 text-sm text-slate-700">
                        @foreach ($includedInEveryPlan as $item)
                            <li class="flex items-start gap-2.5">
                                <x-icon name="check" class="mt-0.5 size-4 shrink-0 text-emerald-600" />
                                <span>{{ $item }}</span>
                            </li>
                        @endforeach
                    </ul>
                </article>

                <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs sm:p-7">
                    <span class="flex size-11 items-center justify-center rounded-xl bg-brand-50 text-brand-700 ring-1 ring-slate-200">
                        <x-icon name="billing" class="size-5" />
                    </span>
                    <h2 class="mt-4 text-lg font-semibold text-slate-900">{{ __('app.pricing.payment_title') }}</h2>
                    <p class="mt-3 text-sm leading-7 text-slate-600">{{ __('app.pricing.payment_body', ['email' => $contactEmail]) }}</p>
                    <p class="mt-4 text-sm leading-7 text-slate-600">{{ __('app.pricing.faq_2_a') }}</p>
                </article>

                <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs sm:p-7">
                    <span class="flex size-11 items-center justify-center rounded-xl bg-brand-50 text-brand-700 ring-1 ring-slate-200">
                        <x-icon name="shield" class="size-5" />
                    </span>
                    <h2 class="mt-4 text-lg font-semibold text-slate-900">{{ __('app.pricing.refund_title') }}</h2>
                    <p class="mt-3 text-sm leading-7 text-slate-600">{{ __('app.pricing.refund_body', ['email' => $contactEmail]) }}</p>
                    <p class="mt-4 text-sm leading-7 text-slate-600">{{ __('app.pricing.faq_4_a') }}</p>
                </article>
            </div>
        </div>
    </section>

    {{-- FAQ --}}
    <section id="faq" class="scroll-mt-24 bg-white py-16 sm:py-20" aria-labelledby="faq-heading">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h2 id="faq-heading" class="text-center text-3xl font-bold tracking-tight text-slate-900">{{ __('app.pricing.faq_title') }}</h2>

            <div class="mt-10 space-y-3">
                @foreach ($faqs as $faq)
                    <details class="group rounded-2xl border border-slate-200 bg-slate-50/60 px-5 open:bg-white open:shadow-xs">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-4 text-start text-base font-semibold text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 [&::-webkit-details-marker]:hidden">
                            <span>{{ __('app.pricing.'.$faq['q']) }}</span>
                            <x-icon name="chevron-down" class="size-5 shrink-0 text-slate-400 transition group-open:rotate-180" />
                        </summary>
                        <p class="pb-5 text-sm leading-7 text-slate-600">{{ __('app.pricing.'.$faq['a']) }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Final CTA --}}
    <section class="bg-white pb-20 sm:pb-24">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="brand-gradient relative overflow-hidden rounded-3xl px-6 py-12 text-center text-white shadow-xl shadow-brand-950/20 sm:px-12 sm:py-16">
                <div class="pointer-events-none absolute -end-16 -top-20 size-64 rounded-full bg-brand-400/20 blur-3xl" aria-hidden="true"></div>
                <div class="relative">
                    <h2 class="mx-auto max-w-2xl text-3xl font-bold leading-snug tracking-tight sm:text-4xl">{{ __('app.pricing.cta_title') }}</h2>
                    <p class="mx-auto mt-4 max-w-2xl text-base leading-8 text-brand-100/85">{{ __('app.pricing.cta_body') }}</p>

                    <div class="mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row">
                        @auth
                            <x-button :href="url('/app')" variant="white" size="lg" class="w-full sm:w-auto">{{ __('app.nav.dashboard') }}</x-button>
                        @else
                            <x-button :href="route('register')" variant="white" size="lg" class="w-full sm:w-auto">
                                {{ __('app.landing.cta_primary') }}
                                <x-icon name="arrow-left" class="size-5 ltr:rotate-180" />
                            </x-button>
                            <x-button :href="route('contact')" variant="outline-white" size="lg" class="w-full sm:w-auto">{{ __('app.pricing.contact') }}</x-button>
                        @endauth
                    </div>

                    <p class="mt-5 text-xs text-brand-100/70">{{ __('app.auth.trial_note') }}</p>
                </div>
            </div>
        </div>
    </section>
</x-public-layout>
