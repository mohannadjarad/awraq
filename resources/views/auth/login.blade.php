<x-guest-layout :title="__('app.auth.login_title')">
    <div class="mb-8">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">{{ __('app.auth.login_title') }}</h1>
        <p class="mt-2 text-sm leading-6 text-slate-500">{{ __('app.auth.login_subtitle') }}</p>
    </div>

    @if (session('status'))
        @php
            $statusMessage = session('status') === 'verification-link-sent'
                ? __('app.auth.verify_sent')
                : session('status');
        @endphp
        <div class="mb-6">
            <x-alert variant="success">{{ $statusMessage }}</x-alert>
        </div>
    @endif

    <form method="POST" action="{{ route('login.store') }}" class="space-y-5">
        @csrf

        <x-input
            name="email"
            type="email"
            :label="__('app.fields.email')"
            :value="old('email')"
            required
            autofocus
            autocomplete="username"
        />

        <x-input
            name="password"
            type="password"
            :label="__('app.fields.password')"
            required
            autocomplete="current-password"
        />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <x-checkbox name="remember" :label="__('app.fields.remember')" />

            <a href="{{ route('password.request') }}" class="text-sm font-semibold text-brand-700 transition hover:text-brand-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                {{ __('app.auth.forgot_title') }}
            </a>
        </div>

        <x-button type="submit" class="w-full">{{ __('app.nav.login') }}</x-button>
    </form>

    <p class="mt-8 text-center text-sm text-slate-500">
        {{ __('app.auth.no_account') }}
        <a href="{{ route('register') }}" class="font-semibold text-brand-700 transition hover:text-brand-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
            {{ __('app.nav.register') }}
        </a>
    </p>
</x-guest-layout>
