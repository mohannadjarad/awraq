@php
    $tabs = [
        ['route' => 'app.settings.office', 'active' => request()->routeIs('app.settings.office'), 'label' => __('app.nav.office_settings'), 'icon' => 'building'],
        ['route' => 'app.settings.profile', 'active' => request()->routeIs('app.settings.profile'), 'label' => __('app.nav.profile'), 'icon' => 'user'],
    ];
@endphp

<nav {{ $attributes->class(['flex gap-1 overflow-x-auto border-b border-slate-200']) }} aria-label="{{ __('app.settings.title') }}">
    @foreach ($tabs as $tab)
        <a
            href="{{ route($tab['route']) }}"
            @if ($tab['active']) aria-current="page" @endif
            class="inline-flex shrink-0 items-center gap-2 border-b-2 px-4 py-2.5 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 {{ $tab['active'] ? 'border-brand-600 text-brand-800' : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-800' }}"
        >
            <x-icon :name="$tab['icon']" class="size-4" />
            {{ $tab['label'] }}
        </a>
    @endforeach
</nav>
