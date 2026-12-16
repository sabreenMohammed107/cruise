<?php

namespace App\Models;

use App\Models\Concerns\HasArabicCopy;
use App\Support\MediaLibrary;
use App\Support\ResponsiveImage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Editable copy of one homepage section (config/home.php lists the sections and their fields).
 * Every text column has an Arabic twin ({field}_ar); links and the photo are shared.
 *
 * Image resolution order: uploaded photo (image_path, relative to public/) → the section's
 * default from config (an asset path or a photo of the ship) → none. Sections with the 'image_mobile' field
 * (the homepage hero) can also have a portrait photo for phones/portrait tablets (image_mobile_path).
 * Sections with 'image_en' / 'image_mobile_en' (the homepage hero, step 64) also have an English design
 * (image_path_en / image_mobile_path_en): image_path / image_mobile_path are then the Arabic design, which English
 * pages fall back to while no English design is uploaded.
 * Uploads get smaller WebP copies (App\Support\ResponsiveImage) for srcset.
 *
 * upload() / uploadUrl() / hasUpload() / hasMobileUpload() read one column (the admin form); imagePath(),
 * mobileImagePath() and the image*() helpers pick the photo for a language (default: the page's) for the site.
 */
class HomeSection extends Model
{
    use HasArabicCopy;

    public const TRANSLATABLE = ['eyebrow', 'title', 'body', 'primary_label', 'secondary_label', 'image_alt', 'caption_label', 'caption_value'];

    protected $fillable = [
        'page', 'key', 'eyebrow', 'eyebrow_ar', 'title', 'title_ar', 'body', 'body_ar',
        'primary_label', 'primary_label_ar', 'primary_url', 'secondary_label', 'secondary_label_ar', 'secondary_url',
        'image_path', 'image_mobile_path', 'image_path_en', 'image_mobile_path_en', 'image_alt', 'image_alt_ar', 'video_url', 'caption_label', 'caption_label_ar', 'caption_value', 'caption_value_ar',
        'is_visible',
    ];

    protected $attributes = ['page' => 'home', 'is_visible' => true];

    protected function casts(): array
    {
        return ['is_visible' => 'boolean'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(HomeSectionItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Settings of a page: name, public route and sections. The homepage is in config/home.php,
     * the other pages in config/pages.php.
     *
     * @return array{name: string, route: ?string, sections: array}|null
     */
    public static function pageConfig(string $page): ?array
    {
        if ($page === 'home') {
            return ['name' => 'Homepage', 'route' => 'home', 'sections' => config('home.sections')];
        }

        return config('pages.'.$page);
    }

    /** @return list<string> page keys: home, then config/pages.php in order */
    public static function pages(): array
    {
        return ['home', ...array_keys(config('pages', []))];
    }

    /**
     * Every section of a page in page order, keyed by key. A section with no row (database not
     * seeded yet) is built from its config defaults, so the page always renders.
     *
     * @return \Illuminate\Support\Collection<string, HomeSection>
     */
    public static function forPage(string $page): \Illuminate\Support\Collection
    {
        $rows = static::with('items')->where('page', $page)->get()->keyBy('key');

        return collect(static::pageConfig($page)['sections'] ?? [])->map(function (array $config, string $key) use ($rows, $page) {
            if ($rows->has($key)) {
                return $rows[$key];
            }
            $section = new static(['page' => $page, 'key' => $key] + $config['content']);
            $section->setRelation('items', new Collection(
                array_map(fn (array $item) => new HomeSectionItem($item), $config['items'] ?? [])
            ));

            return $section;
        });
    }

    /** @return \Illuminate\Support\Collection<string, HomeSection> */
    public static function forHome(): \Illuminate\Support\Collection
    {
        return static::forPage('home');
    }

    /** Section settings from config/home.php or config/pages.php. */
    public function config(?string $setting = null, mixed $default = null): mixed
    {
        $section = static::pageConfig($this->page ?? 'home')['sections'][$this->key] ?? null;

        return $setting === null ? ($section ?? $default) : data_get($section, $setting, $default);
    }

    /** Admin label for a column: the section's own name for it (config 'labels') or the default. */
    public function label(string $column, string $default): string
    {
        return $this->config('labels.'.$column, $default);
    }

    public function editUrl(): string
    {
        return $this->page === 'home'
            ? route('admin.home-sections.edit', $this->key)
            : route('admin.pages.edit', [$this->page, $this->key]);
    }

    public function name(): string
    {
        return $this->config('name', $this->key);
    }

    /** Whether the admin can edit a field group (eyebrow, title, body, primary, secondary, image, caption, items). */
    public function supports(string $field): bool
    {
        return in_array($field, $this->config('fields', []), true);
    }

    /** Whether the section's buttons take a link (the search and newsletter buttons submit a form). */
    public function hasLinks(): bool
    {
        return $this->config('link', true);
    }

    /** The uploaded file of one image column (relative to public/), or null when empty or the file is gone. */
    public function upload(string $column): ?string
    {
        $path = $this->getAttribute($column);

        return $path !== null && $path !== '' && is_file(public_path($path)) ? $path : null;
    }

    public function uploadUrl(string $column): ?string
    {
        return ($path = $this->upload($column)) ? asset($path) : null;
    }

    /** Whether the wide photo (image_path; the Arabic design of the hero) is an upload. */
    public function hasUpload(): bool
    {
        return $this->upload('image_path') !== null;
    }

    /** Whether the portrait photo (image_mobile_path; the Arabic design of the hero) is an upload. */
    public function hasMobileUpload(): bool
    {
        return $this->supports('image_mobile') && $this->upload('image_mobile_path') !== null;
    }

    /** Whether the section has an English design of its own (the hero) and $lang (default: the page's) is English. */
    private function englishDesign(?string $lang, string $field = 'image_en'): bool
    {
        return $this->supports($field) && ($lang ?? app()->getLocale()) === 'en';
    }

    /**
     * The uploaded wide photo shown in $lang: on English pages the English design when there is one, otherwise
     * image_path (the Arabic design, shared by both languages in sections without an English one).
     */
    public function imagePath(?string $lang = null): ?string
    {
        return ($this->englishDesign($lang) ? $this->upload('image_path_en') : null) ?? $this->upload('image_path');
    }

    /**
     * The uploaded portrait photo shown in $lang, or null (phones then show the wide photo). On English pages: the
     * English portrait design; without one, the Arabic portrait only while no English design is uploaded at all
     * (an English wide design, cropped, is better there than Arabic offer text).
     */
    public function mobileImagePath(?string $lang = null): ?string
    {
        if (! $this->supports('image_mobile')) {
            return null;
        }
        if ($this->englishDesign($lang, 'image_mobile_en')) {
            if ($path = $this->upload('image_mobile_path_en')) {
                return $path;
            }
            if ($this->englishDesign($lang) && $this->upload('image_path_en')) {
                return null;
            }
        }

        return $this->upload('image_mobile_path');
    }

    /** The wide photo of $lang: the upload, else the section's default from config (asset or ship photo), else null. */
    public function imageUrl(?string $lang = null): ?string
    {
        if ($path = $this->imagePath($lang)) {
            return asset($path);
        }
        $default = $this->config('image', []);
        if (isset($default['asset'])) {
            return asset($default['asset']);
        }
        if (isset($default['ship'])) {
            return MediaLibrary::url(Ship::first()?->getAttribute($default['ship']));
        }

        return null;
    }

    /** imageUrl() as a WebP copy at most $width wide (ResponsiveImage::webUrl): what the pages show. */
    public function imageWebUrl(int $width = 1600, ?string $lang = null): ?string
    {
        return ResponsiveImage::webUrl($this->imageUrl($lang), $width);
    }

    /** srcset of the uploaded photo (null for default photos: they have no copies). */
    public function imageSrcset(?string $lang = null): ?string
    {
        return ($path = $this->imagePath($lang)) ? ResponsiveImage::srcset($path) : null;
    }

    public function imageMobileSrcset(?string $lang = null): ?string
    {
        return ($path = $this->mobileImagePath($lang)) ? ResponsiveImage::srcset($path) : null;
    }

    /** Height ÷ width of the portrait photo; the hero box on phones takes that shape so the photo isn't cropped. */
    public function imageMobileHeightRatio(?string $lang = null): ?float
    {
        return ($path = $this->mobileImagePath($lang)) ? ResponsiveImage::heightRatio($path) : null;
    }

    /**
     * The 11-character video id of a YouTube link: youtube.com/watch?v=…, youtu.be/…, /embed/…, /shorts/…, /live/….
     * Null for anything else, so only YouTube videos are ever embedded.
     */
    public static function youtubeId(?string $url): ?string
    {
        $pattern = '~^(?:https?://)?(?:www\.|m\.)?(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})(?:[?&#/].*)?$~';

        return $url !== null && preg_match($pattern, trim($url), $m) ? $m[1] : null;
    }

    /**
     * Privacy-friendly player address of the section's video (no YouTube cookies until it plays), or null.
     * Starts muted (mute=1); the visitor can turn the sound on from the player.
     */
    public function videoEmbedUrl(): ?string
    {
        $id = static::youtubeId($this->video_url);

        return $id ? "https://www.youtube-nocookie.com/embed/{$id}?rel=0&mute=1" : null;
    }

    public function primaryHref(): string
    {
        return static::href($this->primary_url);
    }

    public function secondaryHref(): string
    {
        return static::href($this->secondary_url);
    }

    /** Stored links are site paths (/cruises), anchors (#ship) or full URLs. */
    public static function href(?string $url): string
    {
        if ($url === null || $url === '') {
            return '#';
        }

        return str_starts_with($url, '/') && ! str_starts_with($url, '//') ? url($url) : $url;
    }
}
