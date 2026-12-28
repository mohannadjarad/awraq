<x-guest-layout :title="__('app.auth.verify_title')">
    <div class="mb-8">
        <span class="flex size-12 items-center justify-center rounded-2xl bg-brand-50 text-brand-700 ring-1 ring-inset ring-brand-100">
            <x-icon name="mail" class="size-6" />
        </span>
        <h1 class="mt-5 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">{{ __('app.auth.verify_title') }}</h1>
        <p class="mt-2 text-sm leading-6 text-slate-500">{{ __('app.auth.verify_notice') }}</p>
        <p class="mt-2 text-sm font-semibold text-slate-800">{{ auth()->user()?->email }}</p>
    </div>

    @if (session('status') === 'verification-link-sent')
        <div class="mb-6">
            <x-alert variant="success">{{ __('app.auth.verify_sent') }}</x-alert>
        </div>
    @endif

    <div class="space-y-3">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <x-button type="submit" class="w-full">{{ __('app.auth.resend') }}</x-button>
        </form>

        <x-button :href="route('app.dashboard')" variant="secondary" class="w-full">{{ __('app.auth.continue') }}</x-button>
    </div>

    <form method="POST" action="{{ route('logout') }}" class="mt-8 text-center">
        @csrf
        <button type="submit" class="text-sm font-medium text-slate-500 transition hover:text-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
            {{ __('app.nav.logout') }}
        </button>
    </form>
</x-guest-layout>
