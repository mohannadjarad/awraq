@props(['variant' => 'info', 'title' => null, 'dismissible' => false])

@php
    $variants = [
        'success' => ['box' => 'border-emerald-200 bg-emerald-50 text-emerald-900', 'icon' => 'text-emerald-600', 'iconName' => 'check-circle'],
        'error' => ['box' => 'border-rose-200 bg-rose-50 text-rose-900', 'icon' => 'text-rose-600', 'iconName' => 'alert'],
        'warning' => ['box' => 'border-amber-200 bg-amber-50 text-amber-900', 'icon' => 'text-amber-600', 'iconName' => 'alert'],
        'info' => ['box' => 'border-sky-200 bg-sky-50 text-sky-900', 'icon' => 'text-sky-600', 'iconName' => 'info'],
    ];

    $style = $variants[$variant] ?? $variants['info'];
    $role = in_array($variant, ['error', 'warning'], true) ? 'alert' : 'status';
@endphp

<div
    @if ($dismissible) x-data="{ show: true }" x-show="show" x-cloak @endif
    role="{{ $role }}"
    {{ $attributes->class(['flex items-start gap-3 rounded-xl border px-4 py-3 text-sm', $style['box']]) }}
>
    <x-icon :name="$style['iconName']" class="mt-0.5 size-5 shrink-0 {{ $style['icon'] }}" />

    <div class="min-w-0 flex-1">
        @if ($title)
            <p class="font-semibold">{{ $title }}</p>
        @endif
        <div class="{{ $title ? 'mt-0.5 opacity-90' : '' }}">{{ $slot }}</div>
    </div>

    @if ($dismissible)
        <button type="button" class="-me-1 -mt-1 rounded-lg p-1 opacity-60 transition hover:opacity-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current" @click="show = false" aria-label="{{ __('app.common.dismiss') }}">
            <x-icon name="close" class="size-4" />
        </button>
    @endif
</div>
