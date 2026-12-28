@use('Illuminate\Support\Facades\Route')

@php
    $clientOptions = [];

    foreach ($clients as $clientOption) {
        $clientOptions[$clientOption->id] = $clientOption->name
            . ($clientOption->company ? ' — '.$clientOption->company : '');
    }

    $localeOptions = [
        'ar' => __('app.common.arabic'),
        'en' => __('app.common.english'),
    ];
@endphp

<x-app-layout :title="__('app.requests.create_title')">
    <div class="mx-auto max-w-4xl space-y-6">
        <a href="{{ route('app.requests.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-500 transition hover:text-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
            <x-icon name="arrow-left" class="size-4 rtl:rotate-180" />
            {{ __('app.requests.title') }}
        </a>

        <x-page-header :title="__('app.requests.create_title')" :subtitle="__('app.requests.create_subtitle')" />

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

        @if ($clients->isEmpty())
            <x-empty-state icon="users" :title="__('app.requests.no_clients')">
                @if (Route::has('app.clients.create'))
                    <x-button :href="route('app.clients.create')">
                        <x-icon name="plus" class="size-4" />
                        {{ __('app.clients.add') }}
                    </x-button>
                @endif
            </x-empty-state>
        @else
            <form
                method="POST"
                action="{{ route('app.requests.store') }}"
                class="space-y-6"
                x-data="{ template: {{ Js::from($selectedTemplateId) }}, previews: {{ Js::from($templatePreview) }} }"
            >
                @csrf

                @if ($errors->has('request'))
                    <x-alert variant="error">{{ $errors->first('request') }}</x-alert>
                @endif

                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-select
                            name="client_id"
                            :label="__('app.fields.client')"
                            :options="$clientOptions"
                            :selected="$selectedClientId"
                            :placeholder="__('app.requests.choose_client')"
                            required
                        />

                        <div class="space-y-1.5">
                            <label for="template_id" class="block text-sm font-medium text-slate-700">{{ __('app.requests.choose_template') }}</label>
                            <select
                                id="template_id"
                                name="template_id"
                                x-model="template"
                                class="block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-xs transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-brand-600 @error('template_id') border-rose-400 @enderror"
                            >
                                <option value="">{{ __('app.requests.from_scratch') }}</option>
                                @foreach ($templateOptions as $value => $label)
                                    <option value="{{ $value }}" @selected($selectedTemplateId === (string) $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <p class="text-xs leading-5 text-slate-500">{{ __('app.requests.from_template_help') }}</p>
                            @error('template_id')
                                <p class="text-sm text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="sm:col-span-2 rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                            <div x-show="template && previews[template]" x-cloak>
                                <p class="text-sm font-semibold text-slate-900">{{ __('app.requests.items_preview') }}</p>
                                <ul class="mt-3 space-y-2">
                                    <template x-for="(item, index) in (previews[template]?.items ?? [])" :key="template + '-' + index">
                                        <li class="flex items-start gap-2.5 text-sm">
                                            <span class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full bg-white text-xs font-bold text-slate-600 ring-1 ring-slate-200" x-text="index + 1"></span>
                                            <div class="min-w-0">
                                                <p class="font-medium text-slate-800" x-text="item.title"></p>
                                                <p class="mt-0.5 text-xs text-slate-500">
                                                    <span x-text="item.type"></span>
                                                    <span aria-hidden="true">·</span>
                                                    <span x-text="item.required ? @js(__('app.requests.required')) : @js(__('app.requests.optional'))"></span>
                                                </p>
                                            </div>
                                        </li>
                                    </template>
                                </ul>
                                <p x-show="(previews[template]?.items?.length ?? 0) === 0" class="mt-2 text-sm text-slate-500">
                                    {{ __('app.requests.items_preview_empty') }}
                                </p>
                            </div>

                            <p x-show="!template || !previews[template]" class="text-sm leading-6 text-slate-600">
                                {{ __('app.requests.from_scratch_help') }}
                            </p>
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <x-input
                                name="title"
                                :label="__('app.fields.title')"
                                :value="$defaultTitle"
                                :placeholder="__('app.requests.title_placeholder')"
                                required
                            />
                        </div>

                        <div class="sm:col-span-2">
                            <x-textarea
                                name="message"
                                :label="__('app.fields.message')"
                                :placeholder="__('app.requests.message_placeholder')"
                                :help="__('app.requests.message_help')"
                                rows="3"
                            />
                        </div>

                        <x-input
                            name="due_date"
                            type="date"
                            :label="__('app.fields.due_date')"
                            :value="old('due_date', '')"
                            :min="$today"
                            :help="__('app.requests.due_date_help')"
                        />

                        <x-select
                            name="locale"
                            :label="__('app.fields.request_language')"
                            :options="$localeOptions"
                            :selected="$defaultLocale"
                            :help="__('app.requests.locale_help')"
                            required
                        />
                    </div>

                    @if (! $readOnly)
                        <div class="mt-6 border-t border-slate-100 pt-5">
                            <x-checkbox
                                name="send_now"
                                :label="__('app.fields.send_now')"
                                :help="$limitReached ? __('app.requests.limit_reached') : __('app.requests.send_now_help')"
                                :disabled="$limitReached"
                            />
                        </div>
                    @endif
                </section>

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <x-button :href="route('app.requests.index')" variant="ghost">{{ __('app.common.cancel') }}</x-button>
                    <x-button type="submit" :disabled="$readOnly">{{ __('app.common.create') }}</x-button>
                </div>
            </form>
        @endif
    </div>
</x-app-layout>
