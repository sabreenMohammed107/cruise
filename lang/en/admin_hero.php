<?php

// Admin → Homepage → Hero: one design for Arabic pages and one for English pages (step 64,
// admin/home-sections/hero-design.blade.php, HomeSection::imagePath()). The panel shows in English; Arabic in
// lang/ar/admin_hero.php (same keys).
return [
    'intro' => 'The hero has two designs: one for Arabic pages and one for English pages, each with a wide version for computers and an optional portrait version for phones. Put offer text in the design of its own language.',

    'ar_title' => 'Hero design — Arabic version',
    'ar_help' => 'Shown on Arabic pages. English pages show it too until an English design is uploaded below.',
    'en_title' => 'Hero design — English version',
    'en_help' => 'Shown on English pages instead of the Arabic design. Leave it empty to show the Arabic design there too.',

    'wide' => 'Desktop design (wide)',
    'portrait' => 'Phone & tablet design (portrait, optional)',
    'portrait_help' => 'Phones and portrait tablets show this design instead of the wide one, uncropped.',

    'upload_wide' => 'Upload a desktop design',
    'upload_portrait' => 'Upload a portrait design',
    'hint_wide' => 'JPG, PNG or WebP, up to 5 MB. Landscape, at least 1600 px wide (1920 × 1080 px recommended).',
    'calm_side_ar' => 'Keep the right part calm: the Arabic headline and buttons are written over it.',
    'calm_side_en' => 'Keep the left part calm: the English headline and buttons are written over it.',
    'hint_portrait' => 'JPG, PNG or WebP, up to 5 MB. Design it at 1080 × 1920 px (9:16), like a phone story.',
    'tips' => [
        'Top 58%: keep it calm (sky / sea) — the headline and buttons are written over it.',
        'Offer / campaign graphic: between 60% and 90% of the height, inside the middle 80% of the width (very small phones may trim the side edges a little).',
        'Bottom 8%: hidden under the search card.',
        'Put the offer\'s text in the photo description below too, for screen readers and search engines.',
    ],
    'zone_headline' => 'Headline & buttons',
    'zone_search' => 'Search card',
    'fallback_badge' => 'Arabic design',

    // What the page shows now
    'ar_wide_in_use' => '✓ Arabic design in use',
    'ar_wide_default' => 'No upload: showing the default photo',
    'ar_portrait_in_use' => '✓ Arabic portrait design in use on phones and portrait tablets',
    'ar_portrait_empty' => 'No portrait design: phones show the wide design, cropped',
    'en_wide_in_use' => '✓ English design in use on English pages',
    'en_wide_empty' => 'No English design yet: English pages show the Arabic design',
    'en_portrait_in_use' => '✓ English portrait design in use on phones and portrait tablets',
    'en_portrait_empty_wide' => 'No English portrait design: phones show the English wide design, cropped',
    'en_portrait_empty_ar' => 'No English portrait design: English pages show the Arabic one on phones until an English design is uploaded',

    'remove_ar_wide' => 'Remove the Arabic design and use the default photo again',
    'remove_ar_portrait' => 'Remove the Arabic portrait design (phones go back to the wide design)',
    'remove_en_wide' => 'Delete the English design (English pages go back to the Arabic design)',
    'remove_en_portrait' => 'Delete the English portrait design',

    'alt_title' => 'Photo description',
    'alt_label' => 'Description of the design',
    'alt_help' => 'Read out by screen readers and used by search engines. Describe each language\'s design in that language, including its offer text.',
];
