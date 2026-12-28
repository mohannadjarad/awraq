<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdatePreferencesRequest;
use Illuminate\Http\RedirectResponse;

class PreferencesController extends Controller
{
    public function update(UpdatePreferencesRequest $request): RedirectResponse
    {
        $locale = $request->validated('locale');

        $request->user()->forceFill(['locale' => $locale])->save();
        $request->session()->put('locale', $locale);

        app()->setLocale($locale);

        return redirect()
            ->route('app.settings.profile')
            ->with('success', __('app.settings.preferences_saved'));
    }
}
