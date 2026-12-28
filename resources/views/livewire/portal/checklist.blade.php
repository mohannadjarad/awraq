@use('App\Enums\ItemType')

@php
    $locale = in_array($locale ?? null, ['ar', 'en'], true) ? $locale : app()->getLocale();
    $inputBase = 'block min-h-11 w-full rounded-xl border bg-white px-3.5 py-2.5 text-base text-slate-900 shadow-xs transition placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-inset disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-500 sm:text-sm';
    $inputOk = 'border-slate-300 focus:border-brand-600 focus:ring-brand-600';
    $inputError = 'border-rose-400 focus:border-rose-500 focus:ring-rose-500';
@endphp

<div class="space-y-5">
    @if (! $available)
        <section class="rounded-2xl border border-slate-200 bg-white p-6 text-center shadow-xs" aria-labelledby="portal-checklist-unavailable">
            <span class="mx-auto flex size-14 items-center justify-center rounded-full bg-slate-100 text-slate-500" aria-hidden="true">
                <x-icon name="link" class="size-7" />
            </span>
            <h2 id="portal-checklist-unavailable" class="mt-4 text-lg font-bold text-slate-900">{{ __('app.portal.unavailable.title') }}</h2>
            <p class="mt-2 text-sm leading-6 text-slate-600">{{ __('app.portal.unavailable.contact') }}</p>
            <div class="mt-5">
                <x-button :href="route('portal.show', ['token' => $token, 'lang' => $locale])" variant="secondary">
                    {{ __('app.common.back') }}
                </x-button>
            </div>
        </section>
    @elseif ($completed)
        @include('portal.partials.confirmation')
    @else
        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs sm:p-5" aria-labelledby="portal-checklist-title">
            <h2 id="portal-checklist-title" class="text-base font-bold text-slate-900">{{ __('app.portal.checklist') }}</h2>
            <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('app.portal.checklist_help') }}</p>

            @if ($totalRequired > 0)
                <div class="mt-4">
                    <x-progress-bar
                        :value="$progress"
                        color="green"
                        :label="__('app.portal.items_progress', ['done' => $doneRequired, 'total' => $totalRequired])"
                    />
                </div>
            @endif
        </section>

        @if ($wasReopened)
            <x-alert variant="info">{{ __('app.portal.reopened_note') }}</x-alert>
        @endif

        @if ($flash)
            <div role="status" aria-live="polite">
                <x-alert variant="success">{{ $flash }}</x-alert>
            </div>
        @endif

        <ol class="space-y-4">
            @foreach ($items as $item)
                @php
                    $itemId = $item->id;
                    $isFile = $item->type === ItemType::File;
                    $answered = $item->isAnswered();
                    $answerError = $errors->first('answer.'.$itemId);
                    $uploadError = $errors->first('upload.'.$itemId);
                    $fieldError = $isFile ? $uploadError : $answerError;
                    $fieldId = 'portal-item-'.$itemId;
                    $labelId = $fieldId.'-label';
                    $errorId = $fieldId.'-error';
                    $helpId = $fieldId.'-help';
                    $files = $isFile ? $item->files : collect();
                    $maxFiles = $isFile ? $item->maxFilesLimit() : 0;
                    $atMax = $isFile && $files->count() >= $maxFiles;
                    $savedHere = (bool) ($saved[$itemId] ?? false);
                    $describedBy = trim(($fieldError ? $errorId : '').($isFile ? ' '.$helpId : ''));
                @endphp

                <li wire:key="portal-item-{{ $itemId }}" class="rounded-2xl border bg-white p-4 shadow-xs sm:p-5 {{ $fieldError ? 'border-rose-300' : 'border-slate-200' }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 id="{{ $labelId }}" class="text-base font-semibold leading-6 text-slate-900">
                                {{ $item->title }}
                                @if ($item->required)
                                    <span class="text-rose-500" aria-hidden="true">*</span>
                                    <span class="sr-only">({{ __('app.portal.required') }})</span>
                                @endif
                            </h3>

                            @if (filled($item->description))
                                <p class="mt-1 whitespace-pre-line text-sm leading-6 text-slate-500">{{ $item->description }}</p>
                            @endif
                        </div>

                        <div class="shrink-0">
                            @if ($answered)
                                <x-badge variant="green">{{ __('app.portal.done') }}</x-badge>
                            @elseif ($item->required)
                                <x-badge variant="amber">{{ __('app.portal.needs_attention') }}</x-badge>
                            @else
                                <x-badge variant="slate">{{ __('app.portal.optional') }}</x-badge>
                            @endif
                        </div>
                    </div>

                    <div class="mt-3">
                        @if ($isFile)
                            @if ($files->isNotEmpty())
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('app.portal.uploaded_files') }}</p>

                                <ul class="mt-2 space-y-2">
                                    @foreach ($files as $file)
                                        <li wire:key="portal-file-{{ $file->id }}" class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                                            <div class="flex min-w-0 items-center gap-2.5">
                                                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-white text-slate-500 shadow-xs" aria-hidden="true">
                                                    <x-icon name="document" class="size-5" />
                                                </span>
                                                <div class="min-w-0">
                                                    <p class="break-all text-sm font-medium leading-5 text-slate-800">{{ $file->original_name }}</p>
                                                    <p class="text-xs text-slate-500">{{ $file->humanSize() }}</p>
                                                </div>
                                            </div>

                                            <button
                                                type="button"
                                                wire:click="removeFile({{ $file->id }})"
                                                wire:confirm="{{ __('app.portal.remove_file_confirm') }}"
                                                wire:loading.attr="disabled"
                                                wire:target="removeFile({{ $file->id }})"
                                                class="inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-lg px-3 text-xs font-semibold text-rose-600 transition hover:bg-rose-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500 disabled:opacity-60"
                                                aria-label="{{ __('app.portal.remove_file') }}: {{ $file->original_name }}"
                                            >
                                                <x-icon name="trash" class="size-4" />
                                                <span>{{ __('app.portal.remove_file') }}</span>
                                            </button>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif

                            @if (! $atMax)
                                @php
                                    $accepted = $item->acceptedMimeList();
                                    $accept = implode(',', array_map(fn ($extension) => '.'.$extension, $accepted));
                                @endphp

                                <div
                                    class="mt-3"
                                    x-data="{ uploading: false, progress: 0 }"
                                    x-on:livewire-upload-start="if ($event.detail.property === 'uploads.{{ $itemId }}') { uploading = true; progress = 0 }"
                                    x-on:livewire-upload-progress="if (uploading) { progress = $event.detail.progress }"
                                    x-on:livewire-upload-finish="uploading = false; progress = 0"
                                    x-on:livewire-upload-error="uploading = false; progress = 0"
                                    x-on:livewire-upload-cancel="uploading = false; progress = 0"
                                >
                                    <input
                                        id="{{ $fieldId }}"
                                        type="file"
                                        wire:model="uploads.{{ $itemId }}"
                                        multiple
                                        accept="{{ $accept }}"
                                        class="peer sr-only"
                                        @if ($fieldError) aria-invalid="true" @endif
                                        @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
                                    >
                                    <label
                                        for="{{ $fieldId }}"
                                        class="inline-flex min-h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 px-4 py-3 text-sm font-semibold text-slate-700 transition hover:border-brand-500 hover:bg-brand-50 hover:text-brand-800 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand-600"
                                    >
                                        <x-icon name="upload" class="size-5" />
                                        <span>{{ __('app.portal.choose_files') }}</span>
                                    </label>

                                    <div x-show="uploading" x-cloak class="mt-2.5" role="status" aria-live="polite">
                                        <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-200">
                                            <div class="h-full rounded-full bg-brand-600 transition-[width] duration-200" :style="'width: ' + progress + '%'"></div>
                                        </div>
                                        <p class="mt-1.5 text-xs font-medium text-slate-500">
                                            {{ __('app.portal.uploading') }}
                                            <span x-text="progress + '%'"></span>
                                        </p>
                                    </div>
                                </div>
                            @endif

                            <p id="{{ $helpId }}" class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs leading-5 text-slate-500">
                                <span>{{ __('app.portal.allowed_types', ['types' => implode(', ', $item->acceptedMimeList())]) }}</span>
                                <span>{{ __('app.portal.max_size', ['size' => $maxSizeLabel]) }}</span>
                                <span>{{ __('app.portal.max_files', ['count' => $maxFiles]) }}</span>
                            </p>
                        @elseif ($item->type === ItemType::Text)
                            <input
                                id="{{ $fieldId }}"
                                type="text"
                                wire:model.blur="answers.{{ $itemId }}"
                                maxlength="255"
                                placeholder="{{ __('app.portal.text_placeholder') }}"
                                aria-labelledby="{{ $labelId }}"
                                @if ($item->required) aria-required="true" @endif
                                @if ($fieldError) aria-invalid="true" aria-describedby="{{ $errorId }}" @endif
                                class="{{ $inputBase }} {{ $fieldError ? $inputError : $inputOk }}"
                            >
                        @elseif ($item->type === ItemType::Textarea)
                            <textarea
                                id="{{ $fieldId }}"
                                rows="4"
                                wire:model.blur="answers.{{ $itemId }}"
                                maxlength="5000"
                                placeholder="{{ __('app.portal.textarea_placeholder') }}"
                                aria-labelledby="{{ $labelId }}"
                                @if ($item->required) aria-required="true" @endif
                                @if ($fieldError) aria-invalid="true" aria-describedby="{{ $errorId }}" @endif
                                class="{{ $inputBase }} leading-6 {{ $fieldError ? $inputError : $inputOk }}"
                            ></textarea>
                        @elseif ($item->type === ItemType::Number)
                            <input
                                id="{{ $fieldId }}"
                                type="number"
                                inputmode="decimal"
                                step="any"
                                wire:model.blur="answers.{{ $itemId }}"
                                placeholder="{{ __('app.portal.number_placeholder') }}"
                                aria-labelledby="{{ $labelId }}"
                                @if ($item->required) aria-required="true" @endif
                                @if ($fieldError) aria-invalid="true" aria-describedby="{{ $errorId }}" @endif
                                class="{{ $inputBase }} {{ $fieldError ? $inputError : $inputOk }}"
                            >
                        @elseif ($item->type === ItemType::Date)
                            <input
                                id="{{ $fieldId }}"
                                type="date"
                                wire:model.live="answers.{{ $itemId }}"
                                aria-labelledby="{{ $labelId }}"
                                @if ($item->required) aria-required="true" @endif
                                @if ($fieldError) aria-invalid="true" aria-describedby="{{ $errorId }}" @endif
                                class="{{ $inputBase }} {{ $fieldError ? $inputError : $inputOk }}"
                            >
                        @elseif ($item->type === ItemType::Select)
                            <select
                                id="{{ $fieldId }}"
                                wire:model.live="answers.{{ $itemId }}"
                                aria-labelledby="{{ $labelId }}"
                                @if ($item->required) aria-required="true" @endif
                                @if ($fieldError) aria-invalid="true" aria-describedby="{{ $errorId }}" @endif
                                class="{{ $inputBase }} {{ $fieldError ? $inputError : $inputOk }}"
                            >
                                <option value="">{{ __('app.portal.select_placeholder') }}</option>
                                @foreach (($item->options ?? []) as $option)
                                    <option value="{{ $option }}" @selected((string) ($answers[$itemId] ?? '') === (string) $option)>{{ $option }}</option>
                                @endforeach
                            </select>
                        @elseif ($item->type === ItemType::Checkbox)
                            <label
                                for="{{ $fieldId }}"
                                class="flex min-h-12 cursor-pointer items-center gap-3 rounded-xl border bg-slate-50 px-3.5 py-2.5 text-sm font-medium text-slate-800 transition has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-brand-600 {{ $fieldError ? 'border-rose-300' : 'border-slate-200' }}"
                            >
                                <input
                                    id="{{ $fieldId }}"
                                    type="checkbox"
                                    wire:model.live="answers.{{ $itemId }}"
                                    @checked((bool) ($answers[$itemId] ?? false))
                                    @if ($fieldError) aria-invalid="true" aria-describedby="{{ $errorId }}" @endif
                                    class="size-5 shrink-0 rounded border-slate-300 text-brand-700 shadow-xs focus:ring-2 focus:ring-brand-600 focus:ring-offset-0"
                                >
                                <span>{{ __('app.portal.checkbox_label') }}</span>
                            </label>
                        @endif
                    </div>

                    @if ($fieldError)
                        <p id="{{ $errorId }}" class="mt-2 flex items-start gap-1.5 text-sm font-medium text-rose-600" role="alert">
                            <x-icon name="alert" class="mt-0.5 size-4 shrink-0" />
                            <span>{{ $fieldError }}</span>
                        </p>
                    @endif

                    @if ($savedHere && ! $fieldError)
                        <p class="mt-2 inline-flex items-center gap-1 text-xs font-medium text-emerald-600" role="status">
                            <x-icon name="check" class="size-3.5" />
                            {{ __('app.portal.saved') }}
                        </p>
                    @endif
                </li>
            @endforeach
        </ol>

        @php
            $submitError = $errors->first('submit');
        @endphp

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs sm:p-5" aria-labelledby="portal-submit-heading">
            <h2 id="portal-submit-heading" class="sr-only">{{ __('app.portal.submit') }}</h2>

            @if ($submitError)
                <div class="mb-3" role="alert">
                    <x-alert variant="error">{{ $submitError }}</x-alert>
                </div>
            @endif

            <button
                type="button"
                wire:click="submit"
                wire:confirm="{{ __('app.portal.submit_confirm') }}"
                wire:loading.attr="disabled"
                wire:target="submit"
                @disabled(! $canSubmit)
                class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-brand-700 px-5 py-3 text-base font-semibold text-white shadow-sm transition hover:bg-brand-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 disabled:cursor-not-allowed disabled:bg-slate-300 disabled:text-slate-500 disabled:shadow-none"
            >
                <span wire:loading.remove wire:target="submit" class="inline-flex items-center gap-2">
                    <x-icon name="check-circle" class="size-5" />
                    {{ __('app.portal.submit') }}
                </span>
                <span wire:loading wire:target="submit" class="inline-flex items-center gap-2">
                    <x-icon name="spinner" class="size-5 animate-spin" />
                    {{ __('app.common.loading') }}
                </span>
            </button>

            <p class="mt-2.5 text-center text-xs leading-5 text-slate-500">{{ __('app.portal.submit_help') }}</p>
        </section>
    @endif
</div>
