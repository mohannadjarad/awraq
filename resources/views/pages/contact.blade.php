@php
    $contactEmail = config('plans.contact_email', 'hello@awraq.app');
    $privacyEmail = preg_replace('/^[^@]+@/', 'privacy@', $contactEmail) ?: $contactEmail;
@endphp

<x-public-layout :title="__('app.contact.title')" :description="__('app.contact.subtitle')">
    <section class="hero-surface border-b border-slate-200/70">
        <div class="mx-auto max-w-4xl px-4 pb-12 pt-14 text-center sm:px-6 sm:pb-16 sm:pt-20 lg:px-8">
            <p class="inline-flex items-center gap-2 rounded-full bg-white px-3.5 py-1.5 text-xs font-semibold text-brand-800 shadow-xs ring-1 ring-inset ring-brand-200">
                <span class="size-1.5 rounded-full bg-amber-400" aria-hidden="true"></span>
                {{ __('app.brand') }} · {{ __('app.footer.contact') }}
            </p>
            <h1 class="mt-6 text-3xl font-bold leading-snug tracking-tight text-slate-900 sm:text-4xl">{{ __('app.contact.title') }}</h1>
            <p class="mx-auto mt-5 max-w-2xl text-base leading-8 text-slate-600 sm:text-lg">{{ __('app.contact.subtitle') }}</p>
        </div>
    </section>

    <section class="bg-white py-16 sm:py-20" aria-label="{{ __('app.contact.title') }}">
        <div class="mx-auto grid max-w-5xl gap-6 px-4 sm:px-6 md:grid-cols-2 lg:px-8">
            <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs sm:p-7">
                <span class="flex size-11 items-center justify-center rounded-xl bg-brand-700 text-white shadow-sm shadow-brand-950/15">
                    <x-icon name="mail" class="size-5" />
                </span>
                <h2 class="mt-4 text-lg font-semibold text-slate-900">{{ __('app.contact.support_title') }}</h2>
                <p class="mt-2 text-sm leading-7 text-slate-600">{{ __('app.contact.support_body') }}</p>
                <p class="mt-4">
                    <a href="mailto:{{ $contactEmail }}" class="inline-flex max-w-full items-center gap-2 rounded-xl bg-brand-50 px-4 py-2.5 text-sm font-semibold text-brand-800 ring-1 ring-inset ring-brand-200 transition hover:bg-brand-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                        <span class="sr-only">{{ __('app.contact.email_label') }}:</span>
                        <span dir="ltr" class="break-all">{{ $contactEmail }}</span>
                    </a>
                </p>
            </article>

            <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs sm:p-7">
                <span class="flex size-11 items-center justify-center rounded-xl bg-brand-50 text-brand-700 ring-1 ring-slate-200">
                    <x-icon name="shield" class="size-5" />
                </span>
                <h2 class="mt-4 text-lg font-semibold text-slate-900">{{ __('app.contact.privacy_title') }}</h2>
                <p class="mt-2 text-sm leading-7 text-slate-600">{{ __('app.contact.privacy_body') }}</p>
                <p class="mt-4">
                    <a href="mailto:{{ $privacyEmail }}" class="inline-flex max-w-full items-center gap-2 rounded-xl bg-slate-50 px-4 py-2.5 text-sm font-semibold text-slate-800 ring-1 ring-inset ring-slate-200 transition hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                        <span class="sr-only">{{ __('app.contact.email_label') }}:</span>
                        <span dir="ltr" class="break-all">{{ $privacyEmail }}</span>
                    </a>
                </p>
                <p class="mt-4 text-sm leading-7 text-slate-600">
                    <a href="{{ route('legal.privacy') }}" class="font-semibold text-brand-700 underline-offset-4 transition hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">{{ __('app.contact.help_privacy') }}</a>
                </p>
            </article>

            <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs sm:p-7">
                <span class="flex size-11 items-center justify-center rounded-xl bg-brand-50 text-brand-700 ring-1 ring-slate-200">
                    <x-icon name="clock" class="size-5" />
                </span>
                <h2 class="mt-4 text-lg font-semibold text-slate-900">{{ __('app.contact.response_time_title') }}</h2>
                <p class="mt-2 text-sm leading-7 text-slate-600">{{ __('app.contact.response_time_body') }}</p>
            </article>

            <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs sm:p-7">
                <span class="flex size-11 items-center justify-center rounded-xl bg-brand-50 text-brand-700 ring-1 ring-slate-200">
                    <x-icon name="info" class="size-5" />
                </span>
                <h2 class="mt-4 text-lg font-semibold text-slate-900">{{ __('app.contact.help_title') }}</h2>
                <ul class="mt-4 space-y-3 text-sm">
                    <li>
                        <a href="{{ route('pricing') }}" class="inline-flex items-center gap-2 font-semibold text-brand-700 underline-offset-4 transition hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                            <x-icon name="arrow-left" class="size-4 ltr:rotate-180" />
                            {{ __('app.contact.help_pricing') }}
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('legal.privacy') }}" class="inline-flex items-center gap-2 font-semibold text-brand-700 underline-offset-4 transition hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                            <x-icon name="arrow-left" class="size-4 ltr:rotate-180" />
                            {{ __('app.contact.help_privacy') }}
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('legal.terms') }}" class="inline-flex items-center gap-2 font-semibold text-brand-700 underline-offset-4 transition hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                            <x-icon name="arrow-left" class="size-4 ltr:rotate-180" />
                            {{ __('app.contact.help_terms') }}
                        </a>
                    </li>
                </ul>
            </article>
        </div>
    </section>
</x-public-layout>
