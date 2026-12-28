@use('Illuminate\Support\Number')
@use('Illuminate\Support\Facades\Route')

@php
    $statusOptionsWithAll = ['' => __('app.common.all')] + $statusOptions;
    $clientOptions = ['' => __('app.common.all')];

    foreach ($clients as $clientOption) {
        $clientOptions[$clientOption->id] = $clientOption->name;
    }

    $dueOptionsWithAll = ['' => __('app.requests.due_all')] + $dueOptions;
    $hasFilters = $filters['q'] !== '' || $filters['status'] !== '' || $filters['client'] !== '' || $filters['due'] !== '';
    $selectClass = 'block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-xs transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-brand-600';
@endphp

<x-app-layout :title="__('app.requests.title')">
    <div class="space-y-6">
        <x-page-header :title="__('app.requests.title')" :subtitle="__('app.requests.subtitle')">
            <x-button :href="route('app.requests.create')">
                <x-icon name="plus" class="size-4" />
                {{ __('app.requests.add') }}
            </x-button>
        </x-page-header>

        @if ($readOnly)
            @php $expiredPlan = (bool) auth()->user()?->office?->hasExpiredPlan(); @endphp
            <x-alert variant="error" :title="$expiredPlan ? __('app.billing.plan_ended_title') : __('app.billing.read_only_title')">{{ __('app.requests.read_only') }}</x-alert>
        @elseif ($limitReached)
            <x-alert variant="warning">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <span>{{ __('app.requests.limit_reached') }}</span>
                    @if (Route::has('app.billing.index'))
                        <x-button :href="route('app.billing.index')" size="sm" variant="secondary" class="shrink-0">
                            {{ __('app.billing.upgrade') }}
                        </x-button>
                    @endif
                </div>
            </x-alert>
        @endif

        <form
            method="GET"
            action="{{ route('app.requests.index') }}"
            class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs"
            role="search"
        >
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-[minmax(0,1.6fr)_repeat(3,minmax(0,1fr))_auto]">
                <div class="relative">
                    <label for="request-search" class="sr-only">{{ __('app.common.search') }}</label>
                    <input
                        id="request-search"
                        name="q"
                        type="search"
                        value="{{ $filters['q'] }}"
                        placeholder="{{ __('app.requests.search_placeholder') }}"
                        class="block w-full rounded-xl border border-slate-300 bg-white py-2.5 pe-3.5 ps-10 text-sm text-slate-900 shadow-xs transition placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600"
                    >
                    <x-icon name="search" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                </div>

                <div>
                    <label for="filter-status" class="sr-only">{{ __('app.requests.filter_status') }}</label>
                    <select id="filter-status" name="status" class="{{ $selectClass }}">
                        @foreach ($statusOptionsWithAll as $value => $label)
                            <option value="{{ $value }}" @selected($filters['status'] === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="filter-client" class="sr-only">{{ __('app.requests.filter_client') }}</label>
                    <select id="filter-client" name="client" class="{{ $selectClass }}">
                        @foreach ($clientOptions as $value => $label)
                            <option value="{{ $value }}" @selected($filters['client'] === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="filter-due" class="sr-only">{{ __('app.requests.filter_due') }}</label>
                    <select id="filter-due" name="due" class="{{ $selectClass }}">
                        @foreach ($dueOptionsWithAll as $value => $label)
                            <option value="{{ $value }}" @selected($filters['due'] === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-center gap-2">
                    <x-button type="submit" variant="secondary">{{ __('app.common.filter') }}</x-button>
                    @if ($hasFilters)
                        <x-button :href="route('app.requests.index')" variant="ghost">{{ __('app.common.reset') }}</x-button>
                    @endif
                </div>
            </div>
        </form>

        @if ($requests->isEmpty())
            <x-empty-state icon="document" :title="__('app.requests.empty_title')" :body="__('app.requests.empty_body')">
                @if ($hasFilters)
                    <x-button :href="route('app.requests.index')" variant="secondary">{{ __('app.requests.clear_filters') }}</x-button>
                @else
                    <x-button :href="route('app.requests.create')">
                        <x-icon name="plus" class="size-4" />
                        {{ __('app.requests.add') }}
                    </x-button>
                @endif
            </x-empty-state>
        @else
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead>
                            <tr class="bg-slate-50/60 text-xs font-semibold text-slate-500">
                                <th scope="col" class="px-5 py-3 text-start font-semibold">{{ __('app.common.request') }}</th>
                                <th scope="col" class="px-5 py-3 text-start font-semibold">{{ __('app.common.status') }}</th>
                                <th scope="col" class="px-5 py-3 text-start font-semibold">{{ __('app.requests.filter_due') }}</th>
                                <th scope="col" class="px-5 py-3 text-start font-semibold">{{ __('app.common.progress') }}</th>
                                <th scope="col" class="px-5 py-3 text-end font-semibold">{{ __('app.common.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($requests as $documentRequest)
                                @php
                                    $progress = $documentRequest->progressPercent();
                                    $due = $documentRequest->due_date?->copy()->startOfDay();
                                    $isOverdue = $documentRequest->isActive() && $due && $due->lt($today);
                                    $isDueToday = $documentRequest->isActive() && $due && $due->equalTo($today);
                                    $daysUntilDue = $documentRequest->isActive() && $due && $due->gt($today)
                                        ? (int) $today->diffInDays($due)
                                        : null;
                                @endphp

                                <tr class="align-top transition hover:bg-slate-50/70">
                                    <td class="px-5 py-4">
                                        <a
                                            href="{{ route('app.requests.show', $documentRequest) }}"
                                            class="font-semibold text-slate-900 transition hover:text-brand-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                                        >
                                            {{ $documentRequest->title }}
                                        </a>
                                        <p class="mt-0.5 text-xs text-slate-500">{{ $documentRequest->client?->name }}</p>
                                    </td>

                                    <td class="whitespace-nowrap px-5 py-4">
                                        <x-badge :variant="$documentRequest->status->color()">{{ $documentRequest->status->label() }}</x-badge>
                                    </td>

                                    <td class="whitespace-nowrap px-5 py-4">
                                        @if ($documentRequest->due_date)
                                            <span class="{{ $isOverdue ? 'font-medium text-rose-600' : 'text-slate-600' }}">
                                                {{ $documentRequest->due_date->locale($locale)->translatedFormat('j M Y') }}
                                            </span>
                                            @if ($isOverdue)
                                                <span class="mt-0.5 block text-xs font-medium text-rose-600">{{ __('app.requests.overdue') }}</span>
                                            @elseif ($isDueToday)
                                                <span class="mt-0.5 block text-xs font-medium text-amber-600">{{ __('app.requests.due_today') }}</span>
                                            @elseif ($daysUntilDue !== null && $daysUntilDue <= 7)
                                                <span class="mt-0.5 block text-xs font-medium text-amber-600">{{ __('app.requests.due_in', ['days' => Number::format($daysUntilDue, locale: $locale)]) }}</span>
                                            @endif
                                        @else
                                            <span class="text-xs text-slate-400">{{ __('app.requests.no_due_date') }}</span>
                                        @endif
                                    </td>

                                    <td class="px-5 py-4">
                                        <div class="w-40">
                                            <x-progress-bar :value="$progress" :color="$progress >= 100 ? 'green' : ($isOverdue ? 'red' : 'brand')" />
                                            <p class="mt-1.5 text-xs text-slate-500">
                                                {{ __('app.requests.progress', ['done' => Number::format($documentRequest->doneRequiredCount(), locale: $locale), 'total' => Number::format($documentRequest->requiredItemsCount(), locale: $locale)]) }}
                                            </p>
                                        </div>
                                    </td>

                                    <td class="whitespace-nowrap px-5 py-4">
                                        <div class="flex items-center justify-end gap-1">
                                            <a
                                                href="{{ route('app.requests.show', $documentRequest) }}"
                                                title="{{ __('app.common.view') }}"
                                                aria-label="{{ __('app.common.view') }}: {{ $documentRequest->title }}"
                                                class="inline-flex size-9 items-center justify-center rounded-xl text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                                            >
                                                <x-icon name="eye" class="size-4" />
                                            </a>

                                            @if ($documentRequest->isEditable())
                                                <a
                                                    href="{{ route('app.requests.edit', $documentRequest) }}"
                                                    title="{{ __('app.common.edit') }}"
                                                    aria-label="{{ __('app.common.edit') }}: {{ $documentRequest->title }}"
                                                    class="inline-flex size-9 items-center justify-center rounded-xl text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                                                >
                                                    <x-icon name="pencil" class="size-4" />
                                                </a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($requests->hasPages())
                    <div class="border-t border-slate-100 px-5 py-4">
                        {{ $requests->links() }}
                    </div>
                @endif
            </section>
        @endif
    </div>
</x-app-layout>
