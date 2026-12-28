@props(['href' => null, 'compact' => false, 'variant' => 'default', 'responsive' => false])

@php
    $href = $href ?? url('/');
    $onDark = $variant === 'light';
@endphp

<a href="{{ $href }}" {{ $attributes->merge(['class' => 'inline-flex items-center gap-2.5 rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 '.($onDark ? 'focus-visible:outline-white' : 'focus-visible:outline-brand-600')]) }}>
    <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-xl {{ $onDark ? 'bg-white/10 text-white ring-1 ring-white/15' : 'bg-brand-700 text-white shadow-sm shadow-brand-950/20' }}">
        <svg viewBox="0 0 24 24" fill="none" class="size-6" aria-hidden="true">
            <path d="M8.5 4.75h5.6l3.9 3.8v9.2a1.5 1.5 0 0 1-1.5 1.5h-8a1.5 1.5 0 0 1-1.5-1.5V6.25a1.5 1.5 0 0 1 1.5-1.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" />
            <path d="M14 4.75v4h4" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" />
            <path d="m9.6 14.1 1.65 1.65 3.15-3.35" stroke="#fcd34d" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
    </span>
    @unless ($compact)
        <span class="{{ $responsive ? 'hidden sm:flex' : 'flex' }} flex-col leading-none">
            <span class="text-xl font-bold tracking-tight">{{ __('app.brand') }}</span>
        </span>
    @endunless
</a>
