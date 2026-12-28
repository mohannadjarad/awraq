@props(['value' => 0, 'color' => 'brand', 'label' => null])

@php
    $percent = max(0, min(100, (int) round($value)));
    $colors = [
        'brand' => 'bg-brand-600',
        'green' => 'bg-emerald-500',
        'amber' => 'bg-amber-500',
        'red' => 'bg-rose-500',
        'slate' => 'bg-slate-400',
    ];
@endphp

<div {{ $attributes->class(['w-full']) }}>
    @if ($label)
        <div class="mb-1.5 flex items-center justify-between text-xs text-slate-500">
            <span>{{ $label }}</span>
            <span class="font-medium text-slate-700">{{ $percent }}%</span>
        </div>
    @endif

    <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}" aria-label="{{ $label ?? __('app.common.progress') }}">
        <div class="h-full rounded-full transition-[width] duration-300 {{ $colors[$color] ?? $colors['brand'] }}" style="width: {{ $percent }}%"></div>
    </div>
</div>
