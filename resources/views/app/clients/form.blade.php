@php
    $isEdit = $client->exists;
    $cancelUrl = $isEdit ? route('app.clients.show', $client) : route('app.clients.index');
    $pageTitle = $isEdit ? __('app.clients.edit_title') : __('app.clients.create_title');
@endphp

<x-app-layout :title="$pageTitle">
    <div class="mx-auto max-w-3xl space-y-6">
        <a href="{{ route('app.clients.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-500 transition hover:text-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
            <x-icon name="arrow-left" class="size-4 rtl:rotate-180" />
            {{ __('app.clients.title') }}
        </a>

        <x-page-header :title="$pageTitle" :subtitle="__('app.clients.subtitle')" />

        <form
            method="POST"
            action="{{ $isEdit ? route('app.clients.update', $client) : route('app.clients.store') }}"
            class="space-y-6"
        >
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6">
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <x-input
                            name="name"
                            :label="__('app.fields.name')"
                            :value="$client->name"
                            required
                            autocomplete="name"
                        />
                    </div>

                    <div class="sm:col-span-2">
                        <x-input
                            name="company"
                            :label="__('app.fields.company')"
                            :value="$client->company"
                            autocomplete="organization"
                        />
                    </div>

                    <x-input
                        name="email"
                        type="email"
                        :label="__('app.fields.email')"
                        :value="$client->email"
                        :help="__('app.clients.contact_required')"
                        autocomplete="email"
                        dir="ltr"
                    />

                    <x-input
                        name="phone"
                        type="tel"
                        :label="__('app.fields.phone')"
                        :value="$client->phone"
                        autocomplete="tel"
                        dir="ltr"
                    />

                    <div class="sm:col-span-2">
                        <x-select
                            name="locale"
                            :label="__('app.fields.locale')"
                            :options="[
                                'ar' => __('app.common.arabic'),
                                'en' => __('app.common.english'),
                            ]"
                            :selected="$client->locale ?? app()->getLocale()"
                            :help="__('app.clients.locale_hint')"
                            required
                        />
                    </div>

                    <div class="sm:col-span-2">
                        <x-textarea
                            name="notes"
                            :label="__('app.fields.notes')"
                            :value="$client->notes"
                            rows="3"
                        />
                    </div>
                </div>
            </section>

            <div class="flex flex-wrap items-center justify-end gap-3">
                <x-button :href="$cancelUrl" variant="ghost">{{ __('app.common.cancel') }}</x-button>
                <x-button type="submit">{{ $isEdit ? __('app.common.save_changes') : __('app.common.create') }}</x-button>
            </div>
        </form>
    </div>
</x-app-layout>
