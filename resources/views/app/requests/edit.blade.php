@php
    $localeOptions = [
        'ar' => __('app.common.arabic'),
        'en' => __('app.common.english'),
    ];
@endphp

<x-app-layout :title="__('app.requests.edit_details')">
    <div class="mx-auto max-w-3xl space-y-6">
        <a href="{{ route('app.requests.show', $documentRequest) }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-500 transition hover:text-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
            <x-icon name="arrow-left" class="size-4 rtl:rotate-180" />
            {{ $documentRequest->title }}
        </a>

        <x-page-header :title="__('app.requests.edit_details')" :subtitle="$documentRequest->title" />

        <form
            method="POST"
            action="{{ route('app.requests.update', $documentRequest) }}"
            class="space-y-6"
        >
            @csrf
            @method('PUT')

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6">
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <x-input
                            name="title"
                            :label="__('app.fields.title')"
                            :value="$documentRequest->title"
                            :placeholder="__('app.requests.title_placeholder')"
                            required
                        />
                    </div>

                    <div class="sm:col-span-2">
                        <x-textarea
                            name="message"
                            :label="__('app.fields.message')"
                            :value="$documentRequest->message"
                            :placeholder="__('app.requests.message_placeholder')"
                            :help="__('app.requests.message_help')"
                            rows="3"
                        />
                    </div>

                    <x-input
                        name="due_date"
                        type="date"
                        :label="__('app.fields.due_date')"
                        :value="$documentRequest->due_date?->toDateString()"
                        :help="__('app.requests.due_date_help')"
                    />

                    <x-select
                        name="locale"
                        :label="__('app.fields.request_language')"
                        :options="$localeOptions"
                        :selected="$documentRequest->locale"
                        :help="__('app.requests.locale_help')"
                        required
                    />
                </div>
            </section>

            <div class="flex flex-wrap items-center justify-end gap-3">
                <x-button :href="route('app.requests.show', $documentRequest)" variant="ghost">{{ __('app.common.cancel') }}</x-button>
                <x-button type="submit">{{ __('app.requests.save_details') }}</x-button>
            </div>
        </form>
    </div>
</x-app-layout>
