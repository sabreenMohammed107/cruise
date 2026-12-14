<?php

// Admin → Offers → Promo codes & flash offers: where a code works (step 58, App\Admin\Resources\PromoCodeResource).
// The panel shows in English; Arabic in lang/ar/admin_promo_codes.php (same keys).
return [
    'heading' => 'Where & which cruises',
    'heading_help' => 'Optional, the same conditions as the offers. Leave everything as it is for every cruise and cabin. '
        .'With conditions, the code works only when all of them are met; the pop-up says where it works.',

    'applies_to' => [
        'label' => 'Cruises & sailings',
        'all' => 'All cruises',
        'some' => 'Specific cruises / sailings',
        'help' => 'All cruises: every cruise and departure, new ones included. Specific: choose below.',
        'field' => 'Cruises and sailings',
        'field_help' => 'Open a cruise and tick "All sailings of this cruise" for all its departures, new ones too; or tick only some of its sailings (departure dates).',
        'required' => 'Tick a cruise or some sailings for this code, or choose "All cruises".',
    ],

    'dates' => [
        'switch' => 'Only some departure dates',
        'help' => 'Only sailings departing between these dates, e.g. 1 Nov 2026 – 1 Mar 2027 for the winter season.',
        'from' => 'Sailing from',
        'from_help' => 'First departure date covered. Empty = no start.',
        'until' => 'Sailing until (included)',
        'until_help' => 'Last departure date covered. Empty = no end.',
        'required' => 'Set the first or the last departure date of this code (or both).',
        'order' => '"Sailing until" must be the same as or after "Sailing from".',
    ],

    'nights' => [
        'switch' => 'Specific cruise length',
        'help' => 'Only cruises of these lengths, e.g. 7 nights.',
        'field' => 'Nights',
        'required' => 'Tick the cruise lengths of this code.',
    ],

    'ports' => [
        'switch' => 'Only specific departure ports',
        'help' => 'Only cruises departing from these ports (e.g., Alexandria or Istanbul).',
        'field' => 'Departure ports',
        'required' => 'Tick the departure ports of this code.',
    ],

    'cabins' => [
        'switch' => 'Only some cabin types',
        'help' => 'Every cabin of the booking must be one of these types, e.g. suites only.',
        'field' => 'Cabin types',
        'required' => 'Tick the cabin types of this code.',
    ],

    'list_column' => 'Applies to',
    'everywhere' => 'All cruises',
];
