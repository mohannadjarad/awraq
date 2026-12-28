@use('Illuminate\Support\Facades\Route')
@use('Illuminate\Support\Number')

@php
    $locale = app()->getLocale();
    $name = $template->localizedName();
    $description = $template->localizedDescription();
    $itemCount = $items->count();

    $currentType = old('type', $formItem->type instanceof \App\Enums\ItemType ? $formItem->type->value : ($formItem->type ?? 'file'));
    $currentRequired = (bool) old('required', $formItem->required ?? true);
    $optionsText = old('options_text', implode("\n", (array) ($formItem->options ?? [])));
    $selectedTypes = (array) old('accepted_types', $formItem->accepted_types ?? []);
    $currentMaxFiles = old('max_files', $formItem->max_files ?? (int) config('portal.max_files_per_item', 10));
@endphp

<x-app-layout :title="$name">
    <div class="mx-auto max-w-5xl space-y-6">
        <a href="{{ route('app.templates.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-500 transition hover:text-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
            <x-icon name="arrow-left" class="size-4 rtl:rotate-180" />
            {{ __('app.templates.title') }}
        </a>

        <x-page-header :title="$name" :subtitle="$description">
            @if ($canEdit && $itemCount > 0 && Route::has('app.requests.create'))
                <x-button :href="route('app.requests.create', ['template' => $template->id])">
                    <x-icon name="plus" class="size-4" />
                    {{ __('app.templates.use') }}
                </x-button>
            @endif

            <form method="POST" action="{{ route('app.templates.duplicate', $template) }}">
                @csrf
                <x-button type="submit" variant="secondary">
                    <x-icon name="copy" class="size-4" />
                    {{ $template->is_system ? __('app.templates.duplicate') : __('app.templates.duplicate_short') }}
                </x-button>
            </form>

            @if ($canEdit)
                <x-button :href="route('app.templates.edit', $template)" variant="secondary">
                    <x-icon name="pencil" class="size-4" />
                    {{ __('app.common.edit') }}
                </x-button>

                <form
                    method="POST"
                    action="{{ route('app.templates.destroy', $template) }}"
                    onsubmit="return confirm({{ Js::from(__('app.templates.delete_confirm')) }})"
                >
                    @csrf
                    @method('DELETE')
                    <x-button type="submit" variant="danger">
                        <x-icon name="trash" class="size-4" />
                        {{ __('app.common.delete') }}
                    </x-button>
                </form>
            @endif
        </x-page-header>

        @if ($template->is_system)
            <x-alert variant="info">{{ __('app.templates.read_only_system') }}</x-alert>
        @endif

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6">
            <div class="flex flex-wrap items-center gap-2">
                @if ($template->is_system)
                    <x-badge variant="brand">{{ __('app.templates.system_badge') }}</x-badge>
                @else
                    <x-badge variant="slate">{{ __('app.templates.office_badge') }}</x-badge>
                @endif
                <x-badge variant="slate">{{ $template->market->label() }}</x-badge>
                <x-badge variant="slate">{{ $template->categoryLabel() }}</x-badge>
                <x-badge variant="slate">{{ trans_choice('app.templates.items_count', $itemCount) }}</x-badge>
                @if ($requestsCount > 0)
                    <x-badge variant="amber">{{ trans_choice('app.templates.requests_using', $requestsCount) }}</x-badge>
                @endif
            </div>

            <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs text-slate-500">{{ __('app.fields.name_ar') }}</dt>
                    <dd class="mt-1 font-medium text-slate-800" dir="rtl">{{ $template->name_ar }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-500">{{ __('app.fields.name_en') }}</dt>
                    <dd class="mt-1 font-medium text-slate-800" dir="ltr">{{ $template->name_en ?: '—' }}</dd>
                </div>
            </dl>
        </section>

        <section class="space-y-4" aria-labelledby="template-items-heading">
            <div class="flex flex-col gap-1">
                <div class="flex items-center gap-2.5">
                    <h2 id="template-items-heading" class="text-lg font-semibold text-slate-900">{{ __('app.templates.items') }}</h2>
                    <x-badge>{{ Number::format($itemCount, locale: $locale) }}</x-badge>
                </div>
                <p class="text-sm leading-6 text-slate-500">{{ __('app.templates.items_help') }}</p>
            </div>

            @if ($items->isEmpty())
                <x-empty-state icon="templates" :title="__('app.templates.no_items')">
                    @if ($canEdit)
                        <p class="text-sm text-slate-500">{{ __('app.templates.no_items_office') }}</p>
                    @endif
                </x-empty-state>
            @else
                <ol class="space-y-3">
                    @foreach ($items as $item)
                        @php
                            $itemDescription = $item->localizedDescription();
                            $isFirst = $loop->first;
                            $isLast = $loop->last;
                        @endphp

                        <li class="rounded-2xl border bg-white p-4 shadow-xs sm:p-5 {{ $editingItem?->id === $item->id ? 'border-brand-400 ring-2 ring-brand-100' : 'border-slate-200' }}">
                            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                                <div class="flex min-w-0 items-start gap-3">
                                    <span class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-bold text-slate-600" aria-hidden="true">
                                        {{ Number::format($loop->iteration, locale: $locale) }}
                                    </span>

                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-slate-900">{{ $item->localizedTitle() }}</p>

                                        @if ($itemDescription)
                                            <p class="mt-1 whitespace-pre-line text-sm leading-6 text-slate-500">{{ $itemDescription }}</p>
                                        @endif

                                        <div class="mt-2.5 flex flex-wrap items-center gap-1.5">
                                            <x-badge variant="brand">{{ $item->type->label() }}</x-badge>

                                            @if ($item->required)
                                                <x-badge variant="green">{{ __('app.templates.item_required_short') }}</x-badge>
                                            @else
                                                <x-badge variant="slate">{{ __('app.templates.item_optional_short') }}</x-badge>
                                            @endif

                                            @if ($item->type === \App\Enums\ItemType::File)
                                                <x-badge variant="slate">{{ trans_choice('app.templates.max_files_value', $item->max_files) }}</x-badge>

                                                @if (! empty($item->accepted_types))
                                                    <x-badge variant="slate">
                                                        {{ __('app.templates.accepted_types_value', ['types' => implode(', ', $item->accepted_types)]) }}
                                                    </x-badge>
                                                @endif
                                            @endif
                                        </div>

                                        @if ($item->type === \App\Enums\ItemType::Select && ! empty($item->options))
                                            <ul class="mt-2.5 flex flex-wrap gap-1.5">
                                                @foreach ($item->options as $option)
                                                    <li class="rounded-lg bg-slate-100 px-2 py-1 text-xs text-slate-700">{{ $option }}</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </div>
                                </div>

                                @if ($canEdit)
                                    <div class="flex shrink-0 flex-wrap items-center gap-1 sm:justify-end">
                                        <form method="POST" action="{{ route('app.templates.items.move', [$template, $item]) }}">
                                            @csrf
                                            <input type="hidden" name="direction" value="up">
                                            <button
                                                type="submit"
                                                @disabled($isFirst)
                                                title="{{ __('app.templates.move_up') }}"
                                                aria-label="{{ __('app.templates.move_up') }}: {{ $item->localizedTitle() }}"
                                                class="inline-flex size-9 items-center justify-center rounded-xl text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 disabled:cursor-not-allowed disabled:opacity-30 disabled:hover:bg-transparent"
                                            >
                                                <x-icon name="arrow-up" class="size-4" />
                                            </button>
                                        </form>

                                        <form method="POST" action="{{ route('app.templates.items.move', [$template, $item]) }}">
                                            @csrf
                                            <input type="hidden" name="direction" value="down">
                                            <button
                                                type="submit"
                                                @disabled($isLast)
                                                title="{{ __('app.templates.move_down') }}"
                                                aria-label="{{ __('app.templates.move_down') }}: {{ $item->localizedTitle() }}"
                                                class="inline-flex size-9 items-center justify-center rounded-xl text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 disabled:cursor-not-allowed disabled:opacity-30 disabled:hover:bg-transparent"
                                            >
                                                <x-icon name="arrow-down" class="size-4" />
                                            </button>
                                        </form>

                                        <a
                                            href="{{ route('app.templates.show', ['template' => $template, 'edit' => $item->id]) }}#item-form"
                                            title="{{ __('app.common.edit') }}"
                                            aria-label="{{ __('app.common.edit') }}: {{ $item->localizedTitle() }}"
                                            class="inline-flex size-9 items-center justify-center rounded-xl text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                                        >
                                            <x-icon name="pencil" class="size-4" />
                                        </a>

                                        <form
                                            method="POST"
                                            action="{{ route('app.templates.items.destroy', [$template, $item]) }}"
                                            onsubmit="return confirm({{ Js::from(__('app.templates.item_delete_confirm')) }})"
                                        >
                                            @csrf
                                            @method('DELETE')
                                            <button
                                                type="submit"
                                                title="{{ __('app.common.delete') }}"
                                                aria-label="{{ __('app.common.delete') }}: {{ $item->localizedTitle() }}"
                                                class="inline-flex size-9 items-center justify-center rounded-xl text-slate-500 transition hover:bg-rose-50 hover:text-rose-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-600"
                                            >
                                                <x-icon name="trash" class="size-4" />
                                            </button>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>

        @if ($canEdit)
            <section
                id="item-form"
                class="scroll-mt-24 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6"
                aria-labelledby="item-form-heading"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="item-form-heading" class="text-lg font-semibold text-slate-900">
                        {{ $editingItem ? __('app.templates.edit_item') : __('app.templates.add_item') }}
                    </h2>

                    @if ($editingItem)
                        <x-button :href="route('app.templates.show', $template).'#item-form'" size="sm" variant="ghost">
                            {{ __('app.common.cancel') }}
                        </x-button>
                    @endif
                </div>

                <form
                    method="POST"
                    action="{{ $editingItem ? route('app.templates.items.update', [$template, $editingItem]) : route('app.templates.items.store', $template) }}"
                    class="mt-5 space-y-5"
                    x-data="{ type: @js($currentType) }"
                >
                    @csrf
                    @if ($editingItem)
                        @method('PUT')
                    @endif

                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-input
                            name="title_ar"
                            :label="__('app.fields.title_ar')"
                            :value="$formItem->title_ar"
                            dir="rtl"
                            required
                        />

                        <x-input
                            name="title_en"
                            :label="__('app.fields.title_en')"
                            :value="$formItem->title_en"
                            dir="ltr"
                        />

                        <x-textarea
                            name="description_ar"
                            :label="__('app.fields.item_description_ar')"
                            :value="$formItem->description_ar"
                            dir="rtl"
                            rows="2"
                        />

                        <x-textarea
                            name="description_en"
                            :label="__('app.fields.item_description_en')"
                            :value="$formItem->description_en"
                            dir="ltr"
                            rows="2"
                        />

                        <x-select
                            name="type"
                            :label="__('app.fields.item_type')"
                            :options="$itemTypes"
                            :selected="$currentType"
                            :help="__('app.templates.type_select_help')"
                            x-model="type"
                            required
                        />

                        <div class="space-y-3">
                            <p class="block text-sm font-medium text-slate-700">{{ __('app.fields.required') }}</p>

                            <input type="hidden" name="required" value="0">
                            <x-checkbox
                                name="required"
                                :label="__('app.fields.required')"
                                :checked="$currentRequired"
                            />
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4" x-show="type === 'file'" x-cloak>
                        <div class="grid gap-5 sm:grid-cols-[10rem_minmax(0,1fr)]">
                            <x-input
                                name="max_files"
                                type="number"
                                min="1"
                                max="{{ (int) config('portal.max_files_per_item', 10) }}"
                                :label="__('app.fields.max_files')"
                                :value="$currentMaxFiles"
                                :help="__('app.templates.max_files_help')"
                            />

                            <fieldset>
                                <legend class="block text-sm font-medium text-slate-700">{{ __('app.fields.accepted_types') }}</legend>
                                <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('app.templates.accepted_types_help') }}</p>

                                <div class="mt-2.5 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    @foreach ($acceptedTypes as $mime)
                                        <label for="accepted-type-{{ $mime }}" class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium uppercase text-slate-700 transition hover:border-slate-300">
                                            <input
                                                id="accepted-type-{{ $mime }}"
                                                type="checkbox"
                                                name="accepted_types[]"
                                                value="{{ $mime }}"
                                                @checked(in_array($mime, $selectedTypes, true))
                                                class="size-4 shrink-0 rounded border-slate-300 text-brand-700 focus:ring-2 focus:ring-brand-600 focus:ring-offset-0"
                                            >
                                            {{ $mime }}
                                        </label>
                                    @endforeach
                                </div>

                                @if ($errors->has('accepted_types') || $errors->has('accepted_types.*'))
                                    <p class="mt-2 text-sm text-rose-600">{{ $errors->first('accepted_types') ?: $errors->first('accepted_types.*') }}</p>
                                @endif
                            </fieldset>
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4" x-show="type === 'select'" x-cloak>
                        <x-textarea
                            name="options_text"
                            :label="__('app.fields.options')"
                            :value="$optionsText"
                            :help="__('app.templates.options_help')"
                            rows="4"
                        />

                        @if ($errors->has('options') || $errors->has('options.*'))
                            <p class="mt-2 text-sm text-rose-600">{{ $errors->first('options') ?: $errors->first('options.*') }}</p>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-3">
                        @if ($editingItem)
                            <x-button :href="route('app.templates.show', $template).'#item-form'" variant="ghost">{{ __('app.common.cancel') }}</x-button>
                        @endif
                        <x-button type="submit">
                            <x-icon name="plus" class="size-4" />
                            {{ $editingItem ? __('app.common.save_changes') : __('app.templates.add_item') }}
                        </x-button>
                    </div>
                </form>
            </section>
        @endif
    </div>
</x-app-layout>
