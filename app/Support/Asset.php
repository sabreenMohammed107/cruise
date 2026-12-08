<?php

namespace App\Support;

/**
 * URLs of the site's own scripts and stylesheets with a version, e.g. /assets/js/core.js?v=1760788875.
 * The version is the file's modification time, so a deploy changes the URL and browsers fetch the new
 * file instead of running a cached copy (IIS sends no Cache-Control header for static files).
 * Blade: @asset('assets/js/core.js').
 */
class Asset
{
    public static function url(string $path): string
    {
        $file = public_path($path);

        return asset($path).(is_file($file) ? '?v='.filemtime($file) : '');
    }

    /**
     * A stylesheet's text, to put in a <style> in the page itself: the page can be drawn without waiting for one
     * more request (on the live server each static file takes about a second to start arriving). Empty when the
     * file is missing. Only for the site's own CSS, which has no relative url() (data: URIs only).
     */
    public static function inlineCss(string $path): string
    {
        $file = public_path($path);
        // without its comments (theme.css explains itself at length; the page needn't carry that)
        $css = is_file($file) ? (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($file)) : '';

        return str_ireplace('</style', '<\/style', $css);
    }
}
