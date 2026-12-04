<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Website language from the sc_lang cookie ("ar" or "en"), set by the header's عربي button (core.js); without the
 * cookie, config('cruise.default_locale') (Arabic). The admin panel always stays in English.
 */
class SetLocale
{
    public const COOKIE = 'sc_lang';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('admin', 'admin/*')) {
            app()->setLocale('en');

            return $next($request);
        }

        // A link that names its language (?lang=en|ar, e.g. the policy link in the booking email, step 43) wins and
        // is remembered like the header button; then the visitor's choice; before they make one, the site default
        // (config/cruise.php default_locale)
        $asked = $request->query('lang');
        $asked = in_array($asked, ['ar', 'en'], true) ? $asked : null;
        $lang = $asked ?? $request->cookie(self::COOKIE);
        if (! in_array($lang, ['ar', 'en'], true)) {
            $lang = config('cruise.default_locale') === 'en' ? 'en' : 'ar';
        }
        app()->setLocale($lang);

        $response = $next($request);
        if ($asked && $asked !== $request->cookie(self::COOKIE)) {
            // Same cookie as core.js writes (a year, whole site, readable by the script)
            $response->headers->setCookie(cookie(self::COOKIE, $asked, 60 * 24 * 365, '/', null, null, false, false, 'lax'));
        }

        return $response;
    }
}
