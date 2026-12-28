@use('Illuminate\Support\Number')

@php
    $locale = app()->getLocale();
    $timezone = $office->timezone ?: 'UTC';
    $isReadOnly = $office->isReadOnly();
    $expiredPlan = $office->hasExpiredPlan();
    $isTrial = $office->isOnTrial();
    $isPaid = $office->isOnPlan();

    $status = match (true) {
        $isReadOnly => [
            'label' => $expiredPlan ? __('app.billing.status_expired') : __('app.billing.status_read_only'),
            'variant' => 'red',
        ],
        $isTrial => ['label' => __('app.billing.status_trial'), 'variant' => 'amber'],
        default => ['label' => __('app.billing.status_active'), 'variant' => 'green'],
    };

    $formatDate = fn ($date) => $date?->copy()->timezone($timezone)->locale($locale)->translatedFormat('j F Y');

    $formatStorage = function (int $mb) use ($locale): string {
        if ($mb >= 1024) {
            $gb = $mb / 1024;
            $value = Number::format($gb, maxPrecision: $gb == (int) $gb ? 0 : 1, locale: $locale);

            return __('app.billing.storage_gb', ['value' => $value]);
        }

        return __('app.billing.storage_mb', ['value' => Number::format($mb, locale: $locale)]);
    };

    $usageRows = [
        ['key' => 'users', 'label' => __('app.billing.usage_users'), 'icon' => 'users', 'data' => $usage['users']],
        ['key' => 'active_requests', 'label' => __('app.billing.usage_requests'), 'icon' => 'document', 'data' => $usage['active_requests']],
        ['key' => 'storage_mb', 'label' => __('app.billing.usage_storage'), 'icon' => 'inbox', 'data' => $usage['storage_mb']],
    ];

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
@endphp

<x-app-layout :title="__('app.billing.title')">
    <div class="space-y-6">
        <x-page-header :title="__('app.billing.title')" :subtitle="__('app.billing.subtitle')" />

        @if ($isReadOnly)
            <x-alert variant="error" :title="$expiredPlan ? __('app.billing.plan_ended_title') : __('app.billing.read_only_title')">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <span>{{ $expiredPlan ? __('app.billing.plan_ended_body') : __('app.billing.read_only_body') }}</span>
                    <x-button href="#plans" size="sm" variant="secondary" class="shrink-0">
                        {{ __('app.billing.upgrade') }}
                    </x-button>
                </div>
            </x-alert>
        @elseif ($isTrial)
            <x-alert variant="info">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <span>
                        <span class="font-semibold">{{ __('app.plans.trial') }} · </span>
                        {{ __('app.billing.trial_days_left', ['days' => $office->trialDaysLeft()]) }}
                        — {{ __('app.billing.trial_ends', ['date' => $formatDate($office->trial_ends_at)]) }}.
                        {{ __('app.plans.no_card') }}.
                    </span>
                    <x-button href="#plans" size="sm" variant="secondary" class="shrink-0">
                        {{ __('app.billing.upgrade') }}
                    </x-button>
                </div>
            </x-alert>
        @endif

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)]">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6" aria-labelledby="billing-plan-heading">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="billing-plan-heading" class="text-base font-semibold text-slate-900">{{ __('app.billing.current_plan') }}</h2>
                    <x-badge :variant="$status['variant']">{{ $status['label'] }}</x-badge>
                </div>

                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <p class="text-2xl font-bold tracking-tight text-slate-900">{{ $office->planName() }}</p>
                    @if ($isTrial)
                        <x-badge variant="amber">{{ __('app.billing.trial_badge') }}</x-badge>
                    @endif
                </div>

                <p class="mt-1.5 text-sm leading-6 text-slate-600">
                    @if ($isTrial)
                        {{ __('app.billing.trial_ends', ['date' => $formatDate($office->trial_ends_at)]) }}
                    @elseif ($isPaid)
                        @if ($office->plan_ends_at)
                            {{ __('app.billing.active_until', ['date' => $formatDate($office->plan_ends_at)]) }}
                        @else
                            {{ __('app.billing.no_end_date') }}
                        @endif
                    @elseif ($expiredPlan)
                        {{ __('app.billing.ended_on', ['date' => $formatDate($office->plan_ends_at)]) }}
                    @else
                        {{ __('app.billing.trial_ends', ['date' => $formatDate($office->trial_ends_at)]) }}
                    @endif
                </p>

                @if ($isTrial)
                    <p class="mt-4 rounded-xl bg-brand-50 px-3.5 py-3 text-xs leading-5 text-brand-900">
                        {{ __('app.billing.trial_plan_note', ['plan' => $office->planName(), 'days' => config('plans.trial_days', 14)]) }}
                    </p>
                @endif
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6" aria-labelledby="billing-usage-heading">
                <h2 id="billing-usage-heading" class="text-base font-semibold text-slate-900">{{ __('app.billing.usage') }}</h2>

                <div class="mt-5 space-y-5">
                    @foreach ($usageRows as $row)
                        @php
                            $data = $row['data'];
                            $isStorage = $row['key'] === 'storage_mb';
                            $usedLabel = $isStorage ? $formatStorage($data['used']) : Number::format($data['used'], locale: $locale);
                            $limitLabel = $data['limit'] > 0
                                ? ($isStorage ? $formatStorage($data['limit']) : Number::format($data['limit'], locale: $locale))
                                : '—';
                            $barColor = $data['reached'] ? 'red' : ($data['percent'] >= 80 ? 'amber' : 'brand');
                        @endphp

                        <div>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="flex items-center gap-2 text-sm font-medium text-slate-700">
                                    <x-icon :name="$row['icon']" class="size-4 shrink-0 text-slate-400" />
                                    {{ $row['label'] }}
                                </p>
                                @if ($data['reached'])
                                    <x-badge variant="red">{{ __('app.billing.limit_reached_badge') }}</x-badge>
                                @endif
                            </div>
                            <div class="mt-2">
                                <x-progress-bar :value="$data['percent']" :color="$barColor" />
                            </div>
                            <p class="mt-1.5 text-xs text-slate-500">
                                {{ __('app.billing.of_limit', ['used' => $usedLabel, 'limit' => $limitLabel]) }}
                            </p>
                        </div>
                    @endforeach
                </div>

                <div class="mt-5 space-y-1 border-t border-slate-100 pt-4 text-xs leading-5 text-slate-500">
                    <p>{{ __('app.billing.unlimited_clients') }}</p>
                    <p>{{ __('app.billing.limits_note') }}</p>
                </div>
            </section>
        </div>

        <section id="plans" class="scroll-mt-24 space-y-4" aria-labelledby="billing-plans-heading">
            <div>
                <h2 id="billing-plans-heading" class="text-lg font-semibold text-slate-900">{{ __('app.billing.plans_title') }}</h2>
                <p class="mt-1 text-sm leading-6 text-slate-500">
                    {{ __('app.billing.plans_subtitle', ['currency' => $currency]) }}
                    {{ __('app.billing.annual_note') }}
                </p>
            </div>

            <div class="grid gap-6 lg:grid-cols-3">
                @foreach ($plans as $plan)
                    <article
                        class="flex flex-col rounded-2xl border bg-white p-5 shadow-xs sm:p-6 {{ $plan['is_current'] ? 'border-brand-600 ring-2 ring-brand-600/15' : 'border-slate-200' }}"
                        aria-labelledby="plan-{{ $plan['key'] }}-name"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h3 id="plan-{{ $plan['key'] }}-name" class="text-base font-semibold text-slate-900">{{ $plan['name'] }}</h3>
                                @if ($plan['tagline'])
                                    <p class="mt-1 text-xs leading-5 text-slate-500">{{ $plan['tagline'] }}</p>
                                @endif
                            </div>
                            @if ($plan['is_current'])
                                <x-badge variant="brand" class="shrink-0">{{ __('app.billing.current_badge') }}</x-badge>
                            @endif
                        </div>

                        <div class="mt-5 flex flex-wrap items-baseline gap-1.5">
                            <span class="text-3xl font-bold tracking-tight text-slate-900">{{ Number::format($plan['price'], locale: $locale) }}</span>
                            <span class="text-sm font-semibold text-slate-500">{{ $currency }}</span>
                            <span class="text-sm text-slate-500">{{ __('app.billing.per_month') }}</span>
                        </div>
                        <p class="mt-1 text-xs text-slate-500">{{ __('app.plans.billed_annually') }}</p>

                        <ul class="mt-5 space-y-2 border-t border-slate-100 pt-5 text-sm text-slate-700">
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
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('app.billing.plan_features') }}</p>
                            <ul class="mt-3 space-y-2 text-sm">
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

                        <div class="mt-6 flex flex-1 items-end">
                            @if ($plan['is_current'])
                                <span class="inline-flex w-full items-center justify-center rounded-xl bg-brand-50 px-4.5 py-2.5 text-sm font-semibold text-brand-800 ring-1 ring-inset ring-brand-200">
                                    {{ __('app.billing.current_badge') }}
                                </span>
                            @else
                                <x-button :href="$planContactHrefs[$plan['key']]" variant="secondary" class="w-full">
                                    <x-icon name="mail" class="size-4" />
                                    {{ __('app.billing.contact_button') }}
                                </x-button>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>

        <section id="subscribe" class="scroll-mt-24 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6" aria-labelledby="billing-contact-heading">
            <div class="flex items-start gap-3">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700">
                    <x-icon name="billing" class="size-5" />
                </span>
                <div class="min-w-0">
                    <h2 id="billing-contact-heading" class="text-base font-semibold text-slate-900">{{ __('app.billing.contact_title') }}</h2>
                    <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">{{ __('app.billing.contact_body') }}</p>
                </div>
            </div>

            <div class="mt-5 flex flex-col gap-3 sm:flex-row sm:items-center">
                <x-button :href="$contactHref" class="shrink-0">
                    <x-icon name="mail" class="size-4" />
                    {{ __('app.billing.contact_button') }}
                </x-button>
                <p class="text-xs leading-5 text-slate-500">{{ __('app.billing.manual_note') }}</p>
            </div>

            <div class="mt-4 space-y-1 border-t border-slate-100 pt-4 text-xs leading-5 text-slate-500">
                <p>{{ __('app.billing.pdf_note', ['email' => $contactEmail]) }}</p>
                <p>{{ __('app.billing.trial_ending_email_note') }}</p>
            </div>
        </section>
    </div>
</x-app-layout>
