@php
    $locale = in_array($locale ?? null, ['ar', 'en'], true) ? $locale : app()->getLocale();
    $office = $office ?? null;
    $clientName = $client?->name;
    $timezone = $office?->timezone ?: config('app.timezone', 'UTC');
    $dueDate = $documentRequest->due_date?->copy()->timezone($timezone)->locale($locale)->translatedFormat('j M Y');
@endphp

<x-portal-layout :title="$documentRequest->title" :office="$office" :locale="$locale" :switch-urls="$switchUrls">
    @if ($documentRequest->isCompleted())
        @include('portal.partials.confirmation')
    @else
        <div class="space-y-5">
            <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs sm:p-6" aria-labelledby="portal-request-title">
                @if (filled($clientName))
                    <p class="text-sm font-medium text-slate-500">{{ __('app.portal.hello', ['name' => $clientName]) }}</p>
                @endif

                <h1 id="portal-request-title" class="mt-1 text-xl font-bold text-slate-900 sm:text-2xl">{{ $documentRequest->title }}</h1>

                <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-sm text-slate-600">
                    <span class="inline-flex items-center gap-1.5">
                        <x-icon name="building" class="size-4 text-slate-400" />
                        {{ __('app.portal.requested_by', ['office' => $office?->name ?? '']) }}
                    </span>

                    <span class="inline-flex items-center gap-1.5">
                        <x-icon name="clock" class="size-4 text-slate-400" />
                        {{ $documentRequest->due_date ? __('app.portal.due_date', ['date' => $dueDate]) : __('app.portal.no_due_date') }}
                    </span>
                </div>

                @if (filled($documentRequest->message))
                    <div class="mt-4 rounded-xl bg-slate-50 p-3.5 sm:p-4">
                        <p class="text-xs font-semibold text-slate-500">{{ __('app.portal.message_from_office') }}</p>
                        <p class="mt-1.5 whitespace-pre-line text-sm leading-6 text-slate-700">{{ $documentRequest->message }}</p>
                    </div>
                @endif
            </section>

            <livewire:portal.checklist :token="$portalToken" :locale="$locale" :key="'portal-checklist-'.$documentRequest->id" />
        </div>
    @endif

    <section class="mt-6 rounded-2xl border border-slate-200 bg-slate-50 p-4 sm:p-5" aria-labelledby="portal-privacy-heading">
        <div class="flex items-start gap-3">
            <x-icon name="shield" class="mt-0.5 size-5 shrink-0 text-slate-400" />
            <div>
                <h2 id="portal-privacy-heading" class="text-sm font-semibold text-slate-800">{{ __('app.portal.privacy_title') }}</h2>
                <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('app.portal.privacy_body', ['office' => $office?->name ?? '']) }}</p>
            </div>
        </div>
    </section>
</x-portal-layout>
