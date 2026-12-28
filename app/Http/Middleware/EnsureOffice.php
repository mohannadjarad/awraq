<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureOffice
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        if (! $user->office_id || ! $user->office) {
            Auth::logout();

            return redirect()->route('login')->withErrors([
                'email' => __('app.auth.no_office'),
            ]);
        }

        return $next($request);
    }
}
