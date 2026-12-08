<?php

/*
| Fixed words of the page templates (resources/views/pages/*.blade.php): breadcrumbs, page titles,
| in-page navigation, filters, buttons and screen-reader labels. Same keys in lang/ar/pages.php.
| Editable section copy lives in the database (Admin → Homepage / Cruise pages), not here.
*/

return [

    'brand' => 'Safer Cruise',

    'breadcrumb' => [
        'label' => 'Breadcrumb',
        'home' => 'Home',
        'cruises' => 'Cruises',
        'ship' => 'The ship',
        'destinations' => 'Destinations',
        'contact' => 'Contact us',
        'agents' => 'Become our agent',
        'guide' => 'Pre-boarding guide',
        'terms' => 'Terms & conditions',
    ],

    'home' => [
        'title' => 'AROYA Cruises from Alexandria & Istanbul | Book Online – Safer Cruise',
        'description' => 'Book AROYA cruises from Alexandria and Istanbul to Türkiye, Greece and Italy, 4 to 14 nights, with clear prices for adults, children and infants and a team that answers on WhatsApp.',
        'search_button' => 'Search cruises',
        'cabin_categories' => 'Cabin categories',
        'play_video' => 'Play video: :title',
        'previous_photo' => 'Previous photo',
        'next_photo' => 'Next photo',
        'previous_destinations' => 'Previous destinations',
        'next_destinations' => 'Next destinations',
        'destinations' => 'Destinations',
        'email' => 'Email address',
        'email_placeholder' => 'you@example.com',
        'subscribe' => 'Subscribe',
    ],

    'ship' => [
        'title' => 'The ship: :ship | Safer Cruise',
        'description' => "Meet :ship, Saudi Arabia's first cruise ship: specs, dining, pools, spa, cabins and onboard essentials.",
        'sections' => 'Sections',
        'nav' => [
            'about' => 'About the ship',
            'onboard' => 'Life on board',
            'cabins' => 'Cabins',
            'essentials' => 'Good to know',
            'faq' => 'Questions',
        ],
    ],

    'catalog' => [
        'title' => 'AROYA Cruise Dates & Prices 2026–2027 from Alexandria & Istanbul | Safer Cruise',
        'description' => 'Every AROYA departure from Alexandria and Istanbul, with prices per person and filters by port, date, nights and cabin.',
        'search_label' => 'Search by cruise name',
        'filters' => 'Filters',
        'clear_all' => 'Clear all',
        'close_filters' => 'Close filters',
        'departure_port' => 'Departure port',
        'dates' => 'Dates',
        'month' => 'Month',
        'any_month' => 'Any month',
        'departing_after' => 'Departing on or after',
        'nights' => 'Nights',
        'price' => 'Price per person',
        'up_to' => 'Up to',
        'cabin_type' => 'Cabin type',
        'ship' => 'Ship',
        'highlights' => 'Highlights',
        'show_results' => 'Show results',
        'sailings' => 'sailings',
        'sort_by' => 'Sort by',
        'sort' => [
            'popular' => 'Most popular',
            'date' => 'Departure date',
            'price_asc' => 'Price: low to high',
            'price_desc' => 'Price: high to low',
            'rating' => 'Guest rating',
        ],
        'layout' => 'Layout',
        'grid_view' => 'Grid view',
        'list_view' => 'List view',
        'pagination' => 'Pagination',
    ],

    'cruise' => [
        // Page title and description (App\Support\Seo::cruise): :nights, :nights_label, :ship, :from (departure port),
        // :stops (first two ports of call), :all_stops, :date (first departure), :price (from, per person), :cruise (its name)
        'seo_title' => ':nights-Night :ship Cruise from :from: :stops | :date',
        'seo_title_no_stops' => ':nights-Night :ship Cruise from :from | :date',
        'seo_description' => ':cruise: :nights_label aboard :ship from :from on :date, calling at :all_stops.',
        'seo_description_no_stops' => ':cruise: :nights_label aboard :ship from :from on :date.',
        'seo_price' => 'From :price per person.',
        'seo_cta' => 'Choose your cabin and book online, or message us on WhatsApp.',
        'nights_label' => '{1} 1 night|[2,*] :count nights',
        'and' => ' & ',
        'list_separator' => ', ',
        'copy_link' => 'Copy link to this cruise',
        'all_photos' => 'View all photos',
        'sections' => 'Sections',
        'nav' => [
            'overview' => 'Overview',
            'itinerary' => 'Itinerary',
            'cabins' => 'Cabins & prices',
            'amenities' => 'On board',
            'safety' => 'Health & safety',
        ],
        'departure_dates' => 'Departure dates',
        'expand_all' => 'Expand all',
        'booking_summary' => 'Booking summary',
        'choose_cabin' => 'Choose a cabin',
        'continue' => 'Continue',
    ],

    'destinations' => [
        'title' => 'AROYA Cruise Ports: Alexandria & Istanbul | Safer Cruise',
        'description' => 'The ports AROYA sails from, Alexandria and Istanbul, with the upcoming cruises from each to Türkiye, Greece and Italy and their prices.',
        'filter_country' => 'Filter by country',
        'ports' => 'Ports',
    ],

    'contact' => [
        'title' => 'Contact us | Safer Cruise',
        'description' => 'Questions about an AROYA cruise or your booking? Send the Safer Cruise team a message, call or WhatsApp us.',
        'heading' => 'Contact us',
        'intro' => 'Questions about a cruise, a cabin or your booking? Send us a message and our team will get back to you.',
        'form_title' => 'Send us a message',
        'fields' => [
            'name' => 'Full name',
            'email' => 'Email address',
            'phone' => 'Phone',
            'message' => 'Message',
        ],
        'placeholders' => [
            'name' => 'Your name',
            'email' => 'you@example.com',
            'message' => 'How can we help?',
        ],
        // Mobile number problems on this form (the empty field uses "The Phone field is required.")
        'phone_errors' => [
            'phone_digits' => 'Use digits only.',
            'phone_sa' => 'Saudi mobile numbers have 9 digits and start with 5.',
            'phone_eg' => 'Egyptian mobile numbers have 10 digits and start with 1.',
            'phone_length' => 'Enter a mobile number with 7 to 12 digits.',
            'dial' => 'Choose a country code.',
        ],
        'message_hint' => '10 to 2,000 characters.',
        'send' => 'Send message',
        'sent_title' => 'Thank you, your message has been sent.',
        'sent_body' => 'Our team will reply as soon as possible, usually within one working day.',
        'other_ways' => 'Other ways to reach us',
        'call' => 'Call us',
        'email_us' => 'Email us',
        'whatsapp' => 'WhatsApp',
        'whatsapp_body' => 'Chat with our team',
        'visit' => 'Our office',
    ],

    // Headings and texts of the page itself: Admin → Cruise pages → Become an agent
    'agents' => [
        'title' => 'Become our agent | Safer Cruise',
        'description' => 'Travel agencies: join the Safer agents program and sell AROYA Mediterranean cruises at agent prices, with a dedicated support team.',
        'fields' => [
            'company_name' => 'Company name',
            'country' => 'Country',
            'contact_name' => 'Contact person',
            'email' => 'Email address',
            'phone' => 'Mobile number',
        ],
        'placeholders' => [
            'company_name' => 'Your travel agency',
            'country' => 'Choose your country',
            'contact_name' => 'Full name',
            'email' => 'you@agency.com',
        ],
        'send' => 'Send application',
        'sent_title' => 'Thank you, your application has been received.',
        'sent_body' => 'Our partnerships team will review it and contact you soon.',
        // An agent account needs an email that has no account yet (App\Http\Requests\AgentRequest)
        'email_has_account' => 'This email already has an account on Safer Cruise. Apply with another email for your agency.',
        'email_already_applied' => 'There is already an application with this email. Our team will contact you soon.',
        // Company emails only, one agency per company domain (App\Rules\BusinessEmail, config/agents.php)
        'email_not_business' => 'Please use your company email address (for example name@your-agency.com). Personal emails such as Gmail, Yahoo, Hotmail or Outlook are not accepted.',
        'domain_taken' => 'Your company is already registered as an agent or has an application under review. Please contact us if you need another account.',
    ],

    // Headings and texts of the page itself: Admin → Cruise pages → Pre-boarding guide
    'guide' => [
        'title' => 'Pre-boarding guide | Safer Cruise',
        'description' => 'Everything to do before you board AROYA: visas for Türkiye, Egypt and Greece, check-in times, the Alexandria and Istanbul terminals, prohibited items and travelling with children.',
        'sections' => 'Sections',
        'nav' => [
            'visas' => 'Visas',
            'steps' => 'Steps',
            'checkin' => 'Check-in',
            'terminal' => 'Terminal',
            'terminals' => 'Terminals',
            'prohibited' => 'Prohibited items',
            'kids' => 'Kids & teens',
            'faq' => 'Questions',
        ],
        'mandatory' => 'Mandatory',
        'step' => 'Step :number',
        'open_link' => 'Official page',
        'download_form' => 'Download form',
        'explore_packages' => 'Explore packages',
        'new_tab' => '(opens in a new tab)',
        'search_label' => 'Search the questions',
        'no_results' => 'No question matches your search.',
    ],

    // Terms & conditions page (TermsController); the text itself: config/cruise_terms.php
    'terms' => [
        'title' => 'Terms & conditions | Safer Cruise',
        'description' => 'Booking terms and cancellation policy for AROYA cruises booked with Safer Cruise: payment, passports and visas, check-in, luggage, health, children and conduct on board.',
        'heading' => 'Terms & conditions',
        'updated' => 'Last updated :date',
        'contents' => 'Contents',
        'cancellation' => 'Cancellation policy',
        'questions' => 'Questions about these terms?',
        'contact' => 'Contact us',
        'guide' => 'Pre-boarding guide',
    ],

    // Hidden anti-spam field on public forms (partials.honeypot)
    'honeypot' => 'Leave this field empty',

];
