<x-guest-layout :title="__('app.auth.register_title')">
    <div class="mb-8">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">{{ __('app.auth.register_title') }}</h1>
        <p class="mt-2 text-sm leading-6 text-slate-500">{{ __('app.auth.register_subtitle') }}</p>
    </div>

    <form method="POST" action="{{ route('register.store') }}" class="space-y-5">
        @csrf

        <x-input
            name="office_name"
            :label="__('app.fields.office_name')"
            :value="old('office_name')"
            :help="__('app.auth.no_office_hint')"
            required
            autofocus
            autocomplete="organization"
        />

        <x-input
            name="name"
            :label="__('app.fields.full_name')"
            :value="old('name')"
            required
            autocomplete="name"
        />

        <x-input
            name="email"
            type="email"
            :label="__('app.fields.email')"
            :value="old('email')"
            required
            autocomplete="email"
        />

        <div class="grid gap-5 sm:grid-cols-2">
            <x-select
                name="country"
                :label="__('app.fields.country')"
                :options="[
                    'sa' => __('app.countries.sa'),
                    'eg' => __('app.countries.eg'),
                    'other' => __('app.countries.other'),
                ]"
                :selected="old('country', 'sa')"
                required
            />

            <x-select
                name="locale"
                :label="__('app.fields.locale')"
                :options="[
                    'ar' => __('app.common.arabic'),
                    'en' => __('app.common.english'),
                ]"
                :selected="old('locale', app()->getLocale())"
                required
            />
        </div>

        <x-input
            name="password"
            type="password"
            :label="__('app.fields.password')"
            required
            autocomplete="new-password"
        />

        <x-input
            name="password_confirmation"
            type="password"
            :label="__('app.fields.password_confirmation')"
            required
            autocomplete="new-password"
        />

        <p class="rounded-xl bg-brand-50 px-3.5 py-2.5 text-xs leading-5 text-brand-900 ring-1 ring-inset ring-brand-100">
            {{ __('app.auth.trial_note') }}
        </p>

        <x-button type="submit" class="w-full">{{ __('app.nav.register') }}</x-button>
    </form>

    <p class="mt-8 text-center text-sm text-slate-500">
        {{ __('app.auth.have_account') }}
        <a href="{{ route('login') }}" class="font-semibold text-brand-700 transition hover:text-brand-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
            {{ __('app.nav.login') }}
        </a>
    </p>
</x-guest-layout>
