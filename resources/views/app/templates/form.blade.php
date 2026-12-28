@php
    $isEdit = $template->exists;
    $pageTitle = $isEdit ? __('app.templates.edit_title') : __('app.templates.create_title');
    $cancelUrl = $isEdit ? route('app.templates.show', $template) : route('app.templates.index');
    $currentMarket = old('market', $template->market?->value ?? 'general');
    $currentCategory = old('category', $template->category ?? 'general');
@endphp

<x-app-layout :title="$pageTitle">
    <div class="mx-auto max-w-3xl space-y-6">
        <a href="{{ $cancelUrl }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-500 transition hover:text-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
            <x-icon name="arrow-left" class="size-4 rtl:rotate-180" />
            {{ __('app.templates.title') }}
        </a>

        <x-page-header :title="$pageTitle" :subtitle="__('app.templates.subtitle')" />

        <form
            method="POST"
            action="{{ $isEdit ? route('app.templates.update', $template) : route('app.templates.store') }}"
            class="space-y-6"
        >
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-input
                        name="name_ar"
                        :label="__('app.fields.name_ar')"
                        :value="$template->name_ar"
                        :placeholder="__('app.templates.name_ar_placeholder')"
                        dir="rtl"
                        required
                    />

                    <x-input
                        name="name_en"
                        :label="__('app.fields.name_en')"
                        :value="$template->name_en"
                        :placeholder="__('app.templates.name_en_placeholder')"
                        dir="ltr"
                    />

                    <div class="sm:col-span-2">
                        <x-textarea
                            name="description_ar"
                            :label="__('app.fields.description_ar')"
                            :value="$template->description_ar"
                            dir="rtl"
                            rows="3"
                        />
                    </div>

                    <div class="sm:col-span-2">
                        <x-textarea
                            name="description_en"
                            :label="__('app.fields.description_en')"
                            :value="$template->description_en"
                            dir="ltr"
                            rows="3"
                        />
                    </div>

                    <x-select
                        name="market"
                        :label="__('app.fields.market')"
                        :options="$markets"
                        :selected="$currentMarket"
                        :help="__('app.templates.market_help')"
                        required
                    />

                    <x-select
                        name="category"
                        :label="__('app.fields.category')"
                        :options="$categories"
                        :selected="$currentCategory"
                        required
                    />
                </div>
            </section>

            <div class="flex flex-wrap items-center justify-end gap-3">
                <x-button :href="$cancelUrl" variant="ghost">{{ __('app.common.cancel') }}</x-button>
                <x-button type="submit">{{ $isEdit ? __('app.common.save_changes') : __('app.common.create') }}</x-button>
            </div>
        </form>
    </div>
</x-app-layout>
