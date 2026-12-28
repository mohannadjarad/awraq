<?php

namespace App\Http\Middleware;

use App\Models\DocumentRequest;
use App\Models\PortalLink;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the no-login portal link from the opaque token in the URL.
 *
 * The token is looked up by its sha256 hash, the tenant is derived only from
 * the link's request chain (never from request input), and every response
 * carries noindex / no-referrer headers so portal pages never end up in
 * search engines or leak the token through the Referer header.
 */
class ResolvePortalLink
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->route('token');
        $link = $token !== '' ? PortalLink::findByToken($token) : null;
        $documentRequest = $link?->resolveRequest();

        $locale = self::resolveLocale($request, $link, $documentRequest);
        app()->setLocale($locale);

        $queryLocale = $request->query('lang');

        if ($link && is_string($queryLocale) && in_array($queryLocale, ['ar', 'en'], true)) {
            $request->session()->put(self::localeSessionKey($link), $locale);
        }

        $context = [
            'locale' => $locale,
            'token' => $token,
            'office' => $documentRequest?->office,
            'switchUrls' => self::switchUrls($token),
        ];

        if (! $link) {
            return $this->unavailable($context + ['type' => 'unknown'], 404);
        }

        if ($link->isRevoked()) {
            return $this->unavailable($context + ['type' => 'revoked'], 410);
        }

        if ($link->isExpired()) {
            return $this->unavailable($context + ['type' => 'expired'], 410);
        }

        if (! $documentRequest) {
            return $this->unavailable($context + ['type' => 'unknown'], 404);
        }

        if (! $documentRequest->isActive() && ! $documentRequest->isCompleted()) {
            return $this->unavailable($context + ['type' => 'unavailable'], 410);
        }

        $request->attributes->set('portal_link', $link);
        $request->attributes->set('portal_request', $documentRequest);
        $request->attributes->set('portal_locale', $locale);
        $request->attributes->set('portal_switch_urls', $context['switchUrls']);

        return self::withSecurityHeaders($next($request));
    }

    /**
     * Resolve the portal language: explicit ?lang= switch, then the visitor's
     * saved choice for this link, then the request locale, then the office
     * default and finally the application locale.
     */
    public static function resolveLocale(Request $request, ?PortalLink $link, ?DocumentRequest $documentRequest): string
    {
        $query = $request->query('lang');

        if (is_string($query) && in_array($query, ['ar', 'en'], true)) {
            return $query;
        }

        if ($link) {
            $saved = $request->session()->get(self::localeSessionKey($link));

            if (is_string($saved) && in_array($saved, ['ar', 'en'], true)) {
                return $saved;
            }
        }

        $candidates = [
            $documentRequest?->locale,
            $documentRequest?->office?->default_locale,
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && in_array($candidate, ['ar', 'en'], true)) {
                return $candidate;
            }
        }

        if (! $link) {
            $sessionLocale = $request->session()->get('locale');

            if (is_string($sessionLocale) && in_array($sessionLocale, ['ar', 'en'], true)) {
                return $sessionLocale;
            }
        }

        $appLocale = config('app.locale');

        return is_string($appLocale) && in_array($appLocale, ['ar', 'en'], true) ? $appLocale : 'ar';
    }

    public static function localeSessionKey(PortalLink $link): string
    {
        return 'portal.locale.'.$link->id;
    }

    /**
     * @return array{ar: string, en: string}|array{}
     */
    public static function switchUrls(string $token): array
    {
        if ($token === '') {
            return [];
        }

        $base = route('portal.show', ['token' => $token]);

        return [
            'ar' => $base.'?lang=ar',
            'en' => $base.'?lang=en',
        ];
    }

    public static function withSecurityHeaders(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function unavailable(array $context, int $status): Response
    {
        return self::withSecurityHeaders(response()->view('portal.unavailable', $context, $status));
    }
}
