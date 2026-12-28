@php
    $contactEmail = config('plans.contact_email', 'hello@awraq.app');
    $privacyEmail = preg_replace('/^[^@]+@/', 'privacy@', $contactEmail) ?: $contactEmail;

    $sections = [
        ['title' => 'privacy_s1_title', 'body' => 'privacy_s1_body'],
        ['title' => 'privacy_s2_title', 'body' => 'privacy_s2_body'],
        ['title' => 'privacy_s3_title', 'body' => 'privacy_s3_body'],
        ['title' => 'privacy_s4_title', 'body' => 'privacy_s4_body'],
        ['title' => 'privacy_s5_title', 'body' => 'privacy_s5_body'],
        ['title' => 'privacy_s6_title', 'body' => 'privacy_s6_body', 'email' => $privacyEmail],
    ];
@endphp

<x-public-layout :title="__('app.legal.privacy_title')" :description="__('app.legal.privacy_intro')">
    <section class="hero-surface border-b border-slate-200/70">
        <div class="mx-auto max-w-3xl px-4 pb-10 pt-12 sm:px-6 sm:pb-12 sm:pt-16 lg:px-8">
            <p class="text-sm font-semibold text-brand-700">{{ __('app.brand') }} · {{ __('app.footer.legal') }}</p>
            <h1 class="mt-2 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">{{ __('app.legal.privacy_title') }}</h1>
            <p class="mt-3 text-sm font-medium text-slate-500">{{ __('app.legal.privacy_updated') }}</p>
            <p class="mt-5 text-base leading-8 text-slate-600">{{ __('app.legal.privacy_intro') }}</p>
        </div>
    </section>

    <article class="mx-auto max-w-3xl px-4 py-12 sm:px-6 sm:py-16 lg:px-8">
        @foreach ($sections as $section)
            <section @if (! $loop->first) class="mt-8 border-t border-slate-200 pt-8" @endif>
                <h2 class="text-lg font-semibold text-slate-900">{{ __('app.legal.'.$section['title']) }}</h2>
                <p class="mt-3 text-sm leading-8 text-slate-600">{{ __('app.legal.'.$section['body'], ['email' => $section['email'] ?? $contactEmail]) }}</p>
                @isset($section['email'])
                    <p class="mt-4">
                        <a href="mailto:{{ $section['email'] }}" dir="ltr" class="inline-flex items-center gap-2 rounded-lg text-sm font-semibold text-brand-700 underline-offset-4 transition hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                            <x-icon name="mail" class="size-4" />
                            {{ $section['email'] }}
                        </a>
                    </p>
                @endisset
            </section>
        @endforeach

        <div class="mt-12 flex flex-wrap items-center gap-4 border-t border-slate-200 pt-6 text-sm">
            <a href="{{ route('legal.terms') }}" class="font-semibold text-brand-700 underline-offset-4 transition hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">{{ __('app.footer.terms') }}</a>
            <a href="{{ route('contact') }}" class="font-semibold text-brand-700 underline-offset-4 transition hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">{{ __('app.footer.contact_link') }}</a>
        </div>
    </article>
</x-public-layout>
