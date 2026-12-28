<?php

namespace App\Providers;

use App\Http\Middleware\ResolvePortalLink;
use App\Models\PortalLink;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Portal pages: 60 requests per minute per IP.
        RateLimiter::for('portal', function (Request $request) {
            return Limit::perMinute(60)
                ->by((string) $request->ip())
                ->response(function (Request $request, array $headers) {
                    $token = (string) $request->route('token');
                    $link = $token !== '' ? PortalLink::findByToken($token) : null;
                    $documentRequest = $link?->resolveRequest();

                    $locale = ResolvePortalLink::resolveLocale($request, $link, $documentRequest);
                    app()->setLocale($locale);

                    $response = $request->expectsJson()
                        ? response()->json(['message' => __('app.portal.errors.rate_limited')], 429, $headers)
                        : response()->view('portal.unavailable', [
                            'type' => 'rate_limited',
                            'locale' => $locale,
                            'token' => $token,
                            'office' => $documentRequest?->office,
                            'switchUrls' => ResolvePortalLink::switchUrls($token),
                        ], 429, $headers);

                    return ResolvePortalLink::withSecurityHeaders($response);
                });
        });

        // Portal uploads (Livewire temporary upload endpoint): 20 per minute per IP.
        RateLimiter::for('portal-uploads', function (Request $request) {
            return Limit::perMinute(20)
                ->by((string) $request->ip())
                ->response(function (Request $request, array $headers) {
                    return response()->json(['message' => __('app.portal.errors.rate_limited')], 429, $headers);
                });
        });
    }
}
