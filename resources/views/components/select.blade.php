@props([
    'label' => null,
    'name',
    'id' => null,
    'options' => [],
    'selected' => null,
    'placeholder' => null,
    'help' => null,
    'errorBag' => 'default',
])

@php
    $id = $id ?? $name;
    $bag = $errors->getBag($errorBag);
    $hasError = $bag->has($name);
    $describedBy = trim(($hasError ? $id.'-error ' : '').($help ? $id.'-help' : ''));
    $current = (string) old($name, $selected ?? '');
@endphp

<div class="space-y-1.5">
    @if ($label)
        <label for="{{ $id }}" class="block text-sm font-medium text-slate-700">
            {{ $label }}
            @if ($attributes->get('required'))
                <span class="text-rose-500" aria-hidden="true">*</span>
            @endif
        </label>
    @endif

    <select
        id="{{ $id }}"
        name="{{ $name }}"
        @if ($describedBy !== '') aria-describedby="{{ trim($describedBy) }}" @endif
        @if ($hasError) aria-invalid="true" @endif
        {{ $attributes->class([
            'block w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-xs transition focus:outline-none focus:ring-2 focus:ring-inset disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-500',
            'border-rose-400 focus:border-rose-500 focus:ring-rose-500' => $hasError,
            'border-slate-300 focus:border-brand-600 focus:ring-brand-600' => ! $hasError,
        ]) }}
    >
        @if ($placeholder)
            <option value="">{{ $placeholder }}</option>
        @endif

        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected($current === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>

    @if ($help)
        <p id="{{ $id }}-help" class="text-xs leading-5 text-slate-500">{{ $help }}</p>
    @endif

    @if ($hasError)
        <p id="{{ $id }}-error" class="text-sm text-rose-600">{{ $bag->first($name) }}</p>
    @endif
</div>
