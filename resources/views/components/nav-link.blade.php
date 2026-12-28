@props(['href' => null, 'active' => false, 'icon' => 'home'])

@php
    $base = 'group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition-colors';
@endphp

@if ($href)
    <a
        href="{{ $href }}"
        @if ($active) aria-current="page" @endif
        {{ $attributes->class([
            $base,
            'bg-brand-50 text-brand-800' => $active,
            'text-slate-600 hover:bg-slate-100 hover:text-slate-900' => ! $active,
        ]) }}
    >
        <x-icon :name="$icon" class="size-5 shrink-0 {{ $active ? 'text-brand-700' : 'text-slate-400 group-hover:text-slate-600' }}" />
        <span class="flex-1">{{ $slot }}</span>
        @if ($active)
            <span class="size-1.5 rounded-full bg-brand-600" aria-hidden="true"></span>
        @endif
    </a>
@else
    <span {{ $attributes->class([$base, 'cursor-default text-slate-400']) }} aria-disabled="true">
        <x-icon :name="$icon" class="size-5 shrink-0 text-slate-300" />
        <span class="flex-1">{{ $slot }}</span>
        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-500">{{ __('app.common.coming_soon') }}</span>
    </span>
@endif
