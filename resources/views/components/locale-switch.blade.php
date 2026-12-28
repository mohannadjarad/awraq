@props(['variant' => 'on-light', 'redirect' => null])

@php
    $current = app()->getLocale();
    $target = $redirect ?? request()->path();
    $onDark = $variant === 'on-dark';

    $container = $onDark ? 'bg-white/10 ring-1 ring-white/15' : 'bg-slate-100 ring-1 ring-slate-200';
    $active = $onDark ? 'bg-white text-brand-900 shadow-sm' : 'bg-white text-brand-800 shadow-sm';
    $inactive = $onDark ? 'text-white/70 hover:text-white' : 'text-slate-500 hover:text-slate-800';
    $focus = $onDark ? 'focus-visible:outline-white' : 'focus-visible:outline-brand-600';
@endphp

<div {{ $attributes->class(['inline-flex items-center rounded-full p-1 text-sm font-semibold', $container]) }} role="group" aria-label="{{ __('app.common.language') }}">
    <a
        href="{{ route('locale.switch', ['locale' => 'ar', 'redirect' => $target]) }}"
        hreflang="ar"
        lang="ar"
        @if ($current === 'ar') aria-current="true" @endif
        class="rounded-full px-2.5 py-1.5 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 sm:px-3 {{ $focus }} {{ $current === 'ar' ? $active : $inactive }}"
    >{{ __('app.common.arabic') }}</a>

    <a
        href="{{ route('locale.switch', ['locale' => 'en', 'redirect' => $target]) }}"
        hreflang="en"
        lang="en"
        @if ($current === 'en') aria-current="true" @endif
        class="rounded-full px-2.5 py-1.5 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 sm:px-3 {{ $focus }} {{ $current === 'en' ? $active : $inactive }}"
    >{{ __('app.common.english') }}</a>
</div>
