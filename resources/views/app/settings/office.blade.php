@php
    $currentColor = old('brand_color', $brandColor);
@endphp

<x-app-layout :title="__('app.settings.office_title')">
    <div class="mx-auto max-w-4xl space-y-6">
        <x-page-header :title="__('app.settings.office_title')" :subtitle="__('app.settings.office_subtitle')" />

        <x-settings-tabs />

        @unless ($isOwner)
            <x-alert variant="warning">{{ __('app.settings.owner_only') }}</x-alert>
        @endunless

        @if ($office->isReadOnly())
            <x-alert variant="error">{{ __('app.billing.read_only_action') }}</x-alert>
        @endif

        <form method="POST" action="{{ route('app.settings.office.update') }}" enctype="multipart/form-data" class="space-y-6">
            @csrf
            @method('PUT')

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6">
                <h2 class="text-base font-semibold text-slate-900">{{ __('app.settings.office') }}</h2>

                <div class="mt-5 grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <x-input
                            name="name"
                            :label="__('app.fields.office_name')"
                            :value="$office->name"
                            required
                            :disabled="! $isOwner"
                            autocomplete="organization"
                        />
                    </div>

                    <x-select
                        name="country"
                        :label="__('app.fields.country')"
                        :options="[
                            'sa' => __('app.countries.sa'),
                            'eg' => __('app.countries.eg'),
                            'other' => __('app.countries.other'),
                        ]"
                        :selected="$office->country"
                        :help="__('app.settings.country_change_help')"
                        :disabled="! $isOwner"
                        required
                    />

                    <x-select
                        name="default_locale"
                        :label="__('app.fields.language')"
                        :options="[
                            'ar' => __('app.common.arabic'),
                            'en' => __('app.common.english'),
                        ]"
                        :selected="$office->default_locale"
                        :disabled="! $isOwner"
                        required
                    />

                    <x-select
                        name="timezone"
                        :label="__('app.fields.timezone')"
                        :options="$timezones"
                        :selected="$office->timezone"
                        :help="__('app.settings.timezone_help')"
                        :disabled="! $isOwner"
                        required
                    />

                    <div class="space-y-1.5">
                        <label for="brand_color" class="block text-sm font-medium text-slate-700">
                            {{ __('app.fields.brand_color') }}
                        </label>

                        <div class="flex items-center gap-3">
                            <input
                                id="brand_color"
                                name="brand_color"
                                type="color"
                                value="{{ $currentColor }}"
                                @disabled(! $isOwner)
                                @class([
                                    'h-11 w-16 shrink-0 cursor-pointer rounded-xl border bg-white p-1 shadow-xs disabled:cursor-not-allowed disabled:opacity-60',
                                    'border-rose-400' => $errors->has('brand_color'),
                                    'border-slate-300' => ! $errors->has('brand_color'),
                                ])
                            >
                            <span class="font-mono text-sm uppercase text-slate-500">{{ $currentColor }}</span>
                        </div>

                        <p class="text-xs leading-5 text-slate-500">{{ __('app.settings.brand_color_help') }}</p>

                        @error('brand_color')
                            <p class="text-sm text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6">
                <h2 class="text-base font-semibold text-slate-900">{{ __('app.fields.logo') }}</h2>

                <div class="mt-5 flex flex-col gap-5 sm:flex-row sm:items-start">
                    <div class="flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-slate-200 bg-slate-50">
                        @if ($office->logoUrl())
                            <img src="{{ $office->logoUrl() }}" alt="{{ __('app.fields.logo') }}" class="size-full object-contain p-2">
                        @else
                            <x-icon name="building" class="size-8 text-slate-300" />
                        @endif
                    </div>

                    <div class="flex-1 space-y-4">
                        <div class="space-y-1.5">
                            <label for="logo" class="block text-sm font-medium text-slate-700">{{ __('app.fields.logo') }}</label>
                            <input
                                id="logo"
                                name="logo"
                                type="file"
                                accept="image/png,image/jpeg,image/webp"
                                @disabled(! $isOwner)
                                @class([
                                    'block w-full cursor-pointer rounded-xl border bg-white text-sm text-slate-600 file:me-4 file:border-0 file:bg-slate-50 file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-slate-700 hover:file:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-60',
                                    'border-rose-400' => $errors->has('logo'),
                                    'border-slate-300' => ! $errors->has('logo'),
                                ])
                            >
                            <p class="text-xs leading-5 text-slate-500">{{ __('app.settings.logo_help') }}</p>
                            @error('logo')
                                <p class="text-sm text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        @if ($office->logo_path)
                            <x-checkbox
                                name="remove_logo"
                                :label="__('app.fields.remove_logo')"
                                :disabled="! $isOwner"
                            />
                        @endif
                    </div>
                </div>
            </section>

            @if ($isOwner)
                <div class="flex items-center justify-end gap-3">
                    <x-button type="submit">{{ __('app.common.save_changes') }}</x-button>
                </div>
            @endif
        </form>
    </div>
</x-app-layout>
