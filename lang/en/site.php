<?php

/*
| Fixed website words (not editable in the admin). Blade prints them with @bi('site.…'), which outputs English
| and Arabic side by side; the page scripts read the same file from SC_DATA.i18n through SC.t() / SC.tc().
| Plural strings use Laravel's trans_choice format, which SC.tc() understands too.
*/

return [

    // Logo text (partials/logo.blade.php: header, mobile menu, footer; also the booking emails' header and the report
    // print page): "Safer" + "Cruise" in two colours, then the line under it. Arabic: "سافر كروز / من سافر ترافيل".
    'brand' => [
        'first' => 'Safer',
        'second' => 'Cruise',
        'tagline' => 'by safer.travel',
        'parent' => 'safer.travel',     // the link text of "by :site" in the emails' header (emails.tagline)
    ],

    // Header and mobile menu
    'nav' => [
        'home' => 'Home',
        'catalog' => 'Cruises',
        'ship' => 'The ship',
        'destinations' => 'Destinations',
        'contact' => 'Contact us',
        'agents' => 'Become our agent',
        'my_bookings' => 'My bookings',
        'my_account' => 'My account',
        'admin' => 'Admin',
        'sign_in' => 'Sign in',
        'sign_out' => 'Sign out',
        'switch_language' => 'عربي',            // label of the language button: shows the other language
        'switch_language_long' => 'عربي',
        'main' => 'Main',
        'mobile' => 'Mobile',
        'menu' => 'Menu',
        'open_menu' => 'Open menu',
        'close_menu' => 'Close menu',
        'logo' => 'Safer Cruise home',
        'currency' => 'Currency',
    ],

    'footer' => [
        'explore' => 'Explore',
        'all_cruises' => 'All cruises',
        'help' => 'Help',
        'terms' => 'Terms & conditions',
        'cancellation' => 'Cancellation policy',
        'guide' => 'Pre-boarding guide',
        'contact' => 'Contact us',
        'rights' => '© :year Safer. All rights reserved.',
        'prices_usd' => 'All prices in US dollars (USD).',
        'chat' => 'Chat with us',
        'chat_label' => 'Chat with us on WhatsApp',
        'whatsapp_message' => 'Hello, I would like to ask about AROYA cruises on Safer Cruise.',
    ],

    'search' => [
        'destination' => 'Departure port',
        'any_port' => 'Any port',
        'month' => 'Departure month',
        'any_month' => 'Any month',
        'nights' => 'Nights',
        'any_length' => 'Any length',
        'guests' => 'Guests',
        'done' => 'Done',
        'match' => 'sailings match',
    ],

    'nights' => '{1} :count night|[2,*] :count nights',

    'guests' => [
        'adult' => '{1} :count adult|[2,*] :count adults',
        'child' => '{1} :count child|[2,*] :count children',
        'infant' => '{1} :count infant|[2,*] :count infants',
        'join' => ' + ',
    ],

    // Guest counter rows (label and hint of each age band)
    // Fare lines of a quote (tiered occupancy pricing: PricingService::fareLines() and SC.fareLines())
    'pricing' => [
        'single' => 'Single occupancy (1 guest)',
        'double' => 'Double occupancy (2 guests)',
        'extra' => '3rd guest (adult or child)',
        'infant' => 'Infant (free)',
    ],

    'bands' => [
        'adult' => ['label' => 'Adult', 'hint' => '18 years and over'],
        'child' => ['label' => 'Child', 'hint' => '2 to 17 years'],
        'infant' => ['label' => 'Infant', 'hint' => '6 to 23 months'],
        'fewer' => 'Fewer',
        'more' => 'More',
    ],

    // Itinerary sea days (routes store "At sea"; shown through SC.port)
    'at_sea' => 'At sea',

    /*
    | Step 10: sign-in, register, booking, confirmation, account and error pages. Blade reads these with __('site.…'),
    | the page scripts with SC.t('…') / SC.tc('…') (booking.js, dashboard.js, core.js), the server with __() for
    | validation messages, so the same words show wherever they appear.
    */

    // Sign in and register (resources/views/auth/*, Auth\LoginController, Auth\RegisterController)
    'auth' => [
        'sign_in_title' => 'Sign in | Safer Cruise',
        'sign_in' => 'Sign in',
        'sign_in_intro' => 'See your bookings, saved cruises and profile.',
        'register_title' => 'Create an account | Safer Cruise',
        'register' => 'Create an account',
        'register_intro' => 'Keep your bookings and saved cruises in one place.',
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'email' => 'Email',
        'password' => 'Password',
        'password_hint' => 'At least 8 characters, including a number.',
        'password_repeat' => 'Repeat password',
        'remember' => 'Keep me signed in',
        'create_account' => 'Create account',
        'new_here' => 'New to Safer Cruise?',
        'have_account' => 'Already have an account?',
        'failed' => "That email and password don't match an account.",
        // A form sent after the session ended (bootstrap/app.php, instead of "419 Page expired")
        'session_expired' => 'Your session timed out, so the form wasn’t sent. Please try again.',
        'first_name_invalid' => 'Enter your first name using letters only.',
        'last_name_invalid' => 'Enter your last name using letters only.',
        'email_taken' => 'An account with this email already exists. Sign in instead.',

        // Forgot password (PasswordResetController)
        'forgot_link' => 'Forgot password?',
        'forgot_title' => 'Forgot password | Safer Cruise',
        'forgot' => 'Forgot your password?',
        'forgot_intro' => "Enter your account's email and we'll send you a link to choose a new password.",
        'send_link' => 'Send reset link',
        'remembered' => 'Remembered it?',
        'check_inbox' => 'Check your email',
        'reset_link_sent_to' => 'If an account uses this address, we have sent it a link to reset your password:',
        'reset_link_spam' => "The link expires in 60 minutes. Can't find it? Check your spam folder.",
        'resend_link' => 'Send the link again',
        'other_email' => 'Use a different email',
        'reset_title' => 'Choose a new password | Safer Cruise',
        'reset' => 'Choose a new password',
        'reset_intro' => 'Enter a new password for your account.',
        'new_password' => 'New password',
        'save_password' => 'Save new password',
        'new_link' => 'Request a new link',
        'reset_link_invalid' => 'This reset link is invalid or has expired, or the email does not match. Request a new link.',
        'password_reset_done' => 'Your password has been changed. Sign in with your new password.',
    ],

    // Booking steps (booking/show.blade.php, pages/booking.js, ConfirmBookingRequest, BookingController)
    'booking' => [
        'title' => 'Book your cruise | Safer Cruise',
        // Admin → Cruises → "Pause All Cruise Bookings" (App\Support\BookingPause): booking page, cruise page, refusals
        'paused' => 'All cruise bookings are temporarily paused while we update schedules and pricing. Please check back shortly.',
        // Step 59: a link to a sailing inside the booking cutoff (CruiseController::show())
        'sailing_closed_next' => 'Bookings for the :date sailing closed 24 hours before departure. Here are the next available dates.',
        'sailing_closed_none' => 'Bookings for the :date sailing closed 24 hours before departure. Here are our other cruises.',
        'paused_title' => 'Bookings are paused',
        'paused_browse' => 'Browse cruises',
        // One cruise paused (Admin → Cruises; Cruise::isBookingAvailable())
        'cruise_paused' => 'Bookings for this cruise are temporarily paused while we update pricing and availability.',
        'cruise_paused_title' => 'Bookings for this cruise are paused',
        'cruise_paused_back' => 'Back to the cruise',
        'back_to_cabins' => 'Back to cabins',
        'steps' => 'Booking steps',
        'step_guests' => 'Guest details',
        'step_review' => 'Review & confirm booking',
        'empty_title' => 'Choose a sailing to start booking',
        'empty_text' => 'Your booking starts when you pick a departure date and cabin.',
        'browse' => 'Browse cruises',
        'load_demo' => 'Load a sample booking',
        'whos_sailing' => "Who's sailing?",
        'whos_sailing_intro' => 'Enter names exactly as they appear on each passport or national ID. All fields are required.',
        'back' => 'Back',
        'review_booking' => 'Review booking',
        'review_title' => 'Review your booking',
        'review_intro' => 'Check everything below, then confirm. No online payment is needed: our team will contact you to arrange payment.',
        'agree' => 'I agree to the :terms and the :cancellation.',
        'terms_link' => 'terms & conditions',
        'cancellation_link' => 'cancellation & refund policy',
        'back_edit' => 'Back and edit details',
        'confirm' => 'Confirm booking',
        'confirming' => 'Confirming…',
        'confirm_failed' => 'We could not confirm your booking. Please try again.',
        'price_updated' => 'The price has been updated: check the new total, then confirm again.',
        'summary' => 'Booking summary',

        // Traveller forms
        'band_hint_on' => ':hint on :date',
        'primary_guest' => 'Primary guest',
        'guest_tabs' => 'Travellers',
        'prev_guest' => 'Previous',
        'next_guest' => 'Next guest',
        'guest_done' => 'complete',
        'guest_errors' => 'needs attention',
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'dob' => 'Date of birth',
        'gender' => 'Gender',
        'select' => 'Select',
        'nationality' => 'Nationality',
        'select_nationality' => 'Select nationality',
        'contact' => 'Contact details',
        'contact_intro' => "We'll send the booking confirmation and any updates here.",
        'email' => 'Email',
        'mobile' => 'Mobile number',
        'country_code' => 'Country code',

        // Review step and summary
        'edit' => 'Edit',
        'change' => 'Change',
        'trip_details' => 'Trip details',
        'cruise' => 'Cruise',
        'ship' => 'Ship',
        'duration' => 'Duration',
        'departs' => 'Departs',
        'returns' => 'Returns',
        'ports' => 'Ports',
        'route' => ':from to :to',
        'cabin' => 'Cabin',
        'cabins' => 'Cabins',
        'cabin_type' => 'Cabin type',
        'category' => 'Category',
        'guests' => 'Guests',
        'guests_in_cabin' => 'Guests in cabin',
        'guests_of' => ':count of :max',
        'size' => 'Size',
        'cabin_info' => 'View cabin details and photos',
        'travellers' => 'Travellers',
        'born' => 'Born :date',
        'price_breakdown' => 'Price breakdown',
        'item' => 'Item',
        'price' => 'Price',
        'qty' => 'Qty',
        'total' => 'Total',
        'cabin_line' => 'Cabin (:cabin)',
        'included' => 'Included in fares',
        'net_total' => 'Net total',
        'tax_included' => 'Tax included',
        'fees_short' => 'Port & departure taxes',
        'port_tax' => 'Port & departure taxes',
        'discount' => 'Discount (:code)',
        // Signed-in agents (App\Services\AgentPricing): the prices are already agent prices
        'offer' => 'Offer: :name', // time-limited offers (Admin → Offers)
        'agent_bar' => 'You are signed in as an agent: the prices you see are your agent rates.', // every page (layouts.app)
        'promo_label' => 'Discount code',
        'promo_placeholder' => 'Discount code (try SAFER10)',
        'apply' => 'Apply',
        'remove' => 'Remove',
        'promo_error' => "That code isn't valid for this sailing. Check the spelling and try again.",
        'promo_applied' => ':code applied: :label',
        'promo_removed' => 'Discount code removed',
        'total_note' => 'All prices in US dollars, for :guests. Payment is arranged with our team after you confirm.',
        'total_note_egp' => 'All prices in Egyptian pounds, for :guests. Payment is arranged with our team after you confirm.',

        // Checks in the browser (booking.js, SC.checkBand) and on the server (ConfirmBookingRequest, AgeBandValidator)
        'errors' => [
            'fields' => '{1} 1 field needs attention. Fix the highlighted field to continue.|[2,*] :count fields need attention. Fix the highlighted fields to continue.',
            'required' => 'Required.',
            'name_required' => 'Enter a name.',
            'name_letters' => 'Use English letters only, as in the passport.',
            'gender' => 'Select a gender.',
            'nationality' => 'Select a nationality.',
            'email_required' => 'Enter an email address.',
            'email_invalid' => 'Enter an email like name@example.com.',
            'phone_required' => 'Enter a mobile number.',
            'phone_digits' => 'Use digits only.',
            'phone_sa' => 'Saudi mobile numbers have 9 digits and start with 5.',
            'phone_eg' => 'Egyptian mobile numbers have 10 digits and start with 1.',
            'phone_length' => 'Enter a mobile number with 7 to 12 digits.',
            'dial' => 'Choose a country code.',
            'agree' => 'Tick the box to accept the terms before you continue.',
            'dob_required' => 'Enter a date of birth.',
            'dob_future' => "Date of birth can't be in the future.",
            'dob_adult' => 'Adults must be :min or older on the departure date. Change the date or go back and add this guest as a child.',
            'dob_child' => 'Children must be :min–:max years old on the departure date.',
            // Plural on the upper limit in years (Admin → Age bands, normally 2): trans_choice() / SC.tc()
            'dob_infant' => '{1} Infants must be at least :min months and under 1 year old on the departure date.|[2,*] Infants must be at least :min months and under :max years old on the departure date.',
            'traveller' => ':traveller: :error',
            'adult_required' => 'Every booking needs at least one adult.',
            'first_each' => 'Enter each first name in English letters only, as in the passport.',
            'last_each' => 'Enter each last name in English letters only, as in the passport.',
            'dob_each' => 'Enter a date of birth for every traveller.',
            'gender_each' => 'Select a gender for every traveller.',
            'nationality_each' => 'Select a nationality for every traveller.',
            'travellers' => 'Enter the details of every traveller.',
            'sailing_gone' => 'This sailing is closed or no longer available for booking. Please choose another date.',
            // Step 59: the booking cutoff (App\Models\Sailing::bookingCutoffDate())
            'sailing_closed' => 'Bookings for this sailing closed 24 hours before departure (at 00:00 Cairo time the day before). Please choose another date.',
            'choose_cabin' => 'Choose a cabin for this sailing.',
            'cabin_sold_out' => ':cabin is sold out on this date. Choose another cabin.',
            'cabin_just_sold_out' => 'This cabin has just sold out on this date. Choose another cabin or date.',
            'cabin_too_small' => ":cabin fits up to :max guests including infants, and you've added :count.",
            'infant_needs_adult' => 'Infants must travel with at least one adult. Add an adult to the booking.',
            // Several cabins in one booking (step 15)
            'adult_per_cabin' => 'Every cabin needs at least one adult.',
            'in_cabin' => 'Cabin :n: :error',
            'too_many_cabins' => 'You can book up to :max cabins at once. For more, contact our team.',
            'promo_invalid' => "That code isn't valid for this sailing. Remove it and try again.",
            'promo_not_combinable' => "This discount code can't be combined with the current offer. Remove the code to keep the offer price.",
            'promo_unknown' => "That code isn't valid for this sailing.",
            // Step 48: flash promo codes (App\Models\PromoCode::refusal())
            'promo_expired' => 'This time-limited offer has ended, so its discount is no longer applied.',
            'promo_used_up' => 'This code has been used the maximum number of times.',
            'promo_used_by_you' => "You've already used this code the maximum number of times.",
            'promo_minimum' => 'This code needs a booking of at least :amount (cruise fare after offers, before port taxes).',
            // Step 58: a code limited to some cruises / sailings / cabin types (App\Models\PromoCode::conditionsRefusal())
            'promo_not_for_sailing' => 'This promo code is not valid for the selected cruise or sailing date.',
            'promo_not_for_cabin' => 'This promo code is not valid for the selected cabin type.',
            'promo_valid_on' => 'It works on: :where.',
        ],
    ],

    // Step 48: the flash offer pop-up (partials/flash-offer.blade.php, assets/js/flash-offer.js)
    'flash' => [
        'default_title' => 'Wait! Here is an amazing offer',
        'percent_off' => ':value% OFF',
        'amount_off' => ':amount OFF',
        'min_spend' => 'On all cruises, for bookings from :amount',
        'no_min_spend' => 'On all cruises, no minimum spend',
        // Step 58: a code limited to some cruises (:where = site.promo_scope parts)
        'scoped_min_spend' => 'Only on :where, for bookings from :amount',
        'scoped_no_min_spend' => 'Only on :where, no minimum spend',
        'valid_on' => 'Valid on: :where',
        'ends_in' => 'Offer ends in',
        'days' => 'Days',
        'hours' => 'Hours',
        'minutes' => 'Minutes',
        'seconds' => 'Seconds',
        'your_code' => 'Your code',
        'claim' => 'Claim',
        'claimed_button' => 'Claimed ✓',
        'later' => 'Leave',
        'reopen' => 'Open the offer',
        'claimed' => 'Offer activated! The discount will be applied automatically when you book. (Code copied)',
        'applied' => 'Flash offer :code applied to your trip.',
        'ended' => 'Sorry, this offer has just ended.',
        'code_until' => 'Flash offer: book before :time to keep this discount.',
    ],

    // Step 58: where a promo code / flash offer works (App\Models\PromoCode::conditionsSummary()), parts joined by " · "
    'promo_scope' => [
        'some_cruises' => 'selected cruises',
        'sailing_between' => 'sailing :from – :until',
        'sailing_from' => 'sailing from :from',
        'sailing_until' => 'sailing until :until',
        'nights' => '{1} :nights night|[2,*] :nights nights',
        'from' => 'from :ports',
        'cabins' => ':cabins cabins',
    ],

    // Values of the traveller forms: the stored value (English) is the key, the text shown is the value
    'genders' => [
        'Male' => 'Male',
        'Female' => 'Female',
    ],
    // Same list as config('cruise.nationalities'); lang/ar/site.php has the Arabic names
    'nationalities' => array_combine(config('cruise.nationalities'), config('cruise.nationalities')),

    // Confirmation and voucher (booking/confirmation.blade.php)
    'confirmation' => [
        'title' => 'Booking voucher | Safer Cruise',
        'booked' => 'Your cruise is booked',
        'cancelled_title' => 'This booking was cancelled',
        'sent' => 'We have sent your booking details to your email :email and mobile number :phone. Our team will contact you within :hours hours to arrange payment.',
        'reference' => 'Booking reference',
        // Confirmed only once paid in full (bookings.payment_status = paid); until then it waits for payment
        'confirmed' => 'Confirmed',
        'pending' => 'Pending payment',
        // The hold (bookings.hold_until)
        'hold' => 'This booking is held for :hours hours, until :date, :time Cairo time. If no payment is received by then, it is cancelled automatically.',
        // ... held again after our team restored it (step 57)
        'hold_restored' => 'This booking was restored and is held again for :hours hours, until :date, :time Cairo time. If no payment is received by then, it is cancelled automatically.',
        'cancelled' => 'Cancelled',
        'total' => 'Total',
        'download' => 'Download voucher',
        // PDF made in the browser, and printing (step 47)
        'print' => 'Print',
        'preparing' => 'Preparing the file…',
        // Voucher (step 36)
        'itinerary' => 'Day-by-day itinerary',
        'day_n' => 'Day :n',
        'traveller_name' => 'Name',
        'traveller_type' => 'Guest',
        'traveller_nationality' => 'Nationality',
        // The packages of the sailing (Admin → Cruises → Packages), one heading each: :name is the package name
        'package_offer' => 'You can also enjoy the :name',
        'package_includes' => "What's included",
        'view_in_account' => 'View in my bookings',
        'home' => 'Back to home',
    ],

    // My account (account/dashboard.blade.php, pages/dashboard.js, AccountController)
    'account' => [
        'title' => 'My account | Safer Cruise',
        'nav_label' => 'Account',
        'overview' => 'Overview',
        'bookings' => 'My bookings',
        'favorites' => 'Favourites',
        'profile' => 'Profile & settings',
        'sign_out' => 'Sign out',
        'welcome' => 'Welcome back',
        'welcome_name' => 'Welcome back, :name',
        'intro' => 'Your trips, saved cruises and account in one place.',
        'find_next' => 'Find your next sailing',
        'find_next_text' => 'Browse every departure of AROYA',
        'change_booking' => 'Change a booking',
        'change_booking_text' => 'Message our team on WhatsApp',
        'status_label' => 'Booking status',
        'upcoming' => 'Upcoming',
        'past' => 'Past',
        'cancelled' => 'Cancelled',
        'favorites_intro' => "Cruises you've saved. Tap the heart on any cruise to add or remove it.",
        'profile_intro' => 'We use these details to fill in your next booking.',
        'personal' => 'Personal details',
        'save' => 'Save changes',
        'first_required' => 'Enter your first name.',
        'last_required' => 'Enter your last name.',
        'email_taken' => 'Another account already uses this email.',
        'dob_invalid' => 'Enter a valid date of birth.',
        'dob_too_young' => 'You must be at least :min years old to hold an account.',
        'change_password' => 'Change password',
        'current_password' => 'Current password',
        'current_password_required' => 'Enter your current password.',
        'current_password_wrong' => "That isn't your current password.",
        'new_password' => 'New password',
        'password_rule' => 'Use at least 8 characters, including a number.',
        'repeat_password' => 'Repeat new password',
        'password_mismatch' => "The passwords don't match.",
        'update_password' => 'Update password',

        // dashboard.js
        'status_confirmed' => 'Confirmed',
        'status_completed' => 'Completed',
        'status_cancelled' => 'Cancelled',
        'payment_unpaid' => 'Payment pending',
        'payment_partial' => 'Part paid',
        'payment_paid' => 'Paid',
        'payment_refunded' => 'Refunded',
        'sails_today' => 'Sails today',
        'sails_in' => '{1} Sails in :count day|[2,*] Sails in :count days',
        'reference' => 'Reference',
        'total' => 'Total',
        'view_details' => 'View details',
        'change' => 'Change booking',
        'whatsapp_change' => "Hello, I'd like to change booking :ref.",
        'book_again' => 'Book again',
        'no_upcoming' => 'No upcoming cruises',
        'no_upcoming_text' => 'Your next sailing will appear here once it is booked.',
        'no_past' => 'No past bookings',
        'no_cancelled' => 'No cancelled bookings',
        'nothing' => 'Nothing here yet.',
        'booking_title' => 'Booking :ref',
        'price' => 'Price',
        'discount' => 'Discount',
        'admin_discount' => 'Special discount',
        'paid_so_far' => 'Paid so far',
        'cancellation_policy' => 'Cancellation policy',
        'voucher' => 'Voucher',
        'next_cruise' => 'Your next cruise',
        'days_to_go' => 'days to go',
        'details' => 'Details',
        'countdown' => 'Pick a sailing and your countdown starts here.',
        'stat_upcoming' => 'Upcoming cruises',
        'stat_completed' => 'Cruises completed',
        'stat_saved' => 'Saved cruises',
        'no_favs' => 'No saved cruises yet',
        'no_favs_text' => 'Tap the heart on any cruise to keep it here.',
        'fix_fields' => 'Fix the highlighted fields to save',
        'saved' => 'Changes saved',
        'password_updated' => 'Password updated',
    ],

    // Error pages on the website (the admin panel stays in English)
    'errors' => [
        'no_access_title' => 'No access | Safer Cruise',
        'no_access' => "You don't have access to this page",
        'unavailable' => 'This page is not available.',
        'home' => 'Back to home',
        'not_found_title' => 'Page not found | Safer Cruise',
        'not_found' => 'We couldn’t find this page',
        'not_found_text' => 'The address may be mistyped, or this cruise has already sailed. Upcoming AROYA sailings are on the cruises page.',
        'see_cruises' => 'See upcoming cruises',
    ],

    // Locale for month names in the search widget (Intl.DateTimeFormat)
    'date_locale' => 'en-GB',

    // Date fields (SC.datePicker in core.js, step 56): what an empty one shows, and the calendar's year dropdown
    'date_picker' => [
        'placeholder' => 'dd / mm / yyyy',
        'year' => 'Year',
    ],

];
