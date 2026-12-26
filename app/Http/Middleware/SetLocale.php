<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    // Remembers the last used language of the browser, so guest pages keep it after logout or session expiry
    public const string COOKIE = 'yaffa_language';

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // The user setting wins, then the choice made on a guest page, then the language last used in this browser
        $language = $this->supported($request->user()?->language)
            ?? $this->supported($request->query('language'))
            ?? $this->supported($request->cookie(self::COOKIE));

        if ($language === null) {
            return $next($request);
        }

        app()->setLocale($language);
        $response = $next($request);

        // No session means a token request of an API client, which has no use for the cookie
        if ($request->hasSession() && $request->cookie(self::COOKIE) !== $language) {
            $response->headers->setCookie(Cookie::forever(self::COOKIE, $language));
        }

        return $response;
    }

    private function supported(mixed $language): ?string
    {
        return is_string($language) && array_key_exists($language, config('app.available_languages')) ? $language : null;
    }
}
