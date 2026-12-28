@props(['title', 'body' => null, 'icon' => 'inbox'])

<div {{ $attributes->class(['flex flex-col items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center']) }}>
    <span class="flex size-12 items-center justify-center rounded-full bg-brand-50 text-brand-700">
        <x-icon :name="$icon" class="size-6" />
    </span>

    <h3 class="mt-4 text-base font-semibold text-slate-900">{{ $title }}</h3>

    @if ($body)
        <p class="mt-1.5 max-w-md text-sm leading-6 text-slate-500">{{ $body }}</p>
    @endif

    @if (trim($slot) !== '')
        <div class="mt-5">{{ $slot }}</div>
    @endif
</div>
