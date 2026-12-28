<x-app-layout :title="__('app.settings.profile_title')">
    <div class="mx-auto max-w-4xl space-y-6">
        <x-page-header :title="__('app.settings.profile_title')" :subtitle="__('app.settings.profile_subtitle')" />

        <x-settings-tabs />

        <div class="grid gap-6 lg:grid-cols-2">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6 lg:col-span-2">
                <h2 class="text-base font-semibold text-slate-900">{{ __('app.settings.profile_title') }}</h2>

                @if (session('status') === 'profile-information-updated')
                    <div class="mt-4">
                        <x-alert variant="success">{{ __('app.settings.profile_updated') }}</x-alert>
                    </div>
                @endif

                <form method="POST" action="{{ route('user-profile-information.update') }}" class="mt-5 space-y-5">
                    @csrf
                    @method('PUT')

                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-input
                            name="name"
                            :label="__('app.fields.full_name')"
                            :value="$user->name"
                            required
                            autocomplete="name"
                            errorBag="updateProfileInformation"
                        />

                        <x-input
                            name="email"
                            type="email"
                            :label="__('app.fields.email')"
                            :value="$user->email"
                            required
                            autocomplete="email"
                            errorBag="updateProfileInformation"
                        />
                    </div>

                    @if (! $user->hasVerifiedEmail())
                        <p class="flex items-start gap-2 text-xs leading-5 text-amber-700">
                            <x-icon name="alert" class="mt-0.5 size-4 shrink-0" />
                            <span>{{ __('app.settings.email_unverified') }}</span>
                        </p>
                    @endif

                    <x-button type="submit">{{ __('app.common.save_changes') }}</x-button>
                </form>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6">
                <h2 class="text-base font-semibold text-slate-900">{{ __('app.settings.preferences') }}</h2>

                <form method="POST" action="{{ route('app.settings.preferences.update') }}" class="mt-5 space-y-5">
                    @csrf
                    @method('PUT')

                    <x-select
                        name="locale"
                        :label="__('app.fields.locale')"
                        :options="[
                            'ar' => __('app.common.arabic'),
                            'en' => __('app.common.english'),
                        ]"
                        :selected="$user->locale ?? app()->getLocale()"
                        :help="__('app.settings.preferences_help')"
                        required
                    />

                    <x-button type="submit">{{ __('app.common.save_changes') }}</x-button>
                </form>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6">
                <h2 class="text-base font-semibold text-slate-900">{{ __('app.settings.password_title') }}</h2>

                @if (session('status') === 'password-updated')
                    <div class="mt-4">
                        <x-alert variant="success">{{ __('app.settings.password_updated') }}</x-alert>
                    </div>
                @endif

                <form method="POST" action="{{ route('user-password.update') }}" class="mt-5 space-y-5">
                    @csrf
                    @method('PUT')

                    <x-input
                        name="current_password"
                        type="password"
                        :label="__('app.fields.current_password')"
                        required
                        autocomplete="current-password"
                        errorBag="updatePassword"
                    />

                    <x-input
                        name="password"
                        type="password"
                        :label="__('app.fields.new_password')"
                        :help="__('app.settings.password_help')"
                        required
                        autocomplete="new-password"
                        errorBag="updatePassword"
                    />

                    <x-input
                        name="password_confirmation"
                        type="password"
                        :label="__('app.fields.password_confirmation')"
                        required
                        autocomplete="new-password"
                        errorBag="updatePassword"
                    />

                    <x-button type="submit">{{ __('app.settings.password_title') }}</x-button>
                </form>
            </section>
        </div>
    </div>
</x-app-layout>
