@use('Illuminate\Support\Facades\Route')
@use('Illuminate\Support\Number')

@php
    $locale = app()->getLocale();

    $statCards = [
        ['key' => 'active_requests', 'value' => $stats['active'], 'icon' => 'document', 'tone' => 'bg-brand-50 text-brand-700'],
        ['key' => 'awaiting_client', 'value' => $stats['awaiting'], 'icon' => 'clock', 'tone' => 'bg-amber-50 text-amber-700'],
        ['key' => 'completed_this_month', 'value' => $stats['completed_this_month'], 'icon' => 'check-circle', 'tone' => 'bg-emerald-50 text-emerald-700'],
        ['key' => 'overdue', 'value' => $stats['overdue'], 'icon' => 'alert', 'tone' => 'bg-rose-50 text-rose-700'],
    ];
@endphp

<x-app-layout :title="__('app.dashboard.title')">
    <div class="space-y-8">
        <x-page-header
            :title="__('app.dashboard.greeting', ['name' => auth()->user()->name])"
            :subtitle="__('app.dashboard.subtitle')"
        >
            @if (Route::has('app.clients.create'))
                <x-button :href="route('app.clients.create')" variant="secondary">
                    <x-icon name="plus" class="size-4" />
                    {{ __('app.dashboard.new_client') }}
                </x-button>
            @endif

            @if (Route::has('app.requests.create'))
                <x-button :href="route('app.requests.create')">
                    <x-icon name="plus" class="size-4" />
                    {{ __('app.dashboard.create_request') }}
                </x-button>
            @endif
        </x-page-header>

        @if (request()->boolean('verified'))
            <x-alert variant="success">{{ __('app.auth.verified') }}</x-alert>
        @endif

        @if ($office->isReadOnly())
            @php $expiredPlan = $office->hasExpiredPlan(); @endphp
            <x-alert variant="error" :title="$expiredPlan ? __('app.billing.plan_ended_title') : __('app.billing.read_only_title')">
                {{ $expiredPlan ? __('app.billing.plan_ended_body') : __('app.billing.read_only_body') }}
            </x-alert>
        @elseif ($office->isOnTrial())
            <x-alert variant="info">
                <span class="font-semibold">{{ __('app.plans.trial') }} · </span>
                {{ __('app.billing.trial_days_left', ['days' => $office->trialDaysLeft()]) }}
                —
                {{ __('app.billing.trial_ends', ['date' => $office->trial_ends_at?->locale($locale)->translatedFormat('j F Y')]) }}
            </x-alert>
        @endif

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($statCards as $card)
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm font-medium text-slate-500">{{ __('app.dashboard.'.$card['key']) }}</p>
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-xl {{ $card['tone'] }}">
                            <x-icon :name="$card['icon']" class="size-5" />
                        </span>
                    </div>
                    <p class="mt-3 text-3xl font-bold tracking-tight text-slate-900">
                        {{ Number::format($card['value'], locale: $locale) }}
                    </p>
                    @if ($card['key'] === 'overdue' && $card['value'] > 0)
                        <p class="mt-1 text-xs leading-5 text-rose-600">{{ __('app.dashboard.overdue_note') }}</p>
                    @endif
                </div>
            @endforeach
        </div>

        @if ($onboardingDone < count($onboarding))
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">{{ __('app.onboarding.title') }}</h2>
                        <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('app.onboarding.subtitle') }}</p>
                    </div>
                    <x-badge variant="brand" class="shrink-0">
                        {{ __('app.onboarding.progress', ['done' => $onboardingDone, 'total' => count($onboarding)]) }}
                    </x-badge>
                </div>

                <div class="mt-4">
                    <x-progress-bar :value="(int) round($onboardingDone / max(1, count($onboarding)) * 100)" />
                </div>

                <ol class="mt-5 space-y-2.5">
                    @foreach ($onboarding as $step)
                        @php
                            $titleKey = match ($step['key']) {
                                'office' => 'step_office',
                                'client' => 'step_client',
                                'request' => 'step_template',
                                default => 'step_send',
                            };
                            $doneKey = match ($step['key']) {
                                'office' => 'step_office_done',
                                'client' => 'step_client_done',
                                'request' => 'step_template_done',
                                default => 'step_send_done',
                            };
                        @endphp

                        <li class="flex flex-col gap-3 rounded-xl border px-4 py-3 sm:flex-row sm:items-center sm:justify-between {{ $step['done'] ? 'border-emerald-200 bg-emerald-50/50' : 'border-slate-200 bg-slate-50/50' }}">
                            <div class="flex items-start gap-3">
                                @if ($step['done'])
                                    <span class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full bg-emerald-500 text-white">
                                        <x-icon name="check" class="size-3.5" />
                                    </span>
                                @else
                                    <span class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full border-2 border-slate-300 bg-white text-[11px] font-bold text-slate-500">
                                        {{ $loop->iteration }}
                                    </span>
                                @endif

                                <div>
                                    <p class="text-sm font-semibold {{ $step['done'] ? 'text-emerald-900' : 'text-slate-800' }}">
                                        {{ __('app.onboarding.'.$titleKey) }}
                                    </p>
                                    @if ($step['done'])
                                        <p class="mt-0.5 text-xs leading-5 text-emerald-700">{{ __('app.onboarding.'.$doneKey) }}</p>
                                    @endif
                                </div>
                            </div>

                            @if (! $step['done'] && $step['url'])
                                <x-button :href="$step['url']" size="sm" variant="secondary" class="shrink-0">
                                    {{ __('app.onboarding.start') }}
                                </x-button>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        <section class="rounded-2xl border border-slate-200 bg-white shadow-xs">
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6">
                <h2 class="text-base font-semibold text-slate-900">{{ __('app.dashboard.recent_requests') }}</h2>

                @if (Route::has('app.requests.index'))
                    <a href="{{ route('app.requests.index') }}" class="text-sm font-semibold text-brand-700 transition hover:text-brand-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                        {{ __('app.dashboard.view_all_requests') }}
                    </a>
                @endif
            </div>

            @if ($recentRequests->isEmpty())
                <div class="p-5 sm:p-6">
                    <x-empty-state :title="__('app.dashboard.no_requests_title')" :body="__('app.dashboard.no_requests_body')" icon="document">
                        @if (Route::has('app.requests.create'))
                            <x-button :href="route('app.requests.create')">
                                <x-icon name="plus" class="size-4" />
                                {{ __('app.dashboard.create_request') }}
                            </x-button>
                        @endif
                    </x-empty-state>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead>
                            <tr class="bg-slate-50/60 text-xs font-semibold text-slate-500">
                                <th scope="col" class="px-5 py-3 text-start font-semibold sm:px-6">{{ __('app.common.request') }}</th>
                                <th scope="col" class="px-5 py-3 text-start font-semibold">{{ __('app.common.client') }}</th>
                                <th scope="col" class="px-5 py-3 text-start font-semibold">{{ __('app.common.status') }}</th>
                                <th scope="col" class="px-5 py-3 text-start font-semibold">{{ __('app.fields.due_date') }}</th>
                                <th scope="col" class="px-5 py-3 text-start font-semibold">{{ __('app.common.progress') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($recentRequests as $documentRequest)
                                @php
                                    $progress = $documentRequest->progressPercent();
                                    $isOverdue = $documentRequest->isActive()
                                        && $documentRequest->due_date
                                        && $documentRequest->due_date->toDateString() < now($office->timezone ?: 'UTC')->toDateString();
                                @endphp

                                <tr class="transition hover:bg-slate-50/70">
                                    <td class="px-5 py-3.5 sm:px-6">
                                        <p class="font-semibold text-slate-900">{{ $documentRequest->title }}</p>
                                        <p class="mt-0.5 text-xs text-slate-500">
                                            {{ __('app.requests.progress', ['done' => $documentRequest->doneRequiredCount(), 'total' => $documentRequest->requiredItemsCount()]) }}
                                        </p>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-slate-600">
                                        {{ $documentRequest->client?->name ?? '—' }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3.5">
                                        <x-badge :variant="$documentRequest->status->color()">{{ $documentRequest->status->label() }}</x-badge>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3.5 {{ $isOverdue ? 'font-medium text-rose-600' : 'text-slate-600' }}">
                                        @if ($documentRequest->due_date)
                                            {{ $documentRequest->due_date->locale($locale)->translatedFormat('j M Y') }}
                                            @if ($isOverdue)
                                                <span class="ms-1 text-xs">({{ __('app.requests.overdue') }})</span>
                                            @endif
                                        @else
                                            {{ __('app.requests.no_due_date') }}
                                        @endif
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <div class="w-32">
                                            <x-progress-bar
                                                :value="$progress"
                                                :color="$progress >= 100 ? 'green' : ($isOverdue ? 'red' : 'brand')"
                                            />
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
