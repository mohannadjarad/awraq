@props([
    'label' => null,
    'name',
    'id' => null,
    'value' => '1',
    'checked' => false,
    'help' => null,
    'errorBag' => 'default',
])

@php
    $id = $id ?? $name;
    $bag = $errors->getBag($errorBag);
    $hasError = $bag->has($name);
    $isChecked = (bool) old($name, $checked);
@endphp

<div class="space-y-1.5">
    <label for="{{ $id }}" class="flex cursor-pointer items-start gap-2.5 text-sm text-slate-700">
        <input
            id="{{ $id }}"
            name="{{ $name }}"
            type="checkbox"
            value="{{ $value }}"
            @checked($isChecked)
            @if ($hasError) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
            {{ $attributes->class([
                'mt-0.5 size-4 shrink-0 rounded border-slate-300 text-brand-700 shadow-xs focus:ring-2 focus:ring-brand-600 focus:ring-offset-0',
                'border-rose-400' => $hasError,
            ]) }}
        >
        @if ($label)
            <span class="leading-5">{{ $label }}</span>
        @endif
    </label>

    @if ($help)
        <p class="ps-6 text-xs leading-5 text-slate-500">{{ $help }}</p>
    @endif

    @if ($hasError)
        <p id="{{ $id }}-error" class="text-sm text-rose-600">{{ $bag->first($name) }}</p>
    @endif
</div>
