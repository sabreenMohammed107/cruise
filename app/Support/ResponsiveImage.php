<?php

namespace App\Support;

use Throwable;

/**
 * Smaller WebP copies of an uploaded photo, so phones don't download the full desktop image.
 *
 * generate() writes "{name}-{width}.webp" next to the original (e.g. uploads/home/home-hero-ab12cd-768.webp)
 * for every width in WIDTHS that is smaller than the original, plus a full-size WebP when the original is a
 * JPG/PNG (a 2 MB PNG becomes a few hundred KB); srcset() lists the copies that exist, for <img srcset> /
 * <source srcset>, with the original as the largest candidate only when there is no full-size copy. Plain GD only (no Composer package: live has no shell).
 * If GD can't read the file, there are simply no copies and the original is served as before.
 */
class ResponsiveImage
{
    public const WIDTHS = [480, 768, 1080, 1600, 2400];

    private const QUALITY = 80;

    /** Larger photos are skipped: GD needs ~5 bytes per pixel in memory. */
    private const MAX_PIXELS = 40_000_000;

    /** Make the smaller copies of a photo (path under public/). Replaces copies that already exist. */
    public static function generate(?string $path): void
    {
        $file = static::file($path);
        if ($file === null || ! function_exists('imagewebp')) {
            return;
        }

        try {
            $info = @getimagesize($file);
            if (! $info || $info[0] * $info[1] > self::MAX_PIXELS) {
                return;
            }
            @ini_set('memory_limit', '512M');

            $source = match ($info[2]) {
                IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
                IMAGETYPE_PNG => @imagecreatefrompng($file),
                IMAGETYPE_WEBP => @imagecreatefromwebp($file),
                default => false,
            };
            if (! $source) {
                return;
            }
            if ($info[2] === IMAGETYPE_JPEG) {
                $source = static::orient($source, $file);
            }

            $width = imagesx($source);
            $height = imagesy($source);
            $widths = array_filter(self::WIDTHS, fn (int $w) => $w < $width);
            if ($info[2] !== IMAGETYPE_WEBP) {
                $widths[] = $width;
            }
            foreach ($widths as $w) {
                $h = (int) round($height * $w / $width);
                $copy = imagecreatetruecolor($w, $h);
                imagealphablending($copy, false);
                imagesavealpha($copy, true);
                imagecopyresampled($copy, $source, 0, 0, 0, 0, $w, $h, $width, $height);
                imagewebp($copy, static::variant($file, $w), self::QUALITY);
                imagedestroy($copy);
            }
            imagedestroy($source);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** WebP copies webUrl() makes per request at most; the rest are made on later visits (or by media:webp). */
    private const COPIES_PER_REQUEST = 6;

    /**
     * A WebP copy, at most $width pixels wide, of a photo on this server (an asset() URL or a path under public/,
     * in uploads/ or assets/img/), for pages that show it smaller than its original: a card shows a 2 MB PNG at
     * 300px. The copy ("{name}-{width}.webp", the names generate() uses) is made the first time it is asked for,
     * a few per request so a page with many new photos is not held up. Photo URLs on other sites are returned as
     * they are, and so is the photo when no copy can be made.
     */
    public static function webUrl(?string $url, int $width = 1080, bool $force = false): ?string
    {
        $path = static::localPath($url);
        if ($path === null) {
            return $url;
        }
        if (is_file(public_path($variant = static::variant($path, $width)))) {
            return asset($variant);
        }
        $file = public_path($path);
        $size = @getimagesize($file);
        if (! $size || $size[0] * $size[1] > self::MAX_PIXELS || ($size[2] === IMAGETYPE_WEBP && $size[0] <= $width)) {
            return $url;
        }
        $w = min($width, $size[0]);
        $variant = static::variant($path, $w);
        if (is_file(public_path($variant))) {
            return asset($variant);
        }
        $request = request();
        $made = (int) $request->attributes->get('webp_copies_made', 0);
        if (! $force && $made >= self::COPIES_PER_REQUEST) {
            return $url;
        }
        $request->attributes->set('webp_copies_made', $made + 1);

        return static::makeCopy($file, $size, $w, public_path($variant)) ? asset($variant) : $url;
    }

    /** @param  list<string>  $urls */
    public static function webUrls(array $urls, int $width = 1080): array
    {
        return array_map(fn (string $url) => static::webUrl($url, $width), $urls);
    }

    /** Whether $path (under public/) is a WebP copy made from another photo next to it, not a photo of its own. */
    public static function isCopy(string $path): bool
    {
        if (! preg_match('/^(.+)-(\d+)\.webp$/i', $path, $m)) {
            return false;
        }
        foreach (['jpg', 'jpeg', 'png', 'webp', 'gif', 'JPG', 'JPEG', 'PNG'] as $ext) {
            if (is_file(public_path($m[1].'.'.$ext))) {
                return true;
            }
        }

        return false;
    }

    /** "https://site/uploads/a.jpg" or "uploads/a.jpg" → "uploads/a.jpg" when that image is on this server, else null. */
    private static function localPath(?string $url): ?string
    {
        if (! $url) {
            return null;
        }
        $base = rtrim(asset(''), '/').'/';
        if (str_starts_with($url, $base)) {
            $path = substr($url, strlen($base));
        } elseif (preg_match('#^https?://#i', $url)) {
            return null;
        } else {
            $path = ltrim($url, '/');
        }
        $path = rawurldecode(strtok($path, '?#'));

        return ! str_contains($path, '..') && preg_match('#^(uploads|assets/img)/.+\.(jpe?g|png|webp)$#i', $path) && is_file(public_path($path))
            ? $path : null;
    }

    /** Writes one WebP copy $w pixels wide; false when GD can't. */
    private static function makeCopy(string $file, array $size, int $w, string $target): bool
    {
        if (! function_exists('imagewebp')) {
            return false;
        }
        try {
            @ini_set('memory_limit', '512M');
            $source = match ($size[2]) {
                IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
                IMAGETYPE_PNG => @imagecreatefrompng($file),
                IMAGETYPE_WEBP => @imagecreatefromwebp($file),
                default => false,
            };
            if (! $source) {
                return false;
            }
            if ($size[2] === IMAGETYPE_JPEG) {
                $source = static::orient($source, $file);
            }
            $width = imagesx($source);
            $height = imagesy($source);
            $h = (int) round($height * $w / $width);
            $copy = imagecreatetruecolor($w, $h);
            imagealphablending($copy, false);
            imagesavealpha($copy, true);
            imagecopyresampled($copy, $source, 0, 0, 0, 0, $w, $h, $width, $height);
            $ok = imagewebp($copy, $target, self::QUALITY);
            imagedestroy($copy);
            imagedestroy($source);

            return $ok;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Whether the photo should have copies but has none yet (uploaded before this existed). */
    public static function missing(?string $path): bool
    {
        $file = static::file($path);
        if ($file === null) {
            return false;
        }
        $size = @getimagesize($file);

        return $size && $size[0] > self::WIDTHS[0] && ! is_file(static::variant($file, self::WIDTHS[0]));
    }

    /** "url-480 480w, url-768 768w, …, original 2000w", or null when the photo isn't an upload on disk. */
    public static function srcset(?string $path): ?string
    {
        $file = static::file($path);
        $size = $file ? @getimagesize($file) : false;
        if (! $size) {
            return null;
        }

        $candidates = [];
        foreach (self::WIDTHS as $w) {
            if ($w < $size[0] && is_file(static::variant($file, $w))) {
                $candidates[] = asset(static::variant($path, $w)).' '.$w.'w';
            }
        }
        $full = is_file(static::variant($file, $size[0])) ? static::variant($path, $size[0]) : $path;
        $candidates[] = asset($full).' '.$size[0].'w';

        return implode(', ', $candidates);
    }

    /** Height ÷ width of the photo (1.7778 for 1080×1920), or null. */
    public static function heightRatio(?string $path): ?float
    {
        $file = static::file($path);
        $size = $file ? @getimagesize($file) : false;

        return $size && $size[0] > 0 ? round($size[1] / $size[0], 4) : null;
    }

    /** Delete the copies of a photo (the original is deleted by the caller). */
    public static function delete(?string $path): void
    {
        $file = static::file($path);
        if ($file === null) {
            return;
        }
        $size = @getimagesize($file);
        foreach ([...self::WIDTHS, ...($size ? [$size[0]] : [])] as $w) {
            if (is_file($variant = static::variant($file, $w))) {
                @unlink($variant);
            }
        }
    }

    /** Absolute path of an existing file under public/, or null. */
    private static function file(?string $path): ?string
    {
        if (! $path || str_contains($path, '..')) {
            return null;
        }
        $file = public_path($path);

        return is_file($file) ? $file : null;
    }

    /** "dir/name.jpg" → "dir/name-768.webp" (works for public paths and absolute paths). */
    private static function variant(string $path, int $width): string
    {
        $info = pathinfo($path);

        return ($info['dirname'] === '.' ? '' : $info['dirname'].'/').$info['filename'].'-'.$width.'.webp';
    }

    /** Phone photos are often stored sideways with an EXIF "rotate" flag; apply it so the copies stand upright. */
    private static function orient(\GdImage $image, string $file): \GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($file) : false;
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $angle ? (imagerotate($image, $angle, 0) ?: $image) : $image;
    }
}
