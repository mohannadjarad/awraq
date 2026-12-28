<x-guest-layout :title="__('app.auth.forgot_title')">
    <div class="mb-8">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">{{ __('app.auth.forgot_title') }}</h1>
        <p class="mt-2 text-sm leading-6 text-slate-500">{{ __('app.auth.forgot_subtitle') }}</p>
    </div>

    @if (session('status'))
        <div class="mb-6">
            <x-alert variant="success">{{ session('status') }}</x-alert>
        </div>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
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

        <x-button type="submit" class="w-full">{{ __('app.auth.send_reset_link') }}</x-button>
    </form>

    <p class="mt-8 text-center text-sm">
        <a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 font-semibold text-brand-700 transition hover:text-brand-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
            <x-icon name="arrow-left" class="size-4 ltr:rotate-180" />
            {{ __('app.auth.back_to_login') }}
        </a>
    </p>
</x-guest-layout>
