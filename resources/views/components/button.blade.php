@props([
    'variant' => 'primary',
    'size' => 'md',
    'href' => null,
    'type' => 'submit',
])

@php
    $variants = [
        'primary' => 'bg-brand-700 text-white shadow-sm shadow-brand-950/10 hover:bg-brand-800 focus-visible:outline-brand-700',
        'secondary' => 'bg-white text-slate-700 ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus-visible:outline-brand-600',
        'ghost' => 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-brand-600',
        'danger' => 'bg-rose-600 text-white shadow-sm hover:bg-rose-500 focus-visible:outline-rose-600',
        'danger-ghost' => 'text-rose-600 hover:bg-rose-50 hover:text-rose-700 focus-visible:outline-rose-600',
        'subtle' => 'bg-brand-50 text-brand-800 hover:bg-brand-100 focus-visible:outline-brand-600',
        'white' => 'bg-white text-brand-800 shadow-sm hover:bg-brand-50 focus-visible:outline-white',
        'outline-white' => 'text-white ring-1 ring-inset ring-white/25 hover:bg-white/10 focus-visible:outline-white',
    ];

    $sizes = [
        'sm' => 'px-3.5 py-2 text-[13px] gap-1.5',
        'md' => 'px-4.5 py-2.5 text-sm gap-2',
        'lg' => 'px-6 py-3.5 text-base gap-2.5',
        'xl' => 'px-7 py-4 text-lg gap-3',
    ];

    $classes = implode(' ', [
        'inline-flex items-center justify-center rounded-xl font-semibold transition-colors duration-150',
        'focus-visible:outline-2 focus-visible:outline-offset-2',
        'disabled:cursor-not-allowed disabled:opacity-50',
        $variants[$variant] ?? $variants['primary'],
        $sizes[$size] ?? $sizes['md'],
    ]);
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        {{ $slot }}
    </button>
@endif
