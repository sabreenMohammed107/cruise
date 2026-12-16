<?php

namespace App\Console\Commands;

use App\Models\HomeSection;
use App\Models\Ship;
use App\Support\MediaLibrary;
use App\Support\ResponsiveImage;
use Illuminate\Console\Command;

/**
 * Makes now every WebP copy the pages ask for (ResponsiveImage::webUrl), instead of a few per visit.
 * Run once after deploying the WebP change; new uploads get theirs when they are uploaded.
 */
class MakeWebpCopies extends Command
{
    protected $signature = 'media:webp';

    protected $description = 'Make the smaller WebP copies of the photos the website shows (cards, galleries, page photos)';

    public function handle(): int
    {
        $made = 0;
        $values = collect(MediaLibrary::usedValues())
            ->merge(HomeSection::all()->flatMap(fn (HomeSection $s) => [$s->imageUrl('ar'), $s->imageUrl('en')])) // the hero has a design per language
            ->filter()->unique();

        foreach ($values as $value) {
            $url = MediaLibrary::url($value) ?? $value;
            foreach ([768, 1080, 1600] as $width) {
                if (ResponsiveImage::webUrl($url, $width, force: true) !== $url) {
                    $made++;
                }
            }
        }

        $this->info("{$values->count()} photos checked, {$made} WebP copies in place.");

        return self::SUCCESS;
    }
}
