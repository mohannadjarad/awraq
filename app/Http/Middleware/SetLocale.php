<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        // A signed-in user's saved preference wins; guests use the session switch.
        $locale = $request->user()?->locale;

        if (! in_array($locale, ['ar', 'en'], true)) {
            $locale = $request->session()->get('locale');
        }

        if (! in_array($locale, ['ar', 'en'], true)) {
            $locale = config('app.locale', 'ar');
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
