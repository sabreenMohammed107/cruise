<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Onboard packages on the pre-boarding guide now have a Link field (config/pages.php → guide → packages: item_links),
 * shown as an "Explore packages" link that opens in a new tab. Before, staff pasted the AROYA page into the card's
 * text, so the raw https://… address showed on the page (in Arabic after "يمكنك معرفة جميع الباقات من خلال نسخ الرابط:").
 *
 * For each package card:
 *  - a http(s) address in text / text_ar moves to `url` (only when `url` is empty or already that address), and is
 *    removed from both texts; what is left is kept, unless it is empty or only a lead-in to the link (ends with ":").
 *  - a card still without a link and without text gets the AROYA page for its default English title.
 * Other cards, texts and links set by staff are left as they are.
 */
return new class extends Migration
{
    private const DEFAULT_LINKS = [
        'AROYA Net packages' => 'https://cruisearoya.com/explore-aroya/packages/internet-packages/',
        'Beverage packages' => 'https://cruisearoya.com/explore-aroya/packages/drinks-packages/',
        'Restaurant packages' => 'https://cruisearoya.com/explore-aroya/packages/dining-packages/',
    ];

    private const URL = '~https?://[^\s<>"\']+~i';

    public function up(): void
    {
        $sectionIds = DB::table('home_sections')->where('page', 'guide')->where('key', 'packages')->pluck('id');

        foreach (DB::table('home_section_items')->whereIn('home_section_id', $sectionIds)->get() as $item) {
            $found = $this->firstUrl($item->text) ?? $this->firstUrl($item->text_ar);
            $current = trim((string) $item->url);

            if ($found !== null && ($current === '' || $current === $found)) {
                DB::table('home_section_items')->where('id', $item->id)->update([
                    'url' => $found,
                    'text' => $this->withoutUrls($item->text),
                    'text_ar' => $this->withoutUrls($item->text_ar),
                ]);
            } elseif ($found === null && $current === '' && blank($item->text) && blank($item->text_ar)
                && isset(self::DEFAULT_LINKS[$item->title])) {
                DB::table('home_section_items')->where('id', $item->id)->update(['url' => self::DEFAULT_LINKS[$item->title]]);
            }
        }
    }

    /** Data clean-up only: the links stay in the Link field (putting them back in the text would show raw URLs again). */
    public function down(): void {}

    private function firstUrl(?string $text): ?string
    {
        return preg_match(self::URL, (string) $text, $m) ? rtrim($m[0], '.,;:)]') : null;
    }

    private function withoutUrls(?string $text): ?string
    {
        $left = trim(preg_replace(self::URL, '', (string) $text));

        return ($left === '' || preg_match('/[:：]$/u', $left)) ? null : $left;
    }
};
