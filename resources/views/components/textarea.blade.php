@props([
    'label' => null,
    'name',
    'id' => null,
    'value' => '',
    'rows' => 4,
    'help' => null,
    'errorBag' => 'default',
])

@php
    $id = $id ?? $name;
    $bag = $errors->getBag($errorBag);
    $hasError = $bag->has($name);
    $describedBy = trim(($hasError ? $id.'-error ' : '').($help ? $id.'-help' : ''));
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

    <textarea
        id="{{ $id }}"
        name="{{ $name }}"
        rows="{{ $rows }}"
        @if ($describedBy !== '') aria-describedby="{{ trim($describedBy) }}" @endif
        @if ($hasError) aria-invalid="true" @endif
        {{ $attributes->class([
            'block w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm leading-6 text-slate-900 shadow-xs transition placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-inset disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-500',
            'border-rose-400 focus:border-rose-500 focus:ring-rose-500' => $hasError,
            'border-slate-300 focus:border-brand-600 focus:ring-brand-600' => ! $hasError,
        ]) }}
    >{{ old($name, $value) }}</textarea>

    @if ($help)
        <p id="{{ $id }}-help" class="text-xs leading-5 text-slate-500">{{ $help }}</p>
    @endif

    @if ($hasError)
        <p id="{{ $id }}-error" class="text-sm text-rose-600">{{ $bag->first($name) }}</p>
    @endif
</div>
