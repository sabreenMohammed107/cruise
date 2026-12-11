<?php

// Admin → Cruises: "Pause All Cruise Bookings" (App\Support\BookingPause, Admin\BookingPauseController) and the
// warning banner shown on every admin page while bookings are paused. The panel shows in English; Arabic in
// lang/ar/admin_booking_pause.php (same keys).
return [
    // The switch on the cruises list
    'label' => 'Pause All Cruise Bookings (B2C & B2B Price Update Mode)',
    'help' => 'While on, nobody can book: guests, customers, travel agents (B2B) and the website chat are all refused, '
        .'on the website and on the server. Cruises, sailings and prices can still be browsed. Turn it on before you '
        .'update prices or schedules, and off when you are done.',
    'state_on' => 'Paused',
    'state_off' => 'Bookings open',
    'save' => 'Save',
    'saved_on' => 'All cruise bookings are paused (B2C & B2B). Turn this off when prices and schedules are updated.',
    'saved_off' => 'Cruise bookings are open again for everyone.',

    // Banner (every admin page while paused)
    'banner_title' => 'All cruise bookings are paused — Price Update Mode',
    'banner_text' => 'Every B2C and B2B booking is frozen: guests, customers, travel agents and the website chat cannot book. '
        .'Visitors can still browse cruises and prices.',
    'banner_since' => 'Paused since :time',
    'banner_by' => 'by :name',
    'resume' => 'Resume bookings',

    // One cruise (cruises.is_booking_paused): the cruises list's column and button, and the cruise form
    'cruise_column' => 'Bookings',
    'cruise_field' => 'Pause Bookings for this Cruise',
    'cruise_help' => 'The cruise stays on the website (details, itinerary and prices), but none of its dates can be booked '
        .'by guests, customers, travel agents or the website chat. Other cruises are not affected.',
    'cruise_badge_paused' => 'Bookings Paused',
    'cruise_badge_open' => 'Open',
    'cruise_pause' => 'Pause',
    'cruise_resume' => 'Resume',
    'cruise_saved_on' => 'Bookings paused for “:cruise”. The cruise is still on the website; resume when its prices are updated.',
    'cruise_saved_off' => 'Bookings are open again for “:cruise”.',
    'cruise_all_paused' => 'All bookings are paused (whole site)',
];
