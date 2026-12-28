@php
    $type = $type ?? 'unknown';
    $locale = in_array($locale ?? null, ['ar', 'en'], true) ? $locale : app()->getLocale();
    $office = $office ?? null;

    $messages = [
        'expired' => [
            'icon' => 'clock',
            'title' => __('app.portal.unavailable.expired_title'),
            'body' => __('app.portal.unavailable.expired_body'),
            'hint' => null,
        ],
        'revoked' => [
            'icon' => 'link',
            'title' => __('app.portal.unavailable.revoked_title'),
            'body' => __('app.portal.unavailable.revoked_body'),
            'hint' => null,
        ],
        'unavailable' => [
            'icon' => 'alert',
            'title' => __('app.portal.unavailable.unavailable_title'),
            'body' => __('app.portal.unavailable.unavailable_body'),
            'hint' => null,
        ],
        'rate_limited' => [
            'icon' => 'clock',
            'title' => __('app.portal.unavailable.rate_limited_title'),
            'body' => __('app.portal.unavailable.rate_limited_body'),
            'hint' => null,
        ],
        'unknown' => [
            'icon' => 'link',
            'title' => __('app.portal.unavailable.title'),
            'body' => __('app.portal.unavailable.contact'),
            'hint' => null,
        ],
    ];

    $message = $messages[$type] ?? $messages['unknown'];
@endphp

<x-portal-layout :office="$office" :locale="$locale" :switch-urls="$switchUrls ?? []">
    <section class="mx-auto max-w-md rounded-2xl border border-slate-200 bg-white p-6 text-center shadow-xs sm:p-8" aria-labelledby="portal-unavailable-title">
        <span class="mx-auto flex size-14 items-center justify-center rounded-full bg-slate-100 text-slate-500" aria-hidden="true">
            <x-icon :name="$message['icon']" class="size-7" />
        </span>

        <h1 id="portal-unavailable-title" class="mt-4 text-lg font-bold text-slate-900 sm:text-xl">{{ $message['title'] }}</h1>
        <p class="mt-2 text-sm leading-6 text-slate-600">{{ $message['body'] }}</p>

        @if ($message['hint'])
            <p class="mt-3 text-sm leading-6 text-slate-500">{{ $message['hint'] }}</p>
        @endif
    </section>
</x-portal-layout>
