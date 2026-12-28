@use('Illuminate\Support\Facades\Route')
@use('Illuminate\Support\Number')

@php
    $locale = app()->getLocale();
    $whatsapp = $client->whatsappNumber();
    $clientLocale = $client->locale ?? app()->getLocale();
@endphp

<x-app-layout :title="$client->name">
    <div class="mx-auto max-w-5xl space-y-6">
        <a href="{{ route('app.clients.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-500 transition hover:text-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
            <x-icon name="arrow-left" class="size-4 rtl:rotate-180" />
            {{ __('app.clients.title') }}
        </a>

        <x-page-header :title="$client->name" :subtitle="$client->company">
            @if (Route::has('app.requests.create'))
                <x-button :href="route('app.requests.create', ['client' => $client->id])">
                    <x-icon name="plus" class="size-4" />
                    {{ __('app.dashboard.create_request') }}
                </x-button>
            @endif

            <x-button :href="route('app.clients.edit', $client)" variant="secondary">
                <x-icon name="pencil" class="size-4" />
                {{ __('app.common.edit') }}
            </x-button>

            <form
                method="POST"
                action="{{ route('app.clients.destroy', $client) }}"
                onsubmit="return confirm({{ Js::from(__('app.clients.delete_confirm')) }})"
            >
                @csrf
                @method('DELETE')
                <x-button type="submit" variant="danger">
                    <x-icon name="trash" class="size-4" />
                    {{ __('app.common.delete') }}
                </x-button>
            </form>
        </x-page-header>

        <div class="grid gap-6 lg:grid-cols-5">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6 lg:col-span-2">
                <h2 class="text-base font-semibold text-slate-900">{{ __('app.clients.contact_info') }}</h2>

                <dl class="mt-4 space-y-4 text-sm">
                    <div class="flex items-start gap-3">
                        <x-icon name="mail" class="mt-0.5 size-4 shrink-0 text-slate-400" />
                        <div class="min-w-0">
                            <dt class="text-xs text-slate-500">{{ __('app.fields.email') }}</dt>
                            <dd class="mt-0.5 font-medium text-slate-800">
                                @if ($client->email)
                                    <a href="mailto:{{ $client->email }}" dir="ltr" class="break-all hover:text-brand-700">{{ $client->email }}</a>
                                @else
                                    <span class="font-normal text-slate-400">{{ __('app.common.not_provided') }}</span>
                                @endif
                            </dd>
                        </div>
                    </div>

                    <div class="flex items-start gap-3">
                        <x-icon name="phone" class="mt-0.5 size-4 shrink-0 text-slate-400" />
                        <div class="min-w-0">
                            <dt class="text-xs text-slate-500">{{ __('app.fields.phone') }}</dt>
                            <dd class="mt-0.5 font-medium text-slate-800">
                                @if ($client->phone)
                                    <span dir="ltr">{{ $client->phone }}</span>

                                    @if ($whatsapp)
                                        <a
                                            href="https://wa.me/{{ $whatsapp }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-200 transition hover:bg-emerald-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600"
                                        >
                                            <x-icon name="chat" class="size-3.5" />
                                            {{ __('app.clients.whatsapp') }}
                                        </a>
                                    @endif
                                @else
                                    <span class="font-normal text-slate-400">{{ __('app.common.not_provided') }}</span>
                                @endif
                            </dd>
                        </div>
                    </div>

                    <div class="flex items-start gap-3">
                        <x-icon name="globe" class="mt-0.5 size-4 shrink-0 text-slate-400" />
                        <div class="min-w-0">
                            <dt class="text-xs text-slate-500">{{ __('app.fields.locale') }}</dt>
                            <dd class="mt-0.5 font-medium text-slate-800">
                                {{ $clientLocale === 'en' ? __('app.common.english') : __('app.common.arabic') }}
                            </dd>
                        </div>
                    </div>
                </dl>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6 lg:col-span-3">
                <h2 class="text-base font-semibold text-slate-900">{{ __('app.fields.notes') }}</h2>

                @if ($client->notes)
                    <p class="mt-4 whitespace-pre-line text-sm leading-6 text-slate-600">{{ $client->notes }}</p>
                @else
                    <p class="mt-4 text-sm text-slate-400">{{ __('app.common.not_provided') }}</p>
                @endif
            </section>
        </div>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs">
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6">
                <h2 class="text-base font-semibold text-slate-900">{{ __('app.clients.requests_heading') }}</h2>
                <x-badge>{{ Number::format($client->requests_count, locale: $locale) }}</x-badge>
            </div>

            @if ($requests->isEmpty())
                <div class="p-5 sm:p-6">
                    <x-empty-state
                        :title="__('app.clients.no_requests_title')"
                        :body="__('app.clients.no_requests_body')"
                        icon="document"
                    />
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead>
                            <tr class="bg-slate-50/60 text-xs font-semibold text-slate-500">
                                <th scope="col" class="px-5 py-3 text-start font-semibold sm:px-6">{{ __('app.common.request') }}</th>
                                <th scope="col" class="px-5 py-3 text-start font-semibold">{{ __('app.common.status') }}</th>
                                <th scope="col" class="px-5 py-3 text-start font-semibold">{{ __('app.fields.due_date') }}</th>
                                <th scope="col" class="px-5 py-3 text-start font-semibold">{{ __('app.common.progress') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($requests as $documentRequest)
                                @php $progress = $documentRequest->progressPercent(); @endphp

                                <tr class="transition hover:bg-slate-50/70">
                                    <td class="px-5 py-3.5 sm:px-6">
                                        <p class="font-semibold text-slate-900">{{ $documentRequest->title }}</p>
                                        <p class="mt-0.5 text-xs text-slate-500">
                                            {{ __('app.requests.progress', ['done' => $documentRequest->doneRequiredCount(), 'total' => $documentRequest->requiredItemsCount()]) }}
                                        </p>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3.5">
                                        <x-badge :variant="$documentRequest->status->color()">{{ $documentRequest->status->label() }}</x-badge>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-slate-600">
                                        @if ($documentRequest->due_date)
                                            {{ $documentRequest->due_date->locale($locale)->translatedFormat('j M Y') }}
                                        @else
                                            {{ __('app.requests.no_due_date') }}
                                        @endif
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <div class="w-32">
                                            <x-progress-bar :value="$progress" :color="$progress >= 100 ? 'green' : 'brand'" />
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
