@use('App\Enums\ItemType')

@php
    $locale = in_array($locale ?? null, ['ar', 'en'], true) ? $locale : app()->getLocale();
    $office = $office ?? null;
    $timezone = $office?->timezone ?: config('app.timezone', 'UTC');
    $items = $documentRequest->items;
@endphp

<div class="space-y-5">
    <section class="rounded-2xl border border-emerald-200 bg-white p-5 text-center shadow-xs sm:p-8" aria-labelledby="portal-submitted-title">
        <span class="mx-auto flex size-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-700" aria-hidden="true">
            <x-icon name="check-circle" class="size-8" />
        </span>

        <h1 id="portal-submitted-title" class="mt-4 text-xl font-bold text-slate-900 sm:text-2xl">{{ __('app.portal.submitted_title') }}</h1>
        <p class="mt-2 text-sm leading-6 text-slate-600">{{ __('app.portal.submitted_body', ['office' => $office?->name ?? '']) }}</p>
        <p class="mt-3 text-xs font-medium text-slate-500">{{ __('app.portal.submitted_reference', ['title' => $documentRequest->title]) }}</p>

        @if ($documentRequest->completed_at)
            <p class="mt-1 text-xs text-slate-400">{{ $documentRequest->completed_at->copy()->timezone($timezone)->locale($locale)->translatedFormat('j M Y, H:i') }}</p>
        @endif
    </section>

    @if ($items->isNotEmpty())
        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs sm:p-5" aria-labelledby="portal-submitted-summary">
            <h2 id="portal-submitted-summary" class="text-base font-semibold text-slate-900">{{ __('app.portal.submitted_summary') }}</h2>

            <ul class="mt-2 divide-y divide-slate-100">
                @foreach ($items as $item)
                    <li class="py-3">
                        <div class="flex items-start justify-between gap-3">
                            <p class="text-sm font-medium text-slate-800">{{ $item->title }}</p>

                            @if ($item->isAnswered())
                                <x-badge variant="green">{{ __('app.portal.done') }}</x-badge>
                            @endif
                        </div>

                        @if ($item->type === ItemType::File)
                            @if ($item->files->isNotEmpty())
                                <ul class="mt-2 space-y-1.5">
                                    @foreach ($item->files as $file)
                                        <li class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-1.5">
                                            <span class="flex min-w-0 items-center gap-2 text-sm text-slate-700">
                                                <x-icon name="document" class="size-4 shrink-0 text-slate-400" />
                                                <span class="break-all">{{ $file->original_name }}</span>
                                            </span>

                                            <a
                                                href="{{ route('portal.files.download', ['token' => $portalToken, 'file' => $file->id]) }}"
                                                class="inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-lg px-2.5 text-xs font-semibold text-brand-700 transition hover:bg-brand-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                                            >
                                                <x-icon name="download" class="size-4" />
                                                {{ __('app.common.download') }}
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        @elseif ($item->type === ItemType::Checkbox)
                            @if ((string) $item->response_value === '1')
                                <p class="mt-1 text-sm text-slate-600">{{ __('app.common.yes') }}</p>
                            @endif
                        @elseif (filled($item->response_value))
                            <p class="mt-1 whitespace-pre-line break-words text-sm leading-6 text-slate-600" dir="auto">{{ $item->response_value }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
