@php
    $name = $template->localizedName();
    $description = $template->localizedDescription();
@endphp

<article class="flex flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-xs transition hover:border-slate-300">
    <div class="flex flex-wrap items-center gap-1.5">
        @if ($isSystem)
            <x-badge variant="brand">{{ __('app.templates.system_badge') }}</x-badge>
        @else
            <x-badge variant="slate">{{ __('app.templates.office_badge') }}</x-badge>
        @endif
        <x-badge variant="slate">{{ $template->market->label() }}</x-badge>
        <x-badge variant="slate">{{ $template->categoryLabel() }}</x-badge>
    </div>

    <h3 class="mt-3 text-base font-semibold text-slate-900">
        <a
            href="{{ route('app.templates.show', $template) }}"
            class="transition hover:text-brand-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
        >
            {{ $name }}
        </a>
    </h3>

    @if ($description)
        <p class="mt-1.5 line-clamp-2 text-sm leading-6 text-slate-500">{{ $description }}</p>
    @endif

    <p class="mt-4 text-xs font-medium text-slate-500">
        {{ trans_choice('app.templates.items_count', (int) $template->items_count) }}
    </p>

    <div class="mt-auto pt-5">
        <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-4">
            <x-button :href="route('app.templates.show', $template)" size="sm" variant="secondary">
                <x-icon name="eye" class="size-3.5" />
                {{ __('app.common.view') }}
            </x-button>

            @if ($isSystem)
                <form method="POST" action="{{ route('app.templates.duplicate', $template) }}">
                    @csrf
                    <x-button type="submit" size="sm" variant="subtle">
                        <x-icon name="copy" class="size-3.5" />
                        {{ __('app.templates.duplicate_short') }}
                    </x-button>
                </form>
            @else
                <x-button :href="route('app.templates.edit', $template)" size="sm" variant="secondary">
                    <x-icon name="pencil" class="size-3.5" />
                    {{ __('app.common.edit') }}
                </x-button>
                <form
                    method="POST"
                    action="{{ route('app.templates.destroy', $template) }}"
                    onsubmit="return confirm({{ Js::from(__('app.templates.delete_confirm')) }})"
                >
                    @csrf
                    @method('DELETE')
                    <x-button type="submit" size="sm" variant="danger-ghost">
                        <x-icon name="trash" class="size-3.5" />
                        {{ __('app.common.delete') }}
                    </x-button>
                </form>
            @endif
        </div>
    </div>
</article>
