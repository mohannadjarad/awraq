@use('Illuminate\Support\Number')

@php
    $locale = app()->getLocale();
@endphp

<x-app-layout :title="__('app.clients.title')">
    <div class="space-y-6">
        <x-page-header :title="__('app.clients.title')" :subtitle="__('app.clients.subtitle')">
            <x-button :href="route('app.clients.create')">
                <x-icon name="plus" class="size-4" />
                {{ __('app.clients.add') }}
            </x-button>
        </x-page-header>

        <form method="GET" action="{{ route('app.clients.index') }}" class="flex flex-col gap-2 sm:flex-row" role="search">
            <div class="relative flex-1">
                <label for="client-search" class="sr-only">{{ __('app.common.search') }}</label>
                <input
                    id="client-search"
                    name="q"
                    type="search"
                    value="{{ $search }}"
                    placeholder="{{ __('app.clients.search_placeholder') }}"
                    class="block w-full rounded-xl border border-slate-300 bg-white py-2.5 pe-3.5 ps-10 text-sm text-slate-900 shadow-xs transition placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600"
                >
                <x-icon name="search" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
            </div>
            <div class="flex items-center gap-2">
                <x-button type="submit" variant="secondary">{{ __('app.common.search') }}</x-button>
                @if ($search !== '')
                    <x-button :href="route('app.clients.index')" variant="ghost">{{ __('app.common.reset') }}</x-button>
                @endif
            </div>
        </form>

        @if ($clients->isEmpty())
            @if ($search !== '')
                <x-empty-state icon="users" :title="__('app.common.no_results')">
                    <x-button :href="route('app.clients.index')" variant="secondary">{{ __('app.common.reset') }}</x-button>
                </x-empty-state>
            @else
                <x-empty-state icon="users" :title="__('app.clients.empty_title')" :body="__('app.clients.empty_body')">
                    <x-button :href="route('app.clients.create')">
                        <x-icon name="plus" class="size-4" />
                        {{ __('app.clients.add') }}
                    </x-button>
                </x-empty-state>
            @endif
        @else
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead>
                            <tr class="bg-slate-50/60 text-xs font-semibold text-slate-500">
                                <th scope="col" class="px-5 py-3 text-start font-semibold">{{ __('app.common.client') }}</th>
                                <th scope="col" class="px-5 py-3 text-start font-semibold">{{ __('app.clients.contact_info') }}</th>
                                <th scope="col" class="px-5 py-3 text-start font-semibold">{{ __('app.clients.requests_count') }}</th>
                                <th scope="col" class="px-5 py-3 text-end font-semibold">{{ __('app.common.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($clients as $client)
                                @php
                                    $whatsapp = $client->whatsappNumber();
                                @endphp

                                <tr class="align-top transition hover:bg-slate-50/70">
                                    <td class="px-5 py-4">
                                        <div class="flex items-start gap-3">
                                            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-50 text-sm font-bold text-brand-800" aria-hidden="true">
                                                {{ mb_substr(trim((string) $client->name), 0, 1) }}
                                            </span>
                                            <div class="min-w-0">
                                                <a
                                                    href="{{ route('app.clients.show', $client) }}"
                                                    class="font-semibold text-slate-900 transition hover:text-brand-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                                                >
                                                    {{ $client->name }}
                                                </a>
                                                @if ($client->company)
                                                    <p class="mt-0.5 text-xs text-slate-500">{{ $client->company }}</p>
                                                @endif
                                            </div>
                                        </div>
                                    </td>

                                    <td class="px-5 py-4">
                                        @if ($client->email || $client->phone)
                                            <div class="space-y-1.5 text-xs text-slate-600">
                                                @if ($client->email)
                                                    <p class="flex items-center gap-1.5">
                                                        <x-icon name="mail" class="size-3.5 shrink-0 text-slate-400" />
                                                        <a href="mailto:{{ $client->email }}" dir="ltr" class="hover:text-brand-700">{{ $client->email }}</a>
                                                    </p>
                                                @endif

                                                @if ($client->phone)
                                                    <p class="flex flex-wrap items-center gap-1.5">
                                                        <x-icon name="phone" class="size-3.5 shrink-0 text-slate-400" />
                                                        <span dir="ltr">{{ $client->phone }}</span>

                                                        @if ($whatsapp)
                                                            <a
                                                                href="https://wa.me/{{ $whatsapp }}"
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                                title="{{ __('app.clients.whatsapp') }}"
                                                                class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-200 transition hover:bg-emerald-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600"
                                                            >
                                                                <x-icon name="chat" class="size-3" />
                                                                {{ __('app.clients.whatsapp') }}
                                                            </a>
                                                        @endif
                                                    </p>
                                                @endif
                                            </div>
                                        @else
                                            <span class="text-xs text-slate-400">{{ __('app.clients.no_contact') }}</span>
                                        @endif
                                    </td>

                                    <td class="whitespace-nowrap px-5 py-4">
                                        <div class="flex flex-col items-start gap-1">
                                            <span class="text-sm font-semibold text-slate-800">
                                                {{ Number::format($client->requests_count, locale: $locale) }}
                                            </span>

                                            @if ($client->open_requests_count > 0)
                                                <x-badge variant="amber">
                                                    {{ __('app.clients.open_requests_count') }}: {{ Number::format($client->open_requests_count, locale: $locale) }}
                                                </x-badge>
                                            @endif
                                        </div>
                                    </td>

                                    <td class="whitespace-nowrap px-5 py-4">
                                        <div class="flex items-center justify-end gap-1">
                                            <a
                                                href="{{ route('app.clients.show', $client) }}"
                                                title="{{ __('app.common.view') }}"
                                                aria-label="{{ __('app.common.view') }}: {{ $client->name }}"
                                                class="inline-flex size-9 items-center justify-center rounded-xl text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                                            >
                                                <x-icon name="eye" class="size-4" />
                                            </a>

                                            <a
                                                href="{{ route('app.clients.edit', $client) }}"
                                                title="{{ __('app.common.edit') }}"
                                                aria-label="{{ __('app.common.edit') }}: {{ $client->name }}"
                                                class="inline-flex size-9 items-center justify-center rounded-xl text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                                            >
                                                <x-icon name="pencil" class="size-4" />
                                            </a>

                                            <form
                                                method="POST"
                                                action="{{ route('app.clients.destroy', $client) }}"
                                                onsubmit="return confirm({{ Js::from(__('app.clients.delete_confirm')) }})"
                                            >
                                                @csrf
                                                @method('DELETE')
                                                <button
                                                    type="submit"
                                                    title="{{ __('app.common.delete') }}"
                                                    aria-label="{{ __('app.common.delete') }}: {{ $client->name }}"
                                                    class="inline-flex size-9 items-center justify-center rounded-xl text-slate-500 transition hover:bg-rose-50 hover:text-rose-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-600"
                                                >
                                                    <x-icon name="trash" class="size-4" />
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($clients->hasPages())
                    <div class="border-t border-slate-100 px-5 py-4">
                        {{ $clients->links() }}
                    </div>
                @endif
            </section>
        @endif
    </div>
</x-app-layout>
