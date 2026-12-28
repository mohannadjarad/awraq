@use('Illuminate\Support\Number')

@php
    $locale = app()->getLocale();
@endphp

<x-app-layout :title="__('app.templates.title')">
    <div class="space-y-8">
        <x-page-header :title="__('app.templates.title')" :subtitle="__('app.templates.subtitle')">
            <x-button :href="route('app.templates.create')">
                <x-icon name="plus" class="size-4" />
                {{ __('app.templates.add') }}
            </x-button>
        </x-page-header>

        <form method="GET" action="{{ route('app.templates.index') }}" class="flex flex-col gap-2 sm:flex-row" role="search">
            <input type="hidden" name="market" value="{{ $market->value }}">

            <div class="relative flex-1">
                <label for="template-search" class="sr-only">{{ __('app.common.search') }}</label>
                <input
                    id="template-search"
                    name="q"
                    type="search"
                    value="{{ $search }}"
                    placeholder="{{ __('app.templates.search_placeholder') }}"
                    class="block w-full rounded-xl border border-slate-300 bg-white py-2.5 pe-3.5 ps-10 text-sm text-slate-900 shadow-xs transition placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600"
                >
                <x-icon name="search" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
            </div>

            <div class="flex items-center gap-2">
                <x-button type="submit" variant="secondary">{{ __('app.common.search') }}</x-button>
                @if ($search !== '')
                    <x-button :href="route('app.templates.index', ['market' => $market->value])" variant="ghost">{{ __('app.common.reset') }}</x-button>
                @endif
            </div>
        </form>

        <section class="space-y-4" aria-labelledby="my-templates-heading">
            <div class="flex items-center gap-2.5">
                <h2 id="my-templates-heading" class="text-lg font-semibold text-slate-900">{{ __('app.templates.my_templates') }}</h2>
                <x-badge>{{ Number::format($myTemplates->count(), locale: $locale) }}</x-badge>
            </div>

            @if ($myTemplates->isEmpty())
                @if ($search !== '')
                    <x-empty-state icon="templates" :title="__('app.common.no_results')" />
                @else
                    <x-empty-state icon="templates" :title="__('app.templates.empty_my_title')" :body="__('app.templates.empty_my_body')">
                        <x-button :href="route('app.templates.create')" size="sm">
                            <x-icon name="plus" class="size-4" />
                            {{ __('app.templates.add') }}
                        </x-button>
                    </x-empty-state>
                @endif
            @else
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($myTemplates as $template)
                        @include('app.templates._card', ['template' => $template, 'isSystem' => false])
                    @endforeach
                </div>
            @endif
        </section>

        <section class="space-y-4" aria-labelledby="system-templates-heading">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-2.5">
                    <h2 id="system-templates-heading" class="text-lg font-semibold text-slate-900">{{ __('app.templates.system_library') }}</h2>
                    <x-badge>{{ Number::format($systemTemplates->count(), locale: $locale) }}</x-badge>
                </div>

                <nav class="flex flex-wrap gap-1.5" aria-label="{{ __('app.fields.market') }}">
                    @foreach ($markets as $value => $label)
                        @php $isActive = $market->value === $value; @endphp
                        <a
                            href="{{ route('app.templates.index', array_filter(['market' => $value, 'q' => $search !== '' ? $search : null])) }}"
                            @if ($isActive) aria-current="page" @endif
                            class="inline-flex items-center rounded-full px-3.5 py-1.5 text-sm font-medium ring-1 ring-inset transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 {{ $isActive ? 'bg-brand-700 text-white ring-brand-700' : 'bg-white text-slate-600 ring-slate-200 hover:bg-slate-50 hover:text-slate-900' }}"
                        >
                            {{ $label }}
                        </a>
                    @endforeach
                </nav>
            </div>

            @if ($systemTemplates->isEmpty())
                <x-empty-state icon="templates" :title="__('app.templates.empty_system')" />
            @else
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($systemTemplates as $template)
                        @include('app.templates._card', ['template' => $template, 'isSystem' => true])
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
