@use('App\Enums\ItemType')
@use('App\Enums\ReminderStatus')
@use('App\Enums\ReminderType')
@use('App\Enums\RequestStatus')
@use('Illuminate\Support\Facades\Route')
@use('Illuminate\Support\Number')

@php
    $locale = app()->getLocale();
    $timezone = $documentRequest->office?->timezone ?: config('app.timezone', 'UTC');

    $formatDate = function ($date, bool $withTime = false) use ($locale, $timezone) {
        if (! $date) {
            return null;
        }

        return $date->copy()
            ->timezone($timezone)
            ->locale($locale)
            ->translatedFormat($withTime ? 'j M Y, H:i' : 'j M Y');
    };

    $status = $documentRequest->status;
    $isDraft = $status === RequestStatus::Draft;
    $isActive = $status === RequestStatus::Active;
    $isCompleted = $status === RequestStatus::Completed;
    $isArchived = $status === RequestStatus::Archived;
    $isCancelled = $status === RequestStatus::Cancelled;
    $isEditable = $documentRequest->isEditable();
    $canDelete = in_array($status, [RequestStatus::Draft, RequestStatus::Cancelled, RequestStatus::Archived], true);
    $canReopen = $isCompleted || $isArchived;
    $canArchive = ! $isArchived && ! $isCancelled;
    $canCancel = ! $isCancelled && ! $isCompleted;

    $progress = $documentRequest->progressPercent();
    $doneRequired = $documentRequest->doneRequiredCount();
    $totalRequired = $documentRequest->requiredItemsCount();
    $totalFiles = $documentRequest->items->sum(fn ($item) => $item->files->count());

    $due = $documentRequest->due_date?->copy()->startOfDay();
    $today = now($timezone)->startOfDay();
    $isOverdue = $isActive && $due && $due->lt($today);
    $isDueToday = $isActive && $due && $due->equalTo($today);
    $daysUntilDue = $isActive && $due && $due->gt($today) ? (int) $today->diffInDays($due) : null;

    $reminderStatuses = [
        'pending' => ['label' => __('app.requests.reminder_pending'), 'variant' => 'amber'],
        'sent' => ['label' => __('app.requests.reminder_sent'), 'variant' => 'green'],
        'skipped' => ['label' => __('app.requests.reminder_skipped'), 'variant' => 'slate'],
        'failed' => ['label' => __('app.requests.reminder_failed'), 'variant' => 'red'],
    ];
@endphp

<x-app-layout :title="$documentRequest->title">
    <div class="mx-auto max-w-6xl space-y-6">
        <a href="{{ route('app.requests.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-500 transition hover:text-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
            <x-icon name="arrow-left" class="size-4 rtl:rotate-180" />
            {{ __('app.requests.title') }}
        </a>

        <x-page-header :title="$documentRequest->title" :subtitle="$client?->name">
            @if (! $readOnly)
                @if ($isDraft)
                    <form
                        method="POST"
                        action="{{ route('app.requests.send', $documentRequest) }}"
                        onsubmit="return confirm({{ Js::from(__('app.requests.send_confirm')) }})"
                    >
                        @csrf
                        <x-button type="submit">
                            <x-icon name="mail" class="size-4" />
                            {{ __('app.requests.send_request') }}
                        </x-button>
                    </form>
                @endif

                @if ($isEditable)
                    <x-button :href="route('app.requests.edit', $documentRequest)" variant="secondary">
                        <x-icon name="pencil" class="size-4" />
                        {{ __('app.requests.edit_details') }}
                    </x-button>
                @endif

                @if ($isActive)
                    <form
                        method="POST"
                        action="{{ route('app.requests.complete', $documentRequest) }}"
                        onsubmit="return confirm({{ Js::from(__('app.requests.mark_complete_confirm')) }})"
                    >
                        @csrf
                        <x-button type="submit" variant="secondary">
                            <x-icon name="check-circle" class="size-4" />
                            {{ __('app.requests.mark_complete') }}
                        </x-button>
                    </form>
                @endif

                @if ($canReopen)
                    <form
                        method="POST"
                        action="{{ route('app.requests.reopen', $documentRequest) }}"
                        onsubmit="return confirm({{ Js::from(__('app.requests.reopen_confirm')) }})"
                    >
                        @csrf
                        <x-button type="submit">
                            <x-icon name="clock" class="size-4" />
                            {{ __('app.requests.reopen') }}
                        </x-button>
                    </form>
                @endif

                @if ($canArchive)
                    <form
                        method="POST"
                        action="{{ route('app.requests.archive', $documentRequest) }}"
                        onsubmit="return confirm({{ Js::from(__('app.requests.archive_confirm')) }})"
                    >
                        @csrf
                        <x-button type="submit" variant="secondary">
                            {{ __('app.requests.archive') }}
                        </x-button>
                    </form>
                @endif

                @if ($canCancel)
                    <form
                        method="POST"
                        action="{{ route('app.requests.cancel', $documentRequest) }}"
                        onsubmit="return confirm({{ Js::from(__('app.requests.cancel_confirm')) }})"
                    >
                        @csrf
                        <x-button type="submit" variant="danger-ghost">
                            {{ __('app.requests.cancel_request') }}
                        </x-button>
                    </form>
                @endif

                @if ($canDelete)
                    <form
                        method="POST"
                        action="{{ route('app.requests.destroy', $documentRequest) }}"
                        onsubmit="return confirm({{ Js::from(__('app.requests.delete_confirm')) }})"
                    >
                        @csrf
                        @method('DELETE')
                        <x-button type="submit" variant="danger">
                            <x-icon name="trash" class="size-4" />
                            {{ __('app.requests.delete_request') }}
                        </x-button>
                    </form>
                @endif
            @endif
        </x-page-header>

        @if ($readOnly)
            @php $expiredPlan = (bool) auth()->user()?->office?->hasExpiredPlan(); @endphp
            <x-alert variant="error" :title="$expiredPlan ? __('app.billing.plan_ended_title') : __('app.billing.read_only_title')">{{ __('app.requests.read_only') }}</x-alert>
        @endif

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6" aria-labelledby="request-details-heading">
            <div class="flex flex-wrap items-center gap-2.5">
                <h2 id="request-details-heading" class="text-base font-semibold text-slate-900">{{ __('app.requests.details') }}</h2>
                <x-badge :variant="$status->color()">{{ $status->label() }}</x-badge>
            </div>

            <dl class="mt-5 grid gap-5 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <dt class="text-xs text-slate-500">{{ __('app.fields.client') }}</dt>
                    <dd class="mt-1 font-medium text-slate-800">
                        @if ($client)
                            <a href="{{ route('app.clients.show', $client) }}" class="transition hover:text-brand-700">{{ $client->name }}</a>
                        @else
                            <span class="text-slate-400">{{ __('app.common.unknown') }}</span>
                        @endif
                    </dd>
                </div>

                <div>
                    <dt class="text-xs text-slate-500">{{ __('app.requests.filter_due') }}</dt>
                    <dd class="mt-1 font-medium text-slate-800">
                        @if ($documentRequest->due_date)
                            <span class="{{ $isOverdue ? 'text-rose-600' : '' }}">{{ $formatDate($documentRequest->due_date) }}</span>
                            @if ($isOverdue)
                                <span class="ms-1.5 text-xs font-medium text-rose-600">{{ __('app.requests.overdue') }}</span>
                            @elseif ($isDueToday)
                                <span class="ms-1.5 text-xs font-medium text-amber-600">{{ __('app.requests.due_today') }}</span>
                            @elseif ($daysUntilDue !== null && $daysUntilDue <= 7)
                                <span class="ms-1.5 text-xs font-medium text-amber-600">{{ __('app.requests.due_in', ['days' => Number::format($daysUntilDue, locale: $locale)]) }}</span>
                            @endif
                        @else
                            <span class="font-normal text-slate-400">{{ __('app.requests.no_due_date') }}</span>
                        @endif
                    </dd>
                </div>

                <div>
                    <dt class="text-xs text-slate-500">{{ __('app.fields.locale') }}</dt>
                    <dd class="mt-1 font-medium text-slate-800">
                        {{ $documentRequest->locale === 'en' ? __('app.common.english') : __('app.common.arabic') }}
                    </dd>
                </div>

                <div>
                    <dt class="text-xs text-slate-500">{{ __('app.requests.template_used') }}</dt>
                    <dd class="mt-1 font-medium text-slate-800">
                        @if ($documentRequest->template)
                            {{ $documentRequest->template->localizedName($locale) }}
                        @else
                            {{ __('app.requests.no_template') }}
                        @endif
                    </dd>
                </div>

                <div>
                    <dt class="text-xs text-slate-500">{{ __('app.requests.created_at') }}</dt>
                    <dd class="mt-1 font-medium text-slate-800">{{ $formatDate($documentRequest->created_at, true) }}</dd>
                </div>

                @if ($isCompleted && $documentRequest->completed_at)
                    <div>
                        <dt class="text-xs text-slate-500">{{ __('app.requests.completed_at') }}</dt>
                        <dd class="mt-1 font-medium text-slate-800">{{ $formatDate($documentRequest->completed_at, true) }}</dd>
                    </div>
                @endif

                <div class="sm:col-span-2 lg:col-span-3">
                    <dt class="text-xs text-slate-500">{{ __('app.common.progress') }}</dt>
                    <dd class="mt-2">
                        <x-progress-bar :value="$progress" :color="$progress >= 100 ? 'green' : ($isOverdue ? 'red' : 'brand')" :label="__('app.requests.progress', ['done' => Number::format($doneRequired, locale: $locale), 'total' => Number::format($totalRequired, locale: $locale)])" />
                    </dd>
                </div>

                @if (filled($documentRequest->message))
                    <div class="sm:col-span-2 lg:col-span-3">
                        <dt class="text-xs text-slate-500">{{ __('app.requests.client_message') }}</dt>
                        <dd class="mt-1.5 whitespace-pre-line rounded-xl bg-slate-50 px-4 py-3 text-sm leading-6 text-slate-700">{{ $documentRequest->message }}</dd>
                    </div>
                @endif
            </dl>

            <p class="mt-5 border-t border-slate-100 pt-4 text-xs leading-5 text-slate-500">{{ __('app.requests.status_help') }}</p>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6" aria-labelledby="request-share-heading">
            <h2 id="request-share-heading" class="text-base font-semibold text-slate-900">{{ __('app.requests.share') }}</h2>

            @if (! $isActive)
                <div class="mt-4">
                    <x-alert variant="info">
                        {{ $isDraft ? __('app.requests.share_only_active') : __('app.requests.links_revoked') }}
                    </x-alert>
                </div>
            @else
                <div class="mt-4 space-y-5">
                    @if ($activeLink && $portalUrl)
                        <div>
                            <p class="text-sm font-medium text-slate-700">{{ __('app.requests.portal_link') }}</p>

                            <div class="mt-2 flex flex-col gap-2 sm:flex-row" x-data="{ copied: false }">
                                <label for="portal-link" class="sr-only">{{ __('app.requests.portal_link') }}</label>
                                <input
                                    id="portal-link"
                                    type="text"
                                    readonly
                                    value="{{ $portalUrl }}"
                                    dir="ltr"
                                    onfocus="this.select()"
                                    class="block w-full flex-1 rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-700 shadow-xs focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-brand-600"
                                >
                                <button
                                    type="button"
                                    class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-white px-4.5 py-2.5 text-sm font-semibold text-slate-700 ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                                    x-on:click="copyToClipboard(@js($portalUrl)).then((ok) => { if (ok) { copied = true; setTimeout(() => { copied = false; }, 2000); } })"
                                >
                                    <x-icon name="copy" class="size-4" />
                                    <span x-text="copied ? @js(__('app.common.copied')) : @js(__('app.requests.copy_link'))">{{ __('app.requests.copy_link') }}</span>
                                </button>
                            </div>

                            <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
                                <span>{{ __('app.requests.portal_link_help') }}</span>
                                <span class="font-medium text-slate-600">
                                    {{ $activeLink->expires_at ? __('app.requests.link_expires', ['date' => $formatDate($activeLink->expires_at)]) : __('app.requests.link_no_expiry') }}
                                </span>
                            </div>
                        </div>
                    @else
                        <x-alert variant="warning">{{ __('app.requests.link_inactive') }}</x-alert>
                    @endif

                    <div class="flex flex-wrap items-center gap-3 border-t border-slate-100 pt-5">
                        @if ($client?->email)
                            <form method="POST" action="{{ route('app.requests.remind', $documentRequest) }}">
                                @csrf
                                <x-button type="submit" variant="secondary">
                                    <x-icon name="mail" class="size-4" />
                                    {{ __('app.requests.email_reminder') }}
                                </x-button>
                            </form>
                        @else
                            <p class="text-sm text-slate-500">{{ __('app.requests.client_no_email') }}</p>
                        @endif

                        @if ($whatsappUrl)
                            <x-button :href="$whatsappUrl" variant="secondary" target="_blank" rel="noopener noreferrer">
                                <x-icon name="chat" class="size-4" />
                                {{ __('app.requests.whatsapp_reminder') }}
                            </x-button>
                        @elseif ($client)
                            <p class="text-sm text-slate-500">{{ __('app.requests.whatsapp_no_phone') }}</p>
                        @endif

                        @if (! $readOnly)
                            <form
                                method="POST"
                                action="{{ route('app.requests.regenerate', $documentRequest) }}"
                                onsubmit="return confirm({{ Js::from(__('app.requests.regenerate_confirm')) }})"
                            >
                                @csrf
                                <x-button type="submit" variant="danger-ghost">
                                    <x-icon name="link" class="size-4" />
                                    {{ __('app.requests.regenerate_link') }}
                                </x-button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6" aria-labelledby="request-items-heading">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div class="flex items-center gap-2.5">
                    <h2 id="request-items-heading" class="text-base font-semibold text-slate-900">{{ __('app.requests.items') }}</h2>
                    <x-badge>{{ Number::format($documentRequest->items->count(), locale: $locale) }}</x-badge>
                </div>

                <div class="flex flex-col items-start gap-1 sm:items-end">
                    @if ($totalFiles > 0)
                        <x-button :href="route('app.requests.zip', $documentRequest)" variant="secondary" size="sm">
                            <x-icon name="download" class="size-4" />
                            {{ __('app.requests.download_all') }}
                        </x-button>
                        <p class="text-xs text-slate-500">{{ __('app.requests.download_all_help') }}</p>
                    @else
                        <p class="text-xs text-slate-500">{{ __('app.requests.no_files_to_zip') }}</p>
                    @endif
                </div>
            </div>

            @if ($documentRequest->items->isEmpty())
                <div class="mt-5">
                    <x-empty-state icon="document" :title="__('app.requests.no_items')" />
                </div>
            @else
                <ol class="mt-5 space-y-3">
                    @foreach ($documentRequest->items as $item)
                        @php
                            $itemAnswered = $item->isAnswered();
                            $canRemoveItem = $isEditable && ! $readOnly && $item->files->isEmpty() && blank($item->response_value);
                        @endphp

                        <li class="rounded-xl border border-slate-200 p-4 sm:p-5">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div class="flex min-w-0 items-start gap-3">
                                    <span class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-bold text-slate-600" aria-hidden="true">
                                        {{ Number::format($loop->iteration, locale: $locale) }}
                                    </span>

                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-slate-900">{{ $item->title }}</p>

                                        @if (filled($item->description))
                                            <p class="mt-1 whitespace-pre-line text-sm leading-6 text-slate-500">{{ $item->description }}</p>
                                        @endif

                                        <div class="mt-2.5 flex flex-wrap items-center gap-1.5">
                                            <x-badge variant="brand">{{ $item->type->label() }}</x-badge>

                                            @if ($item->required)
                                                <x-badge variant="green">{{ __('app.requests.required') }}</x-badge>
                                            @else
                                                <x-badge variant="slate">{{ __('app.requests.optional') }}</x-badge>
                                            @endif

                                            @if ($itemAnswered)
                                                <x-badge variant="green">{{ __('app.requests.answered') }}</x-badge>
                                            @else
                                                <x-badge variant="amber">{{ __('app.requests.not_answered') }}</x-badge>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                @if ($canRemoveItem)
                                    <form
                                        method="POST"
                                        action="{{ route('app.requests.items.destroy', [$documentRequest, $item]) }}"
                                        onsubmit="return confirm({{ Js::from(__('app.requests.item_remove_confirm')) }})"
                                        class="shrink-0"
                                    >
                                        @csrf
                                        @method('DELETE')
                                        <x-button type="submit" variant="danger-ghost" size="sm">
                                            <x-icon name="trash" class="size-4" />
                                            {{ __('app.requests.remove') }}
                                        </x-button>
                                    </form>
                                @endif
                            </div>

                            <div class="mt-4 rounded-xl bg-slate-50 p-3.5 sm:ms-10">
                                @if ($item->type === ItemType::File)
                                    @if ($item->files->isNotEmpty())
                                        <p class="text-xs font-medium text-slate-500">{{ __('app.requests.files') }}</p>
                                        <ul class="mt-2 space-y-2">
                                            @foreach ($item->files as $file)
                                                <li class="flex flex-col gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                                                    <div class="flex min-w-0 items-center gap-2.5">
                                                        <x-icon name="document" class="size-4 shrink-0 text-slate-400" />
                                                        <div class="min-w-0">
                                                            <p class="break-all text-sm font-medium text-slate-800">{{ $file->original_name }}</p>
                                                            <p class="text-xs text-slate-500">{{ $file->humanSize() }}</p>
                                                        </div>
                                                    </div>

                                                    <div class="flex shrink-0 items-center gap-1">
                                                        @if ($file->isPreviewable())
                                                            <a
                                                                href="{{ route('app.requests.files.preview', [$documentRequest, $file]) }}"
                                                                target="_blank"
                                                                rel="noopener"
                                                                class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                                                            >
                                                                <x-icon name="eye" class="size-4" />
                                                                {{ __('app.requests.preview') }}
                                                            </a>
                                                        @endif

                                                        <a
                                                            href="{{ route('app.requests.files.download', [$documentRequest, $file]) }}"
                                                            class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-brand-700 transition hover:bg-brand-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                                                        >
                                                            <x-icon name="download" class="size-4" />
                                                            {{ __('app.requests.download') }}
                                                        </a>
                                                    </div>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @else
                                        <p class="text-sm text-slate-500">{{ __('app.requests.no_files') }}</p>
                                    @endif
                                @elseif ($item->type === ItemType::Checkbox)
                                    <p class="text-xs font-medium text-slate-500">{{ __('app.requests.response') }}</p>
                                    <p class="mt-1 text-sm font-medium {{ $itemAnswered ? 'text-slate-800' : 'text-slate-400' }}">
                                        {{ $itemAnswered ? __('app.common.yes') : __('app.common.no') }}
                                    </p>
                                @else
                                    <p class="text-xs font-medium text-slate-500">{{ __('app.requests.response') }}</p>
                                    @if ($itemAnswered)
                                        <p class="mt-1 whitespace-pre-line text-sm leading-6 text-slate-800" dir="auto">{{ $item->response_value }}</p>
                                    @else
                                        <p class="mt-1 text-sm text-slate-400">{{ __('app.requests.waiting_for_client') }}</p>
                                    @endif
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endif

            @if ($isEditable && ! $readOnly)
                <div class="mt-6 border-t border-slate-100 pt-5">
                    <h3 class="text-sm font-semibold text-slate-900">{{ __('app.requests.add_item') }}</h3>
                    <p class="mt-1 text-sm text-slate-500">{{ __('app.requests.add_item_help') }}</p>

                    <form method="POST" action="{{ route('app.requests.items.store', $documentRequest) }}" class="mt-4 space-y-4">
                        @csrf

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <x-input
                                    name="title"
                                    :label="__('app.fields.item_title')"
                                    :placeholder="__('app.requests.item_title_placeholder')"
                                    required
                                />
                            </div>

                            <div class="sm:col-span-2">
                                <x-textarea
                                    name="description"
                                    :label="__('app.fields.item_description')"
                                    rows="2"
                                />
                            </div>

                            <x-select
                                name="type"
                                :label="__('app.fields.item_type')"
                                :options="$itemTypes"
                                :selected="old('type', ItemType::File->value)"
                                required
                            />

                            <div class="flex items-end pb-2">
                                <x-checkbox
                                    name="required"
                                    :label="__('app.fields.required')"
                                    :checked="true"
                                />
                            </div>
                        </div>

                        <div class="flex justify-end">
                            <x-button type="submit" variant="secondary">
                                <x-icon name="plus" class="size-4" />
                                {{ __('app.requests.add_item') }}
                            </x-button>
                        </div>
                    </form>
                </div>
            @endif
        </section>

        <div class="grid gap-6 lg:grid-cols-2 lg:items-start">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6" aria-labelledby="request-reminders-heading">
                <h2 id="request-reminders-heading" class="text-base font-semibold text-slate-900">{{ __('app.requests.reminders') }}</h2>
                <p class="mt-1 text-xs leading-5 text-slate-500">
                    {{ __('app.requests.reminder_help', ['days' => implode(', ', (array) config('portal.reminder_days', [3, 7, 14])), 'time' => '09:00']) }}
                </p>

                @if ($errors->has('scheduled_at'))
                    <div class="mt-4">
                        <x-alert variant="error">{{ $errors->first('scheduled_at') }}</x-alert>
                    </div>
                @endif

                @if ($documentRequest->reminders->isEmpty())
                    <p class="mt-4 text-sm text-slate-500">{{ __('app.requests.no_reminders') }}</p>
                @else
                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead>
                                <tr class="text-start text-xs font-semibold text-slate-500">
                                    <th scope="col" class="py-2 pe-3 text-start font-semibold">{{ __('app.requests.reminder_type') }}</th>
                                    <th scope="col" class="px-3 py-2 text-start font-semibold">{{ __('app.requests.reminder_status') }}</th>
                                    <th scope="col" class="px-3 py-2 text-start font-semibold">{{ __('app.common.date') }}</th>
                                    <th scope="col" class="py-2 ps-3 text-start font-semibold">{{ __('app.common.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($documentRequest->reminders as $reminder)
                                    @php
                                        $reminderStatus = $reminderStatuses[$reminder->status->value] ?? ['label' => $reminder->status->value, 'variant' => 'slate'];
                                        $isPendingReminder = $reminder->status === ReminderStatus::Pending;
                                        $canManageReminder = $isPendingReminder && $isActive && ! $readOnly;
                                    @endphp

                                    <tr>
                                        <td class="py-3 pe-3 align-top">
                                            <p class="font-medium text-slate-800">
                                                {{ $reminder->type === ReminderType::Manual ? __('app.requests.reminder_manual') : __('app.requests.reminder_auto') }}
                                            </p>
                                            <p class="mt-0.5 text-xs text-slate-500">
                                                @if ($reminder->sent_at)
                                                    {{ __('app.requests.reminder_sent_at', ['date' => $formatDate($reminder->sent_at, true)]) }}
                                                @else
                                                    {{ __('app.requests.reminder_scheduled', ['date' => $formatDate($reminder->scheduled_at, true)]) }}
                                                @endif
                                            </p>
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3 align-top">
                                            <x-badge :variant="$reminderStatus['variant']">{{ $reminderStatus['label'] }}</x-badge>
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3 align-top text-xs text-slate-500" dir="auto">
                                            {{ $formatDate($reminder->sent_at ?? $reminder->scheduled_at, true) }}
                                        </td>
                                        <td class="py-3 ps-3 align-top">
                                            @if ($canManageReminder)
                                                <div class="flex flex-wrap items-start gap-2">
                                                    <details class="group">
                                                        <summary class="inline-flex cursor-pointer list-none items-center justify-center gap-1.5 rounded-xl bg-white px-3.5 py-2 text-[13px] font-semibold text-slate-700 ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 [&::-webkit-details-marker]:hidden">
                                                            <x-icon name="clock" class="size-4" />
                                                            {{ __('app.requests.reschedule_reminder') }}
                                                        </summary>
                                                        <form
                                                            method="POST"
                                                            action="{{ route('app.requests.reminders.update', [$documentRequest, $reminder]) }}"
                                                            class="mt-2 w-64 space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-3"
                                                        >
                                                            @csrf
                                                            @method('PATCH')
                                                            <div class="space-y-1">
                                                                <label for="reschedule-{{ $reminder->id }}" class="block text-xs font-medium text-slate-700">{{ __('app.requests.reminder_date') }}</label>
                                                                <input
                                                                    id="reschedule-{{ $reminder->id }}"
                                                                    name="scheduled_at"
                                                                    type="datetime-local"
                                                                    required
                                                                    value="{{ $reminder->scheduled_at->copy()->timezone($timezone)->format('Y-m-d\TH:i') }}"
                                                                    min="{{ now($timezone)->format('Y-m-d\TH:i') }}"
                                                                    class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-xs focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-brand-600"
                                                                >
                                                            </div>
                                                            <x-button type="submit" variant="secondary" size="sm">
                                                                {{ __('app.requests.reschedule_save') }}
                                                            </x-button>
                                                        </form>
                                                    </details>

                                                    <form
                                                        method="POST"
                                                        action="{{ route('app.requests.reminders.skip', [$documentRequest, $reminder]) }}"
                                                        onsubmit="return confirm({{ Js::from(__('app.requests.skip_confirm')) }})"
                                                    >
                                                        @csrf
                                                        <x-button type="submit" variant="danger-ghost" size="sm">
                                                            {{ __('app.requests.skip_reminder') }}
                                                        </x-button>
                                                    </form>
                                                </div>
                                            @else
                                                <span class="text-xs text-slate-400" aria-hidden="true">&mdash;</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if ($isActive && ! $readOnly)
                    <details class="mt-5 border-t border-slate-100 pt-4">
                        <summary class="inline-flex cursor-pointer list-none items-center justify-center gap-1.5 rounded-xl bg-brand-50 px-3.5 py-2 text-[13px] font-semibold text-brand-800 transition hover:bg-brand-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 [&::-webkit-details-marker]:hidden">
                            <x-icon name="plus" class="size-4" />
                            {{ __('app.requests.add_reminder') }}
                        </summary>
                        <form
                            method="POST"
                            action="{{ route('app.requests.reminders.store', $documentRequest) }}"
                            class="mt-3 space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-3.5"
                        >
                            @csrf
                            <p class="text-xs leading-5 text-slate-500">{{ __('app.requests.add_reminder_help') }}</p>
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                                <div class="space-y-1">
                                    <label for="new-reminder-scheduled-at" class="block text-xs font-medium text-slate-700">{{ __('app.requests.reminder_date') }}</label>
                                    <input
                                        id="new-reminder-scheduled-at"
                                        name="scheduled_at"
                                        type="datetime-local"
                                        required
                                        value="{{ now($timezone)->addDay()->setTime(9, 0)->format('Y-m-d\TH:i') }}"
                                        min="{{ now($timezone)->format('Y-m-d\TH:i') }}"
                                        class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-xs focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-brand-600 sm:w-52"
                                    >
                                </div>
                                <x-button type="submit" variant="secondary" size="sm">
                                    <x-icon name="plus" class="size-4" />
                                    {{ __('app.requests.add_reminder') }}
                                </x-button>
                            </div>
                        </form>
                    </details>
                @endif
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6" aria-labelledby="request-timeline-heading">
                <h2 id="request-timeline-heading" class="text-base font-semibold text-slate-900">{{ __('app.requests.timeline') }}</h2>

                @if ($documentRequest->activityLogs->isEmpty())
                    <p class="mt-4 text-sm text-slate-500">{{ __('app.requests.no_activity') }}</p>
                @else
                    <ol class="mt-4 space-y-4">
                        @foreach ($documentRequest->activityLogs as $log)
                            <li class="flex items-start gap-3">
                                <span class="mt-1.5 size-2 shrink-0 rounded-full bg-brand-500" aria-hidden="true"></span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-medium text-slate-800">{{ $log->event->label() }}</p>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        {{ __('app.requests.activity_by', ['name' => $log->actorName()]) }}
                                        <span aria-hidden="true">·</span>
                                        {{ $formatDate($log->created_at, true) }}
                                        @if ($log->ip)
                                            <span aria-hidden="true">·</span>
                                            <span dir="ltr">{{ $log->ip }}</span>
                                        @endif
                                    </p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
