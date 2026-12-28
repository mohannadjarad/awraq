<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        $request->session()->put('locale', $locale);

        $user = $request->user();

        if ($user && $user->locale !== $locale) {
            $user->forceFill(['locale' => $locale])->save();
        }

        app()->setLocale($locale);

        $redirect = $request->query('redirect');

        // Only allow local relative paths to avoid open redirects.
        if (is_string($redirect)
            && $redirect !== ''
            && ! str_starts_with($redirect, '//')
            && ! str_contains($redirect, '\\')
            && ! preg_match('#^[a-z][a-z0-9+.\-]*:#i', $redirect)) {
            return redirect('/'.ltrim($redirect, '/'));
        }

        return $user
            ? redirect()->route('app.dashboard')
            : redirect()->route('home');
    }
}
