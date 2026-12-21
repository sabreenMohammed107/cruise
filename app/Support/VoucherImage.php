<?php

namespace App\Support;

use App\Models\Cruise;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The cruise's photo on the voucher (booking/confirmation.blade.php), from this site (route voucher.photo): a JPEG
 * at most WIDTH pixels wide, read from public/ when the photo is on this server, or fetched once from the other
 * site and kept (cached). Same site, so the PDF the guest downloads (drawn in the browser by html-to-image, which
 * turns it into a data: URI first) always has it; a link to another site might not be readable by the browser.
 *
 * Made once and cached (a photo on this server: until it is replaced; a link: 30 days; a link that failed: tried
 * again after an hour). The voucher page itself never waits for another site: only the photo's own request does.
 */
final class VoucherImage
{
    public const WIDTH = 1200;

    private const QUALITY = 80;

    /** Largest photo read (bytes) */
    private const MAX_BYTES = 15 * 1024 * 1024;

    private const RETRY_AFTER = 60 * 60;

    /**
     * The photo's URL on this site for the voucher, or null when the cruise has none (or its file on this server is
     * gone). ?v= changes when the photo does, so browsers never keep an old one.
     */
    public static function url(Cruise $cruise): ?string
    {
        $image = trim((string) $cruise->image);
        if ($image === '') {
            return null;
        }
        $file = self::localFile($image);
        if (! $file && ! MediaLibrary::isUrl($image)) {
            return null;
        }

        return route('voucher.photo', ['cruise' => $cruise, 'v' => substr(self::key($image, $file), -10)]);
    }

    /** The JPEG of a photo value (path under public/ or URL), or null when it can't be read. */
    public static function jpeg(?string $image): ?string
    {
        $image = trim((string) $image);
        if ($image === '') {
            return null;
        }
        $file = self::localFile($image);
        $key = self::key($image, $file);

        $cached = Cache::get($key);
        if (is_string($cached)) {
            return $cached === '' ? null : base64_decode($cached);
        }

        $jpeg = self::make($image, $file);
        // base64 in the cache: the database cache store keeps text
        Cache::put($key, $jpeg === null ? '' : base64_encode($jpeg),
            $jpeg === null ? now()->addSeconds(self::RETRY_AFTER) : ($file ? null : now()->addDays(30)));

        return $jpeg;
    }

    private static function key(string $image, ?string $file): string
    {
        return 'voucher-image:'.sha1($image.'|'.($file ? filemtime($file) : ''));
    }

    /** "uploads/a.jpg", "/uploads/a.jpg" or this site's own URL to it → the file under public/, else null. */
    private static function localFile(string $image): ?string
    {
        $base = rtrim(asset(''), '/').'/';
        if (str_starts_with($image, $base)) {
            $path = substr($image, strlen($base));
        } elseif (MediaLibrary::isUrl($image)) {
            return null;
        } else {
            $path = ltrim($image, '/');
        }
        $path = rawurldecode(strtok($path, '?#'));
        if ($path === '' || str_contains($path, '..')) {
            return null;
        }
        $file = public_path($path);

        return is_file($file) ? $file : null;
    }

    private static function make(string $image, ?string $file): ?string
    {
        try {
            if ($file) {
                $bytes = filesize($file) <= self::MAX_BYTES ? file_get_contents($file) : false;
            } elseif (MediaLibrary::isUrl($image)) {
                $response = Http::timeout(8)->get($image);
                $bytes = $response->successful() && strlen($response->body()) <= self::MAX_BYTES ? $response->body() : false;
            } else {
                return null;
            }

            return is_string($bytes) && $bytes !== '' ? self::shrink($bytes) : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Any JPEG / PNG / WebP / GIF → a JPEG at most WIDTH wide. */
    private static function shrink(string $bytes): ?string
    {
        if (! function_exists('imagecreatefromstring') || ! @getimagesizefromstring($bytes)) {
            return null;
        }
        @ini_set('memory_limit', '512M');
        $source = @imagecreatefromstring($bytes);
        if (! $source) {
            return null;
        }
        $width = imagesx($source);
        $height = imagesy($source);
        $w = min(self::WIDTH, $width);
        $h = max(1, (int) round($height * $w / $width));
        $copy = imagecreatetruecolor($w, $h);
        // Transparent PNG areas on white, not black
        imagefill($copy, 0, 0, imagecolorallocate($copy, 255, 255, 255));
        imagecopyresampled($copy, $source, 0, 0, 0, 0, $w, $h, $width, $height);
        ob_start();
        imagejpeg($copy, null, self::QUALITY);
        $jpeg = (string) ob_get_clean();
        imagedestroy($copy);
        imagedestroy($source);

        return $jpeg === '' ? null : $jpeg;
    }
}
