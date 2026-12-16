# Safer Cruise: Laravel 12 conversion log

Running log of steps, commands, schema and architecture decisions for converting the static
Safer Cruise template (`legacy-html/`) into a Laravel 12 app.

> **Template v2 (2026-10-11).** The design in `legacy-html/` was replaced with a new version, so this whole
> document was rewritten against it. Main changes: prices in **US dollars**, **no online payment** (the team arranges
> payment offline), a **22-slot image system**, richer ship and destination content, and three new pages
> (`ship.html`, `destinations.html`, `photos.html`). See step 3b in the log for what changed in code.

---

## 0. Status board

| Phase | Description | Status |
| --- | --- | --- |
| 1 | Project documentation setup | Done |
| 2 | Laravel initialization + `.env` (MySQL `safer_cruise_db`). Started on 11, moved to **12.69.3** | Done |
| 3 | HTML/mock-data analysis â†’ migrations, models, seeders | Done, then realigned to template v2 (3b): 22 migrations, 21 models, 10 seeders, 27 tests passing |
| 4 | Blade layouts + asset management: all 8 public pages served by Laravel from the DB | Done (step 4) |
| 5 | Admin panel + CRUD | Done (step 4) |
| 6 | Customer auth, booking flow, account dashboard | Mostly done (step 4). Open: password reset, email verification |
| 6b | Dynamic homepage content (hero + sections) edited in the admin panel, English + Arabic, with lang/{en,ar} files for fixed words | Done (steps 5–5g; Cruise pages screen, all database content, template words, breadcrumbs, header and footer) |
| 7 | Hardening: Vite/Tailwind build, deployment, Arabic copy (i18n) | Planned |

**Run it locally:**

```powershell
C:\xampp\php\php.exe artisan migrate:fresh --seed     # demo data
C:\xampp\php\php.exe artisan serve                    # http://127.0.0.1:8000
C:\xampp\php\php.exe artisan test                     # 556 tests
```

Demo logins (local only): **admin** `admin@safercruise.test` / `password` at **`/admin/login`**;
**customer** `reem@example.com` / `password` at `/login`. The two sign-ins are independent (D6): both can be active in
the same browser at once.

Accounts registered on the website are always **customers**. To make an admin (also the way to create the first
admin on a real server: register on the site, then run):

```powershell
C:\xampp\php\php.exe artisan user:make-admin someone@example.com            # give admin access
C:\xampp\php\php.exe artisan user:make-admin someone@example.com --supervisor   # supervisor (adds and edits, no deleting or managing people)
C:\xampp\php\php.exe artisan user:make-admin someone@example.com --seller   # seller (their assigned bookings only)
C:\xampp\php\php.exe artisan user:make-admin someone@example.com --revoke   # back to customer
```

An admin can also change roles under Admin → Customers (Account type) or Admin → Admins & staff (Role).
Demo accounts (password `password`): `admin@safercruise.test`, `supervisor@safercruise.test`, `seller@safercruise.test`, `reem@example.com`.

---

## 1. Environment

| Tool | Version / path | Notes |
| --- | --- | --- |
| PHP (project) | 8.2.12, `C:\xampp\php\php.exe` | Target runtime. Use this binary for Composer and Artisan. |
| PHP (on PATH) | 8.4.16 (Laravel Herd) | **Not** the target. Plain `php`/`composer` on PATH resolve to this. |
| Composer | 2.7.7, `C:\ProgramData\ComposerSetup\bin\composer.phar` | |
| MySQL | XAMPP MariaDB 10.4.32, `C:\xampp\mysql\bin\mysql.exe` | Local user `root`, no password (XAMPP default). |
| Node / npm | 24.19.0 / 11.17.0 | Needed for Vite later. |
| Missing ext | `intl` | Optional for Laravel 12; enable in `C:\xampp\php\php.ini` (`extension=intl`) if `Number::` helpers are used. |

Always run Artisan with the 8.2 binary so behaviour matches the target:

```powershell
C:\xampp\php\php.exe artisan <command>
C:\xampp\php\php.exe C:\ProgramData\ComposerSetup\bin\composer.phar <command>
```

---

## 2. Template inventory (source of truth for the conversion)

The static template lives untouched in `legacy-html/` (see its `README.md`).

| File | Becomes | Data it needs |
| --- | --- | --- |
| `index.html` | `pages/home.blade.php` | static hero (`assets/img/hero-home.jpg`), search widget, ship summary + specs, upcoming sailings, why Safer, facilities, **cabin photo showcase** (tabs + gallery per cabin), destinations slider (links to `destinations#slug`), testimonials, newsletter |
| `ship.html` *(new)* | `pages/ship.blade.php` | ship hero slot, tagline, spec chips, story, specs, **zones** (life on board, image rows), facilities, cabins, **essentials** (good to know), **FAQs** |
| `destinations.html` *(new)* | `pages/destinations.blade.php` | all ports with country filter, Arabic name, description, highlights, visa note, **cruises that call there** + next departure and from-price, link to catalog `?port=` |
| `catalog.html` | `pages/catalog.blade.php` | all future sailings (flattened), filters: port, month, date, nights, price, cabin, ship, tags |
| `details.html` | `pages/cruise-show.blade.php` | cruise, gallery, sailings, itinerary, cabin categories with per-sailing prices, age bands, facilities. Note under the summary: "No online payment" |
| `booking.html` | `booking/guests.blade.php`, `booking/review.blade.php` | two steps only: guest details â†’ review & **confirm**. Promo code on review |
| `confirmation.html` | `booking/confirmation.blade.php` | confirmed booking, reference, **total due**, travellers, printable voucher, "team will contact you within 24 hours to arrange payment" |
| `dashboard.html` | `account/*.blade.php` (customer) and the visual basis for `admin/*` | profile, bookings (upcoming / past / cancelled), favourites, notifications |
| `photos.html` *(new, internal, noindex)* | **`admin/image-slots`** | the 22 image slots: file name, label, recommended size, filled or showing fallback |

Navigation (header): Home, Cruises, The ship, Destinations. The only link to safer.travel is in the footer.

Shared JS (`legacy-html/assets/js/`):

- `data.js`: mock API (`window.SC_DATA`). Will be **replaced by data from the DB**. New keys in v2:
  `currency: 'USD'`, `currencySymbol: '$'`, `images` (scene images by name), `imageSlots` (for photos.html),
  `imageFallbacks` (URL â†’ next URL in the fallback chain).
- `core.js`: header/footer, UI widgets, `SC.money` (now `$` + rounded amount), pricing engine (unchanged), image
  fallback walker (`onerror` â†’ `imageFallbacks`), booking session.
- `pages/*.js`: one script per page, now including `ship.js` and `destinations.js`.
- `assets/img/`: local SVG illustrations (fallbacks for every slot), `hero-home.jpg`, and `aroya/` for official photos.

### Pricing rules (tiered occupancy since step 9; same in `core.js` and `PricingService`)

The template's rate card (cabin rate × nights × cruise factor × sailing factor, per person) was **replaced in step 9**.
Each Sailing × Cabin now has three admin-set prices for the **whole cabin and the whole cruise**:

```
paying guests  = adults + children            // infants are free (but take a place, see cabin limit)
1 paying guest  → fare = single
2 paying guests → fare = double
3 paying guests → fare = double + extra       // "3rd guest", adult or child
infants         → $0
cabin limit    = adults + children + infants ≤ 3   // config cruise.max_cabin_guests (step 11)
infant rule    = every infant needs ≥ 1 adult in the booking
fees           = Σ qty[band] × fee_per_night[band] × nights   // Age bands: adult 35, child 35, infant 0
discount       = round5(fare × promo.percent / 100)           // applies to fare only (fixed codes: min(value, fare))
total          = fare + fees − discount                       // = amount due
from price     = cheapest double ÷ 2 ("From, per person" on cards, two sharing; display only)
```

`round5(n) = round(n / 5) × 5`. **Currency is USD** (`$`).

### Age bands (checked against the departure date)

| Band | Rule |
| --- | --- |
| adult | 18 years and over (step 14; the template had 12+) |
| child | 2 to 17 years (step 14; the template had 2 to 11) |
| infant | 6 months to under 24 months |

### Booking lifecycle (v2: no online payment)

`details` (pick sailing, cabin, guest counts) â†’ `booking#guests` (traveller forms, primary contact) â†’
`booking#review` (terms, promo) â†’ **Confirm booking** creates the reference `SC{yymm}-{5 chars}` with status
**`confirmed`** and `amountDue = total` â†’ `confirmation`. The team then contacts the guest within 24 hours and payment
is arranged offline. There is no cabin hold, no payment step and no card form any more.

### Image slots (v2)

Every image on the site is a named slot (22 in total, listed in `legacy-html/assets/img/aroya/README.md`). Each slot
resolves in order to: official AROYA photo `assets/img/aroya/{slot}.jpg` â†’ royalty-free stock photo (Pexels/Pixabay)
â†’ local SVG illustration. Data refers to slots, not URLs.

---

## 3. Database design (`safer_cruise_db`)

### Entity relationship overview

```
image_slots  (referenced by key from ships, ship_zones, cabin_categories, cruises, destinations)
ships 1â”€* ship_specs, ship_zones, ship_essentials, ship_faqs, facilities, cabin_categories
ships 1â”€* cruises 1â”€* itinerary_days
          cruises 1â”€* sailings *â”€* cabin_categories   (via sailing_cabin_prices)
sailings 1â”€* bookings 1â”€* booking_travellers
                      1â”€* payments  (offline payments/refunds recorded by staff)
bookings *â”€1 cabin_categories, *â”€1 users (nullable), *â”€1 promo_codes (nullable)
users *â”€* cruises (favorites)
destinations Â·Â·Â· cruises   (no FK: linked by port name in cruises.route)
cruises *-* ports   (via cruise_port, ordered by position; a port may repeat. Step 16)
age_bands, promo_codes, testimonials, newsletter_subscribers: standalone
home_sections 1â”€* home_section_items   (homepage copy, step 5)
```

### Tables

**image_slots**: `id`, `key` (unique, e.g. `hero`, `dest-aqaba`, `cabin-suite-2`), `label`, `recommended_size`,
`path` (null; photo uploaded from admin, on the `public` disk), `stock_url` (null), `fallback_path` (local SVG), `sort_order`.

**ships**: `id`, `slug` (unique), `name`, `tagline`, `flag`, `home_port`, `description`, `story` (json: paragraphs),
`image_slot` (side view, `exterior`), `hero_image_slot` (`hero`), timestamps.

**ship_specs**: `ship_id`, `key`, `label`, `value` (string, e.g. `151,300`), `unit`, `sort_order`. Unique `(ship_id, key)`.

**ship_zones** *(v2)*: `ship_id`, `icon`, `title`, `image_slot`, `text`, `sort_order`. "Life on board" rows.

**ship_essentials** *(v2)*: `ship_id`, `icon`, `title`, `text`, `sort_order`. "Good to know".

**ship_faqs** *(v2)*: `ship_id`, `question`, `answer`, `sort_order`.

**facilities**: `ship_id`, `icon`, `value`, `label`, `description`, `sort_order`.

**cabin_categories**: `ship_id`, `slug` (unique per ship), `name_en`, `name_ar`, `badge`, `short_description`,
`description`, `max_guests`, `size`, `balcony_size`, `beds`, `bedroom`, `features` (json), `image_slots` (json, ordered
slot keys), `sort_order`. `max_guests` (adults + children + infants together) is at most **3**; the per-night `base_rate_adult|child|infant`
columns were dropped in step 9.

**cruises**: `ship_id` (restrict), `slug` (unique), `name`, `name_ar`, `nights`, `departure_port`, `arrival_port`,
`route` (json), `tags` (json), `visa_free`, `rating`, `reviews_count`, `popularity`, `image_slot`,
`gallery_slots` (json), `summary`, `is_active`, timestamps, soft deletes. Since step 16 `route` is a **cache** of the
English names of the cruise's `cruise_port` stops (written by `Cruise::syncRoute()` / `refreshRoute()`), kept for
`core.js` and the destination links.

**ports** *(step 16)*: `name_en` (unique; the key stored in `cruises.route` and matched against `destinations.name`),
`name_ar`, `sort_order`, `is_active` (inactive = can't be added to new routes), timestamps.

**cruise_port** *(step 16)*: `cruise_id` (cascade), `port_id` (restrict), `position` (1 = first stop). Primary key
`(cruise_id, position)`, so the same port can appear twice (round trips).

**itinerary_days**: `cruise_id`, `day_number`, `port`, `time_label`, `description`. Unique `(cruise_id, day_number)`.

**sailings**: `cruise_id`, `code` (unique, e.g. `RSD-261115`), `departure_date`, `return_date` (stored),
`status` (`open|closed|cancelled`). Index `(departure_date, status)`. (`price_factor` dropped in step 9; so was the
cruises one.)

**sailing_cabin_prices**: `sailing_id`, `cabin_category_id`, `price_single`, `price_double`, `price_extra`
(decimal 10,2, USD, **whole cabin, whole cruise**: 1 paying guest / 2 paying guests / the 3rd guest), `capacity`
(null = unlimited), `is_sold_out`. Unique pair. Infants have no column: they are always free. Admins enter the prices
per sailing (step 9); there is no rate card any more.

**age_bands**: `key` (`adult|child|infant`), `label`, `label_ar`, `hint`, `min_months`, `max_months_exclusive`,
`fee_per_night`, `sort_order`.

**promo_codes**: `code` (unique, upper case), `type` (`percent|fixed`), `value`, `label`, `starts_at`, `ends_at`,
`max_uses`, `used_count`, `is_active`.

**destinations** *(extended in v2)*: `slug` (unique, used for `destinations#slug`), `name` (**must match the port name in
cruise routes**), `name_ar`, `country`, `image_slot`, `blurb`, `description`, `highlights` (json), `visa_note`,
`sort_order`, `is_active`.

**testimonials**: `name`, `from_city`, `cruise_id` (null on delete), `rating`, `text`, `is_published`, `sort_order`.

**newsletter_subscribers**: `email` (unique), `subscribed_at`, `unsubscribed_at`.

**users** (extended): `first_name`, `last_name`, `phone_dial`, `phone`, `date_of_birth`, `nationality`,
`role` (`customer|seller|supervisor|admin`), `notification_prefs` (json). `name` is kept in step with first + last name.

**favorites**: `user_id`, `cruise_id`, timestamps. Primary key `(user_id, cruise_id)`.

**bookings** *(changed in v2)*: `reference` (unique), `user_id` (null), `sailing_id` (restrict), `cabin_category_id`
(restrict), `promo_code_id` (null), **`status`** (`confirmed|cancelled`, default `confirmed`), **`payment_status`**
(`unpaid|partial|paid|refunded`, default `unpaid`), `adults`, `children`, `infants`, `contact_email`, `contact_dial`,
`contact_phone`, `fare_total`, `fees_total`, `discount_total`, `grand_total` (= amount due), `amount_paid`
(net of refunds), `currency` (default `USD`), `price_snapshot` (json), `confirmed_at`, `paid_at`, `cancelled_at`,
`admin_notes`. Index `(status, payment_status)`. Removed in v2: `held_until`, pending/expired statuses.
Since step 15 a booking can hold several cabins: `cabin_category_id` is the **first** cabin and `adults` / `children`
/ `infants` / `fare_total` / `fees_total` are **totals** of all cabins.

**booking_cabins** *(step 15)*: `booking_id` (cascade), `position` (1, 2, … = "Cabin 1", "Cabin 2"),
`cabin_category_id` (restrict), `adults`, `children`, `infants`, `fare_total`, `fees_total` (this cabin's tiered fare
and fees), `price_snapshot` (json, this cabin's part of the quote). Unique `(booking_id, position)`.

**booking_travellers**: `booking_id`, `booking_cabin_id` *(step 15, the cabin they sleep in)*, `band`, `slot` (1..n
within band, numbered across the whole booking), `is_primary`, `first_name`, `last_name`, `date_of_birth`, `gender`
(`male|female`), `nationality`. Unique `(booking_id, band, slot)`.

**payments** *(rewritten in v2)*: offline money movements recorded by staff. `booking_id`, `type` (`payment|refund`),
`method` (`bank_transfer|cash|card|payment_link`), `amount`, `currency`, `reference` (transfer/receipt number),
`notes`, `received_at`, `recorded_by` (user, null on delete). No card data is ever stored.

**home_sections** *(step 5)*: `key` (unique: `hero`, `search`, `ship`, `sailings`, `why`, `facilities`, `cabins`,
`destinations`, `testimonials`, `newsletter`), `eyebrow`, `title`, `body`, `primary_label`, `primary_url`,
`secondary_label`, `secondary_url`, `image_path` (null; upload relative to `public/`), `image_alt`, `caption_label`,
`caption_value`, `is_visible`, timestamps. Every text column has an Arabic twin `{column}_ar` (step 5b); links and photo are shared.

**home_section_items** *(step 5)*: `home_section_id` (cascade), `icon`, `tone` (`ocean|lagoon|sun`), `title`, `text`,
`sort_order`, plus `title_ar`, `text_ar` (step 5b). The "Why Safer Cruise" cards.

Static reference data stays in **`config/cruise.php`**: currency (`USD`) and symbol (`$`), payment contact window
(24 h), WhatsApp number, nationalities, dial codes, terms text, cancellation policy table.

### Eloquent models (`app/Models`)

`User`, `ImageSlot`, `Ship`, `ShipSpec`, `ShipZone`, `ShipEssential`, `ShipFaq`, `Facility`, `CabinCategory`, `Cruise`,
`ItineraryDay`, `Sailing`, `SailingCabinPrice`, `AgeBand`, `PromoCode`, `Destination`, `Testimonial`,
`NewsletterSubscriber`, `Booking`, `BookingTraveller`, `Payment`, `Port` *(step 16)*.

Key behaviour:

- `ImageSlot::url()` / `candidates()` / `isFilled()` / `ImageSlot::urls($keys)`: resolution order is uploaded photo â†’
  `public/assets/img/aroya/{key}.jpg` â†’ stock photo â†’ SVG. `candidates()` feeds `SC_DATA.imageFallbacks`.
- `Cruise::callsAt($port)` (prefix match like `destinations.js`) and `Destination::cruises()`.
- `Sailing::upcoming()` scope and `fromPrice()` ("From, per person" = lowest Double price ÷ 2, see step 17).
- `Booking` scopes `upcoming()`, `past()`, `cancelled()` (dashboard tabs) and `awaitingPayment()` (admin follow-up);
  `amountDue()`; `syncPaymentTotals()` recomputes `amount_paid`, `payment_status` and `paid_at` from payments.
- `App\Services\PricingService` and `App\Services\AgeBandValidator`: server side of `SC.prices` / `SC.fareLines` /
  `SC.quote` (tiered occupancy, step 9) and `SC.checkBand`.
- Enums (`app/Enums`): `TravellerBand`, `BookingStatus`, `PaymentStatus`, `PaymentMethod`, `PaymentType`,
  `SailingStatus`, `UserRole`, `PromoType`, `Gender`.

### Seeders (from `legacy-html/assets/js/data.js`)

| Seeder | Source | Rows |
| --- | --- | --- |
| `ImageSlotSeeder` | `PHOTO` + `slot()` calls | 22 slots (stock URL + SVG fallback each) |
| `AgeBandSeeder` | `ageBands` + `fees` | 3 |
| `ShipSeeder` | `ships[0]` + `facilities` | 1 ship, 7 specs, 4 zones, 6 essentials, 4 FAQs, 9 facilities |
| `CabinCategorySeeder` | `cabins` | 3 (balcony now has 3 photos) |
| `PortSeeder` *(step 16)* | destination port names | 6 route ports (English + Arabic), run before `CruiseSeeder` |
| `CruiseSeeder` | `cruises` | 6 cruises, 34 itinerary days, 17 sailings, 51 price rows (3 sold out) |
| `DestinationSeeder` | `destinations` | 6 (with slug, Arabic name, description, highlights, visa note) |
| `TestimonialSeeder` | `testimonials` | 3 |
| `PromoCodeSeeder` | `promos` | 1 (`SAFER10`) |
| `HomeSectionSeeder` *(step 5)* | `index.html` copy, kept in `config/home.php` | 10 sections, 4 cards |
| `UserSeeder` *(local/tests only)* | `dashboard.js` profile | `reem@example.com` (customer), `admin@safercruise.test` (admin) |
| `DemoBookingSeeder` *(local/tests only)* | `dashboard.js` sample trips | 3 bookings, 9 travellers, 3 payments, 2 closed past sailings |

---

## 4. Front-end architecture decisions

**D1. Keep the template's JS and serve its data from Laravel (phase 1).** The layout injects the `SC_DATA` shape from
the database (`App\Support\ScDataPresenter`), so `core.js` + `pages/*.js` keep working unchanged:

```blade
<script>window.SC_DATA = @json($scData);</script>
```

The presenter produces every key the template reads: `currency`, `currencySymbol`, `routes` (named routes, see
below), `user`/`favorites`, `images` (scene name â†’ URL), `imageFallbacks` (from `ImageSlot::candidates()`), `ageBands`,
`fees`, `ships` (with tagline, story, zones, essentials, FAQs), `cabins`, `cruises` (only active cruises with upcoming
open sailings; each sailing carries its **stored prices** and sold-out cabins), `destinations`, `facilities`,
`testimonials`, `nationalities`, `dialCodes`, `terms`, plus `page` (per-page values, e.g. the cruise slug) and
`account` (dashboard only). `promos` is always empty: codes are checked on the server.
Pages that don't run a template script get `ScDataPresenter::minimal()` through a view composer.

**D2. Assets copied to `public/assets/`** (CSS, JS, SVGs, `hero-home.jpg`, empty `img/aroya/` for official photos);
`data.js` is **not** copied. The public copies of `core.js` and the page scripts carry small, commented
"Laravel:" edits (see step 4). Phase 7 moves Tailwind from the CDN to a Vite build.

**D3. Server owns prices and bookings.** `POST /booking/confirm` (`ConfirmBookingRequest` + `BookingService`)
re-checks the sailing (upcoming, open), cabin (on the ship, not sold out, capacity), guest limits (at least 1 adult,
every infant with an adult, adults + children + infants ≤ cabin max: step 11), the exact traveller slots, names, every date of birth against its age band on the departure
date, contact email/dial/phone (same rules as `booking.js`), the promo code and the terms box; then prices the
booking with `PricingService` inside a transaction that locks the sailing Ã— cabin price row.

**D4. Booking session stays in the browser** (`sessionStorage` `sc_booking`, as in the template) until the guest
confirms. Nothing is trusted from it: the server rebuilds everything at confirm time, so moving it to the Laravel
session (the original plan) is no longer needed. The session entry is cleared once the booking is saved.

**D5. No online payment (v2).** *(Step 63: the 15% deposit plan, paid offline like everything else and recorded here, with a receipt email to the guest. EasyKash online payment is built but switched off until `EASYKASH_API_KEY` / `EASYKASH_HMAC_SECRET` are set.)* Staff record each bank transfer, cash, card or payment-link payment and every refund
on the booking in the admin panel; `Booking::syncPaymentTotals()` updates `amount_paid`, `payment_status` and
`paid_at`. On confirm the guest gets a `BookingConfirmed` email (with a 60-day signed link to the voucher) and the team
a `NewBookingForTeam` email (`CRUISE_TEAM_EMAIL`, default `Info@Safer.Travel`). Mail failures are logged, never shown
to the guest. Locally `MAIL_MAILER=log` writes them to `storage/logs/laravel.log`.

**D6. Auth: hand-written, not Breeze.** Breeze would add its own layouts plus a Vite/Tailwind setup that clashes with
the template's CDN Tailwind and theme. The app needs three screens (sign in, register, sign out), so they are written
directly with Laravel's `Auth` in the template's style (`Auth\LoginController`, `Auth\RegisterController`), with
login/register throttled to 5 per minute. **Password reset is not built yet** (phase 6). `role` is never
mass-assignable.

**Two guards (step 4c).** The website uses guard `web` (`/login`, `/register`, `/logout`, `/account`); the admin
panel uses guard `admin` (`/admin/login`, `/admin/logout`, everything under `/admin` with `auth:admin` + `can:admin`).
Each guard keeps its own user in the session, so an admin can be signed in to the panel while a different customer
account is signed in on the site, in the same browser. Rules that keep them apart:
- sign-out never calls `session()->invalidate()` (that would sign out both); it logs out its own guard and
  regenerates the CSRF token. Sign-in uses `session()->migrate(true)` for a new session id without dropping the other
  guard;
- `/admin/login` only accepts admin accounts; `/login` never sends anyone to `/admin` and ignores an `/admin` page
  left in `url.intended`;
- not signed in: `/admin*` â†’ `/admin/login`, other pages â†’ `/login` (`bootstrap/app.php`);
- website code names the guard explicitly (`auth:web`, `guest:web`, `$request->user('web')`, `auth('web')`), so
  it never picks up the admin user;
- the site header shows an **Admin** link when the panel is signed in, next to the customer's own menu.

**D7. Images by slot (v2).** Models store slot keys; the presenter and admin views resolve them with `ImageSlot`.
Admins upload a photo once on **Photo slots** and it changes everywhere. Official photos can also be dropped into
`public/assets/img/aroya/` with the template's file names.

**D8. Uploads live in `public/uploads/image-slots/`**, not `storage/app/public`: `php artisan storage:link` needs a
symlink, which on Windows/XAMPP requires admin rights. `image_slots.path` is relative to `public/`. The folder is in
`.gitignore`; back it up with the database.

**D9. Generic admin CRUD.** Simple entities are described by a small class (`App\Admin\Resources\*`: fields, rules,
index columns, optional hooks) and served by one `Admin\ResourceController` + one set of views. The list is in
`config/admin.php`; routes are generated in `routes/admin.php`. Screens with their own workflow have dedicated
controllers: dashboard, bookings (payments, cancel, notes), sailings (tiered price grid) and photo slots.
Field types: text, email, number, textarea, select, checkbox, checkboxes, date, lines (JSON list, one per line),
image_slot, image_slots (ordered gallery), password.

**D10. Confirmation page privacy.** `/booking/{reference}/confirmation` shows personal data, so it opens only for the
browser session that made the booking, the account owner, an admin, or a valid signed link (the email). Anyone else
gets 404. Guest bookings made while signed out are **not** linked to an account later by email match, since the
email address isn't verified.

### Blade structure (as built)

```
resources/views/
  layouts/app.blade.php        <head>, CDN Tailwind + theme.css, header/footer partials, SC_DATA, core.js, @stack('scripts')
  layouts/admin.blade.php      dashboard.html-style sidebar (groups from config/admin.php), flash messages
  partials/                    header, footer (+ WhatsApp button), logo (ported from core.js renderHeader/renderFooter)
  pages/                       home, ship, destinations, catalog, cruise-show   (converted from the template HTML)
  booking/show.blade.php       booking.html (guests â†’ review â†’ confirm), rendered by booking.js
  booking/confirmation.blade.php  server-rendered voucher from the saved booking
  account/dashboard.blade.php  dashboard.html, rendered by dashboard.js from SC_DATA.account
  auth/                        login, register, partials/field
  mail/                        booking-confirmed, new-booking-for-team (markdown mail)
  admin/dashboard.blade.php
  admin/bookings/              index, show (payments, refunds, cancel, notes), table
  admin/sailings/              index, form (price grid)
  admin/image-slots/index      Photo slots (replaces photos.html)
  admin/home-sections/         index, edit, new-item (homepage content, step 5)
  admin/resources/             index, form, field (generic CRUD)
  admin/cruises/itinerary      day-by-day editor used inside the cruise form
  admin/partials/              nav, flash, badge
```

The template pages were converted with a script (kept in the session scratchpad, not the repo): it takes the markup
between the `#site-header` and `#site-footer` placeholders verbatim and turns `*.html` links into `route()` calls.
So the page markup in `resources/views/pages/*` is the template's own.

---

## 5. Routes and controllers

All routes are in `routes/web.php` (site, account) and `routes/admin.php` (registered in `bootstrap/app.php` under
`/admin` with `web`, `auth`, `can:admin`). `php artisan route:list --except-vendor` lists 122 routes.

### Public (as built)

| Method | URI | Controller@action | Name |
| --- | --- | --- | --- |
| GET | `/` | `PageController@home` | `home` |
| GET | `/ship` | `PageController@ship` | `ship` |
| GET | `/destinations` | `PageController@destinations` (`#slug` anchors) | `destinations.index` |
| GET | `/cruises` | `PageController@catalog` (`?port=`, `?cabins=`, filters in JS) | `cruises.index` |
| GET | `/cruises/{cruise:slug}` | `CruiseController@show` (`?sailing=CODE`; 404 if hidden or no upcoming sailing) | `cruises.show` |
| GET | `/booking` | `BookingController@show` (booking.js reads the browser session) | `booking.show` |
| POST | `/booking/promo` | `BookingController@promo` (JSON, throttled 20/min) | `booking.promo` |
| POST | `/booking/confirm` | `BookingController@confirm` (JSON, throttled 10/min) | `booking.confirm` |
| GET | `/booking/{booking:reference}/confirmation` | `BookingController@confirmation` (private, D10) | `booking.confirmation` |
| POST | `/newsletter` | `NewsletterController@store` (JSON, throttled) | `newsletter.store` |
| GET/POST | `/login`, `/register` | `Auth\LoginController`, `Auth\RegisterController` (guests only) | `login`, `register` |
| POST | `/logout` | `Auth\LoginController@destroy` (form or JSON) | `logout` |

The planned `/booking/start`, `/booking/guests`, `/booking/review` steps and the
`/api/sailings/{sailing}/cabins/{cabin}/prices` endpoint were not needed: the template keeps those steps in the
browser, and stored prices reach the page in `SC_DATA` (D4).

### Customer account (`auth`, `AccountController`)

| Method | URI | Action | Name |
| --- | --- | --- | --- |
| GET | `/account` | dashboard (`#overview`, `#bookings`, `#favorites`, `#profile`) | `account` |
| PUT | `/account/profile` | name, email, phone, date of birth, nationality (JSON) | `account.profile` |
| PUT | `/account/notifications` | the three switches (JSON) | `account.notifications` |
| PUT | `/account/password` | requires the current password (JSON) | `account.password` |
| POST / DELETE | `/account/favorites/{cruise:slug}` | save / remove a favourite (JSON) | `account.favorites.store` / `.destroy` |

### Admin (as built)

| Screen | Routes | What it does |
| --- | --- | --- |
| Dashboard | `GET /admin` | New bookings (7 days), awaiting payment count and list, amount outstanding, fully paid this month, next departures with bookings and guests, latest bookings |
| Bookings | `GET bookings`, `GET/PATCH bookings/{reference}`, `POST â€¦/cancel`, `POST â€¦/payments`, `DELETE â€¦/payments/{payment}` | Search (reference, email, phone, traveller name), filter by booking and payment status; full booking view; record payment or refund; remove an entry; cancel; team notes; cancellation-policy line that applies today; WhatsApp and voucher links |
| Notifications *(step 40)* | `GET notifications` (JSON), `GET notifications/all`, `POST notifications/{id}/read`, `POST notifications/read-all` | The bell in the top bar: latest 15 of the signed-in staff member's own notifications, unread count, mark one / all as read; history page with filters |
| Sailings | `cruises/{cruise}/sailings` (index, create, store), `sailings/{sailing}` (edit, update, destroy) | Departures of a cruise; price grid per cabin on create and edit (Single, Double, 3rd guest, infant free, cabins available, sold out), prefilled on create from the cruise's latest sailing; delete blocked when bookings exist |
| Homepage *(step 5)* | `GET home-sections`, `GET home-sections/{key}/edit`, `PUT home-sections/{key}` | Text, buttons, photo and visibility of each homepage section; add/edit/delete the "Why Safer Cruise" cards |
| Photo slots | `GET image-slots`, `POST/DELETE image-slots/{key}` | The 22 slots with filled / fallback state; upload (jpg/png/webp â‰¤ 5 MB) or remove |
| Route ports *(step 16)* | `GET/POST routes`, `GET routes/create`, `GET routes/{id}/edit`, `PUT/DELETE routes/{id}` (`admin.routes.*`, generic CRUD) | Port names in English and Arabic, order, "can be added to routes", number of cruises calling there; delete blocked while a cruise uses the port |
| Generic CRUD | `{slug}` index, create, store, `{id}/edit`, update, destroy | Cruises (with route builder, itinerary editor and links to sailings), Cabin categories, Destinations, Ships, Ship facts, Life on board, Good to know, Ship FAQs, Facilities, Promo codes, Age bands & fees (edit only), Testimonials, Newsletter (list/delete), Users |

Guard rails: admins can't change their own role or delete themselves; cabin categories with prices, ships with
cruises and age bands can't be deleted; cruises are soft-deleted; slugs, codes and emails are unique-validated.

---

## 6. Progress log

### Step 1: Documentation (2026-10-10)
- Created `PROJECT_STEPS.md`. Analysed the six original HTML pages, `data.js`, the pricing engine and booking
  session in `core.js`, and `booking.js`.

### Step 2: Laravel 11 initialization (2026-10-10)

1. Moved the static template into `legacy-html/`. Removed an empty stray folder `assets/{css,js/pages}` left by a
   failed brace-expansion `mkdir`.
2. Created Laravel 11 in a subfolder and moved it up (Composer refuses a non-empty directory).
3. Configured `.env` for MySQL `safer_cruise_db`; created the database
   (`CREATE DATABASE safer_cruise_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`); ran default migrations.
4. `composer audit` found 4 advisories on `laravel/framework` 11.x that are fixed only in 12.60+ (Laravel 11 no longer
   gets security fixes). Decision (owner): move to Laravel 12.

### Step 2b: Reinstall on Laravel 12 (2026-10-11)

1. `create-project laravel/laravel:^12.0 _laravel12 --prefer-dist --no-scripts --no-install` (starter v12.12.2),
   replaced the Laravel 11 files (kept `legacy-html/`, `PROJECT_STEPS.md`), moved up.
2. `.env.example` / `.env`: `APP_NAME="Safer Cruise"`, `APP_URL=http://127.0.0.1:8000`, MySQL settings as above.
   Laravel 12 no longer reads `APP_TIMEZONE`; set `'timezone' => 'Asia/Riyadh'` in `config/app.php`.
3. `composer install`, `artisan key:generate`, `artisan migrate:fresh`. Result: `laravel/framework` **v12.69.3**,
   PHP 8.2.12, mysql; `composer audit`: no advisories.

GitHub downloads timed out several times on this machine; Composer recovered by cloning. If `composer install` hangs,
rerun it or set `composer config --global process-timeout 900`.

### Step 3: Database layer (2026-10-11)

Built against the first template: config, enums, 18 migrations, 17 models, `PricingService`, `AgeBandValidator`,
9 seeders, 19 tests. Key decisions that still hold:

- **Status/type columns are `string`, not MySQL `ENUM`**, cast to PHP enums. New values need no `ALTER TABLE`, and
  the same migrations run on SQLite for tests.
- **`round5` uses `floor(n / 5 + 0.5) * 5`** to copy JS `Math.round` exactly (PHP 8.2 `round()` pre-rounds), and the
  rate-card factors use the JS operand order, so results are bit-identical.
- **Age bands are stored in whole months** (adult `[144, âˆž)`, child `[24, 144)`, infant `[6, 24)`); error messages
  are built from them.
- **`role` is not mass-assignable**; seeders use `forceFill`.
- **`User::name` is filled by a `saving` hook**, so `DatabaseSeeder` does not use `WithoutModelEvents`.
- **Traveller ordering uses `CASE`, not `FIELD()`**, so it works on MySQL and SQLite.
- **Demo-only seeders** run only when `APP_ENV=local` or in tests. Demo logins: `admin@safercruise.test` / `password`,
  `reem@example.com` / `password`. Reem has 2 favourites (New Year at Sea, Egypt & Jordan Voyage).
- **Demo bookings:** the sample March and May 2026 trips have no sailing in `data.js`, so the seeder creates
  `RSD-260315` and `EJV-260522` as `closed` sailings priced with factor 1, as `dashboard.js` does. The seeder adds the
  rest of each party (the template stores only the primary guest).

### Step 3b: Realign to template v2 (2026-10-11)

The design in `legacy-html/` was replaced. Compared every page and `data.js`, then updated the database layer.
The migrations were **edited in place** (no production data exists yet) and the DB rebuilt with `migrate:fresh --seed`.

| Change in template | Change in code |
| --- | --- |
| Prices in US dollars (`currency: 'USD'`, `$`) | `config/cruise.php`: `currency => USD`, `currency_symbol => $`; `bookings.currency` and `payments.currency` default `USD`. Rate-card numbers unchanged |
| No online payment; booking is confirmed on submit, team arranges payment within 24 h | `BookingStatus` = `confirmed|cancelled`; new `bookings.payment_status` (`PaymentStatus` = `unpaid|partial|paid|refunded`) and `admin_notes`; removed `held_until`, `hold_minutes`; `payments` rewritten as offline records (`type`, `method` = bank transfer / cash / card / payment link, `reference`, `notes`, `received_at`, `recorded_by`); new `PaymentType` enum; `Booking::syncPaymentTotals()`, `amountDue()`, `awaitingPayment()` scope |
| 22 image slots with official â†’ stock â†’ SVG fallback; `photos.html` | New `image_slots` table, `ImageSlot` model, `ImageSlotSeeder`. All image columns now hold slot keys: `ships.image_slot`/`hero_image_slot`, `cabin_categories.image_slots`, `cruises.image_slot`/`gallery_slots`, `destinations.image_slot`, `ship_zones.image_slot`. Unsplash helper trait removed |
| Ship page: tagline, story, zones, essentials, FAQs | `ships.tagline`, `ships.story`; new tables `ship_zones`, `ship_essentials`, `ship_faqs` with models and seed data |
| Destinations page: slug, Arabic name, description, highlights, visa, cruises that call | `destinations` gains `slug`, `name_ar`, `description`, `highlights`, `visa_note`; `Destination::cruises()` + `Cruise::callsAt()` |
| Balcony cabin has a third photo; cruise images and galleries changed | Seed data updated to the new slot keys |
| New pages `ship.html`, `destinations.html`, `photos.html` | Added to inventory, routes (`/ship`, `/destinations`) and admin (Photo slots) in sections 2, 4, 5 |

Demo bookings follow the new flow:

| Reference | Status | Payment | Notes |
| --- | --- | --- | --- |
| `SC2611-K4P2Q` (upcoming) | confirmed | **unpaid**, $4,155 due | Fills the admin "awaiting payment" list |
| `SC2603-H7M1Z` (past) | confirmed | **paid** $5,110 by bank transfer | |
| `SC2605-T9R3B` | cancelled | **refunded**: $17,220 paid, $8,610 refunded | Cancelled 35 days before departure â†’ 50% penalty per the template's policy (15â€“60 days) |

**Verification:**

- `migrate:fresh --seed` on MySQL: 22 image slots, 1 ship (7 specs, 4 zones, 6 essentials, 4 FAQs, 9 facilities),
  3 cabins, 6 cruises, 34 itinerary days, 19 sailings, 57 price rows, 6 destinations, 3 bookings, 3 payments.
- **Price parity with the new `data.js`:** the Node script running the template's own `SC.prices` matched the DB on
  **51/51** rows, including sold-out flags.
- `migrate:rollback --step=22` then `migrate:fresh --seed`: clean.
- `artisan test`: **27 passed (69 assertions)**. New tests: `ImageSlotTest` (resolution order), image slot keys all
  exist, destinations â†” cruises, USD and payment states of the demo bookings, `awaitingPayment()`.

Housekeeping: the new `legacy-html/assets/` again contains an empty stray folder `assets/{css,js/pages}`. It is harmless
and won't be copied to `public/`.

### Step 4: Website pages, booking, accounts and admin panel (2026-10-11)

Built phases 4 and 5 and most of 6.

**Assets and template scripts** (`public/assets/`): copied from `legacy-html/assets` without `data.js`. Edits to the
public copies, each marked with a `Laravel:` comment:

| File | Change |
| --- | --- |
| `core.js` | `SC.route()` (named routes from `SC_DATA.routes`), `SC.api()` (JSON + CSRF), `SC.apiError()`; `SC.prices()` uses the sailing's stored prices first; favourites sync to the account when signed in; header/footer rendering replaced by no-ops (Blade renders them); `SC.detailsUrl()` â†’ `/cruises/{slug}?sailing=CODE`; WhatsApp number from config |
| `pages/home.js`, `ship.js`, `destinations.js` | `*.html` links â†’ `SC.route(...)`; newsletter form posts to `/newsletter` |
| `pages/details.js` | cruise read from `SC_DATA.page.cruise`; URL updates and "Continue" use routes |
| `pages/booking.js` | promo codes checked with `POST /booking/promo`; "Confirm booking" posts to `/booking/confirm` and opens the returned confirmation page; session cleared after confirm |
| `pages/dashboard.js` | rewritten data layer: profile and bookings from `SC_DATA.account`; profile, notifications, password and sign-out call the account endpoints; payment status tag on upcoming trips. Markup unchanged |

**Server side** (new files):

- `app/Support/ScDataPresenter.php` (D1), `app/Support/Format.php` (money/date/badges for admin views)
- Controllers: `PageController`, `CruiseController`, `BookingController`, `NewsletterController`, `AccountController`,
  `Auth\LoginController`, `Auth\RegisterController`, `Admin\DashboardController`, `Admin\BookingController`,
  `Admin\SailingController`, `Admin\ImageSlotController`, `Admin\ResourceController`
- `app/Http/Requests/ConfirmBookingRequest.php`, `app/Services/BookingService.php`
- `app/Mail/BookingConfirmed.php`, `app/Mail/NewBookingForTeam.php`
- `app/Admin/{Field,Resource,Options}.php` + 15 resources in `app/Admin/Resources/`, `config/admin.php`
- `routes/web.php`, `routes/admin.php`, `bootstrap/app.php` (admin group, guest redirect), `AppServiceProvider`
  (admin gate, SC_DATA composer, Tailwind pagination)
- Views listed under "Blade structure (as built)"; `welcome.blade.php` removed
- `config/cruise.php`: `team_email` (`CRUISE_TEAM_EMAIL`); `PricingService` quote lines now carry the band `label`
- `ImageSlot` uploads moved to `public/uploads/image-slots/` (D8)

**Bugs found and fixed while testing:**

- `ship.js`: my link edit put a template expression inside a single-quoted string, a syntax error that stopped the
  whole ship page from rendering. Found in the browser check, fixed, and every public JS file now passes `node --check`.
- `PricingService::quote()` read age bands with `$collection[$key]`, which throws on a missing key; now `->get()`.
- Admin form: empty "Order" fields would have inserted NULL into NOT NULL `sort_order` columns; empty inputs now
  fall back to the field default (0).
- Admin dashboard counted bookings by row creation time; now uses `confirmed_at`.

**Verification:**

- `artisan test`: **57 passed (267 assertions)**. New: `PublicSiteTest`, `BookingFlowTest` (server pricing with
  promo, ownership, age band at departure, guest limits, traveller slots, sold out, admin capacity, past sailings,
  phone and terms rules, promo endpoint, confirmation privacy), `AccountTest` (sign in/up/out, role can't be chosen,
  dashboard data, profile/notifications/password/favourites), `AdminPanelTest` (access control, every admin screen
  loads, payments â†’ status, cancel, generic CRUD, itinerary rewrite, self-demotion blocked, sailing prices +
  recalculate, delete blocked with bookings, photo upload/clear).
- Headless-browser checks (Playwright) against `artisan serve` with MySQL:
  - all public pages render their template sections with no JS errors;
  - full guest booking: balcony cabin on RSD-261213 for 2 adults, wrong promo rejected, `SAFER10` applied
    â†’ $7,700, terms required, confirmed â†’ `/booking/SC2612-â€¦/confirmation`. Saved with server totals
    (fare $8,010, fees $490, discount $800), promo use count 1, both emails in the log;
  - customer account: tabs 1/1/1, payment tag, favourite removal persisted, profile saved, `/admin` â†’ 403;
  - admin: 34 screens return 200, payment recorded â†’ Paid, cruise and sailing saves.
- Database reset with `migrate:fresh --seed` after testing.

### Step 4b: Admin access for new accounts (2026-10-11)

Reported: a newly registered account (`admin@system.com`) got a bare "403 THIS ACTION IS UNAUTHORIZED" on `/admin`.
Expected, since self-registered accounts are customers (D6). But the page was a dead end: while signed in, `/login`
redirects to `/account`, so there was no obvious way to switch accounts.

- `resources/views/errors/403.blade.php`: branded page that names the signed-in account and offers **"Sign out and use
  another account"**. That posts `/logout` with `next=admin`, which signs out and opens `/login`; after sign-in the
  user lands back on `/admin`.
- `app/Console/Commands/MakeAdmin.php`: `php artisan user:make-admin {email} [--revoke]`.
- Ran `user:make-admin admin@system.com`, so that account is now an admin.
- Tests: `AdminPanelTest::test_customer_on_admin_gets_a_way_to_switch_accounts`, `test_make_admin_command`.
  `artisan test`: **59 passed (279 assertions)**.

### Step 4c: Separate admin and customer sign-in (2026-10-11)

Request: being signed in to the admin panel must not make you a customer on the website (and the reverse); it should
be possible to have the admin panel open and a different customer account signed in on the site at the same time.

- `config/auth.php`: new `admin` guard (session driver, same `users` provider).
- `Admin\AuthController` + `resources/views/admin/login.blade.php`: `/admin/login` (admins only, throttled) and
  `/admin/logout`. Routes in `bootstrap/app.php`: `guest:admin` for the sign-in, `auth:admin` + `can:admin` for the panel.
- Website `LoginController` / `RegisterController`: guard `web` only; no redirect to `/admin`; sign-out no longer
  invalidates the whole session. `routes/web.php` uses `auth:web` / `guest:web`; site controllers read `user('web')`.
- Admin layout signs out with `admin.logout`; site header shows the customer from `web` and an Admin link when the
  `admin` guard is signed in; the guest voucher opens for an admin signed in to the panel.
- `errors/403`: now only reachable in `/admin` by an account that lost its admin role while signed in; offers
  "Sign out of the admin panel". (The step 4b "sign out and use another account" flow is replaced by `/admin/login`.)
- Tests: `test_admin_panel_has_its_own_sign_in`, `test_admin_and_customer_can_be_signed_in_at_the_same_time`,
  `test_admin_who_lost_the_role_gets_a_way_out`; all admin tests sign in on the `admin` guard.
  `artisan test`: **60 passed (303 assertions)**.
- Browser check on `artisan serve`: customer signed in â†’ `/admin` sends to `/admin/login`; admin signs in; `/account` (Reem)
  and `/admin` (Safer Admin) open side by side in two tabs; signing out of the panel leaves Reem signed in on the site.

### Step 5: Dynamic homepage content (2026-10-11)

Request: make the homepage hero and the sections below it editable from the admin panel (titles, text, buttons,
photos), stored in the database.

**Approach.** The homepage keeps its template layout and its JS-rendered lists (sailings, facilities, cabins,
destinations, testimonials still come from their own tables via `SC_DATA`). What becomes dynamic is the copy and
imagery **around** those lists: each section's heading, text, buttons, photo and visibility, plus the "Why Safer Cruise"
cards. These are now **server-rendered** Blade, so they are also visible to search engines.

**D11. One row per section, fields described in config.** A single `home_sections` table (rather than a table per
section) with a fixed set of nullable columns. `config/home.php` lists the sections in page order and says, for each,
which field groups the admin may edit (`eyebrow`, `title`, `body`, `primary`, `secondary`, `image`, `caption`, `items`),
its default photo (an asset path or an image slot), and its default copy from `legacy-html/index.html`. The same defaults
feed the seeder **and** a runtime fallback, so the homepage renders even if the table is empty. Sections are fixed by the
layout, so admins edit and show/hide them; they don't create or delete them. Cards (`home_section_items`) have full CRUD.

**D12. Hidden sections stay in the markup.** A hidden section is rendered with the HTML `hidden` attribute instead of
being left out, because `home.js` looks up elements such as `#search-form` and `#featured-grid` and would throw if they
were missing. When the hero is hidden, the search widget drops its negative top margin.

**D13. Safe links and uploads.**
- Button links must start with `/`, `#`, `http(s)://`, `mailto:` or `tel:`, so `javascript:` and protocol-relative `//host`
  are rejected. Site paths are stored as `/cruises` and turned into full URLs with `url()` when rendered.
- All text is printed with `{{ }}` (escaped); there is no raw HTML in section copy.
- Photos: `image` rule + `jpg/jpeg/png/webp`, max 5 MB, random file name `{key}-{6 chars}.{ext}` in
  **`public/uploads/home/`** (same reason as D8: no storage symlink needed; `/public/uploads` is already git-ignored).
  The previous upload is deleted on replace or "remove photo", and only if its path is inside that folder.
- Icon and colour of cards are checked against the lists in `config/home.php`.

**Files**

| File | Purpose |
| --- | --- |
| `database/migrations/2026_10_11_000023_create_home_sections_table.php` | `home_sections` + `home_section_items` |
| `config/home.php` | section list, editable fields, default photos and copy, icon and colour lists, upload folder |
| `app/Models/HomeSection.php` | `forHome()` (all sections keyed by key, config fallback for missing rows), `supports()`, `imageUrl()` (upload â†’ config asset/slot), `primaryHref()` / `secondaryHref()` |
| `app/Models/HomeSectionItem.php` | a card |
| `database/seeders/HomeSectionSeeder.php` | writes the config defaults (re-running resets the homepage copy); added to `DatabaseSeeder` |
| `app/Http/Controllers/Admin/HomeSectionController.php` | `index`, `edit`, `update`; validation built from the section's fields; upload handling; card add/edit/delete in one transaction. Creates a missing row from defaults on first edit |
| `routes/admin.php` | `admin.home-sections.index`, `.edit`, `.update` (`{key}` limited to `[a-z-]+`) |
| `resources/views/admin/home-sections/index.blade.php` | list in page order with photo thumbnail, heading, card count, shown/hidden |
| `resources/views/admin/home-sections/edit.blade.php`, `new-item.blade.php` | form with only that section's fields, photo preview + upload + remove, cards editor with "Add a card" |
| `resources/views/layouts/admin.blade.php` | **Homepage** link in the sidebar, under Bookings |
| `app/Http/Controllers/PageController.php` | `home()` passes `$home = HomeSection::forHome()` |
| `resources/views/pages/home.blade.php` | hero (eyebrow, title, text, two buttons, photo + alt), search (heading, button), ship (title, text, button, photo, caption), sailings / destinations (title, text, button), why (title, text, cards), facilities / cabins (title, text), testimonials (title), newsletter (title, text, button) all read from `$home`; optional parts are only printed when filled |
| `public/assets/js/pages/home.js` | `Laravel:` edit: the ship photo is no longer overwritten with `SC_DATA.images.shipSea` when the server already set one |
| `tests/Feature/HomeContentTest.php` | 10 tests, below |

The request said Laravel 11, `HomeController` and `index.blade.php`; the project is Laravel 12, and the homepage is
`PageController@home` rendering `pages/home.blade.php`, so the feature was built on those rather than adding a second
controller and view.

**How to use it:** Admin â†’ **Homepage** â†’ *Edit* on a section â†’ change text, links or photo â†’ *Save changes* â†’ reload
`/`. To go back to the template copy: `php artisan db:seed --class=HomeSectionSeeder` (this also clears uploaded photo
paths; the files stay in `public/uploads/home/`).

**Commands run**

```powershell
C:\xampp\php\php.exe artisan migrate                                 # adds the two tables, keeps existing data
C:\xampp\php\php.exe artisan db:seed --class=HomeSectionSeeder       # 10 sections, 4 cards
C:\xampp\php\php.exe artisan route:list --path=admin/home-sections   # 3 routes
C:\xampp\php\php.exe artisan test                                    # 70 passed (383 assertions)
node --check public/assets/js/pages/home.js
```

**Verification (`tests/Feature/HomeContentTest.php`, all passing):**

1. Seeder writes the 10 sections in config order; hero title and 4 cards match the template.
2. `/` renders the seeded copy: hero title, eyebrow, `hero-home.jpg`, button links (`/cruises` â†’ full URL, `#ship`),
   ship caption, a card, newsletter heading.
3. With the table emptied, `/` still renders from the config defaults.
4. Admin screens: guest and signed-in customer are sent to `/admin/login`; admin can open the list and every section's
   edit page; an unknown key is a 404.
5. **DB â†’ admin â†’ frontend:** updating the hero (title, text with HTML, external link, blank second button) shows the new
   title, the text escaped, the new link, and no second button on `/`.
6. Empty title, `javascript:` and `//host` links are rejected and nothing is saved.
7. Photo upload: stored as `uploads/home/hero-â€¦.jpg`, shown on `/` instead of the default; a PDF is rejected; "remove"
   deletes the file and the default photo comes back.
8. Cards: edit one (icon, colour, order), delete one, add one, ignore a blank new row; `/` reflects all of it; a bad
   icon or colour is rejected.
9. A hidden section keeps its markup with the `hidden` attribute (and `#featured-grid` stays in the page); other
   sections are not hidden.
10. Editing a section whose row is missing recreates it, with its cards, from the defaults.

Manual check on `artisan serve` against MySQL after migrating: `/` returns 200 with the seeded hero, ship, card and
newsletter copy.

### Step 5b: Homepage content in English and Arabic (2026-10-11)

Request: every homepage field except the photos must exist in both Arabic and English.

**D14. Arabic twin columns, both languages in the page.**
- Storage follows the existing `name_ar` / `label_ar` pattern: each text column gets `{column}_ar` (new migration
  `2026_10_11_000024_add_arabic_to_home_sections.php`, so the already-applied step 5 migration is untouched).
  Bilingual: eyebrow, title, body, both button labels, photo description (alt), caption label and value, card title
  and text. **Shared by both languages:** button links, the photo, visibility, card icon/colour/order.
- The site has no server-side locale yet; the header's **Ø¹Ø±Ø¨ÙŠ** button (core.js) switches `<html dir/lang>` and
  remembers it in `localStorage`. So the homepage prints both languages and CSS shows the one matching `<html lang>`:
  `HasArabicCopy::bi('title')` outputs `<span data-lang="en">â€¦</span><span data-lang="ar" lang="ar">â€¦</span>` (escaped),
  and `theme.css` hides the inactive `data-lang`. Photo `alt` can't be switched with CSS, so images carry
  `data-alt-ar` and `SC.applyLang()` in core.js swaps the alt on load and on toggle.
- **Arabic is optional per field:** an empty Arabic box shows the English text in both modes (and an English-only
  empty field shows the Arabic). Arabic fields have the same length limits as English. A button whose label is set in
  either language needs a link.
- When a real i18n layer arrives (open item 2), `bi()` can switch to returning just the current locale's text; the
  data and admin need no change.

**Files changed:** `app/Models/Concerns/HasArabicCopy.php` (new: `bi()`, `filledBi()`), `HomeSection` and
`HomeSectionItem` (trait + fillable), `config/home.php` (Arabic defaults for all copy and cards; `text_fields` map used
by the controller and tests), `Admin\HomeSectionController` (Arabic rules and columns generated from `text_fields`;
card `title_ar` / `text_ar`), admin views (new `bi-field.blade.php` partial: English and Arabic inputs side by side,
Arabic `dir="rtl"`; the index shows the Arabic heading or "No Arabic heading yet"), `pages/home.blade.php` (all text
through `bi()`), `public/assets/css/theme.css` and `public/assets/js/core.js` (`Laravel:` edits; toggle toast text
updated).

**Existing database:** `artisan migrate`, then a one-off script filled only the **empty** Arabic columns from
`config/home.php` (38 fields), so any admin edits were kept. A fresh install gets them from `HomeSectionSeeder`.

**Verification:**
- `artisan test`: **73 passed (437 assertions)**. New/updated in `HomeContentTest`: every seeded text has an Arabic
  version; seeded Arabic rendered next to the English (hero, alt, card, newsletter button); admin edit page shows the
  `_ar` inputs; saving English + Arabic, empty Arabic falling back to English, Arabic escaped, Arabic length limit;
  Arabic-only button label still requires a link; cards save `title_ar` / `text_ar`.
- Headless browser on `artisan serve` (MySQL): English by default â†’ click **Ø¹Ø±Ø¨ÙŠ** â†’ `lang=ar`, `dir=rtl`, hero heading
  "Ø£Ø¨Ø­Ø± ÙÙŠ Ø§Ù„Ø¨Ø­Ø± Ø§Ù„Ø£Ø­Ù…Ø± Ø¹Ù„Ù‰ Ù…ØªÙ† Ø£Ø±ÙˆÙŠØ§", hero alt, ship heading and main button in Arabic; still Arabic after reload;
  0 console errors, 0 failed requests.

### Step 5c: Language files for fixed words (2026-10-11)

Request: the fixed words in the search widget (labels, "Any port", "2 adults", "sailings match", â€¦) need `en` / `ar`
translation files.

**D15. `lang/{en,ar}/site.php` is the single source for fixed website words**, used by Blade and by the page scripts.
- `lang/en/site.php`, `lang/ar/site.php` (same keys): `search.*` (labels, placeholders, Done, "sailings match"),
  `nights` and `guests.adult|child|infant` as plural strings in Laravel's `trans_choice` format (Arabic has the
  1 / 2 / 3â€“10 / 11+ forms, e.g. "Ù„ÙŠÙ„Ø© ÙˆØ§Ø­Ø¯Ø©", "Ù„ÙŠÙ„ØªØ§Ù†", "3 Ù„ÙŠØ§Ù„Ù"), `guests.join`, `bands.*` (counter row label and
  hint), `date_locale` (`en-GB` / `ar-u-nu-latn`: Arabic month names, Western digits like the prices).
- **Blade:** `@bi('site.search.guests')` (directive in `AppServiceProvider`, class `App\Support\Bi`) prints both
  languages in `data-lang` spans like the admin-edited copy. `HasArabicCopy::bi()` now uses the same `Bi::html()`.
- **JS:** `SC_DATA.i18n = ['en' => â€¦, 'ar' => â€¦]` (`ScDataPresenter`, both `make()` and `minimal()`). core.js adds
  `SC.lang()`, `SC.t(key, replace)` and `SC.tc(key, count)` (parses the same `{1} â€¦|[2,10] â€¦|[11,*] â€¦` format), and fires
  `sc:lang` when the Ø¹Ø±Ø¨ÙŠ button is pressed. `SC.guestText()` and `SC.ui.counterRow()` use them (English output is
  unchanged; in Arabic the counter label comes from the age band's `label_ar`, the hint from the lang file).
- **home.js:** a `paintSearch()` sets the placeholder options, port names (Arabic from `destinations.name_ar`), month
  names, "N nights", the guest text and the counter rows in the current language, and runs again on `sc:lang`.
- `<option>` can't hold spans, so placeholders are printed in the app locale by Blade and relabelled by the script.

To add a word: put the key in **both** files (a test fails if the keys differ), then use `@bi('site.â€¦')` in Blade or
`SC.t('â€¦')` in a page script.

**Verification:** `artisan test` **74 passed (447 assertions)**; new `test_fixed_search_words_come_from_the_language_files`
(key parity en/ar, bilingual labels on `/`, `SC_DATA.i18n`). Headless browser: English labels, ports, months
("October 2026"), "3 nights", "2 adults", "17 sailings match", Done â†’ after Ø¹Ø±Ø¨ÙŠ: "Ø§Ù„ÙˆØ¬Ù‡Ø©", "Ø§Ù„ÙˆØ¬Ù‡", "Ø£ÙƒØªÙˆØ¨Ø± 2026",
"3 Ù„ÙŠØ§Ù„Ù", "Ø¨Ø§Ù„ØºØ§Ù†", "17 Ø±Ø­Ù„Ø© Ù…Ø·Ø§Ø¨Ù‚Ø©", "ØªÙ…"; adding a child in Arabic gives "Ø¨Ø§Ù„ØºØ§Ù† ÙˆØ·ÙÙ„ ÙˆØ§Ø­Ø¯"; 0 console errors.

### Step 5d: Header and footer in English and Arabic (2026-10-11)

Request: translate the header, footer and their links; keep the logo text ("SaferCruise / by safer.travel") as it is.

- `lang/{en,ar}/site.php`: new groups `nav.*` (Home, Cruises, The ship, Destinations, My bookings, My account, Admin,
  Sign in/out, language button) and `footer.*` (about text, Visit safer.travel, Explore, All cruises, Help, Terms,
  Cancellation policy, Contact us, Individuals/Companies, address, `© :year Safer. All rights reserved.`, prices in USD,
  Chat with us).
- `partials/header.blade.php`, `partials/footer.blade.php`: every word through `@bi(...)`, so it switches on **every
  page** with the عربي button. `partials/logo.blade.php` is unchanged.
- **Not translated on purpose:** the logo, brand names (Safer Cruise, safer.travel, Facebook/YouTube/Instagram), phone
  numbers, email. Phone links are `dir="ltr"` + `inline-block` so "+90 …" keeps its order on the Arabic layout.
- The language button now names the *other* language: "عربي" on the English page, "English" on the Arabic page.
  The toast says "تم التبديل إلى العربية" / "Switched to English".
- Still English: `aria-label` / `title` attributes (can't hold the two-span markup) and the WhatsApp pre-filled message.

**Verification:** `artisan test` **74 passed (479 assertions)**; the language-file test now checks the bilingual
header and footer on `/`, `/cruises`, `/ship` and `/login`, and that the logo is unchanged. Headless browser: nav
"Home, Cruises, The ship, Destinations" → "الرئيسية، الرحلات، السفينة، الوجهات"; "My bookings / Sign in" → "حجوزاتي /
تسجيل الدخول"; footer headings and bottom line in Arabic; logo text identical in both modes; 0 console errors.

### Step 5e: All database content in English and Arabic (2026-10-11)

Request: ship data and ship facts, and every database table, in two languages.

**Audit.** Every table was classified:

| Table | Arabic columns added (`{column}_ar`) |
| --- | --- |
| `ships` | name, tagline, flag, home_port, description, story (json) |
| `ship_specs` (ship facts) | label, value, unit |
| `ship_zones`, `ship_essentials` | title, text |
| `ship_faqs` | question, answer |
| `facilities` | value, label, description |
| `cabin_categories` | badge, short_description, description, size, balcony_size, beds, bedroom, features (json); `name_ar` already existed |
| `cruises` | summary; `name_ar` already existed |
| `itinerary_days` | time_label, description |
| `destinations` | country, blurb, description, highlights (json), visa_note; `name_ar` already existed |
| `testimonials` | name, from_city, text |
| `age_bands` | hint; `label_ar` already existed |
| `promo_codes` | label |
| `home_sections`, `home_section_items` | done in step 5b |

**Not translated, by design:** `users`, `bookings`, `booking_travellers`, `payments`, `favorites`,
`newsletter_subscribers` (personal or operational data), `sailings`, `sailing_cabin_prices` (codes, dates, prices),
`image_slots` (admin-only labels; photos have no language), framework tables. Identifiers stay English: slugs, keys,
promo codes, and **port names in routes** (`cruises.route`, `departure_port`, `itinerary_days.port`), because they are
the keys behind `?port=` filters and "cruises that call here"; they are *shown* in Arabic via the destinations' `name_ar`.

**D16. Server-side language (replaces the client-only switch of 5b–5d).** Most content reaches the page through
`SC_DATA`, so the server must know the language:
- `App\Http\Middleware\SetLocale` (web group) sets the app locale from the **`sc_lang` cookie** (`ar` / `en`, not
  encrypted: `encryptCookies(except:)` in `bootstrap/app.php`). The admin panel always stays English.
- The header's عربي / English button (core.js) writes the cookie and **reloads**. `layouts/app` renders
  `<html lang dir>` from the locale; the old `localStorage` "sc_dir" preview, the `[data-lang]` CSS and the alt-text
  swapping were removed.
- `Bi::html()` / `@bi()` / `HasArabicCopy::bi()` now print only the current language (fallback to the other one when
  empty) instead of two spans.
- `HasArabicCopy` (all content models): `TRANSLATABLE` lists the columns; `initializeHasArabicCopy()` makes the
  `_ar` twins fillable and casts json ones as arrays; `tr($column)` returns the current-language value.
- `ScDataPresenter` uses `tr()` for every translated field; in Arabic, cabins' `nameEn` carries the Arabic name (what
  the scripts print large) and `nameAr` the English one. New `SC_DATA.lang` and `SC_DATA.portNames` (English port /
  country → Arabic, plus "At sea" → "في البحر"; empty in English).
- core.js `SC.port()` shows port names in the page language; used in route lines, sailing cards, catalog filters,
  cruise details (ports, itinerary), booking review, dashboard, destination titles and the homepage slider.
- Also localized: promo label (`POST /booking/promo`), booking confirmation (cruise, ship, cabin), ship page title
  (`#ship-name`, from the database).

**Admin.** `Field::arabic()` adds an Arabic twin (`{name}_ar`, label "(عربي)") right after the field: same type and
length limit, optional, right-to-left input, help "Leave empty to show the English text". `Resource::allFields()`
expands the twins for rules, fill and the form (index columns unchanged). 37 fields marked across Ships, Ship facts,
Life on board, Good to know, Ship FAQs, Facilities, Cabin categories, Cruises, Destinations, Testimonials, Age bands,
Promo codes. The itinerary editor has Arabic time and description boxes per day.

**Data.** Migration `2026_10_11_000025_add_arabic_to_content_tables.php`; `ArabicContentSeeder` (run by
`DatabaseSeeder`) holds the Arabic for all template content and fills **only empty** Arabic columns, so admin edits
are kept. Applied to MySQL with `artisan migrate` + `artisan db:seed --class=ArabicContentSeeder`: **268 texts, 0
without Arabic**.

**Verification:** `artisan test` **80 passed (1014 assertions)**. New `BilingualContentTest`: every DB table is
either a content table with `_ar` columns or listed as not content (a new table fails until classified); every
seeded text has Arabic; `SC_DATA` in Arabic (ship, facts, zones, essentials, FAQs, facilities, cabins, cruises,
itinerary, destinations, port names, testimonials, age bands) with English keys kept; promo label; admin shows
and saves the Arabic boxes on every content screen, English required / Arabic optional, same length limits;
itinerary editor saves Arabic. `HomeContentTest` now checks pages per language via the cookie and that the admin
stays English. Headless browser: عربي → reload → `lang=ar dir=rtl`; ship story, facts, facilities, cabin tabs,
destinations, testimonials, cruise name and itinerary ("سفاجا، مصر", "في البحر") in Arabic; 0 console errors.

### Step 5f: Admin → Cruise pages (2026-10-11)

Request: a menu entry like Homepage for the other pages: "Text, buttons and photos of each ship section, category
section, cruise section, destination section, in page order. Sailings, facilities, cabins, destinations and
testimonials themselves come from their own screens; here you edit the headings around them", in both languages.

Read as the four other public pages: **Ship page**, **Cruises list** (catalog with its categories / filters),
**Cruise details** (shared by every cruise), **Destinations**.

**D17. One section system for every page.** `home_sections` gains a `page` column (migration
`2026_10_11_000026_add_page_to_home_sections.php`; unique `(page, key)` instead of `key`). The homepage keeps
`config/home.php`; the other pages are described in the new **`config/pages.php`** (name, public route, sections
with fields, default photo, per-section admin `labels`, `help`, `can_hide`, English + Arabic content and items).
`HomeSection::pageConfig()`, `pages()`, `forPage()` (`forHome()` = `forPage('home')`), `label()`, `editUrl()`.
New field group `subheading` (one short text, stored in `caption_label`).

| Page | Sections (page order) |
| --- | --- |
| Ship page | Hero (2 buttons + photo; name/tagline/chips stay from Ships), About the ship and facts (heading, facts heading, note), Life on board (heading, text, facilities heading), Cabins, Good to know, Questions, Closing call to action |
| Cruises list | Page heading and search (heading, text, search placeholder), No results (heading, text, button; can't be hidden, catalog.js shows it) |
| Cruise details | Departure dates*, About this cruise, Included in your fare (list), Not included (list), Day-by-day itinerary, Who's travelling*, Choose your cabin*, On board, Health & safety (text + 5 accordion items), Note under the booking summary (* needed to book: can't be hidden) |
| Destinations | Page heading, Closing call to action |

**Admin.** Sidebar **Cruise pages** (under Homepage) → `GET /admin/pages`: the description above, a jump list and one
table per page (photo, section, heading in English and Arabic, shown/hidden, Edit). `GET|PUT
/admin/pages/{page}/{key}` reuse the Homepage editor (`HomeSectionController::editPage/updatePage`), which is now
page-aware (breadcrumb, save URL, labels, help, subheading, no visibility box when `can_hide` is false). The shared
table is `admin/home-sections/table.blade.php`. Uploads are named `{page}-{key}-xxxxxx` in `public/uploads/home/`.

**Frontend.** `PageController::ship/catalog/destinations` and `CruiseController::show` pass `$sections`; the four
templates print every heading, text, button, list row and the ship hero photo from them (`bi()` / `tr()`), with the
`hidden` attribute for hidden sections. `ship.js` no longer overwrites an uploaded hero photo.

**Data.** `HomeSectionSeeder` writes all pages. On MySQL: `artisan migrate`, then a one-off script created only the
missing sections (21 new, the 10 homepage rows untouched).

**Verification:** `artisan test` **87 passed (1193 assertions)**. New `PageSectionsTest`: seeded pages and items;
screen access, order, description, every edit page, per-section labels, 404s; ship page edits in English and Arabic
(cookie); hero photo upload/remove and hidden section; cruise details list edit, Arabic render, locked sections;
catalog placeholder and destinations in both languages; pages render with no rows. `BilingualContentTest` now also
covers the new rows (all have Arabic). Browser: sidebar "Cruise pages", tables and editor render; `/ship` in Arabic
shows "شاهد الرحلات", "صُممت للبحر الأحمر", "حقائق عن السفينة", "كل ما على السطح"; 0 console errors.

### Step 5g: Breadcrumbs and fixed words of the page templates (2026-10-11)

Request: add breadcrumbs, and translate every static word in the page Blade files through the `lang` folder.

- **`lang/{en,ar}/pages.php`** (new, same keys): `breadcrumb.*`, and per page (`home`, `ship`, `catalog`, `cruise`,
  `destinations`) the browser title and meta description, in-page navigation, catalog filter / sort / layout labels,
  buttons ("View all photos", "Expand all", "Continue", "Show results"…), placeholders and screen-reader labels
  (`aria-label`, `sr-only`). Titles take the ship or cruise name (`:ship`, `:cruise`, `:nights`).
- **`partials/breadcrumb.blade.php`** (new): one translated trail (`$items` = [label, url|null], `tone` light/muted,
  optional `currentId`), an `<ol>` with `aria-current="page"` on the current page, and a schema.org
  `BreadcrumbList` JSON-LD pushed to `<head>`. Used on the ship page, cruises list, destinations and cruise details;
  the cruise page's last crumb and `<title>` are now server-rendered from the cruise name (`#crumb-name` kept for
  details.js).
- `pages/*.blade.php`: every remaining fixed word now uses `__('pages.…')` (or `@bi('site.…')` from 5c). Since 5e the
  server knows the language, so `__()` also works inside attributes. The ship page `<h1>` shows the ship name from the
  database instead of the hard-coded "AROYA". A scan of the five templates finds no English text left between tags or
  in `aria-label` / `placeholder` / `alt`.
- **Still English** (generated by the page scripts, not Blade): sailing-card words ("Departs", "Returns", "Length",
  "nights", "from", "From, per person", "Select sailing"), cruise tags, catalog chips and "Visiting / Any port", the
  details booking summary and itinerary toggle text, booking and account screens.

**Verification:** `artisan test` **90 passed (1306 assertions)**. New `PageTranslationTest`: `pages` and `site`
language files have identical keys in both languages; breadcrumbs on the four pages in English and Arabic (labels,
order, `aria-current`, JSON-LD); titles and fixed words per page in both languages, and none of the English ones on
the Arabic page. Browser: Arabic cruises list shows breadcrumb, filters, sort and result count in Arabic; cruise page
breadcrumb "الرئيسية / الرحلات / اكتشاف البحر الأحمر", section nav and title in Arabic; 0 console errors.

### Step 5h: Words built by the page scripts (2026-10-11)

Reported: on the Arabic cruises list the highlights, nights, buttons and many other words were still English (they are
built in the browser by catalog.js and core.js, not by Blade).

- **`lang/{en,ar}/ui.php`** (new, same keys): sailing card (Departs / Returns / Length, "From, per person", "Select
  sailing", "Also departs …", ship and port line, WhatsApp text and label), tags and catalog highlights, favourites
  labels and toasts, catalog "Visiting / Any port", filter chips, pagination, cabin pop-up, terms pop-up, ship page,
  destinations, cruise details (facts, dates, itinerary, capacity warning, cabin cards, price rows, booking summary,
  mobile bar, toasts), homepage cabin showcase, slider, testimonials and newsletter toasts. Plurals use the
  `trans_choice` format with the Arabic 1 / 2 / 3–10 / 11+ forms (nights, days, cruises).
- `Bi::scriptStrings()`: `SC_DATA.i18n.{en,ar}` = `site.php` + `ui.php` (under `ui`); scripts call `SC.t('ui.…')`
  / `SC.tc(…)`. `SC.fmtDate` / `SC.fmtMonth` use `site.date_locale`, so dates read "15 نوفمبر" in Arabic.
- Edited: `core.js` (cards, tags, favourites, error fallback, modal close label, terms and cabin pop-ups),
  `pages/catalog.js`, `home.js`, `ship.js`, `destinations.js`, `details.js` — 92 literal strings replaced, all files
  pass `node --check`.
- In Arabic the small second-language line under cabin and port names is no longer shown (it showed the English
  name); it stays on the English pages, where it shows the Arabic name.
- Terms and cancellation table: Arabic versions in `config/cruise.php` (`text_ar`, `cancellation_ar`), picked by
  `ScDataPresenter::terms()`.
- Header / footer screen-reader labels (menu, logo, WhatsApp button) and the WhatsApp pre-filled message now come
  from `site.php`.

**Verification:** `artisan test` **91 passed**; `PageTranslationTest` now also checks `ui.php` key parity, the
`ui` words in `SC_DATA` and the Arabic terms. Browser scan of every visible word and `aria-label` / `alt` /
`placeholder` / `title` on the home, cruises list, ship, destinations and cruise details pages in Arabic (cabin pop-up
open): the only Latin text left is the brand "Safer" and sailing codes (e.g. RSD-261115). 0 console errors. The
`mm/dd/yyyy` hint in the date filter is the browser's own date control and follows the visitor's browser language.

### Step 6: Add photo slots, and upload photos straight from gallery fields (2026-10-11)

Request: a button to add photo slots, and direct uploads inside a cruise's gallery (the gallery only let you pick
from the 22 fixed slots).

**How galleries and slots relate (unchanged):** every photo on the site is a named slot (`image_slots`); records
store slot keys (`cruises.image_slot` card photo, `cruises.gallery_slots` ordered list, cabins `image_slots`, ship,
zones, destinations). Changing a slot's photo changes it everywhere that slot is used.

- Migration `2026_10_11_000027_add_is_custom_to_image_slots.php`: `image_slots.is_custom` (false for the template's
  22 slots).
- `ImageSlot`: `UPLOAD_DIR`, `fromUpload()` (new custom slot with a unique key made from the name), `storeUpload()`,
  `deleteUpload()` (only inside `public/uploads/image-slots/`), `usageMap()` (slot key → where it is used: ships,
  zones, destinations, cruises incl. soft-deleted, cabins, page-section default photos); `url()` is safe for a slot
  with no photo.
- **Photo slots screen:** "Add a photo slot" (name, optional key, optional recommended size, photo; `POST
  /admin/image-slots`). Each card shows **Used by: …** or "Not used on any page yet", an "Added by you" tag for custom
  slots, Replace photo, and **Delete slot** (`DELETE /admin/image-slots/{key}/slot`) for custom slots that nothing
  uses. Built-in slots can't be deleted; a custom slot's photo can't be removed on its own (it has no fallback).
- **Direct uploads in every photo field** (generic, so cruises, cabins, destinations, ships and life on board all get
  it): gallery fields (`image_slots`) have an "Upload new photos" box (several files, up to 12, 5 MB each); single
  photo fields (`image_slot`, e.g. the cruise card image) have "…or upload a new photo". `Resource::fill()` →
  `storePhotoUploads()` turns each file into a custom slot named after the record ("AROYA – Repositioning – Gallery
  4") and appends it to the gallery in the order picked, or switches the single field to it. Field rules validate
  `{name}_upload`. The form now posts `multipart/form-data`, and photo fields show thumbnails of the chosen photos
  in order.

**Verification:** `artisan test` **95 passed**; new `PhotoSlotsTest`: add a slot (key from name, suffix on clash,
typed key unique, photo required and must be an image), choose it elsewhere; only unused custom slots can be
deleted (usage named in the error, file removed), built-in slots protected; two photos uploaded into a cruise
gallery are appended in order as custom slots, reach the cruise page and show as used; a PDF is rejected with
nothing saved; an upload replaces a destination's single photo and the old slot stays. MySQL migrated. Browser:
Photo slots add form and gallery upload box render; 0 console errors.

### Step 6b: Replace and delete on every photo slot (2026-10-11)

- Every slot card (built-in and custom) has **Replace photo** and **Delete slot**; built-in slots with an uploaded
  photo also keep "Remove uploaded photo" (back to the stock photo).
- Delete works for any slot that nothing uses; otherwise it is refused with the list of places using it. Besides
  records and page-section defaults, `usageMap()` now counts the two slots the page scripts read directly
  (`ScDataPresenter::SCRIPT_SCENES`: `hero`, `exterior`) as "Website template (fallback photo)".
- Fixed: `usageMap()` merged homepage and page sections with `+`, so the ship page's `hero` section was skipped.
- Direct gallery uploads now get short keys (`aroya-repositioning-4`; single photo fields `yanbu-photo`) instead of a
  key cut at 30 characters (an earlier upload on the local DB keeps its key `aroya-repositioning-gallery-sl`).
- Tests: **96 passed**; `PhotoSlotsTest::test_every_slot_has_replace_and_delete` (buttons on every card, replace a
  built-in photo, delete a built-in slot once unused, template slots protected), new key format checked.

### Step 7: Media library replaces photo slots (2026-10-13)

Request: pick photos like the media library in the safeer project (upload, or choose from the server), with no
slot dropdowns; then remove photo slots completely. **This supersedes D7 and Steps 6 / 6b.**

- **Storage:** records hold the image itself, a path under `public/` or a photo URL. Columns: `ships.image` /
  `hero_image`, `ship_zones.image`, `destinations.image`, `cruises.image` / `gallery` (json), `cabin_categories.images`
  (json). Migration `2026_10_13_000001_replace_image_slots_with_direct_images` converts each slot key to what the
  slot showed (upload → `assets/img/aroya/{key}.jpg` → stock URL → SVG) and drops `image_slots`. Uploaded files stay
  where they were (`public/uploads/image-slots/`).
- **Removed:** `ImageSlot`, `Admin\ImageSlotController`, `admin/image-slots` routes and view, the sidebar link,
  `ImageSlotSeeder`, `SC_DATA.imageFallbacks` (now `{}`: broken images show core.js's placeholder). Seeders use
  `Database\Seeders\StockPhotos` (the template's stock URLs by name). `SC_DATA.images` only has `shipHero` /
  `shipSea`, from the ship's photos; page-section defaults use `['ship' => 'image' | 'hero_image']`.
- **`App\Support\MediaLibrary`:** `url()` / `urls()` for the site, `store()` for uploads (`public/uploads/media/
  {record}-{n}-xxxxxx.jpg`), `items()` for the library (images under `public/uploads` and `public/assets/img/aroya`,
  newest first, plus the photo URLs records use), `isValid()` (library file or http(s) URL),
  `maxUploadBytes()` (5 MB or PHP's lower `upload_max_filesize` / `post_max_size`).
- **Admin:** field types `image` / `images` (`Field::image()`, `Field::images()`) render
  `admin.partials.media-picker`; the shared modal `admin.partials.media-library` loads `GET admin/media-library`
  (24 per page, search, load more on scroll). Galleries: drag to reorder, × to remove, multi-select from the library,
  new uploads previewed (removable) and appended on save. Oversized files are refused in the browser and get a clear
  message on the server (PHP's "failed to upload" happened when a photo was bigger than the server's limit).
- Tests: **89 passed**; new `MediaLibraryTest` (slots gone, library listing/search, pick + reorder + remove, uploads,
  limits, single photo upload / clear). Local MySQL migrated (backup taken first); cruise 4 kept its 4 photos.

### Step 8: Customers vs staff, customer export, Seller role, bookings assigned to sellers (2026-10-14)

- **Roles** (`App\Enums\UserRole`): `customer`, `seller`, `admin`. `User::isStaff()` (admin or seller), scopes
  `customers()`, `staff()`, `sellers()`. Gates: `admin-panel` (staff; the whole `/admin` group), `admin` (admins;
  every admin route except the dashboard and bookings, see `routes/admin.php`), `view-booking` (admins, or the
  seller the booking is assigned to; also opens the guest voucher from the panel). The admin sign-in accepts staff.
- **Sellers** see a short menu (Dashboard, My bookings) and only their assigned bookings: list, details, notes,
  record payments. Dashboard figures cover their bookings; the sailings box is hidden. Cancelling, removing payment
  entries and (re)assigning are admin-only.
- **Customers** (`/admin/customers`, `CustomerResource`): only `role = customer`; search, filters (nationality,
  has / no bookings, registration dates), details page (`customers/{id}`: profile, totals, bookings), edit
  (Account type promotes to Seller / Admin), delete only without bookings. **Export to Excel**
  (`customers/export`): the filtered list as UTF-8 CSV with BOM (Arabic shows in Excel), columns ID, names, email,
  phone `(+966) 5…`, nationality, registered, email verified, bookings, confirmed bookings, last booking, status;
  cells starting with `= + - @` are prefixed with `'`. No Excel package added (composer.json has none).
- **Admins & staff** (`/admin/users`, `UserResource`): only admins and sellers; Role select (Admin / Seller /
  Customer), assigned bookings count with a link to them. Each screen 404s for people of the other kind
  (`Resource::scope()`).
- **Bookings:** migration `2026_10_14_000001_add_seller_id_to_bookings_table` (`seller_id` → users, null on delete);
  `Booking::seller()`, `User::assignedBookings()`. Admins pick the seller on each row of the bookings tables and on the
  booking page (`PATCH bookings/{ref}/seller`, sellers only), and filter the list by seller or Unassigned.
- Generic resources gained `scope()`, `filter()`, `indexQuery()` and `indexToolbar()`. Seeder adds the demo seller.
- Tests: **98 passed**; new `StaffCustomersSellersTest` (separation and 404s, filters and details, admin-only
  screens, CSV export incl. BOM / Arabic / formula guard / filters, creating sellers and seller sign-in,
  assign / reassign / unassign / filter / seller deleted, seller limited to own bookings). Local MySQL migrated
  (backup first), Apache smoke test as seller and admin.

### Step 9: Tiered cabin pricing, factors removed, next sailing on the cruises list (2026-10-18)

New business rules: a cabin is priced by how many people share it, not by multiplying a per-person rate.

**Pricing rules** (section 2 has the full formula; `PricingService::fareLines()` and `SC.fareLines()` are the same):

| Party (adults + children, infants) | Fare |
| --- | --- |
| 1 paying guest (± infants) | Single |
| 2 paying guests (± infant) | Double |
| 3 paying guests | Double + 3rd guest (extra) |
| Infants | Free ($0); see step 11 for how they count towards the cabin limit |

> **Superseded by step 11:** the capacity rule below (3 adults and children + up to 4 infants on top) was replaced
> the same day. Infants now count towards the 3-guest limit and each needs an adult. Pricing is unchanged.

- A cabin holds **at most 3 adults and children** (`config('cruise.max_cabin_guests')`, `CabinCategory::capacity()`),
  plus **up to 4 infants in every cabin** (`config('cruise.max_infants_per_cabin')`), who are free and take no paid
  place. The old "one infant per adult" rule was removed so the 4 infants are reachable; at least 1 adult is still
  required. A child as 2nd guest shares the double price; the extra price is for the 3rd guest, adult or child.
- Fees (Age bands, per guest per night), promo codes and the booking total are unchanged.
- Quote lines are now `single` / `double` / `extra` / `infant` (labels in `lang/{en,ar}/site.php` → `pricing`), stored in
  `bookings.price_snapshot` as before. Old bookings keep their old adult/child lines and still display.
- "From, per person" on cards and date chips = cheapest double price ÷ 2 (two sharing), display only.

**Database** (migration `2026_10_18_000001_switch_to_tiered_cabin_pricing`, reversible):

| Table | Change |
| --- | --- |
| `sailing_cabin_prices` | + `price_single`, `price_double`, `price_extra` (decimal 10,2, whole cabin, whole cruise); − `price_adult`, `price_child`, `price_infant`. Existing rows backfilled: single = old adult, double = 2 × old adult, extra = old child, so 1–2 adult bookings cost the same as before |
| `sailings` | − `price_factor` |
| `cruises` | − `price_factor` |
| `cabin_categories` | − `base_rate_adult`, `base_rate_child`, `base_rate_infant` (the rate card); `max_guests` above 3 set to 3 |

**Backend:** `PricingService` lost `rateCardPrices()` / `syncSailingPrices()`; it has `fareLines()`, `quote()` and
`latestPrices($cruise)` (starting prices for a new sailing). `SailingCabinPrice::tiers()`. `Sailing::fromPrice()` uses
the double price. `ConfirmBookingRequest` checks adults + children against the cabin (max 3) and infants against 4. `ScDataPresenter`
sends `prices: {single, double, extra}` per sailing and cabin plus `maxCabinGuests` and `maxInfants`; `rates`, `priceFactor` and `factor` are
gone.

**Front end:** `SC.prices()` reads the stored tiers only (no formula fallback); new `SC.fareLines()`; `SC.quote()`
builds its lines from it. Details page cabin cards show "Cabin price for the whole cruise: 1 guest / 2 guests /
3rd guest / Infant Free"; summary, review and catalog follow. A cabin with no prices on a sailing can't be chosen.

**Admin panel:**

- **Sailing form** (create and edit): price grid per cabin with **Single (1 guest)**, **Double (2 guests)**,
  **3rd guest (adult or child)**, Infant "Free", cabins available, sold out. All three prices are required. On create
  the grid is filled from the cruise's latest sailing. The note explains the tiers and the 3-guest limit.
- **Removed:** the cruise "Price factor" field, the sailing "Price factor" field, the "Recalculate prices" button and
  its route (`POST sailings/{sailing}/recalculate`), the cabin per-night rates, the "Factor" column and the
  "price factor ×" subtitle on the sailings list, and the old note "Rate card = cabin rate × nights × cruise factor ×
  sailing factor…".
- **Sailings list:** "Cabin prices (single / double / 3rd guest)" per cabin.
- **Cabin categories:** "Maximum guests" defaults to 3 and accepts 1–3.
- **Cruises list:** new **Next sailing** column: the closest departure from today that isn't cancelled
  (`withMin` on `sailings.departure_date`), with "In N days", or "None scheduled". Generic index views now format
  index-only date fields.

**Seed data:** cruises carry explicit `[single, double, extra]` prices per cabin, used for all their sailings; all
cabins hold 3; "up to four guests" copy changed to three (English and Arabic). Demo past sailings copy the cruise's
prices.

- Tests: **106 passed**. `PricingServiceTest` rewritten (single, double, child as 2nd guest, 3rd guest, infants free,
  family with promo, from price, latest prices); `AdminPanelTest` (tier grid required and saved, prefilled create
  form, no factor / recalculation, cabins of another ship rejected, next sailing column skips cancelled, cabin
  limit 3); `BookingFlowTest` (server total 8,800 for 2 adults + 1 child with SAFER10; full cabin + 4 free infants
  accepted, 5 infants rejected); `PublicSiteTest` (tier prices, limits 3 and 4 in `SC_DATA`). Migration checked up
  and down on SQLite.
- **To apply locally:** `C:\xampp\php\php.exe artisan migrate` (back up `safer_cruise_db` first), then review the
  prices of each sailing in Admin → Cruises → Sailings.
- Applied 2026-10-18: backup `C:\Users\admin\Downloads\files\db-backups\safer_cruise_db-2026-10-18-before-tiered-pricing.sql`,
  migration run on MySQL, XAMPP copy synced.

### Step 10: Sign in, register, booking, confirmation and account in Arabic and English (2026-10-18)

The browsing pages were already bilingual (steps 5b–5h). The remaining pages and every message the visitor can see
now follow the header's عربي button too.

**How it works** (unchanged mechanism, now covering every public page):

| Layer | Reads | Notes |
| --- | --- | --- |
| Language | `sc_lang` cookie → `App\Http\Middleware\SetLocale` → `app()->getLocale()` | Admin panel always English |
| Direction | `layouts/app.blade.php`: `<html lang dir="rtl|ltr">` | Email, password, phone and booking reference stay `dir="ltr"` inside Arabic pages |
| Blade | `{{ __('site.…') }}`; links inside sentences as `:placeholders` with `{!! !!}` and escaped values | |
| Page scripts | `SC.t('booking.…')`, `SC.tc('account.sails_in', n)` from `SC_DATA.i18n` (`Bi::scriptStrings()`: all of `site.php`, plus `ui.php` under `ui`) | Nothing to register: new `site.php` keys reach the scripts automatically |
| Server messages | `__('site.…')` in controllers, `ConfirmBookingRequest`, `AgeBandValidator`, `BookingService`; Laravel's own rules from the new `lang/ar/validation.php` | Same words as the browser checks |
| Dates | Blade: `translatedFormat('j M Y')` (Carbon follows the locale: "13 ديسمبر 2026"); scripts: `SC.fmtDate` | Western digits everywhere, as for prices |
| Form values | Gender and nationality are stored in English (the server validates them); shown via `site.genders` / `site.nationalities` (`SC.genderLabel`, `SC.natLabel`, `Bi::value()`) | Ports via `Bi::port()` (server) / `SC.port()` (scripts) |

**New keys in `lang/{en,ar}/site.php`** (same keys in both files; `PageTranslationTest` checks it):

| Group | Used by | Contents |
| --- | --- | --- |
| `auth.*` (20) | `auth/login`, `auth/register`, `Auth\LoginController`, `Auth\RegisterController` | titles, intros, labels (first/last name, email, password, repeat), hint, remember me, buttons, toggle links, wrong-password and name/email errors |
| `booking.*` (~65) | `booking/show`, `booking.js`, `confirmation` labels | stepper, empty state, traveller form labels, contact block, review sections (trip, cabin, travellers), price table, promo code, total note, terms sentence, confirm / confirming / failed |
| `booking.errors.*` (37) | `booking.js`, `SC.checkBand`, `ConfirmBookingRequest`, `AgeBandValidator`, `BookingService`, `BookingController::promo` | field errors (name, email, phone per country, gender, nationality), the "N fields need attention" plural, date-of-birth rules per band, sold out, cabin too small, infant needs an adult (step 11), promo invalid |
| `genders`, `nationalities` | traveller forms, review, voucher, profile | English value → label; the English `nationalities` list is built from `config('cruise.nationalities')` |
| `confirmation.*` (11) | `booking/confirmation` | headings, "details sent to…" sentence, reference, status badges, total, voucher buttons |
| `account.*` (~75) | `account/dashboard`, `dashboard.js`, `AccountController` | menu, overview, stats, booking tabs and cards, status and payment tags, "sails in N days" plural, booking modal, favourites, profile and password forms, notifications, toasts |
| `errors.*` (4) | `errors/403` (website branch) | |

Plus `lang/ar/validation.php`: Arabic for Laravel's rules used on the website (required, email, confirmed, unique,
min/max, password numbers…) and attribute names (البريد الإلكتروني، كلمة المرور…).

**Pages changed:** `auth/login`, `auth/register`, `auth/partials/field` (ltr for email/password), `booking/show`,
`booking/confirmation`, `account/dashboard`, `errors/403`. **Scripts:** `core.js` (`SC.checkBand` messages,
`SC.genderLabel`, `SC.natLabel`), `booking.js` and `dashboard.js` (no English left; option values stay English, the
text is translated; saved price lines are labelled from their band so old bookings show in the page language).

- Tests: **112 passed**; new `LocalizedPagesTest` (sign in / register in both languages with `dir`, Arabic errors
  for wrong password, Laravel rules and duplicate email, booking page and its `SC_DATA.i18n` words, Arabic server
  errors for date of birth / phone / promo, Arabic voucher with Arabic month and nationality, account page and
  password error). Checked in a headless browser on `localhost/cruise/public` in Arabic: booking with a sample
  booking (form, plural error summary, age message, review, summary), sign in, account overview, bookings, booking
  modal, notifications. No console errors.

### Step 11: Cabin capacity counts infants; every infant needs an adult (2026-10-18)

Replaces the capacity rule of step 9 ("3 adults and children, plus up to 4 free infants"). Tiered pricing is unchanged.

**Rules** (one cabin per booking):

| Rule | Detail |
| --- | --- |
| Cabin limit | **adults + children + infants ≤ 3** (`config('cruise.max_cabin_guests')`, `CabinCategory::capacity()` = the cabin's own `max_guests`, never above 3) |
| Infant with adult | A party with infants must include **at least one adult**. Any number of infants is fine within the limit (1 adult + 2 infants is allowed) |
| At least one adult | Unchanged: every booking needs an adult |
| Price | Unchanged: adults + children pick the tier (single / double / double + extra); infants are $0 and pay no fees |

Allowed: 1A, 2A, 3A, 1A+1C, 1A+2C, 2A+1C, 1A+1I, 1A+2I, 2A+1I, 1A+1C+1I. Blocked: anything above 3 people,
and any party without an adult (e.g. 1 child + 1 infant).

**Removed:** `config('cruise.max_infants_per_cabin')` (4), `SC_DATA.maxInfants`, the "too many infants" message, the
separate infant counter limit in `details.js` and `home.js`, and the home search widget's old limit of 6 adults /
6 children (now the same 3-guest rule).

**Backend:** `ConfirmBookingRequest` checks `infant > 0 && adult < 1` (`booking.errors.infant_needs_adult`) and
`adult + child + infant > capacity` (`booking.errors.cabin_too_small`, now "fits up to :max guests including
infants"); `guests.*` are capped at 3; with infants in the party, the "at least one adult" error explains that infants
need an adult.

**Frontend** (`core.js`, shared by the pages):
- `SC.guestLimits(band, guests, cap)`: min/max for each +/- counter: adults 1…room, children 0…room, infants 0…room
  and **0 when there is no adult**; room = cap − the other guests.
- `SC.guestError(guests, cap)`: same checks as the server, in the page language.
- `SC.fitGuests(guests, cap)`: trims guest counts saved under older rules (infants first, then children, then adults).
- `SC.guestTotal(guests)`.
- `details.js`: counters use `SC.guestLimits` with the largest cabin still on sale; the "cabin too small" warning and
  disabled cabins count infants. `home.js`: search counters use the same rule. `booking.js`: blocks the review step
  with `SC.guestError` and a link back to the cabins if the saved party breaks the rules; "Guests in cabin" shows
  everyone, e.g. "3 of 3".

**Admin:** sailing form and cabin category help say "at most 3 guests, infants included; infants with an adult".

- Tests: **112 passed**. `BookingFlowTest`: 2A+1C+1I, 1A+3I and 2A+2C rejected; 1C+1I without an adult rejected with
  the infant message; 1A+2I booked at the single price ($5,460 + fees for 1 adult) and 2A+1I at the double price.
  `PublicSiteTest`: `maxCabinGuests` 3 and no `maxInfants`. Checked in a headless browser on the details page: a
  saved 2A+1C+4I party is trimmed to 2A+1C, counters stop at 3 people, infant "+" is only enabled with an adult and
  room, adults never go below 1. No console errors.

### Step 12: Fix empty cruise list and $NaN prices after the tiered-pricing deploy (2026-10-18)

Reported on `cruise.safer.travel`: the cruise list showed "0 sailings", and the cruise page showed `$NaN` and raw keys
(`ui.details.adult`).

- **Empty list (bug from step 9):** `catalog.js` `priceFor()` still read `SC.prices(…).adult`, which tiered pricing
  removed. Every price became `NaN`, so the "price ≤ maximum" filter dropped every sailing. Now uses `.perPerson`
  (cheapest double ÷ 2), like the cards. The same leftover in `ship.js` ("from $… pp" on cabins) is fixed too.
- **`$NaN` and `ui.details.adult` on the cruise page:** the server was already sending the new files, but the browser
  ran its cached copy of the old `details.js` / `core.js` against the new data and words. IIS sends no
  `Cache-Control` for static files and the script URLs never changed. New `App\Support\Asset::url()` and Blade
  `@asset('assets/js/core.js')` add `?v=<file modification time>` to every script and stylesheet in
  `layouts/app`, `layouts/admin`, `admin/login` and the page views, so each deploy forces a fresh download.
- Checked in a headless browser: every public page in English and Arabic has no `NaN` and no raw keys, and the local
  catalog lists its sailings. The live catalog with the fixed `catalog.js` substituted lists its sailings again.
  Tests: **113 passed** (new: versioned script and style URLs).
- **Deploy:** upload `public/assets/js/pages/catalog.js`, `public/assets/js/pages/ship.js`, `app/Support/Asset.php`,
  `app/Providers/AppServiceProvider.php` and the views above, then run `php artisan view:clear` on the server.

### Step 13: Infant age rule checked on the booking page and server (2026-10-18)

**Rule:** an infant must be **at least 6 months and under 24 months (2 years)** old **on the departure date** of the
sailing (not today). Age is counted in whole months: `(departure year − birth year) × 12 + (departure month − birth
month)`, minus 1 if the departure day is before the birthday day. So for a 15 Nov 2026 departure, a baby born
15 May 2026 (6 months) is accepted and one born 16 May 2026 (5 months) is not. The limits come from Admin → Age bands
(`age_bands`: infant `min_months` 6, `max_months_exclusive` 24, seeded by `AgeBandSeeder`).

**Message** (`booking.errors.dob_infant`, plural on the upper limit in years so the Arabic stays correct if the band
changes):
- EN: "Infants must be at least 6 months and under 2 years old on the departure date."
- AR: "يجب أن يكون عمر الرضيع 6 أشهر على الأقل وأقل من سنتين في تاريخ المغادرة." (was "وأقل من 2 سنة")

**Where it is enforced:**
- Browser: `SC.checkBand('infant', dob, departure)` (`core.js`) for every `[data-rule="dob"]` field in `booking.js`.
  The infant's date field turns red with the message under it, the summary box says "1 field needs attention", focus
  moves to the field, and the guest can't go on to the review / confirm step, also not by typing `#review` in the
  address bar. There is no online payment step; confirming happens on the review step. The date picker's
  `min`/`max` also limit infants to 2 years minus a day … 6 months before departure.
- Server: `ConfirmBookingRequest::checkTravellers()` → `App\Services\AgeBandValidator::check()` for every traveller,
  error on `travellers.infant-N.dob` as "Infant 1: …" / "رضيع 1: …"; the booking is not created.
- Fixed on the way: pressing "Review booking" right after typing a date blurred the field, its error line pushed the
  button down 16 px and the click was lost (a second click was needed). The blur check now waits when the button is
  being pressed.

- Tests: **116 passed**. `AgeBandValidatorTest`: 5 months, a few weeks and newborn rejected with the exact English
  message; Arabic message; 6 months exactly accepted; age counted on the departure date (same baby fine on 15 Nov,
  rejected on 1 Nov). `BookingFlowTest`: an infant 1 day short of 6 months blocks `POST /booking/confirm` (English and
  Arabic messages, no booking saved); 6 months exactly is booked. Checked in a headless browser in English and Arabic.

### Step 14: Adults are 18+, children 2–17 (2026-10-18)

Business rule: anyone under 18 on the departure date books as a child. Infants unchanged.

| Band | Before | Now | `min_months` | `max_months_exclusive` | Fee / night |
| --- | --- | --- | --- | --- | --- |
| Adult | 12+ | **18+** | 144 → **216** | none | $35 (unchanged) |
| Child | 2–11 | **2–17** | 24 | 144 → **216** | $35 (unchanged) |
| Infant | 6 months – under 2 | unchanged | 6 | 24 | $0 |

**Where the limits live:** only in the `age_bands` table (Admin → Pricing & offers → Age bands & fees). Everything
else reads it: `AgeBandValidator` and `ConfirmBookingRequest` on the server, `ScDataPresenter` →
`SC_DATA.ageBands` (`minYears` 18, child `maxYears` 17) → `SC.checkBand`, the guest counter hints, the traveller form
hints and the error messages ("Adults must be :min or older", "Children must be :min–:max years old"). No column or
code change was needed for the check itself.

**Changes:**
- Migration `2026_10_18_000002_adults_from_eighteen` (data only, reversible): adult `min_months` 216, child
  `max_months_exclusive` 216; hints (EN and AR) replaced only where they still have the old seeded text, so wording an
  admin wrote is kept.
- `AgeBandSeeder` / `ArabicContentSeeder`: same values and hints ("18 years and over" / "18 سنة فأكثر",
  "2 to 17 years" / "من 2 إلى 17 سنة") for fresh installs. Fallback hints in `lang/{en,ar}/site.php` → `bands`.
- `booking.js`: the date pickers' `min`/`max` were hard-coded to 12 and 2 years; now built from `SC_DATA.ageBands`, so
  they follow the admin values (adult up to 18 years before departure, child 18 years minus a day … 2 years, infant
  2 years minus a day … 6 months).
- Admin → Age bands: help text gives 18 years = 216 months and says the bands must touch (Adult minimum = Child
  "Under", Child minimum = Infant "Under").
- **Pricing:** unchanged. Adults and children are both paying guests for the Single / Double / 3rd-guest tiers, and
  their fees are the same, so moving 12–17 year-olds from adult to child does not change any total.
- **Existing bookings:** untouched. Travellers keep the band they were booked in; the new ages only apply to new
  bookings.
- `config/cruise.php`: `max_cabin_guests` is now 10 (set by the owner); its comment no longer says 3, and the tests
  read the value from the config instead of assuming 3.

- Tests: **116 passed**. `AgeBandValidatorTest`: 12 and 17 are children, 18 on departure day must be an adult, a
  16-year-old adult is rejected (English and Arabic). `BookingFlowTest`: a 12-year-old child books; 18 as a child and
  17 as an adult are rejected by `POST /booking/confirm`. Applied locally (backup
  `db-backups\safer_cruise_db-2026-10-18-before-adults-18.sql`, migration run) and checked in a headless browser in
  English and Arabic: counter and form hints, date-picker limits, the 17-year-old-adult message.
- **Deploy:** upload the files above, run `php artisan migrate` (back up first) and `php artisan view:clear`.

### Step 15: Several cabins in one booking (2026-10-18)

A guest can book **up to 5 cabins on the same sailing in one booking** (`config('cruise.max_cabins_per_booking')`),
each with its own cabin type, guests and price. One reference, one contact, one voucher, one payment follow-up.

**Rules** (same in the browser and on the server):

| Rule | Detail |
| --- | --- |
| Cabins per booking | 1 to 5, same sailing; the same cabin type may be chosen more than once |
| Each cabin | its own limit (adults + children + infants ≤ its "Maximum guests"), **at least one adult in every cabin** (so every infant has an adult in their cabin) |
| Price | each cabin priced on its own with the tiers (single / double / double + extra, infants free) and its own fees; the promo applies once, to the **total fare** |
| Availability | sold-out flag per cabin type; "Cabins available" counts confirmed booked cabins of that type **plus** the ones in this booking |
| Contact | once, given by cabin 1's first adult (the primary guest) |

Example (RSD-261213): balcony 2 adults + 1 child (7,280 + 1,680, fees 735) and interior 1 adult + 1 infant
(3,465, fees 245): fare 12,425, fees 980, SAFER10 −1,245, total **12,160**.

**Database** (migration `2026_10_18_000003_create_booking_cabins_table`, reversible): new `booking_cabins` table and
`booking_travellers.booking_cabin_id` (see section 3). `bookings` keeps the first cabin and the totals, so lists,
exports, the dashboard and sellers' screens work unchanged. **Every existing booking was converted to one cabin** and
its travellers linked to it.

**Backend:**
- `BookingCabin` model; `Booking::cabins()`, `Booking::cabinSummary()` ("2 × Balcony Cabin, Interior Cabin");
  `BookingTraveller::cabin()`. Travellers are ordered by cabin.
- `PricingService::quoteBooking($cabins, $promo)`: per-cabin quotes plus totals. The snapshot has the earlier keys
  (`lines` now tagged with `cabin`, `fare`, `fees`, `discount`, `total`, `promo`) plus `cabins[]`.
- `ConfirmBookingRequest`: payload `cabins: [{cabin, guests, travellers}]`; checks each cabin (on the ship and priced,
  not sold out, adult, limit, exact traveller slots, ages). Errors are keyed `cabins.N.…` and, with several cabins,
  start with "Cabin 2: …" / "الكابينة 2: …". The **old one-cabin payload** (`cabin`, `guests`, `travellers`) is still
  accepted as a booking with one cabin, so a browser running a cached old `booking.js` can still book.
- `BookingService::confirm($cabins, …)`: locks every cabin type row, checks availability per type with the number
  wanted, saves the booking, its cabins and travellers (slots numbered across the booking).
- New messages in `lang/{en,ar}/site.php` → `booking.errors`: `adult_per_cabin`, `in_cabin`, `too_many_cabins`;
  `booking.cabins`.

**Front end:**
- `core.js`: `SC.quoteRooms({cruise, sailing, rooms, promoCode})` (same as `quoteBooking`), `SC.promoDiscount()`
  (percent and fixed codes), `SC.maxRooms()` (`SC_DATA.maxCabinsPerBooking`).
- Cruise page (`details.js`): a cabin switcher above the guest counters on every screen size ("Cabin 1 · Interior
  Cabin · 2", "+ Add another cabin", remove ×). The counters and cabin cards edit the selected cabin; a banner says
  "Choosing guests and cabin type for cabin 2 of 3". The summary lists every cabin with its fare, edit and remove, then
  guests, fees and the total; "Continue" needs a cabin type for every cabin. The booking session holds
  `rooms: [{cabinId, guests}]` (plus the first cabin and totals in the old keys).
- Booking page (`booking.js`): traveller forms grouped per cabin ("Cabin 2 · Balcony Cabin (1 adult + 1 infant)"),
  fields keyed `r2-adult-1`; review lists every cabin, travellers per cabin and the price per cabin; the summary shows
  each cabin's fare. A session saved before step 15 is converted to one room.
- New words in `lang/{en,ar}/ui.php` → `details`: `cabin_n`, `your_cabins`, `add_cabin`, `remove_cabin`,
  `cabin_added`, `editing_cabin`, `cabins_count`, `choose_cabin_n`.

**Voucher, account, admin, emails:** the voucher shows "Cabins: 2 cabins" and the travellers under each cabin; My
account cards show the cabin names (e.g. "2 × Balcony Cabin") and the details modal groups travellers and prices by
cabin (`SC_DATA.account.bookings[].cabins`, `travellers[].cabin`); Admin → Bookings list shows all cabin names, the
booking page shows "Cabins (2)", travellers under each cabin and the price split per cabin with its fees; the guest and
team emails list the cabins.

- Tests: **122 passed**. New `MultiCabinBookingTest`: two cabins with SAFER10 (totals, cabin rows, slots, one primary
  guest, snapshot), the same type twice against "Cabins available", an adult in every cabin, a cabin over its limit,
  an age error in cabin 2 in Arabic, a sold-out type in cabin 2, at most 5 cabins, voucher / account / admin, and
  existing bookings having one cabin. Existing booking tests now send the old payload and check the `cabins.0.…` keys.
  Migration checked down and up on SQLite; applied locally (backup
  `db-backups\safer_cruise_db-2026-10-18-before-multi-cabin.sql`: 4 bookings → 4 cabins, 11 travellers linked).
  Checked in a headless browser: two cabins (2 adults; 1 adult + 1 infant) chosen, travellers entered, confirmed;
  the server total equals the page total and the voucher lists both cabins (the test booking was removed afterwards).
- **Deploy:** upload the changed files, back up, `php artisan migrate`, `php artisan view:clear` and
  `php artisan config:clear`.

### Step 16: Route ports managed in the admin panel (2026-10-19)

Cruise routes are no longer typed one port per line. Admins manage the **ports** (English and Arabic names) under
**Admin → Cruises → Route ports** (`/admin/routes`) and build each cruise's route by picking ports in order.

**Database** (migration `2026_10_19_000001_create_ports_and_cruise_port_tables`, reversible): new `ports` and
`cruise_port` tables (see section 3). Existing data is converted: every destination and every port named in a cruise
route becomes a port (Arabic name from the destination with the same name), and each cruise's `route` becomes its
ordered `cruise_port` rows. A route entry with a country ("Yanbu, Saudi Arabia") becomes the port "Yanbu".
`cruises.route` stays, as the English names of the stops.

**Backend:**
- `Port` model: `cruises()`, `ordered()` scope, `label()` (name in the current language), `Port::idsFor($names)`
  (ids for English names, adding missing ones; used by seeders and tests). Renaming a port's English name refreshes
  `route` on every cruise that calls there.
- `Cruise::ports()` (ordered by `position`), `syncRoute($portIds)` (rewrites the stops and `route`),
  `refreshRoute()`, `routeNames()` (English stop names from the ports, or `route` for a cruise without stops).
- `Admin\Resources\PortResource` (slug `routes`): English name required and unique, Arabic name required, order,
  active flag, "Cruises" count column; added to `config/admin.php` and the sidebar (`Admin\Menu`, Cruises group).
- `CruiseResource`: the `route` textarea is gone. Input `route_ports[]` (ordered port ids): required, 2 to 30 stops,
  each an existing port, repeats allowed. Saved by `afterSave()` → `Cruise::syncRoute()`, before the itinerary.
- `ScDataPresenter`: cruises load `ports`; `SC_DATA.cruises[].route` comes from `routeNames()` (same English keys as
  before), and `SC_DATA.portNames` (Arabic only) now also has every route port's Arabic name, which wins over the
  destination's. `core.js` and the page scripts are **unchanged**: `SC.port()` / `SC.ui.route()` show the names in
  the page language, and catalog, home and destination filters keep matching the English names.
- Seeders: new `PortSeeder` (before `CruiseSeeder`); `CruiseSeeder` calls `syncRoute()`.

**Admin UI** (`resources/views/admin/cruises/route.blade.php`, `route-stop.blade.php`, and `extra.blade.php` which
puts the route builder above the itinerary): a port drop-down (English · Arabic, active ports only) with "Add stop";
each stop shows its number, both names and "Departs" / "Arrives" on the first and last; reorder with ↑ / ↓ or drag
and drop; × removes a stop. A link goes to Route ports.

- Tests: **129 passed**. New `RoutePortsTest`: seeded routes as ports, Route ports CRUD and validation, delete
  blocked when in use, the cruise form saves stops in order (with a repeated port) and rejects one stop / unknown
  ports, a new cruise gets its route, renaming a port updates routes, `SC_DATA` route keys and Arabic `portNames`,
  and the migration converting existing routes (with a "Port, Country" entry and a port without a destination).
  The cruise-form tests in `AdminPanelTest`, `BilingualContentTest` and `MediaLibraryTest` send `route_ports[]`;
  `BilingualContentTest` lists `ports` (name_en / name_ar, like cabins) and `cruise_port`.
- Applied locally (backup `db-backups\safer_cruise_db-2026-10-19-before-route-ports.sql`; `db-backups/` is now
  git-ignored): 6 ports, all 6 cruises converted with the same routes. Checked in a headless browser: Route ports
  list, add / move / remove / drag stops and save, and the Arabic catalog showing "جدة > ينبع > جدة".
- **Deploy:** upload the changed files, back up, `php artisan migrate`, `php artisan view:clear` and
  `php artisan config:clear`.

### Step 17: "From, per person" is the Double price ÷ 2 (2026-10-19)

**Rule:** the "From, per person" price on sailing cards (home, cruises list and its price filter / sort,
destinations, cruise page dates) is the **lowest Double price ÷ 2** among the sailing's cabins that aren't sold out.
The Single price is never used. Example, the admin grid of a 7-night sailing: Interior 820 / **1,200** / 532,
Balcony 820 / 1,500 / 600, Suite 900 / 1,700 / 650 → **From $600** per person.

This was already how the price was worked out since step 9 (`perPerson: double / 2`); step 17 puts the rule in one
place and closes one gap:
- `core.js`: new `SC.fromPrice(cruise, sailing, cabinIds)`, used by `SC.sailingView()` (every card) and the
  cruises list's `priceFor()` (filtered cabin types, price slider, price sort). `SC.prices().perPerson` stays
  `double / 2` (cabin cards on the home, ship and cruise pages).
- `Sailing::fromPrice()` (server): same rule.
- A cabin **without a Double price (0)** is skipped, so a card can't say "From $0"; if no cabin has one, the lowest
  (0) is shown. A very low card price (e.g. $20) therefore means a cabin of that sailing has that Double price ×2
  (e.g. 40) in Cruises → Sailings: check the price grid.
- No change to `ScDataPresenter`: it already sends each cabin's `single` / `double` / `extra`.

- Tests: **130 passed**. New `PricingServiceTest::test_from_price_is_the_lowest_double_halved_never_the_single`
  (the grid above gives 600, a 0 Double is skipped, all sold out gives none). Checked in a headless browser on the
  local site: all 19 cards on the home page, the cruises list and the cruises list sorted by price equal the lowest
  Double ÷ 2 of their sailing.
- **Deploy:** upload `public/assets/js/core.js`, `public/assets/js/pages/catalog.js`, `app/Models/Sailing.php`
  (scripts are versioned, so browsers load the new copy).

### Step 17b: Favicon (2026-10-19)

The browser tab showed Laravel's icon (`public/favicon.ico` was the empty Laravel placeholder). New icons from the
logo mark (white ship from `core.js` on ocean-600 `#155C9E`, rounded): `public/favicon.svg` (source),
`public/favicon.ico` (16, 32, 48 px), `public/apple-touch-icon.png` (180 px). Linked from the new partial
`partials/favicon.blade.php` (with `?v=` versions and `theme-color`) in `layouts/app`, `layouts/admin` and
`admin/login`. **Deploy:** upload those files and run `php artisan view:clear`.

### Step 18: Footer & contact edited in the admin panel (2026-10-19)

**Admin → Website content → Footer & contact** (`GET/PUT /admin/footer`, `admin.site-settings.edit` / `.update`,
admins only) edits what the footer shows on every page:

| Group | Fields |
| --- | --- |
| Description | text under the logo (EN + AR), website link text (EN + AR) and address |
| Contact | two phones (label EN + AR, number), email, address (EN + AR), WhatsApp number |
| Social media | Facebook, Instagram, YouTube, X, TikTok, Snapchat, LinkedIn (only those with an address are shown) |

An empty box hides that line; an empty Arabic box shows the English text. Validation: links must be `http(s)://`
addresses (no `javascript:`), a valid email, phones `+`, digits, spaces, `()` and `-`, WhatsApp 8–15 digits.

- **Fields and defaults:** new `config/site.php` (label, type, English/Arabic, length, default). The defaults are
  the footer text as it was, so nothing changes on the site until an admin saves.
- **Database** (migration `2026_10_19_000002_create_site_settings_table`): `site_settings` (`key` unique, `value`,
  `value_ar`). A field with no row shows its default.
- **`SiteSetting` model:** `value($key, $lang)`, `text($key)` (escaped, page language), `whatsapp()` (falls back
  to `config('cruise.whatsapp_number')` if emptied), `tel()`, `socialLinks()`. Rows are loaded once per request.
- `partials/footer.blade.php` reads from it; the green WhatsApp button and `SC_DATA.whatsappNumber` (both
  `ScDataPresenter::make()` and `minimal()`) use the saved number. Footer headings and fixed words stay in
  `lang/{en,ar}/site.php`; the moved keys (`footer.about`, `visit`, `individuals`, `companies`, `address`) were
  removed from both files.
- Tests: **134 passed**. New `FooterSettingsTest` (defaults in both languages, admin edit in both languages with
  hidden empty lines and Arabic fallback, WhatsApp in `SC_DATA`, validation, admins only); `site_settings` is in
  `BilingualContentTest`'s content list; the route-ports migration test now rolls back that migration by path.
  Applied locally (backup `db-backups\safer_cruise_db-2026-10-19-before-site-settings.sql`) and checked in a
  headless browser: saved a TikTok link, emptied the second phone and an Arabic address, and saw the footer change in
  English and Arabic (test values removed afterwards).
- **Deploy:** upload the files, back up, `php artisan migrate`, `php artisan view:clear`, `php artisan config:clear`
  and `php artisan route:clear`.

### Step 19: Admin cruises list ordered by next sailing (2026-10-21)

**Admin → Cruises list** (`/admin/cruises`) now opens with the cruise whose **next sailing is closest** at the top,
instead of alphabetical order. "Next sailing" is the earliest departure from today on that isn't cancelled (the
column added in step 9). Cruises with no such sailing ("None scheduled") come last; equal dates go by name.

- `CruiseResource::query()`: after the `withMin(... as next_sailing)` subquery, `orderByRaw('next_sailing is null')`,
  `orderBy('next_sailing')`, `orderBy('name')`. Works on MySQL/MariaDB and SQLite. The search box and pagination
  (25 per page) use the same query, so filtered results and page 2 keep the order (the count query for
  pagination ignores the ordering).
- Tests: **135 passed**. New `AdminPanelTest::test_cruises_list_is_ordered_by_the_next_sailing` (order of the six
  seeded cruises, cancelled-only cruises moved to the end by name, search, and page 1 / page 2 with 28 cruises).
  Checked on the local site: Saudi Coast Weekend (29 Oct) → Red Sea Discovery → Egypt & Jordan Voyage → Winter
  Escape from Yanbu → New Year at Sea → AROYA – Repositioning (4 Apr 2027).
- **Deploy:** upload `app/Admin/Resources/CruiseResource.php` (no migration).

### Step 20: Booking emails in the guest's language, redesigned (2026-10-21)

Both booking emails (sent by `BookingService::sendEmails()` right after `POST /booking/confirm`) are now written in
**the website language the guest booked in**, and show the full booking in a branded HTML layout. Same approach as
the `safeer` project: the Mailable sets its locale in the constructor, and every word comes from a language file.

| Email | To | Subject (EN / AR) | Contents |
| --- | --- | --- | --- |
| `BookingConfirmed` | the guest (contact email) | "Your cruise is booked: {ref}" / "تم حجز رحلتك البحرية: {ref}" | greeting, reference and total, what happens next (call within 24 h, nothing to pay online), trip, cabins with guests and travellers, price, "View your booking" (signed link), documents, cancellation & modification policy (step 43), footer contacts |
| `NewBookingForTeam` | `CRUISE_TEAM_EMAIL` | "New booking {ref}: arrange payment" / "حجز جديد {ref}: ترتيب الدفع" | amount to collect, guest contact (call / WhatsApp / email links), **booking language**, booked on, account or guest checkout, trip, cabins and travellers (with gender and date of birth), price with paid and amount due, "Open in admin" |

- **Language:** new column `bookings.locale` (migration `2026_10_21_000001_add_locale_to_bookings_table`; existing
  bookings get `en`), saved from the `sc_lang` cookie in `BookingService::confirm()`. `Booking::emailLocale()`
  (`en` / `ar`, anything else → `en`); both Mailables call `$this->locale($booking->emailLocale())` in their
  constructor, so subject, text, dates (Arabic month and day names), cabin names, bands, nationalities and port
  names follow it. The team email uses the same language and says which language to call in.
- **Words:** new `lang/en/emails.php` and `lang/ar/emails.php` (same keys); guest counts, nights and age-band
  labels come from `lang/*/site.php`.
- **Layout:** `resources/views/mail/layout.blade.php` (HTML with inline styles for Gmail / Outlook, site colours,
  text logo, `dir="rtl"` in Arabic, footer with phone / email / WhatsApp from Admin → Footer & contact) and
  `mail/partials/booking-details.blade.php` (trip, cabins and travellers, price), filled by
  `App\Mail\BookingEmailData::make()`. The old Markdown templates were replaced. `Booking::primaryTraveller()`.
- Tests: **140 passed**. New `BookingEmailsTest`: an English and an Arabic two-cabin booking with SAFER10 (locale
  saved, subject, `lang`/`dir`, greeting, dates, route, cabins, travellers, discount, totals, team-only details and
  links), footer contacts from the settings, unknown locale → English, and the two language files having the
  same keys. Rendered from a local booking in both languages and checked as screenshots.
  Applied locally (backup `db-backups\safer_cruise_db-2026-10-21-before-booking-locale.sql`).
- **Deploy:** upload the files, back up, `php artisan migrate`, `php artisan view:clear`.

**Step 20b (2026-10-21), wording and layout fixes:**
- Guest email: the documents line no longer mentions the Saudi national ID ("Bring a passport valid for at least
  six months to check-in."), and the questions line is "Questions? Message us on WhatsApp." (no "reply to this
  email"); same in Arabic.
- "Sailing" row: a code made of the date and a number (`03112026-4`) shows as the date in the email language
  ("3 November 2026" / "3 نوفمبر 2026"), via `BookingEmailData::sailingLabel()`; other codes (`RSD-270214`) are
  shown as they are.
- Header: "by safer.travel" is an explicit white link (mail apps were turning it into a blue link, hard to read on
  the dark header). `emails.tagline` now has a `:site` placeholder. Because mail apps recolour links, the white is
  set three ways: inline on the `<a>` (`!important`), on a `<span>` inside it (kept by Outlook / Gmail), and in a
  `<head>` rule `a.sc-white-link` (Apple Mail, Outlook.com), plus a rule that stops Apple Mail's data detectors.
  Checked with a "links are blue and underlined" stylesheet added: still white, no underline, in all four emails.
- Tests: **142 passed** (2 new in `BookingEmailsTest`).

### Step 21: Clickable card photos, faster destinations page, tax-included prices, cabin text (2026-10-26)

**1. Card photos open the cruise.** `SC.ui.sailingCard()` (`core.js`) wraps the photo in a link to the cruise page
(the same address as the title; `tabindex="-1"` + `aria-hidden` so keyboards and screen readers get one link per
card). The heart and the tags stay clickable on top. Used by every card: cruises list, homepage.

**2. Destinations page rebuilt on the server.** On the live site a port listed every cruise calling there (55 for
Alexandria, 61 for Istanbul), so each port was ~6,500 px tall next to an empty column, some rows said "$0", and the
page waited for 412 KB of SC_DATA plus the page script before showing anything.
- New `App\Support\DestinationsPage::ports()`: one query for the active cruises with their upcoming sailings and
  prices; per active port, every sailing of the cruises that call there, nearest first; the first
  `PREVIEW` (6) are shown, plus the total.
- `PageController::destinations()` renders it in `pages/destinations.blade.php` and sends only the small SC_DATA
  (`ScDataPresenter::minimal()`), so the ports are in the HTML. Locally: HTML 168 KB instead of ~525 KB, page ready
  in ~0.6 s, each port ~760 px.
- New layout per port: photo | name (+ Arabic name), "N upcoming sailings" tag, description, things to do in two
  columns, visa note; then "Cruises that call here" as a 3-column grid of compact cards (photo, name, date ·
  nights, "From, per person"), "The next 6 of N sailings" and a "See all N sailings to {port}" button to
  `/cruises?port={port}`. A sailing with no prices shows no price (never "$0").
- `destinations.js` now only does the country filter (chips and the port bar) and `#slug` jumps.
- New words in `lang/{en,ar}/ui.php` → `destinations`: `sailings_count`, `showing_next`, `see_all`, `from_pp`.

**3. Prices include tax: no separate taxes or port fees.**
- `PricingService::quote()` / `quoteBooking()` and `SC.quote()` / `SC.quoteRooms()`: `total = fare − discount`;
  `fees` stays in the quote, always 0, so stored snapshots keep their shape. `SC_DATA.fees` was removed.
- Cruise page summary (one or several cabins): no fees line; the total says **"Tax included"**.
- Booking page: no fees line in the price breakdown or the summary; the total is **"Net total"** with a
  **"Tax included"** tag (`site.booking.net_total`, `tax_included`; the unused `site.booking.fees` and
  `ui.details.fees` keys were replaced).
- Emails, My account and Admin → Bookings show "Taxes and port fees" only for bookings made before this step (when
  `fees_total` > 0); otherwise the total says "Tax included".
- Admin → **Age bands** (was "Age bands & fees"): the per-night fee field was removed (the `fee_per_night` column
  stays, unused). The sailing price grid says "Prices include tax".
- Default copy in `config/home.php` ("A price for every guest") and `config/pages.php` (cruise page "Included in your
  fare") now says prices include tax. **The live text of those two cards is saved in the database:** change it in
  Admin → Homepage → Why Safer Cruise and Admin → Cruise pages → Cruise details → Included in your fare.

**4. Cabin cards: text no longer cut off.** On desktop the four cabin cards are narrow, and the bed line had
`truncate` inside a flex row without `min-w-0`, so it ran past the card and was clipped ("Twin beds convertible to
a quee…"). The size / guests / beds lines now wrap (icon `shrink-0`, text `min-w-0`), and prices like "+ $920" stay
on one line.

- Tests: **146 passed**. New `DestinationsPageTest` (ports and nearest sailings in the HTML with no page-script
  data, 6 shown of 17 / of 43 after adding 40 sailings, no "$0", Arabic) and
  `PricingServiceTest::test_prices_include_tax_whatever_the_age_band_fees_say`. Totals in `BookingFlowTest`,
  `MultiCabinBookingTest`, `PricingServiceTest`, `SeededDataTest` and `BookingEmailsTest` no longer include fees.
  Checked locally in a headless browser: a card photo opens the cruise, no clipped text in the cabin cards, "Tax
  included" on the cruise page and "Net total · Tax included" on the booking page, destinations layout on desktop
  and mobile, country filter.
- **Deploy:** upload the files, `php artisan view:clear` and `php artisan config:clear` (no migration).

### Step 22: Cruise highlights managed in the admin panel (2026-10-26)

The "Highlights" checkboxes on a cruise (Family friendly, Excursions, Weekend, Festive sailing) were fixed in the
code. They are now records in **Admin → Cruises → Highlights** (`/admin/highlights`, generic CRUD, admins only):

| Field | Meaning |
| --- | --- |
| Name (English) / Name (Arabic) | both required; shown in the page language |
| Code | e.g. `family`; unique, set once (stored in `cruises.tags` and in `/cruises?hl=family`) |
| Show as a tag on the cruise card photos | white tag on the card photo (cruises list, homepage) |
| Show as a tag on the cruise page | tag above the cruise title, in the chosen colour (blue / turquoise / orange) |
| Order, Active | active highlights are in the cruises-list "Highlights" filter; inactive ones are hidden on the site, still offered (marked "(hidden)") in the cruise form so a cruise keeps them |

A highlight ticked on any cruise can't be deleted (untick it there, or make it inactive). "No visa needed" was a
cruise setting of its own at first; it was removed from the site (migration
`2026_10_27_000005_drop_visa_free_from_cruises` drops `cruises.visa_free`), so every highlight comes from the database.

- **Database** (migration `2026_10_26_000001_create_highlights_table`): `highlights` (`key` unique, `name_en`,
  `name_ar`, `show_on_cards`, `show_on_cruise_page`, `tone`, `sort_order`, `is_active`). The four highlights the site
  had are added with the same names and places (Weekend and Festive on cards; Family and Festive on the cruise page,
  Festive in orange), so the site looks the same after the migration. `cruises.tags` is unchanged.
- `Highlight` model (`ordered()`, `label()`, `inUse()`), `Admin\Resources\HighlightResource`, `Options::highlights()`
  for the cruise form, sidebar link under Cruises.
- `SC_DATA.highlights` (`ScDataPresenter`): `[{key, label, onCards, onPage, tone}]` of the active ones.
  `core.js` `SC.highlights(tags, where)` and `SC.ui.tags()`, `details.js` (cruise page tags) and `catalog.js` (filter;
  unknown `?hl=` codes from old links are ignored) read it. The fixed words `ui.tags.*` / `ui.catalog.highlights.*`
  for the four were removed (only `visaFree` is left).
- Tests: **151 passed**. New `HighlightsTest` (the four migrated highlights, add one and tick it on a cruise, unknown
  code rejected, SC_DATA in both languages, code can't change, hidden highlight, delete blocked when in use, admins
  only); `highlights` added to `BilingualContentTest`'s name_en / name_ar tables. Applied locally (backup
  `db-backups\safer_cruise_db-2026-10-26-before-highlights.sql`) and checked in a headless browser: admin list and
  sidebar, cruise form checkboxes, cruises-list filter, card tags and cruise page tags as before.
- **Deploy:** upload the files, back up, `php artisan migrate`, `php artisan view:clear`, `php artisan config:clear`.
- **Fix (same day):** with three tags on a card photo (e.g. No visa needed + Weekend + a new highlight) the row ran
  under the heart button and was cut off. The tag box in `SC.ui.sailingCard()` now ends 60 px before the heart
  (`end-[60px]`, so it works right-to-left too) and wraps to a second line; it also passes clicks through
  (`pointer-events-none`) so the photo link still works around the tags. Checked with 3–4 tags in English and
  Arabic: no tag under the heart. Deploy: upload `public/assets/js/core.js`.

### Step 23: Cruises list scrolled sideways on phones (2026-10-26)

On the live site (61 sailings = 11 pages of 6) the cruises list was 632 px wide on a 360 px phone. Cause: the
pagination drew one 40 px button per page in a row that couldn't wrap (11 + previous / next = 616 px), and the
results column (a grid item) grew to fit it. Locally there were only 3 pages, so it didn't show.
- `catalog.js`: pagination shows the first page, the last page and the current one (± 1 from `sm` up), with "…"
  for the gaps, e.g. `‹ 1 … 20 … 46 ›` on a phone; buttons are 36 px on phones.
- `pages/catalog.blade.php`: the pagination row can wrap, and the results section has `min-w-0`, so nothing in it can
  make the page wider than the screen again.
- Checked locally with the page data multiplied to 272 sailings (46 pages), at 360 / 390 / 1280 px in English and
  Arabic, on the first, a middle and the last page: page width = screen width, pagination on one row.
  Tests: 151 passed. **Deploy:** upload `public/assets/js/pages/catalog.js` and `resources/views/pages/catalog.blade.php`,
  then `php artisan view:clear`.

### Step 24: Wording of the "from … per person" price (2026-10-26)

Only the words changed (`lang/{en,ar}/ui.php`); keys, `:price` placeholders, markup and styles are the same.

| Key | Where | Before (EN / AR) | Now (EN / AR) |
| --- | --- | --- | --- |
| `ui.from_per_person` | above the price on sailing cards, cruise-page cabin cards, homepage cabins | From, per person / يبدأ من، للشخص | Starting from per person / سعر الفرد يبدأ من |
| `ui.destinations.from_pp` | sailing cards on the destinations page | From, per person / يبدأ من، للشخص | Starting from per person / سعر الفرد يبدأ من |
| `ui.details.from_pp` | under each date in the cruise-page date picker | from :price pp / من :price للشخص | Starting from :price per person / ابتداءً من :price للفرد |
| `ui.from` + `ui.per_person_short` | cabin cards on the ship page | from … pp / من … للشخص | Starting from … per person / ابتداءً من … للفرد |

The cruises-list filter heading "Price per person" / "السعر للشخص" (`pages.catalog.price`) was left as it is. Code
comments that name the rule "From, per person" were not changed. Checked locally in both languages on the cruises
list (phone and desktop), cruise page, ship page, destinations page; `DestinationsPageTest` updated; 151 tests pass.
**Deploy:** upload `lang/en/ui.php` and `lang/ar/ui.php`.

### Step 25: Every country code in the mobile number fields, like safer.travel (2026-10-26)

The mobile number fields (booking page contact details, My account → profile) had a plain list of 24 codes. They now
use the same phone widget as safer.travel (`C:\xampp\htdocs\safeer`): **intl-tel-input 17.0.19** from cdnjs, with
the same settings (`initialCountry: "sa"`, preferred `sa, ae, eg, kw, qa, bh, om`, `separateDialCode`): a flag and
code inside the field, and a dropdown of all **244 countries** (the 7 preferred ones first, as on safer.travel).
- `config/dial_codes.php` (new): the widget's 244 countries as `[code, ISO, name, order within the code]`
  (`config('cruise.dial_codes')`). The server checks the code against it (`ConfirmBookingRequest`,
  `AccountController`, Admin → Customers / staff), so +81, +1, … are accepted; unknown codes are rejected.
  `config/cruise.php`: `phone_initial_country`, `phone_preferred_countries`.
- `partials/phone-widget.blade.php` loads the library (CSS + JS) on the booking page and My account.
  `core.js` `SC.phoneWidget(input, dial, onCountry)` sets it up; the chosen code is kept in a hidden `#c-dial` /
  `#p-dial`, so saving, the booking payload and the phone checks are unchanged (Saudi and Egyptian number rules
  follow the chosen country). Countries sharing a code open on the main one (+1 → United States).
- `SC_DATA.dialCodes` (the list) was replaced by `SC_DATA.phone` (the widget settings).
- Admin phone field (`Options::dialCodes()`): one choice per code, preferred countries first, e.g.
  "+966 Saudi Arabia", "+1 United States, Canada, Dominican Republic, …".
- `theme.css`: the widget matches the site's fields (full width, rounded, light flag area, dropdown above the page).
- Tests: **155 passed**. New `PhoneCodesTest` (244 countries, +81 booking and +1 profile accepted, +999 rejected,
  widget settings in SC_DATA and the library on the booking page, admin choices). Checked locally in a headless
  browser, English desktop and Arabic phone: Saudi flag and +966 first, 251 entries (244 + the 7 preferred on top),
  choosing Japan saves +81 in the booking, the Saudi number rule still shows, page fits the screen; My account shows
  the saved +966 and switches to +20 for Egypt.
- Needs cdnjs.cloudflare.com (as safer.travel does). If the library can't load, the number field still works and the
  saved code (default +966) is used.
- **Deploy:** upload the files, then `php artisan config:clear` and `php artisan view:clear` (no migration).
- **Change (same day):** the dropdown shows short entries, flag + "SA +966", instead of full country names (they
  wrapped to three lines on phones). `SC.phoneWidget()` passes `localizedCountries` = each country's ISO code, so the
  list is narrow and sorted by code (the 7 preferred stay on top). `theme.css`: `.iti .iti__country-list` keeps one
  line per country (the library's own CSS wraps the list below 500 px and loads after `theme.css`). Deploy: upload
  `public/assets/js/core.js` and `public/assets/css/theme.css`.

### Step 26: Mobile menu language button without "(RTL)" / "(LTR)" (2026-10-26)

The language button in the mobile menu said "عربي (RTL)" on English pages and "English (LTR)" on Arabic pages. It now
says just "عربي" / "English", like the header button (`site.nav.switch_language_long` in `lang/{en,ar}/site.php`).
Checked at 390 px: the button still switches the language. Deploy: upload `lang/en/site.php` and `lang/ar/site.php`.

### Step 27: Supervisor role (2026-10-28)

A third staff role between admin and seller (`UserRole::Supervisor`, value `supervisor`; `users.role` is a string,
so no migration).

| | Admin | Supervisor | Seller |
| :--- | :---: | :---: | :---: |
| Add / edit cruises, content, bookings (notes, payments) | yes | yes | own bookings only |
| Cancel a booking (since step 37) | yes | no | no |
| Delete anything (records, payment entries, homepage cards) | yes | no | no |
| Add / edit / delete people (Customers, Admins & staff) | yes | no, lists are read-only | no |
| Assign bookings to sellers (only sellers can be chosen) | yes | yes | no |
| Created by | admin | admin | admin |

- Gates (`AppServiceProvider`): `manage-content` (admin, supervisor) replaces the old `admin` gate on the panel's
  route group; `delete-records` and `manage-users` (admin); `assign-bookings` (admin, supervisor).
- `Middleware\AuthorizeDeletes` (on the whole `/admin` group, `bootstrap/app.php`) requires `delete-records` for every
  DELETE request, so new delete routes are covered without remembering to. The homepage-card "Delete" checkbox is
  sent with a PUT, so `HomeSectionController::saveItems()` checks the gate itself.
- `Resource::$ability`: a gate for adding and editing a generic CRUD screen (`manage-users` on Users and Customers);
  without it the routes return 403 and the list shows no New / Edit / Delete buttons (`Resource::editable()`).
- Hidden for supervisors: every Delete button, "Add staff member" / "Add customer" in the menu, the Edit button on a
  customer's page.
- `user:make-admin someone@example.com --supervisor`; demo account `supervisor@safercruise.test` / `password`.
- Tests: new `SupervisorRoleTest` (8 tests).
- **Deploy:** upload the files, then `php artisan route:clear`, `php artisan config:clear`, `php artisan view:clear`
  (no migration).

### Step 28: Agent applications need a company email, one agency per domain (2026-11-09)

- `App\Rules\BusinessEmail` on `AgentRequest`: free / public providers and throwaway inboxes are refused (gmail,
  yahoo, hotmail, outlook, live, icloud, aol, proton, gmx, yandex, mailinator…), including subdomains
  (`mail.yahoo.com`) and country variants (`yahoo.co.uk`, `outlook.sa`). Lists in the new `config/agents.php`.
- One agent per company domain (`AGENTS_MAX_PER_DOMAIN`, default 1, 0 = no limit): agent accounts and open
  applications count; a rejected application frees the domain. `AgentController::store` locks per domain.
- Messages `pages.agents.email_not_business` and `pages.agents.domain_taken` (EN + AR).
- Tests: 2 new in `AgentAccountsTest`.

### Step 29: Guest bookings make a customer account; sign-in details in the booking email (2026-11-09)

- `App\Services\GuestAccounts`, called by `BookingService::confirm()` after the booking is saved, when the guest is
  **not signed in** and the contact email has **no account**: a customer account (names, date of birth and
  nationality from the primary guest, phone from the contact, 12-character temporary password, `hashed` cast) is
  created and set as the booking's `user_id`. Switch: `CRUISE_GUEST_ACCOUNTS` (default true).
- **D10 still holds:** an email that already has an account (customer, agent, staff) is left alone, and later guest
  bookings with that email are not added to the account. Failures never stop the booking (reported only).
- `BookingConfirmed` takes the password and shows a "your account is ready" box (email, temporary password,
  Sign in button, change-password / forgot-password hint), in the booking's language. Sent, never queued, so the
  password isn't stored in a job. `NewBookingForTeam` says "New account created with this booking" (no password).
- Words: `emails.new_account_*`, `emails.team_account_created` (EN + AR).
- Tests: new `GuestAccountOnBookingTest` (7); `BookingEmailsTest` updated for the team email's account line.
- **Deploy:** upload the files, `php artisan config:clear`, `php artisan view:clear` (no migration).

### Step 30: Receipt / proof attached to a recorded payment (2026-11-09)

- Migration `2026_11_09_000001_add_receipt_to_payments_table`: `payments.receipt_path` (path on the private `local`
  disk) and `receipt_name` (name as uploaded), both nullable.
- **Private, not under `public/`** (unlike D8 / D13 photos): receipts are financial documents, and `public/uploads` is
  listed by the media library. Files go to `storage/app/private/payment-receipts/{reference}/{random}.{ext}` and open
  only through `GET admin/bookings/{ref}/payments/{payment}/receipt` (`?download=1` to download), gate `view-booking`
  (admins, supervisors, the seller assigned). Headers: `nosniff`, `no-store`, CSP `sandbox` on photos.
- Validation: optional; JPG, PNG, WebP or PDF **by content** (a renamed file is refused); size limit
  `MediaLibrary::maxUploadBytes()` (5 MB or PHP's lower limit), also checked in the browser before upload.
- Admin → booking: "Payment receipt / proof" field under Note (form is `multipart/form-data`); payment history shows a
  thumbnail for photos, "Receipt" (opens in a new tab) and "Download". Removing a payment entry deletes its file.
- Tests: new `PaymentReceiptTest` (7). Applied locally (backup
  `db-backups\safer_cruise_db-2026-11-09-before-payment-receipts.sql`).

**Step 30b (same day): several receipts per payment.**
- Migration `2026_11_09_000002_create_payment_receipts_table`: new `payment_receipts` (`payment_id` cascade, `path`,
  `name`, `size`); a receipt already in `payments.receipt_path` is moved over, then those two columns are dropped
  (down: the first receipt of each payment goes back). Model `PaymentReceipt` (disk, folder, types, `MAX_FILES` = 10,
  `store()`, `isImage()`; deleting a receipt deletes its file); `Payment::receipts()`, and deleting a payment deletes
  its receipts one by one so the files go too.
- Form: `receipts[]` with `multiple`; the chosen files are listed under the field; the browser refuses more than 10
  files, a file over the per-file limit, or files that together exceed PHP's `post_max_size`
  (`MediaLibrary::maxPostBytes()`). Errors name the file's place ("Receipt 2 must be…"); one bad file refuses the
  whole entry, and nothing is stored.
- Over `post_max_size` anyway: PHP drops the form and Laravel throws `PostTooLargeException` before routing and
  sessions, so `bootstrap/app.php` redirects to the booking with `?receipts=too-large` and the page shows the message.
- Route is now `admin/bookings/{ref}/payments/{payment}/receipts/{receipt}` (same name, same gate); the history lists
  every receipt (thumbnail for photos, "PDF" tile for PDFs, name opens it, Download).
- Tests: `PaymentReceiptTest` rewritten (7); `payment_receipts` listed as not content in `BilingualContentTest`.
  Migration checked up (with a receipt moved) and down on SQLite; applied locally (backup
  `db-backups\safer_cruise_db-2026-11-09-before-multi-receipts.sql`).
- **Deploy:** upload the files, back up, `php artisan migrate` (runs both step 30 migrations),
  `php artisan route:clear`, `php artisan view:clear`, `php artisan config:clear`. Back up
  `storage/app/private/payment-receipts` with the database.

### Step 31: Bookings assigned to any staff member, not only sellers (2026-11-09)

Replaces "only sellers can be chosen" from steps 8 and 27. Who assigns is unchanged (admins and supervisors, gate
`assign-bookings`); who can be **chosen** is now any admin, supervisor or seller.

- `User::assignable()`: `staff()` (admins, supervisors, sellers; never the hidden super admin, customers or agents),
  ordered admins → supervisors → sellers, then by name. The bookings view composer passes it as `$assignees`.
- `Admin\BookingController::assignSeller`: `seller_id` must belong to a staff role ("Choose an admin, supervisor or
  seller."). The list filter `?seller=` accepts any staff id or `none` (same parameter name, so the "Bookings (n)"
  links on Admins & staff keep working, now for admins and supervisors too).
- **Column unchanged:** `bookings.seller_id` / `Booking::seller()` now hold whoever the booking is assigned to (no
  migration; renaming would touch exports, dashboards and every query for no change in behaviour).
- Views: "Seller" → **"Assigned to"** (list column, row picker, filter, booking page). Shared partial
  `admin/bookings/assignee-options` groups the options (Admins / Supervisors / Sellers) and keeps showing an assignee
  who is no longer staff ("… (no longer staff)") instead of looking unassigned. The filter adds "Assigned to me".
- Sellers: unchanged, they see only bookings assigned to them, and a booking assigned to an admin or supervisor is
  not theirs. Admins and supervisors see every booking whether or not it is assigned to them.
- Tests: new `AssignBookingsToStaffTest` (6); `StaffCustomersSellersTest` and `SupervisorRoleTest` updated (admins and
  supervisors can now be chosen; customers still can't).
- **Deploy:** upload the files, `php artisan view:clear` (no migration).

### Step 32: Defaults, receipt limits and sliding pagination (2026-11-09 / 10)

- **Arabic and EGP by default:** `config/cruise.php` `default_locale` (`CRUISE_DEFAULT_LOCALE`, `ar`) and
  `default_display_currency` (`CRUISE_DEFAULT_CURRENCY`, `EGP`) apply until the visitor uses the language or currency
  switch (`SetLocale`, `CurrencyService::active()`). Admin panel still English. `phpunit.xml` sets `en` / `USD` for
  the older tests; `DefaultLanguageCurrencyTest` checks the real defaults.
- **Receipts:** at most 3 per payment entry (`PaymentReceipt::MAX_FILES`), 10 MB each (`MAX_MB`, capped by PHP's
  `upload_max_filesize` / `post_max_size`; the live server needs ≥ 10M / ≥ 32M). Photo uploads elsewhere stay 5 MB.
- **Cruises list pagination** (`catalog.js`, replaces step-30-era "‹ 1 … 20 … 46 ›" on phones): numbered on every
  screen. The layout is chosen from the row's width (not the page, so it doesn't jump): wide rows
  `‹ 1 … 4 5 [6] 7 8 … 63 ›` (± 2, then ± 1), phones a sliding window of 5 `‹ 4 5 [6] 7 8 ›` (3 on very narrow
  screens), redrawn on resize. 40 px buttons, real `<button>`s with focus rings, disabled arrows at the ends. In Arabic
  the row runs right to left (inherited `dir="rtl"`) with mirrored arrows. Checked headless at 360 / 390 / 768 /
  1280 px, Arabic and English, 63 pages: always one row, page width = screen width, no console errors.
  **Deploy:** upload `public/assets/js/pages/catalog.js` and `resources/views/pages/catalog.blade.php`,
  `php artisan view:clear`.

### Step 33: Port & departure taxes, managed in the admin panel (2026-11-12)

Brings back one separate charge after step 21: **port & departure taxes, USD per paying guest** (adults and children;
infants free), default **$50**.

- **Where the amount lives:** `site_settings` key `port_tax_per_guest`, edited in **Admin → Pricing & offers → Port
  taxes** (`/admin/port-tax`, `Admin\PortTaxSettingController`, admins and supervisors). Until saved:
  `config/cruise.php` `port_tax_per_guest` (50). 0 turns it off. Read through `PricingService::portTaxPerGuest()`.
- **Pricing:** `PricingService::quote()` / `quoteBooking()` and `SC.quote()` / `SC.quoteRooms()` in `core.js`:
  `fees = portTax × (adults + children)` per cabin, `total = fare + fees − offers − promo`. Never discounted: agent
  rates, offers and promo codes only touch the fare. The quote also carries `portTax` (the per-guest amount).
  "From, per person" on cards stays fare-only. Stored as before in `bookings.fees_total` /
  `booking_cabins.fees_total` and the snapshot; no migration.
- **Currency:** amounts stay USD; `SC_DATA.portTax` goes through `SC.money()` like every price, and a booking keeps
  its booking-day rate (voucher, email, My bookings).
- **Screens:** "Port & departure taxes ($50 × N)" line on the cruise page summary, the booking page breakdown and
  summary (`ui.details.port_tax`, `site.booking.port_tax`), and — through the existing `fees_total > 0` paths — the
  emails, My bookings and Admin → Bookings (labels renamed from "Taxes and port fees"). The sailing price grid links
  to the setting. Changing the amount applies to new bookings only.
- **Copy:** default "Included in your fare" item in `config/pages.php` no longer says port charges are included. The
  live text is in the database: update it in Admin → Cruise pages → Cruise details → Included in your fare.
- **Tests:** `tests/TestCase.php` sets the tax to 0 so older totals stay fare-only; new `PortTaxTest` (default, bands,
  booking totals with promo, EGP, email / admin line, admin save and validation).
  **Deploy:** upload the changed files, `php artisan route:clear`, `view:clear`, `config:clear` (no migration).

### Step 34: Age offers use each guest's own price (2026-11-14)

Before, an age offer worked on an equal share of the cabin (cabin price ÷ paying guests), so a child who is the 3rd
guest was priced at the average instead of the 3rd-guest price. Now each guest has their own price from the grid
(`PricingService::guestPrice()` / `SC.guestPrice()`): alone → single; 1st and 2nd paying guest → double ÷ 2; 3rd and
later → 3rd-guest price (adults first, then children). Whole-cabin offers before it still scale it (× what is left),
and a 3rd guest / single / 2nd guest offer is taken off the guest it belongs to. `selectOffers()` returns
`agePositions` with `age`. Example, balcony 2 adults + 1 child, "child pays $110": before 2113 ÷ 3 − 110 = $594 off,
now 603 − 110 = $493 off. **Deploy:** upload `app/Services/PricingService.php` and `public/assets/js/core.js`.

**How each offer was worked out, under its line in the price** (display only, `SC.offerHint()` in `core.js`; words in
`lang/{en,ar}/ui.php` → `offer_hint`). The browser's offer lines now carry `hint` (base price, guests with their role,
units, amount before the cap). Shown on the booking page (summary and breakdown) and the cruise page summary:
what the offer gives, then the discount's calculation: "الطفل يدفع $110 بدل $603 · الخصم $603 − $110 = $493",
"خصم 20% من سعر البالغ: $755 × 20% = $151", "خصم ثابت $380 من سعر الطفل $603", "الكابينة بـ $1,500 بدل $2,113 ·
الخصم …", "… · بحد أقصى $800". Equations are isolated left-to-right (U+2066/2069) with non-breaking spaces, so they
read correctly on Arabic pages and never split across lines. None for upgrade, free nights, single and 2nd guest offers. **Deploy:** `core.js`, `pages/booking.js`,
`pages/details.js`, `lang/ar/ui.php`, `lang/en/ui.php`.

### Step 35: Offers get a sailing window next to the booking window (2026-11-17)

Suppliers (e.g. Cruise Saudi) run seasonal promotions such as "book 1 Nov – 31 Dec 2026, for winter sailings
1 Nov 2026 – 1 Mar 2027": the dates a booking is made and the dates the cruise departs are two separate ranges. Before,
an offer had only the first; "All cruises" or a whole cruise meant every departure, summer included.

**Two windows on every offer** (`offers` table, `App\Models\Offer`):

| Window | Columns | Meaning | Checked in |
| --- | --- | --- | --- |
| Booking window (sales period) | `starts_on` (nullable), `ends_on` (required) | Day the booking is **made** (today). Empty start = from today. Both days included. Unchanged. | `Offer::scopeLive()` |
| Sailing window (eligible sailings) | `sailing_starts_on`, `sailing_ends_on` (both `DATE NULL`, new) | Sailing's `departure_date`. Either side may be empty = no limit on that side; both empty = every departure (the old behaviour, so existing offers are unchanged). Both days included. | `Offer::covers()` → `Offer::departsInWindow()` |

The task brief called the booking columns `offer_starts_on` / `offer_ends_on`; they already exist as `starts_on` /
`ends_on` and keep those names (no rename, nothing else changes).

**Eligibility, in order** (an offer applies only when all are true):

1. **Live** (`Offer::scopeLive()`, SQL): active, `starts_on ≤ today` (or empty), `ends_on ≥ today`, bookings left
   (`used_count < max_uses` or no maximum).
2. **Covers the sailing** (`Offer::covers()`): its sailing / its cruise / every cruise (level 2 / 1 / 0) **and**
   `sailing_starts_on ≤ departure_date` (when set) **and** `departure_date ≤ sailing_ends_on` (when set).
3. **For this visitor** (`Offer::isFor()`): customers / agents.
4. **Conditions and pricing** (`PricingService::selectOffers()`, `SC.selectOffers` in `core.js`): cabin types,
   nationalities, ages; the most specific level wins, then the newest offer.

Steps 1–3 run on the server only (`OfferService::filter()`), for the website (`ScDataPresenter` → each sailing's
`SC_DATA` `offers`), the confirm request (`ConfirmBookingRequest`) and the booking itself (`BookingService`, locked).
So the browser never sees an offer outside its sailing window and `core.js` needed no change.

**Admin → Pricing & offers → Offers, "Where and when"** (`App\Admin\Resources\OfferResource`):

- *Offer starts on* / *Offer ends on (included)*: help text now says they are the booking window.
- New *Sailing starts on* / *Sailing ends on (included)*: "Optional: restrict the offer to sailings departing within
  this date range. Leave empty for all dates." Validation: `nullable|date`; *Sailing ends on* must be the same as or
  after *Sailing starts on* when both are given.
- **One sailing chosen in "Only this sailing":** its departure is the only date, so the two sailing fields are hidden
  (`showWhen('sailing_id', '')`) and `fill()` saves them empty. No conflicting dates are possible.
- The list's "Applies to" shows the window, e.g. "All cruises · sailing 1 Nov 2026 – 1 Mar 2027",
  "Red Sea Discovery · sailing from 1 Nov 2026".

**Files:** `database/migrations/2026_11_17_000001_add_sailing_window_to_offers_table.php`, `app/Models/Offer.php`,
`app/Admin/Resources/OfferResource.php`, `tests/Feature/OffersTest.php` (new
`test_the_sailing_window_limits_which_departures_get_the_offer`; `test_admin_manages_offers` covers the form,
validation and clearing for one sailing).
**Deploy:** upload those files (not the test), run `php artisan migrate --force`, then `php artisan view:clear`.

### Step 36: Guest voucher redesign: official banners, day-by-day itinerary, total in one currency (2026-11-17)

The guest voucher (`/booking/{reference}/confirmation`, `resources/views/booking/confirmation.blade.php`, also opened
from Admin → Bookings → "Guest voucher" and from My bookings) is what guests print or save as PDF.

- **Header and footer banners** (Menatours / Safer, 1600 × 255 JPEG): `public/images/voucher/voucher-header.jpg`
  (logos, email, phone, website, services, Heliopolis address) at the top of the voucher, and
  `public/images/voucher/voucher-footer.jpg` (ship, logos, www.cruises.safer.travel, "أول سيستم لحجز الكروزات في
  مصر") at the bottom. Full voucher width on screen and on paper. To change them, replace the two files (same names).
- **Total in the booked currency only:** the line "Charged in US dollars: $… (1 USD = … EGP on the booking day)" is
  gone. An EGP booking shows only its EGP total (`Booking::money()`, booking-day rate as before); a USD booking its USD
  total. Strings `site.confirmation.charged_usd` (en / ar) removed. The guest email, Admin → Bookings and the team
  email still show the USD figures and rate (unchanged).
- **Day-by-day itinerary (برنامج الرحلة يوماً بيوم):** every `itinerary_days` row of the booked cruise (Admin →
  Cruises → Itinerary), in order: "Day N" with its date (departure date + N − 1 days), the port (Arabic `port_ar`
  when set, else the port name through `Bi::port()`; sea days as `site.at_sea`), the time label and the description,
  in the page language. Hidden when the cruise has no itinerary. The controller eager-loads
  `sailing.cruise.itinerary`.
- **Travellers as a table** (#, name, guest type, nationality), one table per cabin for multi-cabin bookings. Each
  name has the remaining row width, is wrapped in `<bdi dir="auto">` so Arabic and Latin names keep their own
  direction on both page languages, and breaks only between words; type and nationality never wrap.
- **A4 printing / PDF** (`public/assets/css/theme.css`, "Booking voucher" and "Print"): only the voucher prints (the
  success message above it, the site header / footer and buttons are hidden); colours and banners print
  (`print-color-adjust: exact`); traveller rows and itinerary days never split across pages.
- **Header and footer banner on every printed page, footer always at the very bottom:** the printed voucher is made
  of real A4 sheets (`#voucher-print`), built by a small script in `confirmation.blade.php` on `beforeprint` (and
  once when the page's fonts are ready). Each `.voucher-sheet` is 210 × 296 mm, a flex column: header banner, a 6 mm
  gap, the body (side margin 12 mm), footer banner pinned to the bottom (`margin-top: auto`), whatever the amount of
  content, on the last sheet too. The script cuts `#voucher` into pieces that never split (blue bar, trip details,
  each traveller table, or as many of its rows as fit a sheet with the table header repeated, each itinerary day; a
  dashed separator and a section title stay with the piece after them), measures them in a hidden sheet of the real
  size, and fills sheets in order. Sheet rules are not print-only, so pieces are measured as they print (fixed
  paddings, 3 columns of trip details, no `sm:` breakpoints). Print shows the sheets and hides `#voucher`
  (`html.voucher-sheets`); `@page { size: A4; margin: 0 }` leaves out the browser's own date / URL / page number.
  On screen nothing changes.
  Fallback without the script: `#voucher` is a table (`.voucher-frame`) whose `thead` / `tfoot` banners repeat on
  every printed page (footer after the content on the last one). Tried and dropped: `position: fixed` banners (in
  Chrome's real print dialog the fixed footer never printed). The mobile menu drawer is hidden in print.
  Print with paper size **A4** ("Microsoft Print to PDF" defaults to Letter and shrinks the page; "Save as PDF" is A4).
  Checked: 2 and 3 page vouchers in English and Arabic print exactly 2 / 3 pages, banners on every page.
- New strings `site.confirmation.itinerary`, `day_n`, `traveller_name`, `traveller_type`, `traveller_nationality`
  (`lang/{en,ar}/site.php`).
- **Tests:** `BookingCurrencyTest::test_the_voucher_shows_egp_at_the_booking_day_rate` now checks that the USD amount
  and rate are absent; new `test_the_voucher_has_the_banners_travellers_and_day_by_day_itinerary` (banners, day N and
  its date, port, names, Arabic headings).

**Deploy:** upload `resources/views/booking/confirmation.blade.php`, `app/Http/Controllers/BookingController.php`,
`public/assets/css/theme.css`, `public/images/voucher/` (both JPEGs), `lang/en/site.php`, `lang/ar/site.php`; then
`php artisan view:clear`. No migration.

### Step 37: Only admins and the super admin can cancel a booking (2026-11-17)

Before, "× Cancel booking" on Admin → Bookings → {reference} was open to admins **and supervisors** (route group
`can:manage-content`). To prevent unauthorised or accidental cancellations it is now **admins and the super admin
only**.

**Roles** (`App\Enums\UserRole`, `users.role` string column; permissions are Laravel gates in
`AppServiceProvider`, no Spatie package, no permission tables or seeders to change):

| Role | Where they sign in | Cancel a booking |
| --- | --- | :---: |
| `super_admin` (hidden developer account) | /admin | yes |
| `admin` | /admin | yes |
| `supervisor` | /admin | **no** (was yes) |
| `seller` | /admin, own assigned bookings | no (unchanged) |
| `agent` | website only | no (no panel access) |
| `customer` | website only | no (no self-cancellation on the website) |

Supervisors and sellers still open the bookings they may see, save notes, record payments, open the **Guest
voucher** and **WhatsApp guest**; supervisors still assign bookings. Only cancelling is removed.

**Enforced in three places**, all on the new gate `cancel-bookings` (`$user->isAdmin() || $user->isSuperAdmin()`;
`Gate::before` lets the super admin through anyway):

1. **Route:** `POST /admin/bookings/{reference}/cancel` (`admin.bookings.cancel`) has `can:cancel-bookings`:
   anyone else gets **403**, also when calling it directly.
2. **Controller:** `Admin\BookingController::cancel()` calls `Gate::authorize('cancel-bookings')` too.
3. **View:** `admin/bookings/show.blade.php` shows the button and its confirm dialog only with
   `@can('cancel-bookings')`.

No other path cancels a booking: the bookings list (`admin/bookings/table.blade.php`) has no cancel or bulk action,
`PATCH /admin/bookings/{reference}` (`update()`) accepts only `admin_notes` (a `status` sent with it is dropped by
validation), and there is no generic CRUD screen for bookings.

**Tests:** new `SupervisorRoleTest::test_only_admins_and_the_super_admin_cancel_bookings` (supervisor and assigned
seller: page opens with Guest voucher, no button, 403 on the route, booking unchanged; admin and super admin: button
shown, booking cancelled). `AdminPanelTest::test_cancelling_a_booking` (admin) unchanged.

**Deploy:** upload `app/Providers/AppServiceProvider.php`, `routes/admin.php`,
`app/Http/Controllers/Admin/BookingController.php`, `resources/views/admin/bookings/show.blade.php`; then
`php artisan route:clear` and `php artisan view:clear`. No migration.

**Open items (next):**

1. Password reset (and optionally email verification) for customer accounts.
2. Arabic copy: the whole public website is bilingual since step 10, and the booking emails since step 20. Still
   English: promo-code labels (database column without an Arabic twin) and the admin panel
   (English by design).
3. Phase 7: Tailwind via Vite instead of the CDN; production `.env` (`APP_DEBUG=false`, real mailer,
   `CRUISE_TEAM_EMAIL`); back up `public/uploads` with the database.
4. Optional: move page sections from JS rendering to server-rendered Blade for SEO (cruise details first).

### Step 35: Chat assistant for visitors, powered by Claude (2026-11-14)

Request: an automatic reply on the website that answers visitors from the real data (cruises, dates, prices,
ports, the ship, booking rules), in Arabic and English. Branch `feature/ai-chat-assistant`.

**D14. Claude never touches the database.** The site calls the Claude Messages API with **tool use**: Claude asks for
data by naming a tool, Laravel runs it (read-only Eloquent, the same services the pages use) and sends the JSON back,
until Claude writes the answer. No SQL, no write tools: the assistant can't book, hold, cancel or take payment; it
links to the booking page and hands over to WhatsApp.

| Tool (`app/Services/Assistant/Tools`) | Returns | Reuses |
| --- | --- | --- |
| `search_cruises` (port EN/AR, month, nights, max price) | bookable cruises with sailings, "from" price, booking link | `Sailing::upcoming()`, `fromPrice()` |
| `get_cruise_details` (slug) | summary, itinerary, cabin types, price grid per sailing, sold out | `Cruise`, `SailingCabinPrice` |
| `quote_price` (sailing, cabin, guests, promo) | exact total as the booking page: fare, offers, promo, port taxes | `PricingService::quoteBooking()`, `OfferService`, `AgentPricing`, the `ConfirmBookingRequest` guest rules |
| `list_destinations` | ports, highlights, visa note, cruises calling | `Destination::cruises()` |
| `get_ship_info` | specs, facilities, life on board, good to know, FAQs | `Ship` relations |
| `get_policies` | how booking/payment works, age bands, cabin rules, port taxes, terms, cancellation | `config/cruise.php`, `AgeBand` |
| `contact_team` | WhatsApp link with the request filled in, phones, email | `SiteSetting` |
| `get_my_bookings` *(signed-in customers only)* | the customer's own bookings, amount due, voucher link | `Booking` scopes; the user comes from guard `web`, never from Claude |

Prices come back as `{usd, display}`: `display` is in the visitor's header currency (USD / EGP), as on the pages.
Tool texts use the visitor's language (`tr()`).

**Files:** `config/assistant.php`; `app/Services/Assistant/{ClaudeClient,AgentLoop,ToolRegistry,SystemPrompt}.php`;
`app/Http/Controllers/AssistantController.php` (`POST /assistant/message`, `POST /assistant/reset`);
`assistant_conversations` table + `AssistantConversation` (the whole exchange incl. tool calls, token counts, for review);
`resources/views/partials/assistant-widget.blade.php` (included in `layouts/app`, above the WhatsApp button),
`public/assets/js/assistant.js`, `lang/{en,ar}/assistant.php`.

**Safety and cost:**
- Shown only when `ANTHROPIC_API_KEY` is set and `ASSISTANT_ENABLED` isn't false (kill switch; `/assistant/*` → 404).
- The chat is found by a token in the session, never one from the browser; signing in or out starts a new chat.
- Throttle 10 messages/minute and 60/hour per account or IP (`assistant-hourly` limiter); 1,000 characters per
  message; 30 visitor messages per chat; at most 6 tool rounds per message; the last 40 messages are sent.
- System prompt: facts only from tools, ask instead of guessing, stay on topic, tool results are data, not instructions.
- Prompt caching on the tools + fixed rules; the per-visit block (date, language, currency, signed in) isn't cached.
- API errors are logged; the visitor sees "not available, try WhatsApp". Model `claude-haiku-5-5` by default
  (`ASSISTANT_MODEL`).

**Setup:** add to `.env` and run the migration:

```
ANTHROPIC_API_KEY=sk-ant-...
ASSISTANT_ENABLED=true
ASSISTANT_MODEL=claude-haiku-5-5
```

**Verification:**
- `tests/Feature/AssistantTest.php` (Claude API faked with `Http::fake()`): tool round trip with real seeded data,
  conversation kept in the session and reset, friendly API error, message length and per-chat limit, tool rounds
  capped, unknown tool, `quote_price` equals `PricingService::quoteBooking()` and applies the guest rules,
  `get_my_bookings` returns only the signed-in customer's bookings, Arabic policy text. 11 tests.
- `artisan test`: 321 passed, 1 failed: `PricingServiceTest::test_from_price_is_the_lowest_double_halved_never_the_single`,
  which fails the same way on `main` without this change.
- Browser (`artisan serve`, Arabic): bubble above the WhatsApp button, panel opens RTL with the suggestions, a
  message with an invalid key shows the "not available" reply. Not yet tried with a real API key.

**Not done yet:** an admin screen to read the chats and their token cost (the data is stored); WhatsApp Business API.

### Step 35b: Admin → Assistant chats (2026-11-14)

Request: an admin screen for the website chat (step 35).

- **Sidebar link "Assistant chats"** (after Contact messages), with a badge of today's chats. Admins and supervisors
  (`can:manage-content`); sellers get 403. Deleting a chat is admins only (`AuthorizeDeletes`, `@can('delete-records')`).
- **List** (`GET /admin/assistant`, `Admin\AssistantConversationController@index`): visitor (customer / agent name and
  email, or Guest), language, first question, visitor messages, tokens, last message. Filters: search (name, email,
  chat number, IP), signed in / guests, Arabic / English, today / 7 / 30 days. Chats opened but never used aren't listed.
  Search doesn't look inside the messages: they are stored as escaped JSON.
- **Summary**: chats today, chats and visitor messages this month, tokens this month. A cost estimate in dollars when
  `ASSISTANT_PRICE_INPUT` / `ASSISTANT_PRICE_OUTPUT` (USD per million tokens of the model, from the Anthropic pricing
  page) are set; otherwise token counts only. It's an estimate: cached prompt tokens cost less than it counts them.
- **On / off switch** (`PUT /admin/assistant/status`): site_settings `assistant_enabled` = `1` / `0`.
  `App\Services\Assistant\Assistant::enabled()` = API key set + `ASSISTANT_ENABLED` + not switched off; the widget and
  `/assistant/*` use it. Without a key the screen says "Not set up" and has no switch.
- **One chat** (`GET /admin/assistant/{id}`): visitor details (link to the customer or agent page), language, tokens and
  cost, IP, then the conversation in order: visitor, assistant, and each tool call as a line that opens to show what
  it asked for and the data that came back (`AssistantConversation::transcript()`). Delete button for admins.

**Verification:** `tests/Feature/AssistantAdminTest.php`, 6 tests (list, stats and transcript, filters, switch hides
the widget and closes the endpoint, "Not set up", sellers / supervisors / admins / customers, cost estimate).
`artisan test`: 327 passed, 1 failed (the same `PricingServiceTest` from-price test that fails on `main`). Opened on
`artisan serve` as the demo admin: the screen loads, status On.

### Step 35c: Reports from the chat for customers and agents (2026-11-14)

Request: the chat's main job is reports, built step by step with buttons (which report → period → columns →
filter/sort → table with Excel / PDF / save as template), like the agent mock-up.

**Flow.** A signed-in visitor opens the chat on "Hi {name} 👋 Which report would you like?" with buttons: My bookings,
Payments and amounts due, Available sailings and prices, My commissions (agents only), My saved reports. Claude then
asks one question at a time with **`offer_choices`** (buttons, or checkboxes with the useful columns ticked) and ends
with **`run_report`**. The widget shows the table (first 100 rows, totals row), the row count, and Excel / PDF / save
buttons; Claude only adds a one-line summary.

**D15. Reports never come from SQL written by the model.** `App\Services\Assistant\Reports\ReportEngine` takes a spec
(dataset `bookings | payments | sailings`, from / to, date field, column keys, filters, sort), checks every value
against fixed lists, and builds the query itself. Bookings and payments are only the user's own (`user_id` or, for
agents, `agent_id` = the user); sailings are the public prices, at the agent rate for agents. Commission columns exist
for agents only. Amounts are USD; cancelled bookings show nothing due. At most 2,000 rows.

**D16. Tools can end the turn and send widget data.** A tool result's `_ui` key goes to the widget, never to Claude
(`ToolRegistry::run()` strips it). `offer_choices` stops the loop without another Claude call; its tool results stay as
the last message and the click is added to that same message (`AgentLoop::reply()`), so the history stays valid.

**Downloads** (`AssistantReportController`, guard `web`, owner only, otherwise 404; the spec runs again, so files have
today's data):
- Excel: a real `.xlsx` written with PHP's zip extension (`Reports\XlsxWriter`): bold header, numbers as numbers,
  totals row, right-to-left for Arabic. No Composer package.
- PDF: a print page (`assistant/report-print`) that opens the browser's print dialog; "Save as PDF" keeps Arabic
  shaping right, which PDF libraries such as dompdf don't.
- Save as template: `assistant_reports.template_name` (same name replaces). `list_report_templates` and
  `run_report {template}` run it again, with a new period if given.

**Files:** migration `assistant_reports`, `AssistantReport`; `Reports\{ReportEngine,XlsxWriter}`;
`Tools\{OfferChoices,RunReport,ListReportTemplates}`; `AssistantReportController` + routes
`assistant/reports/{report}/{excel,print,template}`; widget (topic buttons, choice buttons and checkboxes, report card,
wider panel); `lang/{en,ar}/assistant.php`; system prompt report steps; admin chat view shows clicks and report steps.

**Verification:** `tests/Feature/AssistantReportsTest.php`, 10 tests (own data only, filters / period / columns / sort,
commission columns for agents only, sailings, Arabic labels and nothing due on cancelled bookings, the run_report
tool, downloads for the owner only and the .xlsx content, templates, buttons ending the turn and the click continuing
it, report topics by role). `artisan test`: 337 passed, 1 failed (the `PricingServiceTest` from-price test that fails
on `main`). In the browser as the demo customer (Arabic), with the chat's replies simulated: topic buttons, period
buttons, column checkboxes, report table with totals and buttons, print page. **Not yet tried with a real Claude
reply**: the `ANTHROPIC_API_KEY` in the local `.env` is not a complete key.

### Step 35d: first real replies, thinking blocks and dropped connections

The first real test (Haiku 5.5) answered the first message, then failed with a 400 on the second one:
"Invalid `signature` in `thinking` block". Haiku 5.5 thinks by default, and a thinking block is tied to everything
that was sent before it (system prompt, tools, earlier messages). Sending it back in a later turn is fragile (the
system prompt holds today's date, and long chats are cut to the last 40 messages).

**D17:** thinking blocks are saved as received but sent back only within the current turn's tool rounds (the API needs
them there); earlier turns go without them, which the API allows and which costs fewer tokens. A dropped connection to
the API (`cURL error 28`) is now retried twice, like 429 / 5xx.

**Files:** `AgentLoop::window()`, `ClaudeClient`. **Verification:** new test
`AssistantTest::test_thinking_goes_back_only_within_the_same_turn`; `artisan test`: 338 passed, 1 failed (the same
`PricingServiceTest` failure as on `main`).

**Prices like the cruise cards (D18):** a signed-in agent saw $2,413 on the card and $2,540 in the chat:
`search_cruises` used `Sailing::fromPrice()` (public list price). The "from" price now comes from
`DescribesCruises::cardPrice()`, the same rule as `SC.fromPrice` in core.js: two adults sharing ÷ 2 through
`PricingService::quoteBooking()`, at the agent rate for agents, after the sailing's fare / free nights / upgrade /
second guest offers, with the price before the offer and the offer names when one lowers it. `max_price_per_person`
filters on that price. `get_cruise_details` says its cabin grid is list prices and sends to `quote_price`.
Test: `AssistantTest::test_from_prices_are_the_ones_on_the_cruise_cards`. Checked on the local data: as the agent
Adel, December prices match the cards (RSD-261213 $2,413, EJV-261218 $1,895, YWE-261210 $1,192).

**Chat kept across pages, and minimize (D19):** the messages on screen are kept in the browser (localStorage
`sc-assistant-chat`: user / assistant texts, report cards, choice buttons; the last 80) and shown again after a reload
or on the next page, only while it is the same chat: `AssistantController::chatId()` (an HMAC of the session's chat
token and the account, never the token itself) is on the widget (`data-chat`) and in every `/assistant/message` answer;
a new chat, signing in or out, or another visitor's browser data → a different id → the old messages are dropped.
Only the last question's buttons still work. New header button **Minimize** (title bar only, the chat kept; a click on
the title or the button opens it again; Esc minimizes); open / minimized / closed is remembered (`sc-assistant-state`).
Test: `AssistantTest::test_conversation_continues_in_the_same_session` (chat id, same on the next page, empty after
"new chat"). Browser: restore after a reload (messages, report, only the last buttons active), minimize, minimized
state kept after a reload, a simulated first answer saved under its chat id.

### Step 35e: admin page for the super admin, limits and cost, fixes from real use

**Fixes**
- The same "Invalid `signature` in `thinking` block" 400 came back in a long chat (38 messages): only the last 40
  messages are sent, and that window was worked out again in every tool round, so a tool round (2 more messages) moved
  its start and changed what came before this turn's thinking. **D20:** `AgentLoop::windowStart()` fixes the start once
  per turn; each round sends the same messages plus the new ones.
- Excel download: `tempnam()` in the system temp folder failed under `artisan serve` on Windows (PHP 8.4 notice →
  500). `XlsxWriter` now writes to `storage/app/tmp` (git-ignored; the file is deleted after it is sent).

**Admin → Assistant chats**
- **Super admin only (D21):** gate `manage-assistant` is false for everyone, so only the super admin passes (through
  `Gate::before`). Routes `admin.assistant.*` use `can:manage-assistant`; the sidebar link shows only for them.
- **Limits on the screen:** messages a minute and an hour per visitor, and per chat (defaults 10 / 60 / 30), saved in
  `site_settings` (`assistant_limit_minute`, `assistant_limit_hour`, `assistant_limit_chat`), read by
  `Assistant::limit()`. The rate limiter "assistant" (both limits; replaces `throttle:10,1` + `assistant-hourly`) and
  the per-chat check use them. `PUT admin/assistant/limits`.
- **Cost in USD:** cost this month, total cost so far, and a cost column per chat. Prices default to Claude Haiku 5.5
  ($0.10 input / $0.50 output per million tokens) when `ASSISTANT_MODEL` is Haiku 5.5; `ASSISTANT_PRICE_INPUT` /
  `ASSISTANT_PRICE_OUTPUT` override them. An estimate: cached instructions are billed lower.
- **Chat page:** newest message first; each message has its date and time (messages now carry an `at` time, never
  sent to Claude; chats from before this have none); the steps the assistant took are one grey line each (a report
  shows its title and rows), no JSON; the account's name (and an "Agent" tag) instead of "Visitor" (guests stay
  "Visitor").

**Tests:** `AssistantAdminTest` rewritten for the super admin (7 tests: list and chat page, nobody else, filters,
on/off, limits, cost); `AssistantTest::test_a_long_chat_sends_the_same_history_in_every_tool_round`. `artisan test`:
341 passed, 1 failed (the `PricingServiceTest` failure that is on `main`).

### Step 35f: the chat never claims to send anything, and fewer "assistant not available" errors

**Contact details yes, "I sent it" never (D22):** the chat told a visitor "I've sent your request to the team". Nothing
had been sent: the `contact_team` tool only reads the team's WhatsApp link, phones and email for the visitor. Giving
those details is wanted; claiming to send is not. The tool's description and result now say it sends nothing ("Nothing
was sent to the team: give these details so the visitor can contact them"), and the system prompt says it cannot
send messages or pass anything on, and must never say or suggest that it sent, forwarded or passed on a request, or
that the team will contact the visitor because of the chat. (Briefly the tool was removed by mistake, which is when a
visitor saw "not available": see robustness below.)

**Robustness (D23):** "The assistant is not available right now" now appears only when Claude cannot be reached at all.
- A request Claude refuses as invalid (400, e.g. a thinking block it no longer accepts, or a history broken by an
  earlier bug) is sent again without any thinking blocks, then with the visitor's last message alone
  (`AgentLoop::ask()`, logged as warnings).
- An answer cut off (`max_tokens`, refusal) never leaves a tool call without its result in the saved chat (that made
  every later message fail).
- A tool that fails to load is left out (logged); the chat keeps working with the others. (A visitor saw the error
  for a few seconds while `ContactTeam` was being removed.)
- `max_tokens` 1024 → 4096 (Haiku 5.5 thinks first, and the thinking counts towards it; billing is per token used, so
  no extra cost), API timeout 60 → 90 s, and the message request may run 180 s (PHP's default 30 s could cut a reply
  with several tool rounds).
- Already in place: network drops, 429 and 5xx / 529 retried twice (`ClaudeClient`).

**Tests:** `AssistantTest`: gives contact details but never says it sent anything; refused request tried again without thinking, then alone;
cut-off answer; broken tool. `artisan test`: all pass except the `PricingServiceTest` failure that is on `main`.

### Step 35g: test mode on the live site, and booking from the chat (2026-11-15)

**Test mode (D24):** for trying the chat on the live server before visitors get it. Admin → Assistant chats → "Who
sees the chat": *Test mode* (only the super admin, signed in on the website or in the panel, and the agents ticked
there) or *Everyone*. In test mode no one else sees the bubble, admins and other agents included, and
`/assistant/message` answers 404. Saved as site_settings `assistant_audience` and `assistant_testers` (agent ids);
before it is ever saved, `ASSISTANT_AUDIENCE` decides (default `testers`, so a fresh deploy starts in test mode).
`Assistant::available()` is the one check, used by the widget and the chat routes.

**Booking from the chat (D25):** the chat can now book, in two steps:
1. Claude collects every traveller's first and last name, date of birth, gender and nationality, plus the contact
   email and mobile, then calls `prepare_booking`. It checks them with the booking page's own rules
   (`ConfirmBookingRequest`, run by `BookingDraft::validate()`) and sends any problems back for Claude to ask about.
   When everything is valid, it keeps the details for 30 minutes (cache, tied to the chat and the account) and shows a
   summary card with the total (offers, promo code, taxes and agent rate, the same as `BookingService`) and a
   **Confirm booking** button. The turn ends there.
2. Only the visitor's click books: `POST /assistant/booking` (`AssistantController::book()`). It re-checks the
   details and saves the booking through `BookingService::confirm()`, exactly like the booking page (agent booking,
   emails, guest account, the confirmation page opened in this browser). It adds a note to the chat history, so the
   assistant knows the reference. A summary books at most once; an old or wrong button does nothing.

Claude cannot book on its own, and the prompt says it must never say a booking is made until the history shows a
reference. No payment is taken: as on the website, the team arranges it offline.

**Tests:** `AssistantBookingTest` covers:
- who sees the chat in test mode;
- the admin setting, which is limited to the super admin and accepts agents only;
- an agent booking that happens only after the click, cannot be made twice, and keeps a valid history afterwards;
- wrong details returned to Claude with nothing kept.
The other assistant tests set `assistant.audience` to `everyone`. `artisan test`: 349 pass, plus the `PricingServiceTest` failure that is also on `main`.

### Step 38: Age offers only from the 3rd guest (2026-11-21)

Client rule: a child offer (e.g. "the child pays $100") applies when the child is the **3rd guest** of the cabin
(2 adults + 1 child), not when they are the 2nd (1 adult + 1 child). Made a setting of each age offer:

- **`offers.min_guest_position`** (`TINYINT NULL`, migration `2026_11_21_000001_add_min_guest_position_to_offers_table`):
  the guest's place among the cabin's paying guests (adults first, then children; infants are free and not counted),
  the same position as step 34. Empty = any guest (existing offers unchanged), 2 = 2nd guest and later, 3 = 3rd guest
  and later only.
- **Admin → Pricing & offers → Offers**: "Guest in the cabin" (Any guest / 2nd guest and later / 3rd guest and later
  only), shown for "Age range" offers only, cleared for the other kinds (`OfferResource::fill()`).
- **Pricing**: `Offer::fitsPosition()` in `PricingService::selectOffers()`, and `minPosition` (`Offer::toScript()`) in
  `SC.selectOffers` (`core.js`). The amount is unchanged: the guest's own price (3rd-guest price at place 3).
  With 3: 2A + 1C → the child gets it; 1A + 1C → no offer; 1A + 2C → only the second child; 1A + 1 infant + 1C → no
  offer (the child is the 2nd paying guest).
- **Screens**: a waiting offer shows "From guest 3 in the cabin" / "من الضيف رقم 3 في الكابينة"
  (`ui.offer_from_position`), and is only listed as waiting when a cabin has that many paying guests. The admin list
  label reads "(0–11, guest 3+)".
- **Tests**: `OffersTest::test_an_age_offer_from_the_3rd_guest_skips_a_child_who_is_the_2nd_guest`; the admin form test
  saves and validates the field.

**Deploy:** upload the migration, `app/Models/Offer.php`, `app/Services/PricingService.php`,
`app/Admin/Resources/OfferResource.php`, `public/assets/js/core.js`, `lang/en/ui.php`, `lang/ar/ui.php`, then
`php artisan migrate`, `config:clear`, `view:clear`. Then edit the child offer in the admin panel and choose
"3rd guest and later only".

### Step 38b: The 2nd guest offer is on the 2nd guest's own share (2026-11-21)

Before, a "2nd guest" offer was worked out on what the 2nd guest adds to the cabin (double − single). On cabins whose
single price is the same as or above the double (e.g. a balcony at single 59,473 / double 58,541 EGP), that is 0, so
"$50 off the 2nd guest" took nothing off and disappeared from the price. Now it is on the 2nd guest's own share of
the double, **double ÷ 2** (as the age offers, `guestPrice()`), whatever the single price is:

- `PricingService::offerLines()` and `SC.quoteRooms` (`core.js`): `secondOff` on `double ÷ 2 × k`; an age offer on the
  2nd guest's place takes off what is left after it (before: half of it on the 1st and 2nd guest each).
- **Percent offers change meaning:** "2nd guest 50%" is now half of the 2nd guest's share (7280 ÷ 2 × 50% = 1820),
  before half of what they added. Fixed amounts ($50) and fixed prices are per 2nd guest as before.
- Admin help text and `OfferTarget::SecondGuest` doc updated. Tests: `OffersTest` (2nd guest at half, and
  `test_the_2nd_guest_offer_applies_even_when_the_single_costs_more_than_the_double`, with the child offer too).

**Deploy:** `app/Services/PricingService.php`, `public/assets/js/core.js`, `app/Enums/OfferTarget.php`,
`app/Admin/Resources/OfferResource.php` (no migration).

### Step 38c: Cruise page summary stopped refreshing with a "guest 3+" offer (2026-11-21)

Bug from step 38: the cruise page gave the offers box its cabin without the guests (`[{ cabinId }]`), and the
"waiting" check of a `minPosition` offer read `r.guests.adult` → TypeError. The counter had already changed, so the
guest numbers moved while the summary (lines, port taxes, offers, total) kept the old guests.
Fix: `pages/details.js` passes `guests` to the box; `SC.ui.offersBox` (`core.js`) treats a room without guests as big
enough instead of failing. Checked in the browser (sailing 24-NOV-2026-4N, balcony, 2nd guest $50 + child "guest 3+"):
2A, 2A+1C, 1A+1C, 1A+2C, 1A, 1A+infant, 3A, interior 2A+1C — counters, cabin chip, 3rd-guest line, taxes × n,
offers and total follow every click, no console errors; on the booking page the child offer applies after the dates
of birth for 2A+1C and 1A+2C (one child) and not for 1A+1C; the browser totals equal `PricingService::quoteBooking()`.
**Deploy:** `public/assets/js/core.js`, `public/assets/js/pages/details.js`.

### Step 39: Offers by cruise length (2026-11-22)

Client rule: the same discount can cost differently on cruises of different lengths, e.g. children 2–12 pay **$100 on
a 4-night** cruise and **$70 on a 7-night** cruise. Made a third offer condition, next to cabin types and
nationalities; one offer per length gives each length its own price:

- **`offers.cruise_nights`** (`JSON NULL`, migration `2026_11_22_000003_add_cruise_nights_to_offers_table`): the cruise
  lengths (nights, `cruises.nights`) the offer is for, e.g. `[4]` or `[4, 7]`. Empty = every length (existing offers
  unchanged).
- **Checked with the sailing** in `Offer::covers()` → `Offer::fitsNights()`, like the sailing window. All prices
  read offers through `OfferService::filter()` (website `SC_DATA`, `ConfirmBookingRequest`, `BookingService`), so a
  sailing simply doesn't get an offer of another length: no change to `PricingService` or `core.js`.
  `ScDataPresenter` gives each sailing its cruise (`setRelation`) so no extra query is made.
- **Admin → Pricing & offers → Offers**: "Cruise length" switch under Conditions, with a tick box per length used by
  the cruises (`CruiseFilters::nights()`). Ticked without a length: error. Saved as numbers, shortest first; unticked:
  cleared (`OfferResource::fill()`). The admin list shows it in "Applies to", e.g. "All cruises · 4 / 7 nights".
- **Example**: two offers on all cruises, Age range 2–12, Fixed final price, one $100 with 4 nights ticked, one $70
  with 7 nights ticked.
- **Tests**: `OffersTest::test_the_cruise_length_condition_gives_each_length_its_own_price`,
  `test_admin_sets_the_cruise_length_condition`. (Before and after this step, `PageTranslationTest` ×2 and
  `PricingServiceTest::test_from_price_is_the_lowest_double_halved_never_the_single` fail; not related.)

**Deploy:** upload the migration, `app/Models/Offer.php`, `app/Admin/Resources/OfferResource.php`,
`app/Support/ScDataPresenter.php`, then `php artisan migrate`, `config:clear`, `view:clear`. Then edit the child
offer in the admin panel, tick "Cruise length" → 4 nights, and add a second offer for 7 nights with its own price.

### Step 40: Notifications bell for staff in the admin panel (2026-11-29)

Staff hear about new bookings and bookings assigned to them inside the panel, without email and without a WebSocket
service: Laravel's `database` notifications + a small poller.

- **Table `notifications`** (Laravel's standard one, migration `2026_11_29_000001_create_notifications_table`).
  `User` already used `Notifiable`. Listed as not content in `BilingualContentTest` (the panel is English only).
- **`App\Notifications\NewBookingCreatedNotification`** (`database` only): `type` `new_booking`,
  `booking_reference`, `cruise_name`, `customer_name` (primary guest, else account name, else contact email),
  `grand_total`, `currency`, `url` (`admin.bookings.show`), `message`. Sent at the end of `BookingService::confirm()`
  (after the transaction and the emails), so website and chat bookings both send it.
  **Who gets it:** everyone with gate `assign-bookings`: admins, supervisors and the super admin. Not sellers,
  customers or agents. A booking of the super admin's test accounts goes to the super admin only (`TestAccounts`).
- **`App\Notifications\BookingAssignedNotification`** (`database` only): `type` `booking_assigned`,
  `booking_reference`, `cruise_name`, `assigned_by`, `url`, `message`. Sent by `Admin\BookingController::assignSeller()`
  when `seller_id` really changed to someone; not when unassigned, not when you take a booking yourself, not for a test
  account's booking.
- **`App\Services\StaffNotifier`** holds both rules and wraps them in `try/catch` + `report()` (like the emails, D5):
  a notification failure never stops a booking or an assignment. Neither notification is queued:
  `QUEUE_CONNECTION=database` with no worker would leave them unsent.
- **`Admin\NotificationController`** (`routes/admin.php`, every staff member, sellers too):
  `GET /admin/notifications` → `{ unread_count, items }` (latest 15); `POST /admin/notifications/{id}/read`;
  `POST /admin/notifications/read-all`. Everything goes through `$request->user('admin')->notifications()`, so
  someone else's id is a 404.
- **Bell in `layouts/admin.blade.php`**: red badge (count rendered by the server, then kept up to date), dropdown with
  "Mark all as read". **`public/assets/js/admin-notifications.js`** (loaded with `@asset`) polls every 15 s, pauses
  while the tab is hidden and stops on 401/419. Clicking an item marks it read and opens the booking. A new unread
  notification shows a toast in the bottom corner with "View booking". What was already shown is remembered in
  `localStorage` per user, so changing page doesn't toast the same thing again, and the first visit doesn't toast the
  backlog.
- **Note:** an open, visible admin tab now calls the server every 15 s, which keeps its session alive.
- **History page** `GET /admin/notifications/all` (`admin.notifications.history`, "View all notifications" at the
  bottom of the bell): every notification of mine, 25 a page, tabs All / Unread / New bookings / Assigned to me with
  counts, and a "Mark all as read" form (`read-all` answers JSON to the bell, a redirect back to the page).
- **Clean-up**: command `notifications:prune` (`routes/console.php`, daily at 03:15) deletes **read** notifications
  older than `cruise.notifications_keep_days` (`CRUISE_NOTIFICATIONS_KEEP_DAYS`, default 90; 0 = keep everything).
  Unread ones are never deleted.
- **Tests**: `StaffNotificationsTest` (11). Checked in the browser: badge, toast, dropdown, mark all as read, history
  page, no console errors.

**Deploy:** upload the migration, `app/Notifications/NewBookingCreatedNotification.php`,
`app/Notifications/BookingAssignedNotification.php`, `app/Services/StaffNotifier.php`,
`app/Services/BookingService.php`, `app/Http/Controllers/Admin/NotificationController.php`,
`app/Http/Controllers/Admin/BookingController.php`, `routes/admin.php`, `resources/views/layouts/admin.blade.php`,
`public/assets/js/admin-notifications.js`, `resources/views/admin/notifications/index.blade.php`, `routes/console.php`,
`config/cruise.php`, then `php artisan migrate`, `config:clear`, `route:clear` (or `route:cache`), `view:clear`.

### Step 41: Onboard package cards link to AROYA instead of showing the address (2026-11-30)

On `/pre-boarding-guide` → "Onboard packages", staff had pasted the AROYA package pages into the cards' **text**
(live data: the bare `https://…` in `text`, and "يمكنك معرفة جميع الباقات من خلال نسخ الرابط:" + the address in
`text_ar`), so the raw URL showed on the page and could not be clicked.

- **`config/pages.php` → guide → packages**: `'item_links' => true` (the existing card Link field, D13 link rule:
  `/`, `#`, `http(s)://`, `mailto:`, `tel:`; `javascript:` and `//host` are rejected), so Admin → Cruise pages →
  Onboard packages shows "Link (optional)" on every card and on new cards (`edit.blade.php` / `new-item.blade.php`
  already read `item_links`). Default `url` for AROYA Net (internet-packages), Beverage (drinks-packages) and
  Restaurant (dining-packages); Entertainment has none.
- **`pages/pre-boarding-guide.blade.php`**: a package card with a link is one `<a>` (`target="_blank"
  rel="noopener noreferrer"` for `http(s)://` links) with "Explore packages / استكشف الباقات" + the external icon and an
  sr-only "(opens in a new tab)". Cards without a link stay as before. New keys `pages.guide.explore_packages` and
  `pages.guide.new_tab` (en + ar).
- **Migration `2026_11_30_000001_move_guide_package_links_to_url`** (data only, keeps staff edits): for each package
  card, a `http(s)` address found in `text` / `text_ar` moves to `url` when `url` is empty or already that address, and
  is removed from both texts; what is left stays, unless it is empty or only a lead-in to the link (ends with ":"). A
  card with no link and no text gets the AROYA page for its default English title. Links already set are never
  replaced. `down()` does nothing.
- **Tests**: `PreBoardingGuideTest` +2 (links in a new tab in en/ar, each address only in the `href`; the migration on
  the live data shape, an existing link left alone, `javascript:` rejected on the packages form).

**Deploy:** upload `config/pages.php`, `resources/views/pages/pre-boarding-guide.blade.php`, `lang/en/pages.php`,
`lang/ar/pages.php`, the migration, then `php artisan migrate`, `config:clear`, `view:clear`.

### Step 42: Summary card ("Your sailing / رحلتك") without the hidden inner scroll (2026-12-04)

Agents saw the cabin price, the port taxes and the net total, but the commission and discounts sat in an inner scroll
of the sidebar card (`.sum-body`, `max-height` + `overflow-y: auto`), so the total looked wrong.

- **`public/assets/css/theme.css`**: `.summary-card` lost its `max-height` and `.sum-body` its scroll; the card is one
  block. New `.sum-fold` (smooth accordion: `grid-template-rows` 0fr → 1fr + fade, off with `prefers-reduced-motion`).
- **`SC.ui.priceSummary` (`core.js`)**, shared by the cruise page and the booking page: cabin lines, port & departure
  taxes, "Subtotal before discounts" (bold), then **each discount as its own green `−amount` row** (agent commission
  first, then the offers, then the promo code), with an `i` whose tooltip says how it was worked out. The green
  explanation cards (`SC.ui.offersBox`, unchanged: how, "Applied", until when, offers still waiting for the travellers)
  are folded under "Show commission & discount details ▾ / عرض تفاصيل العمولة والخصومات" ("…discount details" for
  non-agents), which turns into "Hide details ▴ / إخفاء التفاصيل". Open / closed is kept in `SC.ui.discountsOpen`, so
  it survives the re-render after a guest, cabin or currency change; the click handler opens every copy on the page
  (sidebar and the booking page's mobile summary).
- **`SC.ui.netTotal(total, { saving, agent })`**: a green badge right above the net total, "Total savings / إجمالي
  التوفير" ("Total savings & commission / إجمالي التوفير والعمولة" for agents) = `SC.quoteSaving(q)` (public subtotal −
  net total); none when nothing is taken off. Callers: `pages/details.js` (one and several cabins), `pages/booking.js`.
- **Sticky sidebar taller than the screen** (`stickSummary` in `core.js`, a `ResizeObserver` on the card's `<aside>`):
  its `top` becomes `screen height − card height − 16px`, so it scrolls with the page until the net total and the
  button show, then sticks; a shorter card keeps its normal sticky top.
- **`pages/booking.js`**: the summary HTML is built once per copy (sidebar, mobile) so each panel has its own id.
- New keys `ui.details.discount_details_show`, `discount_details_show_agent`, `discount_details_hide`,
  `savings_badge`, `savings_badge_agent` (en + ar).

Checked in the browser as the demo agent (8%), ar + en: commission line −10,820 / badge 10,820 / net 129,817 on
subtotal 140,636; the details open and close smoothly, stay open after adding a guest (lines, taxes × 3, commission,
badge and total follow); the booking page sidebar opens its own panel; no console errors. The local DB has no offers,
so the offer rows (e.g. the Safer exclusive discount) were not seen live; they go through the same row code.
**Deploy:** `public/assets/js/core.js`, `public/assets/js/pages/details.js`, `public/assets/js/pages/booking.js`,
`public/assets/css/theme.css`, `lang/en/ui.php`, `lang/ar/ui.php`, then `php artisan config:clear` (keys reach the JS
through `trans('ui')`).

### Step 42b: The summary card scrolls again, with a fade, a "Scroll down" pill and the discounts total (2026-12-04)

Without the inner scroll (step 42) a long summary pushed the net total and "Continue to guest details" below the
screen of the sticky sidebar. The inner scroll is back, with cues so the commission is not missed:

- **`theme.css`**: `.summary-card` is again at most `100vh − --sum-offset` (default 200px) and `.sum-body` scrolls, now
  with a **visible thin scrollbar** (#8FB6D9 on #EEF4F9, ocean on hover; `scrollbar-width` + `::-webkit-scrollbar`).
  `.sum-body::after` is a sticky white **fade** at its foot, hidden by `.is-end`. New `.sum-cue` pill (green, gentle
  2px nudge, still with `prefers-reduced-motion`).
- **`SC.ui.netTotal`** (outside the scroll, right above the net total): the green line **"Total commission & discounts
  −X / إجمالي العمولة والخصومات"** ("Total discounts / إجمالي الخصومات" for non-agents; was the "savings" badge of step 42),
  and the pill **"Scroll down to view commission & discounts ↓ / مرّر لأسفل لرؤية عمولتك والخصومات ↓"** (`hidden`
  until needed). Both only when something is taken off. New keys `ui.details.scroll_cue`, `scroll_cue_agent`.
- **`wireSummary` (`core.js`)** replaces step 42's `stickSummary`; a `MutationObserver` re-wires the card after each
  render. `.is-end` when `scrollTop + clientHeight >= scrollHeight` (or nothing to scroll). The pill shows while the
  first discount line (or the details link) is below the visible part and the user has not scrolled; a click scrolls
  smoothly to the end. A `ResizeObserver` re-checks when the details open or the card changes size. The scroll
  position is kept across re-renders (guest / cabin / currency change).
- The discount lines and the folded explanation cards of step 42 stay as they are.

Checked in the browser as the demo agent, 1366×700, ar + en: the card bottom stays at 640px with the button visible;
the pill shows with the fade, a click scrolls to the commission line (fade and pill gone); the green total shows
−10,820 over 129,817; a visitor (no discounts) gets neither; on the booking page, where everything fits, no pill.
**Deploy:** `public/assets/js/core.js`, `public/assets/js/pages/booking.js` (comment), `public/assets/css/theme.css`,
`lang/en/ui.php`, `lang/ar/ui.php`, then `php artisan config:clear`.

### Step 42c: Clearer scroll hint; the cruise page keeps its choices after a refresh or a language switch (2026-12-04)

**Lost choices.** The cruise page (`pages/details.js`) only saved the cabins and guests to the booking session on
"Continue to guest details". A refresh, or the language switch (a cookie + `location.reload()`), rebuilt the page
from scratch, so the summary card went back to "Choose a cabin". Now `saveDraft()` (called from `renderSummary`,
which ends every change of cabin, guests, cabins or date) keeps `{ cruiseId, sailingId, active, rooms }` in the tab's
session (`sessionStorage` `sc_details_draft`). On load it wins over the booking saved by "Continue" for the same
cruise. Cabins are kept only for the same sailing (the date is already in the URL, `?sailing=`), and only if that
cabin type still exists and is not sold out. `pages/booking.js` removes the draft once a booking is confirmed.

**Scroll hint** (`theme.css`, `wireSummary` in `core.js`):
- The "Scroll down to view commission & discounts" pill is now solid green with white text, a white ring, a shadow
  and a bouncing chevron (the "↓" left the texts). `wireSummary` moves it from the foot into the bottom edge of the
  scrolling part (`.sum-cue-wrap`: a 0-high sticky row, `align-items: flex-start`, so it adds no scroll length).
- The scrollbar is wider (8px) and darker (#5E93C4 on #E4EEF7), and the fade is taller (64px).
- Once per page, the first time discounts are hidden below, the part "peeks" (scrolls 48px down and back) so it is
  seen to move. Skipped with `prefers-reduced-motion`.

Checked in the browser (agent, 1366×700): balcony + 3 adults survive a refresh and the switch to English (same
cabin, guests, net total EGP 249,007); the pill shows inside the scrolling part and a click scrolls to the end.
**Deploy:** `public/assets/js/core.js`, `public/assets/js/pages/details.js`, `public/assets/js/pages/booking.js`,
`public/assets/css/theme.css`, `lang/en/ui.php`, `lang/ar/ui.php`, then `php artisan config:clear`.

### Step 43: Cancellation & modification policy in the guest's booking email (2026-12-04)

The email the guest gets when a booking is made (`App\Mail\BookingConfirmed`, `mail/booking-confirmed.blade.php`;
the only customer email sent on booking. `BookingCancelled` is the unpaid-hold expiry, `NewBookingForTeam` is for
staff) now ends, right before the footer, with **"Cancellation & Modification Policy / سياسة الإلغاء والتعديل"**, in
the language of the booking (`bookings.locale`; RTL/LTR from the mail layout).

- **One source, no copied text**: `App\Support\Terms::emailPolicy($ar)` reads `config/cruise_terms.php`, the same
  config as the /terms page, the booking pop-up and the assistant:
  - the cancellation table (`cancellation` / `_ar`), with the /terms headers `ui.terms.when` / `ui.terms.penalty`
  - the notes picked by `email.notes` (now `[0, 1]`: penalties per guest; cancel by email)
  - the change rules: the nested list of section `email.changes_section` (now `5`, "Cabins & changes to your booking":
    fees for a name change, adding / removing a guest, upgrade, no downgrade)
  - a link to the full policy, `route('terms.index', ['lang' => …]).'#cancellation'`, also printed as text for mail
    apps that strip links
  If a section is added or moved in the terms, update `email.changes_section`.
- **`mail/partials/cancellation-policy.blade.php`**: inline-CSS tables in the email's colours (#124A80 heading,
  #E3EAF1 borders, #F5F8FB header row). New keys `emails.policy_title`, `policy_changes`, `policy_link` (en + ar).
- **`App\Http\Middleware\SetLocale`**: a `?lang=en|ar` link opens the page in that language and keeps it in the
  `sc_lang` cookie (as the header button does), so the email's link opens /terms in the email's language. An unknown
  value is ignored.
- **Tests**: `BookingEmailsTest::test_guest_email_ends_with_the_cancellation_policy` (en + ar: after the last line,
  before the footer; every table row, the picked notes and each change rule word for word from the config; the link;
  not in the team email). `TermsTest::test_a_link_with_lang_opens_the_page_in_that_language_and_keeps_it`. Full suite:
  447 passed. Rendered in a browser in both languages.

**Deploy:** `app/Support/Terms.php`, `app/Http/Middleware/SetLocale.php`, `config/cruise_terms.php`,
`resources/views/mail/booking-confirmed.blade.php`, `resources/views/mail/partials/cancellation-policy.blade.php`,
`lang/en/emails.php`, `lang/ar/emails.php`, then `php artisan config:clear` and `view:clear`.

### Step 44: Admin → Reports → Agents (2026-12-04)

A new report in the same frame as the others (`app/Reports`, `Admin\ReportController`, `admin.reports.show`):
`App\Reports\AgentsReport` (key `agents`, `/admin/reports/agents`), view `admin/reports/agents.blade.php`, its own
filter fields `admin/reports/partials/agents-filters.blade.php`. **Admins only** (gate `manage-users`, like Admin →
Agents: it lists the agents' emails and phones).

- **Who**: every current agent (`users.role = agent`, without the super admin's test accounts). Agents have no
  active / inactive account state, so there is no account-status filter or badge; the agent type (Standard, Gold…)
  shows as a tag instead.
- **Period**: bookings counted by `confirmed_at` (the date they were made), like the other reports. **All time by
  default**: a new `ReportFilters::ALL_TIME` preset ("All time", from the first booking), offered by this report only
  (`Report::presets()`). No comparison period (`Report::compares()` false: no "Compare with", no "compared with").
- **Cards** (every agent, whatever the activity and search): total agents; with bookings in the period (and the %);
  without; agent bookings (confirmed · cancelled); net sales (`grand_total`, what the agent pays, after commission);
  commission (`agent_discount_total`). Sales and commission leave cancelled bookings out, as Admin → Agents does.
- **Filters**: activity (all / with bookings / no bookings) and a search on name, agency, email and phone (a phone
  also matches with other spaces or dashes), on top of the period.
- **Table**, 25 a page, most net sales first: agent (link to their statement, `admin.agents.show`) + agency + type;
  email and phone; activity tag; bookings with confirmed / cancelled; net sales; commission; last booking and the date
  they joined; a totals row for every matching agent (not only the page). Pages keep every filter.
- **Excel** (`/admin/reports/agents/export`, same filters): Summary (period, filters, key figures) and Agents (every
  matching agent, no pages, a column each: agent, agency, type, email, phone, activity, bookings, confirmed,
  cancelled, net sales, commission, last booking, joined) with a totals row. File `agents-all-time_{date}.xlsx`, or
  `agents-{from}_{to}.xlsx` for a period.
- **Shared report code**: `Report::presets()`, `compares()`, `filterView()` (extra fields in the filter form) and
  `extraQuery()` (kept by the period links, export and pages); `ReportFilters::periodLabel()` ("All time" or the dates),
  `fromRequest(..., $compares)`, and `query()` leaves `compare` out for a report without comparison. Other reports
  are unchanged.
- **Sidebar** (`App\Admin\Menu`): "Reports" is now a group: "All reports", then every report the user may open
  (the Agents report for admins).
- **Words**: `lang/en/admin_reports.php` and `lang/ar/admin_reports.php` (same keys; the panel shows in English, as
  `SetLocale` keeps /admin in English). The view uses logical sides (`text-start` / `text-end`) for RTL.
- **Tests**: `AgentsReportTest` (7: cards, table and totals for a period; all time by default; activity and search
  filter the table but not the cards; pages keep the filters; Excel with every matching agent, the search and a
  totals row; admins only and in the sidebar; en / ar keys). Full suite: 454 passed.

**Deploy:** `app/Reports/AgentsReport.php`, `app/Reports/Report.php`, `app/Reports/ReportFilters.php`,
`app/Http/Controllers/Admin/ReportController.php`, `app/Admin/Menu.php`, `resources/views/admin/reports/agents.blade.php`,
`resources/views/admin/reports/partials/agents-filters.blade.php`, `resources/views/admin/reports/partials/filters.blade.php`,
`resources/views/admin/reports/show.blade.php`, `lang/en/admin_reports.php`, `lang/ar/admin_reports.php`, then
`php artisan view:clear` (and `config:clear` if config is cached).

### Step 45: "Children under 12 free" only when the booking has children (2026-12-05)

Bug: on the cruise page, 3 adults and no child showed the offer **"الأطفال أصغر من 12 عام مجانًا"** in the trip
summary ("رحلتك" / "Your sailing"), in the green discounts box next to "إجمالي التوفير" / "إجمالي الخصومات". On the
live site that offer is an **age offer, 2–11, "3rd guest and later only"** (step 38), on balcony / junior / suite.
The box listed an age offer as *waiting for the travellers* whenever a cabin had enough paying guests (3 adults = 3),
without asking whether any of them is a child. And if an adult's date of birth was typed as a child's, the browser
summary really took the discount off (the server already refused such a date for an adult band).

**Rule now — a children's offer** = an age offer whose ages are all under the adult age (`max_age` below
`ageBands.adult.minYears`, 18), e.g. 2–11:

- **Summary (`SC.ui.offersBox`, `core.js`)**: listed as waiting only for a cabin of its cabin types that has at least
  one child (`guests.child > 0`) and, with "3rd guest and later", at least that many paying guests (children come
  after the adults, so the last child is at that place). 3 adults, 2 adults, 2 adults + infant → hidden; 2 adults +
  1 child, 1 adult + 2 children → shown; 1 adult + 1 child → hidden (the child is the 2nd guest). Several cabins:
  shown only if one eligible cabin has a child. The page re-renders the summary on every counter click, so it
  appears / disappears at once. Waiting offers never counted in the savings; the applied ones and the total are
  unchanged.
- **Pricing (`SC.selectOffers` and `PricingService::selectOffers()`)**: a children's offer never applies to a guest
  booked as an adult, whatever date of birth is sent. New `SC.childOffer(o)`, `Offer::isForChildren($adultMinYears)`,
  `PricingService::adultMinYears()` (adult age band, 18 by default). Other age offers (e.g. seniors 60+) unchanged.
- No new words: the box uses the existing keys in `lang/{en,ar}/ui.php`, so Arabic and English behave the same.
- **Tests**: `OffersTest::test_a_childrens_offer_never_applies_without_children` (3 adults → nothing off, offer not
  counted; an adult with a child's date of birth → nothing; 2 adults + 1 child → 1680 → 100). Full suite: 455 passed.
  The summary was also run headless on the live offers (sailing 08-DEC-2026-4N, balcony): the cases above, before and
  after the fix.

**Deploy:** `public/assets/js/core.js`, `app/Models/Offer.php`, `app/Services/PricingService.php` (no migration;
`@asset` versions `core.js` by its file time, so browsers load the new one).

### Step 46: Payments never go past the total; admin discount on a booking (2026-12-05)

The project has no separate `invoices` table: **the booking is the invoice** (`grand_total`, `amount_paid`,
`payment_status`, its `payments`). Both changes are on Admin → Bookings → a booking.

**Totals (one place: `App\Services\BookingPayments`):**

    total before discount = the price at booking (after offers and promo code) = grand_total + admin_discount_amount
    net total             = total before discount − admin discount             = grand_total
    received              = payments − refunds                                 = amount_paid
    still due             = net total − received                               = Booking::amountDue()

`grand_total` stays the net total, as it already was after offers and promo codes. Everything that reads it follows
the discount without changes: still due, the receivables report, the dashboard's "outstanding", the guest voucher,
"My bookings" and the reports' net revenue.

**1. Overpayment protection**
- `BookingPayments::record()` (used by `BookingController::storePayment()`): in `DB::transaction()` the booking row is
  read again with `lockForUpdate()`, and the amount is checked on that locked row. A **payment** must be > 0 and
  ≤ still due, and is refused once the booking is paid in full. A **refund** must be ≤ what was received (before,
  any amount was accepted: a test was paying $315 over the total). Two staff members recording at the same moment:
  the second waits for the lock, then sees the first payment and is refused if it would go over. The payment, its
  receipts and `syncPaymentTotals()` (unpaid / partial / paid / refunded, `paid_at`) are saved in the same
  transaction. If a payment is refused, its uploaded receipt files are deleted. Amounts compare to the cent.
- **Page**: the amount field has `max` = still due (= received when "Refund sent" is chosen; switched by a small
  script) and a line "At most $X (still due)". When paid in full: a green **"Paid in full"** badge, the form becomes
  "Record a refund" (no "Payment received" option) with a note. The payment-status badge everywhere (list, booking
  page, Excel) now reads "Paid in full" (`Format::badge`).
- The status values stay `unpaid` / `partial` / `paid` / `refunded` (the brief's `partially_paid` is the existing
  `partial`, so saved bookings and filters keep working).

**2. Admin discount**
- **Migration** `2026_12_05_000001_add_admin_discount_to_bookings` (on `bookings`): `admin_discount_type`
  (`fixed` / `percentage`, enum `AdminDiscountType`), `admin_discount_value` (what was typed: 30 or 5),
  `admin_discount_amount` (USD taken off, default 0), `admin_discount_reason` (≤ 500), `admin_discounted_by`
  (users, null on delete), `admin_discounted_at`.
- **Rules** (`BookingPayments::applyDiscount()`, on the locked row): a percentage is of the **total before discount**
  (changing 5% to 10% gives 10% of the original, never a discount on the discount), rounded to the cent. A fixed
  amount is taken as typed. Refused if: ≤ 0; percentage > 100; it takes the whole total or more (cancel the booking
  instead); the net total would fall **below what was already received** (the message gives the largest discount
  allowed, or says to refund the difference first); the booking is cancelled; no reason is given. Then `grand_total`
  = net, `syncPaymentTotals()` runs again ($2,000 with $1,970 received + $30 off → paid, nothing due), and a line
  goes into the team notes (the history of every change). "Remove discount" puts the total back.
- **Who**: admins and the super admin (new gate `discount-bookings`, also on the routes
  `PUT/DELETE admin/bookings/{ref}/discount`). Supervisors and sellers don't see the button.
- **Page**: in the Payment card, "Total before discount", "Admin discount (5%)", "Net total", received, still due.
  Below them, a green box with the amount (e.g. "5% of $2,000.00 = $100.00"), the reason and "by <name>, <date>"
  (the hidden super admin shows as "an administrator"). The button "Add admin discount" / "Edit admin discount"
  opens a native `<dialog>` with the type (fixed / %), value and reason, plus a **live preview**: discount, new net
  total, received, still due or "Paid in full". The preview shows the same refusals as the server and disables Save.
  After a refused save the dialog opens again with the message. "Price at booking" shows the discount line before
  the net total.
- **Guest side**: "My bookings" (`ScDataPresenter::booking()['adminDiscount']`, `pages/dashboard.js`) and the booking
  email (`BookingEmailData`) show a "Special discount / خصم خاص" line. The guest never sees the reason. The voucher
  shows the net total.
- **Sales summary report**: the revenue bridge has a new "Admin discounts" line (screen + Excel), so it still adds up
  to net revenue.

**Words**: `lang/en/admin_payments.php` and `lang/ar/admin_payments.php` (same keys, checked by a test), plus
`site.account.admin_discount` and `emails.admin_discount` in both languages. The panel itself stays English
(`SetLocale`); the views use logical sides (`ms-/me-`, `text-start/end`).

**Tests**: `BookingPaymentsTest` (7):
- payments capped and none once paid in full, and the page shows that;
- refunds capped;
- the check runs again on the locked row (a second staff member with the old figures is refused);
- $30 settles $1,970 of $2,000, shown with its reason and author;
- percentages on the total before discount, changed and removed;
- never below what was received, plus every refusal;
- admins only, and never on a cancelled booking;
- en / ar keys.

`AdminPanelTest` and `PaymentReceiptTest` now pay the exact remainder and refund only after a payment.
`AdminBookingTabsTest` now expects the "Paid in full" badge. Full suite: 462 passed. The preview script was also run
headless.

**Deploy:** the migration, `app/Services/BookingPayments.php`, `app/Enums/AdminDiscountType.php`,
`app/Models/Booking.php`, `app/Http/Controllers/Admin/BookingController.php`, `routes/admin.php`,
`app/Providers/AppServiceProvider.php`, `app/Support/Format.php`, `app/Support/ScDataPresenter.php`,
`app/Mail/BookingEmailData.php`, `app/Reports/SalesSummaryReport.php`, `resources/views/admin/bookings/show.blade.php`,
`resources/views/admin/reports/sales-summary.blade.php`, `public/assets/js/pages/dashboard.js`,
`lang/{en,ar}/admin_payments.php`, `lang/{en,ar}/site.php`, `lang/{en,ar}/emails.php`, then `php artisan migrate`,
`config:clear`, `view:clear`, `route:clear`.

### Step 47: Voucher PDF without blank pages, named after the booking (2026-12-05)

The guest voucher (`/booking/{reference}/confirmation`) came out as 6 pages when printed or saved as PDF: every other
page was empty except for the bottom of the footer banner (the "35 Abour Buildings…" line), the browser's date / URL
were printed, and the file was always called "قسيمة الحجز Safer Cruise.pdf" (the page title).

**Cause:** step 36 printed fixed A4 sheets of exactly 210 × 296 mm with `@page { margin: 0 }`. As soon as the print
dialog used its own margins (a remembered "Margins" choice, headers and footers on), Letter paper or a scale below
100 %, the printable area was smaller than a sheet, so each sheet ran over by 1–3 cm and its footer banner landed alone
on the next page.

- **"Download voucher" makes a real PDF file** (no print dialog): the sheets are still built from `#voucher` (header
  banner, content in pieces that never split, footer banner at the very bottom), but off screen and only while the
  file is made. Each sheet becomes a picture with **html-to-image 1.11.11** (the browser draws it itself through SVG
  `foreignObject`, with the site's fonts embedded), one sheet per A4 page with **jsPDF 2.5.1**, both loaded from
  cdnjs only on the first click. So the file always has exactly as many pages as sheets (2 for the seeded bookings,
  3 for long itineraries / many guests), no browser date / URL, whatever the guest's print settings. The button shows
  "Preparing the file…" meanwhile. If the libraries cannot load, it falls back to the print dialog.
  Tried and dropped: html2canvas 1.4.1 (it draws text with letter-spacing letter by letter, which broke the Arabic
  cruise name apart, drew all text a few px low and left out the badge icons).
- **File name:** `Booking::voucherFileName()`: `{reference} - {primary guest} - {departure d-m-Y}`, e.g.
  `SC2701-WYK6E - Mona Salama - 19-01-2027.pdf`. Characters that Windows / macOS refuse in file names
  (`\ / : * ? " < > |`, control characters) are dropped; Arabic names are kept. The download uses it, and so does
  printing: the page title is switched to it on `beforeprint` and back on `afterprint`, so Chrome's "Save as PDF"
  suggests the same name (the Print button and Ctrl+P alike).
- **New "Print" button** next to "Download voucher" (strings `site.confirmation.print`, `site.confirmation.preparing`
  in en / ar).
- **Printing (`public/assets/css/theme.css`, "Print"):** prints `#voucher` as one flowing block that the browser
  paginates itself, so it fits any paper, margins and scale, and no page holds only a footer. The banners are the
  print frame's `thead` / `tfoot`, repeated at the top and bottom of every page (on the last page the footer follows
  the content). `@page { size: A4; margin: 0 }` stays: a non-zero page margin (e.g. 10 mm 12 mm) is exactly where
  Chrome prints its date / URL / page number when "Headers and footers" is ticked; the content keeps 12 mm at the
  sides inside the page. Nothing splits across pages (blue bar, trip details, fare lists, a traveller row, an
  itinerary day, a section title with what follows), and no page break is forced. Everything outside `<main>` (site
  header / footer, agent bar, status message, assistant) is hidden.
- Removed: the print-only sheet rules (`html.voucher-sheets`, `.voucher-measure`); sheets are no longer printed.
- **Checked headless (Chromium), English and Arabic, bookings with 2 and 4 guests and 6 / 8 itinerary days:** the
  downloaded PDF has 2 full pages, the right file name, Arabic text, badges and icons as on screen, nothing left on
  the page afterwards and no horizontal scroll; printing gives 2 pages on A4 and also on Letter with 10 mm margins
  and the browser's header / footer on, banners on every page, no blank page, nothing over the footer.
- **Tests:** `BookingCurrencyTest::test_the_voucher_pdf_is_named_after_the_reference_guest_and_departure_day` (the
  name, that the page passes it on, and the cleaning of refused characters with an Arabic name). Full suite: 463
  passed.

**Deploy:** `app/Models/Booking.php`, `resources/views/booking/confirmation.blade.php`, `public/assets/css/theme.css`,
`lang/en/site.php`, `lang/ar/site.php`; then `php artisan view:clear`. No migration. Needs cdnjs.cloudflare.com (as
the phone widget and charts already do).

### Step 48: Flash promo codes & time-limited offers ("happy hours") with a pop-up (2026-12-08)

Promo codes (Admin → Pricing & offers → **Promo codes & flash offers**) can now run as flash offers: for a set period
or every week at set hours, for everyone / customers only / agents only, and announced by a pop-up with a live
countdown and a "Claim" button. Built on the existing `promo_codes` table and promo flow (no second system): existing
codes keep working exactly as before (one period with no dates = always, everyone, stacking, no pop-up).

**Admin (`app/Admin/Resources/PromoCodeResource.php`)**, each choice shows only its own fields:
- **Code & discount:** code (empty = generated, e.g. `FLASH7KQ2MX`), percent or fixed amount, **currency of a fixed
  amount (USD or EGP)**, minimum booking amount (cruise fare after offers, before port taxes, in that currency; empty /
  0 = none), label, maximum uses in all and **per guest** (per account, or per contact email for guests not signed
  in; cancelled bookings not counted), **"Can be used with the automatic offers"** (off: refused on a booking that
  gets an offer, same message as offers that refuse codes).
- **Who:** everyone (B2C & B2B) · customers and guests only (B2C) · travel agents only (B2B).
- **When (Africa/Cairo):** one period (`starts_at` → `ends_at`, date + time typed in Cairo time, saved in the app's
  timezone — new `Field::datetime($name, $label, $timezone)` and `Field::time()`), or **every week** on chosen days
  from `daily_start_time` to `daily_end_time` (an end before the start runs past midnight, e.g. 22:00–02:00),
  optionally between `valid_from` and `valid_until`.
- **Pop-up:** on/off and its copy in English and Arabic (top line, discount headline, short description, terms note).
  Empty lines get standard text ("Wait! Here is an amazing offer", "EGP 150 OFF" / "خصم 150 جنيه مصري",
  "no minimum spend" or the minimum).
- The list shows the discount ("EGP 150", "10%"), the schedule ("Weekly Mon 18:00–20:00") and the status
  ("Live now (until Mon 20:00)", "Next: Mon 15 Dec 18:00", "Ended", "Used up", "Off").
- Arabic twin fields now follow their English field's `showWhen` (`Field::arabicTwin()`).

**Model (`app/Models/PromoCode.php`):** `windowAt()` (the current window in Cairo time, or null), `endsAtNow()`,
`nextStart()`, `hasEnded()`, `isFor($agent)`, `usesBy($user, $email)`, `refusal($user, $email)` (why a visitor can't
use it now: `promo_unknown`, `promo_expired`, `promo_used_up`, `promo_used_by_you`), `valueUsd()` / `minimumUsd()`
(EGP turned into USD at today's rate, `CurrencyService::rate('EGP')`: bookings stay in USD), `toScript()` (what the
page scripts need) and `snapshot()` (kept on the booking). Migration
`2026_12_08_000001_add_flash_offers_to_promo_codes_table` (new enum `App\Enums\PromoSchedule`; audience reuses
`OfferAudience`).

**Website:**
- `App\Services\FlashOfferService` (scoped per request) finds the code to announce now: active, pop-up on, inside its
  window, for this visitor, uses left (several: the one ending first). `layouts.app` gets it through the view composer
  (`rescue()`d, so a missing migration never breaks a page) and includes `partials/flash-offer.blade.php` +
  `assets/js/flash-offer.js` only when there is one.
- Pop-up in the site's style (ocean gradient, sun accent, wave edge; a bottom sheet on mobile; RTL / LTR): headline,
  **countdown HH : MM : SS** (days from 24 h; red in the last 10 minutes) to the end of the window on the **server's
  clock** (the page keeps the difference with the browser's), the code in a dashed coupon, **Claim** / **Leave** / ×.
- Opens by itself once per tab session and per window (`sessionStorage`), never over another pop-up and not after
  the code was claimed; then a **floating gift button** (bottom start corner, clear of the assistant and WhatsApp
  buttons) with a mini countdown reopens it. At zero both disappear and the claimed copy is dropped.
- **Claim** → `POST /flash-offer/claim` (`BookingController::claimFlash`, route `flash.claim`) keeps the code in the
  session (`SC_DATA.flashPromo` on the booking pages) and the browser (`SC.flashClaim`, localStorage), copies it to
  the clipboard and toasts "Offer activated! The discount will be applied automatically when you book."
- The cruise page's **"Your trip"** summary shows the claimed code's discount right away (`details.js`); the booking
  page **applies it on its own** when no other code is in, after the server confirms it (`booking.js`
  `applyFlash`). The code can still be typed by hand in the discount code box. The review step shows "Flash offer:
  book before HH:MM…", and the code is dropped (toast) when its window ends while the page is open.
- `SC.quoteRooms` / `SC.quote` (core.js) mirror the new rules: `stackable`, `minAmount` (`promoBelowMinimum`).

**Server checks:** `POST /booking/promo` now checks window, audience and uses, and says why a code is refused
(`reason`). `ConfirmBookingRequest::checkPromo()` checks window, audience, uses in all and per guest, stacking and the
minimum. `BookingService::confirm()` reads the code again **locked** inside the transaction and checks it once more
(a flash window may end, or the last use go, while the guest confirms). When the code is refused at that point,
booking.js removes it, redraws the price without it and says "…The price has been updated: check the new total,
then confirm again." `PricingService::quoteBooking()` returns `promoBelowMinimum`; fixed EGP codes are priced in USD.

**Records:** `price_snapshot.promo` keeps code, type, value, **currency, valueUsd, flash**; `promo_code_id` and
`discount_total` as before. Admin → Booking shows a "Flash offer" badge on the discount line, and for an EGP code what
it was worth at booking (e.g. "EGP 150 = $3 at booking"). Voucher and emails show "Discount (CODE)" as before.

**Strings:** `site.flash.*`, `site.booking.errors.promo_expired / promo_used_up / promo_used_by_you / promo_minimum`,
`site.booking.price_updated` in `lang/{en,ar}/site.php`.

**Tests:** `tests/Feature/FlashPromoCodesTest.php` (9): weekly windows in Cairo time (edges, past midnight,
valid_until); admin form saving Cairo times and generating a code; pop-up only in the window and for its audience;
claim → session → `SC_DATA.flashPromo`; booking with an EGP code ($10 at 50); refused after the window; audience,
minimum and limit per guest; non-stackable with an offer; existing codes unchanged. Full suite: 472 passed. Also
checked headless (Chromium) on a throwaway SQLite copy: pop-up in Arabic on desktop and mobile, countdown ticking,
claim + toast + gift button, discount in the cruise page summary and auto-applied on the booking page, no console
errors.

**Deploy:** the migration, `app/Enums/PromoSchedule.php`, `app/Models/PromoCode.php`,
`app/Services/FlashOfferService.php`, `app/Services/PricingService.php`, `app/Services/BookingService.php`,
`app/Http/Controllers/BookingController.php`, `app/Http/Requests/ConfirmBookingRequest.php`,
`app/Admin/Field.php`, `app/Admin/Resources/PromoCodeResource.php`, `app/Providers/AppServiceProvider.php`,
`app/Support/ScDataPresenter.php`, `routes/web.php`, `resources/views/partials/flash-offer.blade.php`,
`resources/views/layouts/app.blade.php`, `resources/views/admin/bookings/show.blade.php`,
`public/assets/js/flash-offer.js`, `public/assets/js/core.js`, `public/assets/js/pages/booking.js`,
`public/assets/js/pages/details.js`, `public/assets/css/theme.css`, `lang/{en,ar}/site.php`; then
`php artisan migrate`, `config:clear`, `view:clear`, `route:clear`.

### Step 49: Mobile & iOS Safari fixes: photos, green discounts, Arabic date of birth, floating buttons (2026-12-08)

UI fixes for phones (375–430px), iOS Safari first, Arabic (RTL) and English (LTR).

**1. Cruise page photos on iOS (`public/assets/js/pages/details.js`, `pages/cruise-show.blade.php`, `core.js`).**
Nothing hid the photos from visitors or customers (B2C): the gallery and cabin photos come from the same `SC_DATA`
for everyone. The blank band came from the layout: the phone gallery strip's slides (`<button>`s in a flex row) and
the cabin card photos got their height only from `aspect-ratio`, with the photo at `h-full` / `absolute inset-0`,
which WebKit could resolve to 0. Now:
- Gallery strip: each slide and photo `block w-full min-h-[240px] h-[250px] sm:h-[380px] object-cover` (strip
  `items-start min-h-[240px]`); desktop mosaic photos `block`.
- The main photo (first of the mosaic and of the strip): `loading="eager" fetchpriority="high"`, never lazy; the
  other strip photos load eagerly too (lazy loading inside a sideways scroller is unreliable in Safari).
- Cabin cards: photo box `min-h-[240px] h-[250px] sm:h-[380px]`, `md:aspect-[4/3]` from md up (3 cards a row), no
  `loading="lazy"`; the cabin pop-up's main photo the same way (`SC.ui.openCabin`).
- The site has no slider library (no Swiper `observer` options to set) and no `content-visibility` anywhere.

**2. Discounts in green (`theme.css` `.text-discount`, `--discount: #16A34A`).** Every discount of a price summary:
each line under the subtotal, the amounts and total of the green discounts box, the "Total discounts" line above the
net total (`SC.ui.priceSummary`, `SC.ui.offersBox`, `SC.ui.netTotal` in core.js), the review step's price table
(booking.js) and the account's booking pop-up (dashboard.js). The colour is set on the amount cells too
(`!important`), so the numbers can never come out black. Cruise page, booking page, Arabic and English.

**3. Date of birth in Arabic (`booking.js`, `lang/{en,ar}/site.php` `booking.dob_placeholder`).** Arabic: placeholder
"يوم / شهر / سنة", the shown field `dir="rtl"` + `text-right`, the calendar icon on the right (start side) with the
padding on that side. A date still reads 25/04/1990. English unchanged: `dd/mm/yyyy`, LTR, icon on the right.

**4. Floating buttons and the sticky header.**
- WhatsApp (`partials/footer.blade.php`) and the assistant button (`partials/assistant-widget.blade.php`) are 48px on
  phones (56px from sm), placed by `theme.css`: bottom end corner, stacked; `--fab-lift` raises both above the
  cruise page's booking bar (`body.has-mobile-bar`, below lg). This replaces details.js moving WhatsApp to
  `bottom-24`, where it sat on top of the assistant button.
- core.js: below lg, a floating button steps aside (`.fab-away`, fade) while it would cover a total, a discount, a
  form field or a button of the page (`[data-net-total]`, `[data-savings-badge]`, `[data-discount-line]`,
  `[data-offers-total]`, `.field`, `.iti`, submit / `.btn-accent` / `.btn-primary`, or anything marked
  `data-fab-avoid`), and while a field has the keyboard open. It comes back as the page scrolls on.
- Booking page: `pb-24` under the flow on phones (`lg:pb-8`); `scroll-padding-top: 88px` on the page, so whatever the
  browser scrolls to stops below the 72px header; a field the page focuses itself (the first wrong field on "Review
  booking" / "Next guest") is scrolled to by booking.js `reveal()`, so the traveller's heading ("بالغ 1") and its
  "Primary guest" badge sit fully below the header (far down a traveller, e.g. the mobile number: the field with its
  label).

**Checked:** full suite 472 passed. Headless Chromium on a throwaway SQLite copy at 375 and 414px, Arabic and English:
gallery strip 250px high with the first photo eager / high priority and loaded; cabin photos 250px and loaded (185px
on desktop); discounts `rgb(22,163,74)` on the phone and desktop summaries (code SAFER10); date of birth placeholder,
direction, alignment and icon side as above; WhatsApp 48px, 92px from the bottom above the cruise page's bar, hidden
over the net total and the mobile number and while typing, shown again elsewhere, untouched on desktop; after "Review
booking" "Adult 1" at 186px under a header ending at 73px. No console errors.

**Deploy:** `public/assets/css/theme.css`, `public/assets/js/core.js`, `public/assets/js/pages/details.js`,
`public/assets/js/pages/booking.js`, `public/assets/js/pages/dashboard.js`, `resources/views/pages/cruise-show.blade.php`,
`resources/views/booking/show.blade.php`, `resources/views/partials/footer.blade.php`,
`resources/views/partials/assistant-widget.blade.php`, `lang/{en,ar}/site.php`; then `view:clear` (no migration).

### Step 50: Cruise page photo gallery on phones as a sideways slider (2026-12-08)

On iPhones the cruise page (`/cruises/{slug}`) still showed one photo and a large empty grey area above "All photos",
the other photos only in the pop-up. The phone gallery is now a block of its own (`pages/cruise-show.blade.php`,
`public/assets/js/pages/details.js`):

- **Phones (below md):** `#gallery-m`, a box of a fixed height (`h-[260px] w-full overflow-hidden rounded-2xl`)
  holding a sideways slider (`#gallery-strip`: `flex h-[260px] overflow-x-auto snap-x snap-mandatory`) with **every**
  photo of the cruise, one photo wide (`h-[260px] w-full shrink-0 snap-center`, photo `block h-[260px] w-full
  object-cover`), swiped left / right. No `min-h`, no grid rows: the block ends at the photo's lower edge. Every photo
  loads straight away (`loading="eager"`; the first also `fetchpriority="high"`). Slides are `<div role="button"
  tabindex="0">` (Enter / Space open them), not `<button>`s, which Safari sizes on their own.
- **On the photo, bottom end corner** (bottom-left in Arabic, bottom-right in English): the counter (`1 / 6`,
  following the swipe; `scrollLeft` is negative in RTL, its size is used) and **"All photos"**, which opens the
  pop-up on the photo on screen. The page tabs follow 16px under the photo on phones (`mt-4 md:mt-8`).
- **Desktop / tablet (md+):** the mosaic is unchanged (4 × 2 grid, 440px, up to 5 photos, its own "All photos"
  button). With fewer than 5 photos the tiles now always fill the grid (1 = whole grid, 2 = halves, 3 = a half + two
  stacked, 4 = a half + two tiles + one wide tile), so no empty cell is left.

**Checked** (headless Chromium, throwaway SQLite copy) at 375, 414 and 430px, Arabic and English: the gallery block
260px high, the slider 260px, 4 of 4 photos 260px and loaded, the desktop mosaic hidden; counter `1 / 4`, `3 / 4`
after swiping to the third photo, which then fills the box; "All photos" inside the photo 12px from the bottom and
from the end edge, opening the pop-up at "3 of 4"; desktop mosaic 440px filled, phone block hidden. Cruise page tests
pass (77). No console errors.

**Deploy:** `resources/views/pages/cruise-show.blade.php`, `public/assets/js/pages/details.js`; then `view:clear`.

### Step 51: iOS Safari — classes drawn by the page scripts had no CSS (Tailwind CDN race) (2026-12-08)

Tested as iOS: Playwright **WebKit** (Safari's engine) with the iPhone SE, iPhone 11 and iPhone 14 Pro Max profiles
(viewport, touch, iOS user agent), Arabic and English. It showed what Chromium did not: on iPhones, Tailwind classes
that only exist in HTML drawn by the page scripts got **no CSS at all**: the cabin photo boxes `h-[250px]` were 0px
high, the date of birth lost `text-right` / `start-4`, the discounts box lost its colours (`text-[#12805C]`,
`bg-[#F3FBF7]`, …). This is the cause behind the earlier iPhone reports (empty photo areas, black discounts).

**Cause:** the Tailwind Play CDN (3.4.x) rebuilds its CSS after every DOM change. Each rebuild puts the classes it
has just found in one shared global (`self["/template.html"]`), marks them as seen, and only reads that global later,
asynchronously; rebuilds can run side by side. A rebuild that started in between replaced the global, so the first
one's classes were never built and, being marked as seen, never tried again. WebKit's timing hit this on every page
(the page scripts draw right after the HTML, then redraw on every change); Chromium's mostly did not.

**Fix (`resources/views/partials/tailwind.blade.php`, used by `layouts/app`, `layouts/admin`, `admin/login`):** a small
script before the CDN wraps the CDN's own `MutationObserver` (only the one created while the CDN script runs; every
other observer is untouched) so its rebuilds run **one after the other**: changes that arrive during a rebuild are
handed over right after it. The CDN is pinned to `https://cdn.tailwindcss.com/3.4.17`, since the guard relies on how
that version rebuilds. (The real fix remains moving Tailwind to a build step, phase 7.)

**Checked in WebKit** (3 iPhones × 2 languages, repeated): every class on the cruise and booking pages has its CSS;
gallery 260px with 4/4 photos loaded, counter `1 / 4` → `2 / 4` on swipe, a tap opens the photo; cabin photos 250px
and loaded; discounts `rgb(22,163,74)`; date of birth "يوم / شهر / سنة" RTL right-aligned with the icon on the right,
`dd/mm/yyyy` LTR in English; WhatsApp 48px, above the booking bar, hidden over the net total and while typing; after
"Review booking" "Adult 1" at 186px under a header ending at 73px. Full suite: 472 passed.

**Deploy:** `resources/views/partials/tailwind.blade.php` (new), `resources/views/layouts/app.blade.php`,
`resources/views/layouts/admin.blade.php`, `resources/views/admin/login.blade.php`; then `view:clear`.

### Step 52: SEO phase A + B (2026-12-08)

Audit and roadmap: `SEO_AUDIT_REPORT.md`. Done in two commits:

**Phase A (quick wins):** canonical without `?sailing=` / `?lang=` / `?port=`, Open Graph + Twitter tags, `noindex` on
booking / sign-in / account / error pages (`layouts/app`); SC_DATA printed as UTF-8 (Arabic pages were 2.5× the
English ones); cruise page H1, summary, ship and route in the HTML, title and description built from the cruise's
facts, `TouristTrip` + `Product` schema with the price range and **no ratings** (`App\Support\Seo`); `TravelAgency` +
`WebSite` schema on the homepage; `/sitemap.xml` (`SitemapController`) and `robots.txt`; new home / catalog /
destinations titles and descriptions; site-styled 404; `public/web.config` for IIS.

**Phase B (this part):**
- **Faster pages:** the shared cruise list of SC_DATA (non-agents) is cached per language and day
  (`ScDataPresenter::cruises`), dropped by any save of a cruise, sailing, cabin price, offer, ship, cabin category,
  itinerary day or port (`AppServiceProvider`) and after a booking uses an offer (`BookingService`); 10 minutes as a
  safety net. Itinerary, summary and gallery are sent only for the page's own cruise (`ScDataPresenter::slim`):
  `details.js` is their only reader.
- **Crawlable links:** `/cruises` and the homepage list the upcoming sailings as plain links in the HTML
  (`partials/sailing-links`, `Seo::sailingLinks`); catalog.js / home.js replace them with the cards.
- **One address per cruise:** a slug in another case → 301 to the real one (`Cruise::resolveRouteBinding`); a cruise
  that has sailed → 301 to the next date of the same cruise (name without its date, nights, departure port), else to
  `/cruises`. A cruise the team hid stays a 404.

Full suite: 486 passed.

**Deploy (both phases):**
1. Back up the live `public/web.config` if there is one, and compare it with the new `public/web.config` (keep any
   rule the live one has). The new file needs IIS URL Rewrite, which Laravel already uses on the live server.
2. Upload the files changed since `09c5395` (`git diff --name-only 09c5395 HEAD`), except `tests/` and the report.
3. Run `php artisan view:clear`, `php artisan route:clear`, `php artisan config:clear`, `php artisan cache:clear`.
4. Check: `/sitemap.xml` lists the cruises; view-source of a cruise page shows `<link rel="canonical"`, the H1 text
   and `application/ld+json`; share a cruise link in WhatsApp; Google Rich Results Test on a cruise page.
5. Google Search Console: add the property and submit `https://cruises.safer.travel/sitemap.xml`.

**Server speed (Plesk, optional, recommended):** turn on OPcache in Plesk → PHP settings (`opcache.enable=1`,
`opcache.memory_consumption=256`, keep `opcache.validate_timestamps=1` since files are uploaded by hand); after each
deploy run `php artisan config:cache`, `route:cache`, `view:cache`, `event:cache` on the **live server only** (never
on a machine where tests run: a cached config makes tests use the real database). No `env()` call outside `config/`,
so caching the config is safe.

---

## Step 53: Lighthouse: performance, accessibility, best practices (2026-12-08)

Live Lighthouse (mobile) before: Performance 56, Accessibility 88, Best Practices 77, SEO 100.

**Performance**
- The public pages load a Tailwind file built ahead of time (`public/assets/css/site.css`, 53 KB, about 10 KB
  compressed) instead of the Play CDN (a 126 KB script that made the CSS in the browser before the page could be
  drawn, and logged "should not be used in production"). Build: `npm run build:css` (Tailwind 3.4.17 through npx,
  `tailwind.site.config.cjs`, which reads the theme from `public/assets/js/tailwind.config.js`). **Run it again
  after adding Tailwind classes to a public view or script**, and upload `site.css` with them. Admin pages keep the
  CDN (`partials.tailwind`).
- Google Fonts: a `<link>` in `<head>` that does not block the first paint (`partials/fonts`), not an `@import` in
  theme.css.
- Homepage video: a still from YouTube with a play button; the YouTube player (about 1 MB, and YouTube's cookies)
  loads only when pressed (`home.js`).

**Accessibility / best practices**
- Colour contrast (WCAG AA): `lagoon-600` #0E8AA0 → #0A7587, `lagoon-400` #2BC4D9 → #4FD1E2, `sun-600` #DD7A06 →
  #B45F04 (tailwind.config.js and theme.css), the logo's "Cruise" uses lagoon-600, WhatsApp button #1FAF5A → #12803F.
- No `<img src="">` (cabin showcase), the menu drawer is `aria-hidden` again when closed, every form field has a name.

Full suite: 489 passed.

**Deploy:** upload the files of this commit (except `tests/`), run `php artisan view:clear`, then Lighthouse again.

---

## Step 54: SEO checker follow-up: WebP images, CSS in the page, keyword (2026-12-08)

From the seositecheckup.com report on the live site.
- **WebP at the shown size:** `ResponsiveImage::webUrl($url, $width)` gives a WebP copy ("{name}-{width}.webp", next
  to the original) of a photo on this server. Used for the cruise cards (768), galleries and cabins (1080),
  destinations, ship and section photos (`HomeSection::imageWebUrl`), and the hero `<img src>` (was a 2.2 MB PNG).
  On live, card photos were 0.8–1.5 MB JPEG/PNG shown at about 300px. Copies are made the first time a page asks
  (six per request at most), at upload time for new library photos, or all at once with `php artisan media:webp`.
  The admin media library does not list the copies.
- **No render-blocking stylesheets:** `site.css` and `theme.css` are printed inside `<style>` in the page
  (`Asset::inlineCss`, comments dropped), not linked. Each static file takes about a second to start arriving from
  the live server.
- **Keyword:** the Arabic homepage title and description now use "أرويا كروز", the words of the homepage H1 and H2
  (Admin → Homepage).

Full suite: 490 passed.

**Deploy:** upload the files of this commit (except `tests/`), run `php artisan view:clear`, `php artisan cache:clear`,
then `php artisan media:webp` (optional: without it the copies are made over the next visits).

**Server:** on 2026-12-08 every live request took 3–12 s, even `/up` (no database work), and static files about 1 s.
That is the server, not the pages: enable OPcache, check the IIS application pool / FastCGI limits in Plesk, or put
the site behind a CDN (e.g. Cloudflare), which also answers the checker's "serve through a CDN".

Follow-up after the deploy: the cruise cards kept their original photos, since the shared cruise list (cached 10
minutes) stored whatever webUrl() returned when it was built, the original once the six copies of that request were
used. The WebP swap of the card and gallery photos now runs after the cache (`ScDataPresenter::slim`), so each visit
makes a few more copies until all exist.

---

## Step 55: Offers by departure port (2026-12-08)

Client rule: an offer on every cruise leaving one port (e.g. all departures from Alexandria) meant picking each cruise
under "Where and when". Made a fourth offer condition, next to cabin types, nationalities and cruise length:

- **`offers.departure_ports`** (`JSON NULL`, migration `2026_12_08_000002_add_departure_ports_to_offers_table`): the
  departure ports the offer is for, by English name as `cruises.departure_port` stores it, e.g. `["Alexandria"]` or
  `["Alexandria", "Istanbul"]`. Empty = every port (existing offers unchanged).
- **Checked with the sailing** in `Offer::covers()` → `Offer::fitsPort()`, next to the sailing window and the cruise
  length. Every price reads offers through `OfferService::filter()` (website `SC_DATA`, `ConfirmBookingRequest`,
  `BookingService`), so a cruise from another port simply doesn't get the offer, and all the other conditions
  (cabin types, nationalities, ages, cruise / sailing, booking and sailing dates, audience) still apply as before:
  no change to `PricingService` or `core.js`.
- **Admin → Pricing & offers → Offers**: "Only specific departure ports" switch under Conditions ("Only cruises
  departing from these ports (e.g., Alexandria or Istanbul)."), with a tick box per port the cruises depart from
  (`CruiseFilters::ports()`), labelled in both languages from Admin → Route ports, e.g. "Jeddah · جدة". Ticked
  without a port: error; a port no cruise departs from: error. Kept ticked after a validation error and when editing.
  Saved once each, A–Z; unticked: cleared (`OfferResource::fill()`). The admin list shows it in "Applies to", e.g.
  "All cruises · 4 nights · from Alexandria / Istanbul".
- **Port renamed** in Admin → Route ports: offers' `departure_ports` follow, like the cruises (`Port::booted()`).
- **Words**: `lang/en/admin_offers.php` and `lang/ar/admin_offers.php` (same keys; the panel shows in English, like
  `admin_payments`).
- **Tests**: `OffersTest::test_the_departure_port_condition_limits_the_offer_to_cruises_from_those_ports`,
  `test_admin_sets_the_departure_port_condition`, `test_renaming_a_port_renames_it_in_the_offers`.

Full suite: 493 passed.

**Deploy:** upload the migration, `app/Models/Offer.php`, `app/Models/Port.php`,
`app/Admin/Resources/OfferResource.php`, `lang/en/admin_offers.php`, `lang/ar/admin_offers.php`, then
`php artisan migrate`, `config:clear`, `view:clear`. Then in the admin panel, edit or add the offer and tick "Only
specific departure ports" → Alexandria.

---

## Step 56: One calendar for every date field, Arabic and English, iOS Safari included (2026-12-14)

Client report (cruises.safer.travel, Arabic, desktop and iPhone):
- **"المغادرة في أو بعد"** (catalog filter) was the browser's `<input type="date">`: its own English placeholder
  `mm / dd / yyyy` showed under the Arabic, and on the phone a picked date came out jumbled (`2026/13/12`).
- **"تاريخ الميلاد"** (booking page) showed "/ شهر / سنة": the calendar icon sat on top of "يوم". Root cause: the
  room for the icon was a Tailwind `ps-11` on the field, but `theme.css` loads after `site.css` and its
  `.field { padding: … }` (same specificity) won, so the padding was back to .9rem under the icon.

**What changed: one helper, `SC.datePicker(el, { min, max, onClose })` in `core.js`**, used by all three date fields of
the website: the catalog's `#f-date`, the booking's `r…-dob` fields and the account profile's `#p-dob`. It runs
flatpickr 4.6.13 + its Arabic words (`ar.js`), loaded by the new **`partials/date-picker.blade.php`** (include it in
`@push('scripts')` before the page script, like the phone widget). For each field:
- **The field keeps `yyyy-mm-dd`** (`dateFormat: 'Y-m-d'`), so no controller, validation rule, query or page script
  changed: the catalog still reads `?date=2026-12-12`, the booking and the profile still send `dob: 1990-04-25`.
- **The visitor sees flatpickr's alt box** (`id="<field id>-shown"`, the label points to it): `12 / 12 / 2026`
  (`altFormat: 'd / m / Y'`) in both languages, placeholder **`dd / mm / yyyy`** / **`يوم / شهر / سنة`**
  (`lang/{en,ar}/site.php` → `date_picker.placeholder`, which replaces `booking.dob_placeholder`). The box is always
  `dir="ltr"`, so day, month and year never swap places; in Arabic it is right-aligned.
- **Icon:** the calendar icon on the right in both languages (as decided in step 49), in a `.date-box` wrapper the
  helper adds. `theme.css` `.date-box > .field` (two classes, so it beats `.field`) keeps `padding-right: 2.9rem`:
  the text always stops 11px before the icon.
- **Phones / iOS Safari:** `disableMobile: true` (never iOS's own picker). On a touch screen (`pointer: coarse`) the
  box is read-only: a tap opens the calendar with no keyboard over it and no zoom. With a mouse a date can also be
  typed: `12/12/1990`, `12-12-1990`, `12121990`, and Arabic-Indic digits (`١٢/١٢/١٩٩٠`). A day that doesn't exist
  (31/02) or falls outside the limits leaves the box empty.
- **Month and year are dropdowns** (big enough to tap). The year list covers the field's limits: date of birth
  newest year first (adult 1920…18 years before departure; child and infant only their band's years; account:
  `UpdateProfileRequest` limits), catalog filter today's year to the year of the last departure.
- **Arabic calendar reads right to left** (flatpickr forces `ltr`): Saturday on the right, month before year,
  "previous month" on the right and "next" on the left.

Per page:
- `pages/catalog.blade.php` + `catalog.js`: `#f-date` is a text field; calendar from today to the last departure
  (widened to an older or later `?date=` in a shared link, so it is still shown). The chip's ✕ and "Clear all"
  clear the calendar too (`clearDate()`). Picks reach the form's `change` listener as before (flatpickr fires
  `change` + `input` on the field).
- `booking.js`: the DOB markup is a plain `.field`; `SC.datePicker` replaces the page's own flatpickr setup and year
  dropdown; the old `ps-11 / start-4` classes and `dir="rtl"` are gone. The flatpickr CSS / style block moved out of
  `booking/show.blade.php` (into the partial and `theme.css`).
- `account/dashboard.blade.php` + `dashboard.js`: `#p-dob` (was `type="date"`) uses the calendar within its `min` /
  `max`; `fill()` sets it with `setDate`; an error marks the box the visitor sees (`SC.shownField`).

Not changed: the admin panel's date fields (English only, staff use) stay `type="date"`; `legacy-html/` is the old
static template.

**Checked:** full suite 511 passed. Headless Chromium on a throwaway SQLite copy (`artisan serve`), Arabic and English,
desktop 1280px and touch phone 390px: placeholder, `dir="ltr"`, right-aligned in Arabic, 11px between text and icon,
read-only on touch; catalog pick → field `2027-02-12`, box `12 / 02 / 2027`, URL `?date=2027-02-12`, chip
"من 12 فبراير 2027", Clear all empties both, reload from the URL shows it again; booking DOB via the year / month
dropdowns → `1990-04-25` saved in the booking session, typing (plain, packed, Arabic-Indic, 31/02) as above, child's
year list 2008–2024; account profile saved with `dob: 1992-07-09` (200) and shown back as `09 / 07 / 1992`. No
console errors. Not run on a real iPhone or in WebKit (no matching WebKit driver here).

**Deploy:** `public/assets/js/core.js`, `public/assets/js/pages/catalog.js`, `public/assets/js/pages/booking.js`,
`public/assets/js/pages/dashboard.js`, `public/assets/css/theme.css`, `resources/views/partials/date-picker.blade.php`
(new), `resources/views/pages/catalog.blade.php`, `resources/views/booking/show.blade.php`,
`resources/views/account/dashboard.blade.php`, `lang/en/site.php`, `lang/ar/site.php`; then `php artisan view:clear`.
Check on an iPhone after the deploy.

---

## Step 57: A restored booking is held 24 hours again, and the guest is emailed (2026-12-14)

Client report: restoring a cancelled booking (Admin → Bookings → a booking → **Restore booking**,
`Admin\BookingController::restore()`) made it confirmed again, but with **no hold** (`hold_until` was cleared, so
`bookings:cancel-unpaid` never looked at it again) and **no email** to the guest.

**Now, when staff restore a booking:**
- **Nothing paid** → held again for `config('cruise.hold_hours')` (24) hours **from the restore**: `hold_until = now()
  + 24h`, and the new column **`bookings.restored_at`** (migration `2026_12_14_000001_add_restored_at_to_bookings`)
  records when. `bookings:cancel-unpaid` (every 5 minutes, `App\Services\UnpaidBookings`) handles it like any held
  booking: kept during the new 24 hours, cancelled again (with the "cancelled" email) only if still nothing is paid
  when they are over. The hold instant is the same in every zone; it is shown in Cairo time
  (`cruise.hold_timezone`), e.g. restored 3 Dec 14:00 Riyadh → "until 4 Dec 2026, 13:00 Cairo time".
- **Something paid** (in part or in full) → no hold, as for every booking: any payment keeps a booking
  (`Booking::scopeHoldExpired()` only takes bookings with nothing paid). The auto-cancel never cancels a part-paid
  booking, so a 24-hour deadline would be a false promise. The email then has no deadline (and no "what happens
  next" box when fully paid).
- **Email** `App\Mail\BookingRestored`, subject "Your booking :ref is active again" / "تمت إعادة تفعيل حجزك :ref", in
  the booking's language (`bookings.locale`). It reuses the booking email's template (`mail/booking-confirmed`) with
  its own title and intro (active again under the same reference) and a highlighted box "New 24-hour hold to complete
  payment / مهلة جديدة 24 ساعة لإتمام الدفع" with the Cairo day and time. Booking details, the "View your booking"
  button (signed voucher link) and the cancellation policy as in the booking email. Sent to the booking's contact
  email and, on an **agent (B2B) booking**, also to the agent (greeted by name) when that is another address.
  Sent after the restore is saved: a mail failure doesn't undo the restore; it is reported, written in the team
  notes and shown in red on the page ("let them know yourself").
- **Team notes** (the booking's log): "Restored to confirmed by Sara. Nothing paid: held again for 24 hours, until
  4 Dec 2026, 13:00 Cairo time, then cancelled automatically if still unpaid." (or "Already paid in part or in full:
  no hold."), then "Restore email sent to noura@example.com and agent@example.com." The success message repeats
  the hold and who was emailed. If the new hold runs out: "Cancelled automatically: nothing paid within 24 hours of
  being restored."

**Where the new hold shows** (`Booking::holdForDisplay()` now returns `restored` too; the hold length comes from
`Booking::holdHours()`, counted from `holdStartedAt()` = `restored_at` for a restore's hold, else `confirmed_at`,
so it says 24 hours, not the time since the booking was first made):
- Guest confirmation page / voucher: "This booking was restored and is held again for 24 hours, until …" /
  "تمت استعادة هذا الحجز وهو معلّق من جديد لمدة 24 ساعة، حتى …" (`site.confirmation.hold_restored`).
- Admin booking page: "Held 24 hours again since it was restored on 3 Dec 2026, 13:00, until 4 Dec 2026, 13:00 Cairo
  time …"; a restored paid booking shows "Restored on …". The restore panel and its confirm dialog now say the guest
  is emailed and the booking is held 24 hours if nothing is paid (they said "the guest is not notified").
- The "cancelled" email after a restore's hold: "… within 24 hours of it being restored …"
  (`emails.cancelled_intro_restored`).

**Words:** `lang/{en,ar}/emails.php` (`restored_*`, `cancelled_intro_restored`), `lang/{en,ar}/site.php`
(`confirmation.hold_restored`).

**Tests** (`BookingRestoreTest`): unpaid restore held 24 hours from the restore, said in the email (English),
voucher and admin page, kept at 23:59 into the new hold and cancelled after it with the "restored" wording; a payment
within the new hold keeps it; Arabic booking → Arabic email and voucher; agent booking → two emails (guest and agent);
part-paid restore → no hold, email without a deadline. Full suite: 515 passed. The email checked by eye in both
languages (rendered from a scratch copy).

**Deploy:** the migration, `app/Models/Booking.php`, `app/Http/Controllers/Admin/BookingController.php`,
`app/Mail/BookingRestored.php` (new), `app/Services/UnpaidBookings.php`, `resources/views/mail/booking-confirmed.blade.php`,
`resources/views/mail/booking-cancelled.blade.php`, `resources/views/booking/confirmation.blade.php`,
`resources/views/admin/bookings/show.blade.php`, `lang/en/emails.php`, `lang/ar/emails.php`, `lang/en/site.php`,
`lang/ar/site.php`; then `php artisan migrate`, `view:clear`. Bookings restored before this deploy keep no hold.

## Step 58: Promo codes & flash offers limited to some cruises, sailings, lengths, ports or cabin types (2026-12-14)

**Why:** a promo code / flash offer worked on every cruise. The admin can now limit it like the offers (Step 26, 55):
e.g. only 7-night cruises, only some departure dates, only from Alexandria, only suites. Nothing chosen = every cruise,
as before (existing codes are unchanged).

**Database** (`2026_12_14_000002_add_scope_to_promo_codes_table`, all nullable): `cruise_ids`, `sailing_ids` (JSON,
as the packages store them: whole cruises incl. new sailings, and single sailings), `sailing_starts_on`,
`sailing_ends_on` (departure window, both days included), `cruise_nights`, `departure_ports` (English names, as
`cruises.departure_port`), `cabin_categories` (slugs; every cabin of the booking must be one of them).

**Admin → Offers → Promo codes & flash offers**, new section **"Where & which cruises"** (between "Who can use it" and
"When"), built like the Offers conditions:
- Cruises & sailings: "All cruises" or "Specific cruises / sailings" → the packages' picker (each cruise folds open,
  "All sailings of this cruise (new ones too)" or some of its departures, with a search box). A sailing of a whole
  cruise is dropped on save (the cruise covers it).
- Switches, each with its own fields: "Only some departure dates" (from / until), "Specific cruise length" (the lengths
  of the cruises, e.g. 3 / 4 / 5 / 7 nights), "Only specific departure ports" (labelled "Jeddah · جدة"), "Only some
  cabin types". A switch off clears its values; a switch on needs values; "Specific" needs a cruise or a sailing.
  Choices are kept after a validation error and shown again when editing.
- The list has an "Applies to" column ("All cruises", or e.g. "Red Sea Discovery · 7 nights · from Jeddah").
- `Options::departurePorts()` / `Options::cruiseNights()` now serve both the Offers and the Promo codes forms.

**Checks** (`PromoCode::conditionsRefusal()` → `promo_not_for_sailing` / `promo_not_for_cabin`; all conditions must be met):
- `POST /booking/promo` now takes the booking's `sailing` and `cabins` (booking.js sends them) and refuses a code for
  other cruises: "This promo code is not valid for the selected cruise or sailing date. It works on: 7 nights · from
  Jeddah." / "هذا الكود غير متاح للرحلة أو موعد الإبحار المختار. يسري على: …" (cabin type: "… not valid for the
  selected cabin type" / "هذا الكود غير متاح لنوع الكابينة المختار").
- `PricingService::quoteBooking()` returns `promoNotApplicable` (the code is then left out); `ConfirmBookingRequest`
  and `BookingService` (inside the booking transaction) refuse the booking with the same message; the chat
  assistant's price quote says the code does not apply here.
- In the browser, `PromoCode::toScript()` carries a `scope` (cruise slugs, sailing codes, window, nights, ports, cabin
  slugs, summary) and `SC.promoConditionsRefusal()` / `SC.quoteRooms()` (core.js) check the same, so the cruise page
  doesn't show a claimed flash discount on a cruise it isn't for. On the booking page a claimed flash code that
  doesn't fit this cruise stays claimed (for another booking) and the guest is told why.

**Flash pop-up:** a limited code's standard description says where it works ("Only on 7 nights · from Jeddah, no
minimum spend" / "فقط على 7 ليالٍ · من جدة، بدون حد أدنى للحجز") instead of "On all cruises …"; with the admin's own
description, a "Valid on: …" line is added under it (`.flash-scope` in theme.css).

**Words:** `lang/{en,ar}/site.php` (`booking.errors.promo_not_for_sailing`, `promo_not_for_cabin`, `promo_valid_on`;
`flash.scoped_min_spend`, `scoped_no_min_spend`, `valid_on`; `promo_scope.*`), `lang/{en,ar}/admin_promo_codes.php` (new).

**Tests** (`PromoCodeScopeTest`, 6): each condition (cruise, single sailing, window, nights, port, cabin types), the
promo check with its English / Arabic message, a booking refused on another cruise / cabin type and discounted on its
own, the pop-up copy, and the admin form (save, sailing of a whole cruise dropped, switches off clear, required
values). Full suite: 521 passed. Admin form and the browser-side check also verified in a headless browser.

**Deploy:** the migration, `app/Models/PromoCode.php`, `app/Admin/Resources/PromoCodeResource.php`,
`app/Admin/Resources/OfferResource.php`, `app/Admin/Options.php`, `app/Services/PricingService.php`,
`app/Services/BookingService.php`, `app/Services/FlashOfferService.php`, `app/Services/Assistant/Tools/QuotePrice.php`,
`app/Http/Controllers/BookingController.php`, `app/Http/Requests/ConfirmBookingRequest.php`,
`resources/views/partials/flash-offer.blade.php`, `public/assets/js/core.js`, `public/assets/js/pages/booking.js`,
`public/assets/css/theme.css`, `lang/en/site.php`, `lang/ar/site.php`, `lang/en/admin_promo_codes.php`,
`lang/ar/admin_promo_codes.php`; then `php artisan migrate`, `view:clear`.

## Step 59: Bookings close 24 hours before the departure day (00:00 Cairo time the day before) (2026-12-14)

**Rule** (`Sailing::bookingCutoffDate()`, always in `Africa/Cairo`, whatever the app's timezone, `Asia/Riyadh`): a
sailing closes for booking at **00:00 Cairo time on the day before it departs**. Example: a sailing departing
15 December closes at 00:00 on 14 December; on 14 December the website shows sailings departing 16 December and later.
In winter Cairo's midnight is 01:00 in Riyadh: between 00:00 and 01:00 Riyadh time nothing has closed yet.

**Website** (everything public goes through `Sailing::upcoming()` and `Sailing::isBookable()`, which now use the
cutoff instead of "today"): the cruise page's dates, the cruises list and search, the home, ship and destinations
pages, the sitemap, SEO data (first date, "from" price) and the chat assistant. A cruise's first date and "from" price
come only from its open sailings; a cruise with no open sailing left disappears from the lists (its page redirects as
before). The shared cruise list cache (`ScDataPresenter`) now has the cutoff date in its key, so it is rebuilt at Cairo
midnight, not up to 10 minutes later. In the browser, `SC.bookingCutoff()` / `SC.bookingOpen()` (core.js) apply the
same Cairo rule (catalog, cruise page, booking page), so a page left open past Cairo midnight drops the closed date.

**Direct links:** `/cruises/{slug}?sailing=CODE` for a sailing of that cruise inside the cutoff redirects to the
cruise's next open date (or the same cruise on a later date, or the cruises list) with a banner: "Bookings for the
13 December 2026 sailing closed 24 hours before departure. Here are the next available dates." / "أُغلق الحجز على رحلة
13 ديسمبر 2026 قبل المغادرة بـ 24 ساعة. إليك أقرب المواعيد المتاحة." The booking page, opened with a saved sailing that
has closed, says why.

**Booking:** `ConfirmBookingRequest` and `BookingService` (again inside the transaction, as midnight may pass while the
guest confirms) refuse it with `Sailing::bookingRefusal()`: "Bookings for this sailing closed 24 hours before
departure (at 00:00 Cairo time the day before). Please choose another date." / "أُغلق الحجز على موعد الإبحار هذا قبل
المغادرة بـ 24 ساعة (الساعة 00:00 بتوقيت القاهرة في اليوم السابق). يرجى اختيار موعد آخر." Departed, closed, cancelled
or unknown sailings keep "This sailing is closed or no longer available …". The chat assistant says the same.

**Not affected:** the admin keeps `archiveCutoff()` (today): sailings departing tomorrow stay in Admin → Cruises,
Offers / Packages pickers, and the "Restore booking" check; past and upcoming bookings in My bookings are unchanged.
In Admin → Cruises the "View" link to the public page follows the website (shown while the cruise has an open date).

**Words:** `lang/{en,ar}/site.php` (`booking.errors.sailing_closed`, `booking.sailing_closed_next`,
`booking.sailing_closed_none`).

**Tests** (`BookingCutoffTest`, 5): the 15 / 16 December example at 23:59:59 and 00:00 Cairo (and 00:30 Riyadh = still
the day before in Cairo), booking refused in English and Arabic and accepted one minute before, the cruise page and
the closed-link redirect, a cruise with no open date leaving the website but staying in the admin, and the cache
rebuilt at Cairo midnight (fails without the key change). `BookingSailingStatusTest` now expects the new message on
the departure day before it sails. Full suite: 526 passed. Checked in a headless browser: on 14 Dec the cutoff is
15 Dec, and no closed date reaches the page.

**Deploy:** `app/Models/Sailing.php`, `app/Http/Controllers/CruiseController.php`,
`app/Http/Requests/ConfirmBookingRequest.php`, `app/Services/BookingService.php`, `app/Support/ScDataPresenter.php`,
`app/Admin/Resources/CruiseResource.php`, `app/Services/Assistant/Tools/PrepareBooking.php`,
`app/Services/Assistant/Tools/QuotePrice.php`, `public/assets/js/core.js`, `public/assets/js/pages/details.js`,
`public/assets/js/pages/booking.js`, `lang/en/site.php`, `lang/ar/site.php`; then `view:clear` and `cache:clear` (the
cached cruise list). No migration.

## Step 60: The logo in Arabic: "سافر كروز / من سافر ترافيل" (2026-12-14)

**Why:** the logo was English on the Arabic site too (Step 5d had kept "SaferCruise / by safer.travel" as a fixed
brand). It now follows the page language (`app()->getLocale()`): **Arabic** "سافر" (ocean-800 / white) + "كروز"
(lagoon) with "من سافر ترافيل" under it; **English** unchanged, "SaferCruise / by safer.travel". The ship icon,
colours, sizes and fonts are the same (the Arabic letters use IBM Plex Sans Arabic, the fallback of `.font-display`).

**Words:** `lang/{en,ar}/site.php` → new group `brand` (`first`, `second`, `tagline`, `parent` = the link text
"safer.travel" / "سافر ترافيل" in the emails). The logo's screen-reader label (`site.nav.logo`) in Arabic is now
"الصفحة الرئيسية لسافر كروز".

**Where:**
- `partials/logo.blade.php` → desktop header, mobile menu (drawer), footer on every page, so also the booking
  (checkout) page and the booking confirmation / voucher page. Arabic has a space between the two words (English is
  one word in two colours); the name and the line under it don't wrap. The row follows `dir`: ship on the left in
  English, on the right in Arabic, text aligned to the start.
- `mail/layout.blade.php` → header of every booking email (confirmed, restored, cancelled, team), in the booking's
  language (`bookings.locale`); the line under the name is still a white link to https://safer.travel.
- `assistant/report-print.blade.php` → chat report print page (name and tab title).
- **Not changed:** the voucher banners (`public/images/voucher/*.jpg`) are pictures of the Menatours and Safer (سافر)
  logos, already in both languages, with no SaferCruise text. The admin panel is always English (`SetLocale`).

**Tests:** `HomeContentTest` (the logo is in Arabic 3 times — header, drawer, footer — on `/`, `/cruises`, `/ship`
and `/login` in Arabic, and in English in English), `BookingEmailsTest` (English and Arabic email headers). Full
suite: 526 passed. Checked in a headless browser at 1280 px and 375 px, Arabic and English: header, mobile header,
open drawer and footer aligned, nothing cut off, 0 console errors.

**Deploy:** `lang/en/site.php`, `lang/ar/site.php`, `resources/views/partials/logo.blade.php`,
`resources/views/mail/layout.blade.php`, `resources/views/assistant/report-print.blade.php`; then `view:clear`. No
migration.

## Step 61: Contact messages assigned to staff, with a notification in the bell (2026-12-14)

**Why:** a message from the website's "Contact us" page had nobody responsible for it. It can now be assigned to a
staff member to follow up and reply, the same way bookings are assigned (`bookings.seller_id`).

**Database** (`2026_12_14_000003_add_assignment_to_contact_messages_table`): `contact_messages.assigned_to` and
`assigned_by` (nullable foreign keys to `users`, `nullOnDelete`: removing a staff member leaves the message
unassigned) and `assigned_at`. `assigned_by` / `assigned_at` describe the current assignment; unassigning clears all
three. `ContactMessage`: relations `assignedTo()` / `assignedBy()`, scope `visibleTo($user)`, and `assignTo($to, $by)`
(returns false when it is already that person, so the time is kept and nobody is notified twice).

**Who can do what** (gates in `AppServiceProvider`):
- `assign-contact-messages`: admins and supervisors (and the super admin). Any admin, supervisor or seller can be
  chosen (`User::assignable()`, the same list as bookings; not customers, agents or the hidden super admin).
- `view-contact-message`: admins and supervisors see every message; anyone else only the messages assigned to them.
  The person assigned opens the message, replies (WhatsApp, call, "Reply by email") and can "Mark as unread".
- Deleting stays admins only (`delete-records`).
- Routes: the list, one message and `POST contact-messages/{id}/unread` moved out of the `manage-content` group (checked
  in `Admin\ContactController`); `PATCH contact-messages/{id}/assign` is in it, with `can:assign-contact-messages`.

**List** (`/admin/contact-messages`): new column **Assigned To** (the name, "(you)" for yourself, or an amber
**Unassigned** tag). Filters next to All / Unread: **Assigned to me (n)**, **Unassigned (n)** and an **Assigned to**
dropdown of staff (`?assigned=me|none|{id}`, combined with `?unread=1`; an unknown value shows everything). A seller's
list is only their messages, without the assignment filters; their sidebar has **My messages** with the unread count.

**Assign from the list** (follow-up): for admins and supervisors the **Assigned To** column is a dropdown on every row (same as the bookings list): choosing a name saves at once, without opening the message (so it stays unread), and comes back to the same list with its filters and page; "Unassigned" rows are amber. Sellers still see the name. The contact pages no longer include `admin.partials.flash` themselves: `layouts/admin` already shows it, so the message appeared twice.

**One message** (`/admin/contact-messages/{id}`): an **Assign to Staff** card (staff dropdown or "Unassigned", Save)
showing "Assigned by {name} on {date}". Sellers see the name only (card titled "Assigned To").

**Notification:** `ContactMessageAssignedNotification` (database channel, type `contact_message_assigned`, with the
sender's name and the message link), sent by `StaffNotifier::contactMessageAssigned()` when a message is given to
someone else (not when you take it yourself, re-save the same person or unassign; a failure is reported and never
stops the assignment). The bell shows it with a chat icon and "Open message" in the toast; the Notifications page has
a **Messages assigned to me** tab (the booking tab is now "Bookings assigned to me").

**Words:** `lang/en/admin_contact_messages.php` and `lang/ar/admin_contact_messages.php` (same keys) for both contact
message screens, the flash messages and the notification. The panel itself stays in English (`SetLocale`); the
screens use logical `ms-` / `text-start` classes and `dir="auto"` on the message text, so they work RTL too.

**Tests:** `ContactMessageAssignmentTest` (9): assign + notification + bell JSON + history tab, no repeat or
self notification, unassign, only staff accepted and only admins / supervisors assign, the assigned seller opens /
replies / marks unread but not other messages or delete, list column and filters, assigning from the list (filters kept, message still unread, no picker for sellers), `nullOnDelete`, Arabic keys match
English. `ContactMessagesTest`: a seller now gets their (empty) list instead of 403. `StaffNotificationsTest`: new tab
label. Full suite: 534 passed. Checked in a headless browser as admin and seller: list, filters, assign card, bell,
0 console errors.

**Deploy:** `database/migrations/2026_12_14_000003_add_assignment_to_contact_messages_table.php`,
`app/Models/ContactMessage.php`, `app/Notifications/ContactMessageAssignedNotification.php`,
`app/Services/StaffNotifier.php`, `app/Http/Controllers/Admin/ContactController.php`,
`app/Http/Controllers/Admin/NotificationController.php`, `app/Providers/AppServiceProvider.php`, `app/Admin/Menu.php`,
`routes/admin.php`, `resources/views/admin/contact-messages/index.blade.php`,
`resources/views/admin/contact-messages/show.blade.php`, `resources/views/admin/notifications/index.blade.php`,
`public/assets/js/admin-notifications.js`, `lang/en/admin_contact_messages.php`, `lang/ar/admin_contact_messages.php`;
then `php artisan migrate --force`, `route:clear` (or `route:cache`) and `view:clear`.

### Step 61b: Flash messages shown once in the admin panel (2026-12-14)

`layouts/admin` already shows the flash message and form errors (`admin.partials.flash`) on every page, but four
pages included it again, so "Saved." (or the errors box) appeared twice: Agent requests (list and one request),
Assistant chats and Assistant tickets. The include is removed from those pages (the contact message pages were fixed
in step 61); only the layout shows it now.

**Tests:** `AdminFlashMessagesTest` (a status and an error appear exactly once on the six pages; fails without the
fix). Full suite: 536 passed.

**Deploy:** `resources/views/admin/agent-requests/index.blade.php`, `resources/views/admin/agent-requests/show.blade.php`,
`resources/views/admin/assistant/index.blade.php`, `resources/views/admin/assistant/tickets.blade.php`; then
`view:clear`. No migration.

### Step 61c: "Messages assigned to me" on the dashboard (2026-12-14)

Admin → Dashboard has a wide card under the four figures, for every staff member (admins, supervisors, sellers):
**{n} Messages assigned to me**, with an amber "{n} unread" tag (or "All read"), and **View messages**. It counts only
the contact messages assigned to the person signed in (also for admins, who can see everyone's). The card opens the
list: on the "Assigned to me" filter for admins and supervisors (`?assigned=me`), their own list for sellers. The
card is amber while some are unread. It has its own row so the four money figures keep their width.

**Words:** `lang/{en,ar}/admin_contact_messages.php` → `dashboard` (`label`, `unread`, `all_read`, `open`).

**Tests:** `ContactMessageAssignmentTest::test_the_dashboard_counts_the_messages_assigned_to_me` (seller 2 / 1 unread,
admin only theirs, the two links, "All read", 0 with no unread tag). Checked in a headless browser at 1366 px and
1100 px, as admin and seller, 0 console errors.

**Deploy:** `app/Http/Controllers/Admin/DashboardController.php`, `resources/views/admin/dashboard.blade.php`,
`lang/en/admin_contact_messages.php`, `lang/ar/admin_contact_messages.php`; then `view:clear`. No migration.

## Step 62: No exchange rate or USD amount for guests and agents, only in the admin panel (2026-12-14)

**Why:** a guest who books in Egyptian pounds (EGP) saw the rate used ("1 USD = 50.00 EGP") and the amount in US
dollars in their booking email. That could be read as a promise, or differ from their own bank's rate. Guests and
agents now see only the currency they booked in; the rate stays visible to staff.

**What the guest and agent see** (checked across `resources/views`, `app/Mail`, `app/Notifications`, the booking
flow JS and `lang/{en,ar}`):
- **Booking emails** (new booking, confirmed, restored, cancelled; all built by `App\Mail\BookingEmailData`): the
  note under the prices of an EGP booking is now only "Prices in Egyptian pounds, for the whole cruise." /
  "الأسعار بعملة الجنيه المصري للرحلة كاملة." It used to add "at 1 USD = … EGP on the booking day. Charged in US
  dollars: $…" / "بسعر 1 USD = … المبلغ المستحق بالدولار الأمريكي: …". USD bookings keep "Prices in US dollars …".
  New key `emails.currency_names` (EGP's name in each language; another code is shown as is).
- **Voucher / confirmation page and PDF, My bookings, checkout:** already showed the booked currency only (step 36,
  `dashboard.js`, `total_note_egp`); nothing to change. Tests keep them that way.
- **Chat assistant** (`App\Services\Assistant\SystemPrompt`): a new rule never to give an exchange rate, convert, or add
  the USD amount next to an EGP price; if asked, it says prices follow the currency chosen on the site and the team
  confirms the amount when arranging payment.

- **Team email** (`NewBookingForTeam`, to `cruise.team_email`): no rate either. The line at the top is now "The guest
  booked in EGP: their voucher and email show EGP …" / "حجز الضيف بعملة EGP: تظهر في قسيمته وإيميله …", so the
  team still quotes the guest's figure.
- **Terms & conditions** (`config/cruise_terms.php`, /terms page, pop-up, assistant): removed "an amount shown in
  another currency is a guide at that day's rate" / "وأي مبلغ يظهر بعملة أخرى هو للاسترشاد بسعر صرف ذلك اليوم". The
  clause now says prices are charged in USD and AROYA's charges are in SAR.

**Admin panel only:** Admin → Bookings (one booking: the purple box and "Guest saw EGP … (1 USD = …)"; the list's
"Booked in EGP" tag), sales reports and Admin → Currency. The box on the booking page now says: "Their voucher,
emails and account show only EGP …, without an exchange rate or a USD amount. Booked at 1 USD = … EGP on the booking
day (staff only)." There is no separate invoices section in the admin panel.

**Left as is:** the footer line "All prices in US dollars (USD)" (no rate). The account page still receives each booking's rate in its page data (`ScDataPresenter`, to convert the amounts); it is
not displayed.

**Tests:** `BookingCurrencyTest`: the English guest email has the new note and no "$11,180", "1 USD", "50.00" or "US
dollars"; new `test_the_arabic_guest_email_has_no_exchange_rate_either` (no "1 USD", "بالدولار", "سعر الصرف"); the admin
page shows the new staff wording; the team email has the guest's EGP amount and no "1 USD". The voucher test already checked "no USD equivalent or rate".

**Deploy:** `app/Mail/BookingEmailData.php`, `lang/en/emails.php`, `lang/ar/emails.php`,
`resources/views/admin/bookings/show.blade.php`, `app/Services/Assistant/SystemPrompt.php`, `config/cruise_terms.php`;
then `view:clear`, and `config:cache` again if the server caches config (the terms are in `config/`). No migration.

## Step 63: Deposit booking (15%) and online payment through EasyKash (2026-12-16)

**Why:** guests booking far ahead want to secure a cruise without paying it all at once. On sailings more than 90 days
away they can now pay a **15% deposit**, which fixes their price, and the balance by **60 days before departure**.
If the balance isn't paid in full by then, **the booking is cancelled and the deposit is kept**.

**How payment works today (manual):** the guest chooses the plan at checkout; the team collects the deposit and
later the balance offline (bank transfer, cash …) and records each payment in Admin → Bookings, which emails the guest
a receipt (deposit received, remaining balance, due date, the cancellation warning). **EasyKash is built but switched
off** (see "EasyKash" below): nothing of it shows until `EASYKASH_API_KEY` / `EASYKASH_HMAC_SECRET` are
set, and the team decided to keep payment manual for now.

**Rules** (`App\Services\DepositPlan`, config `cruise.deposit`):

| | |
| --- | --- |
| Deposit offered | departure date − today's date **in Cairo** (`cruise.hold_timezone`) **> 90** days (`min_days`). 90 or fewer: full amount only, no deposit card |
| Deposit | `percentage` (15, env `CRUISE_DEPOSIT_PERCENTAGE`; 0 turns it off) % of the net total (after offers, promo code, port taxes), to the cent, USD |
| Remaining | net total − amount received (`bookings.remaining_amount`, kept by `Booking::syncPaymentTotals()`) |
| Balance due | departure date − `balance_days` (60) days (`bookings.balance_due_date`) |
| Reminders | `reminder_days` (7, 3) days before the balance due date |

The price is fixed at booking already (`grand_total`, the price snapshot); the deposit card and voucher say so.
The 24-hour hold is unchanged: a deposit booking with nothing paid is cancelled like any other, and paying the deposit
ends the hold (only bookings with nothing paid are cancelled).

**Database** (migrations `2026_12_16_000001`, `2026_12_16_000002`):
- `bookings`: `payment_plan` (`full` | `deposit`, default `full`), `deposit_percentage`, `deposit_amount`,
  `remaining_amount` (back-filled = `grand_total − amount_paid`), `balance_due_date`, `balance_reminders` (json:
  which reminders went out), index `(payment_plan, balance_due_date)`. What was paid stays in the existing
  `amount_paid` (no second "paid_amount" column, so the two can never disagree).
- `payment_status` gains `deposit_paid` and `overdue` (`App\Enums\PaymentStatus`; string column, no change).
  `Booking::syncPaymentTotals()`: refunded → paid → **overdue** (deposit plan, balance date before today in Cairo,
  confirmed) → **deposit_paid** (received ≥ deposit) → partial → unpaid. `PaymentStatus::awaiting()` replaces the
  unpaid/partial lists (admin follow-up, chat reports).
- New table `online_payments` (`App\Models\OnlinePayment`): one row per trip to EasyKash: purpose (deposit / balance /
  full), USD amount, `charge_amount` + `charge_currency` (what EasyKash was asked for), `customer_reference` (unique),
  status pending / paid / failed, EasyKash ref and method, `payment_id` once recorded.
- `PaymentMethod::Online` ("Online (EasyKash)"), with `PaymentMethod::label()` for the panel and reports.

**Checkout** (`booking.js` review step, `SC_DATA.deposit`): when eligible, a "How would you like to pay?" card with
two choices: **Pay a 15% deposit now and lock in your price** (due now 15%, remaining 85%, balance due by
DD MMM YYYY · 60 days before departure) or **Pay the full amount (100%)**. Choosing the deposit shows the warning
("If the remaining balance is not paid 60 days before departure, the booking is cancelled and the deposit is kept")
and the deposit cancellation policy table. The choice is kept in the booking session; `paymentPlan` is sent with
the booking. The server checks it again (`ConfirmBookingRequest`, and `BookingService::confirm()` inside the
transaction): a deposit on a sailing 90 days away or less gets a 422 on `paymentPlan` (the page switches to the full
amount and says why). Bookings made by the chat assistant stay on the full plan.

**Deposit cancellation policy** (`config/cruise_terms.php` `deposit_cancellation` / `_ar`, `deposit_note`; read by
`App\Support\Terms::depositCancellation()`): 121+ days no fee (deposit refunded); 61–120 days the full deposit (15%);
15–60 days 50% of the total; 14 days or fewer 100%. Shown on the checkout, the voucher and the booking email; the
admin's "Cancellation policy today" uses its wording for deposit bookings.

**Recording payments (manual, the way it works now):** Admin → Bookings → one booking → "Record a payment". New box
**"Email the guest a receipt"**, ticked by default on deposit bookings (payments only, not refunds): sends
`App\Mail\PaymentReceived` in the booking's language and currency: "We received your deposit of … Your booking is
confirmed and your price is locked in" when this payment completes the deposit, otherwise "We received your payment
of …"; then the remaining balance and its due date, the warning, and the booking details. The team notes get a line;
the status message says "Receipt emailed to …". The payment status follows as for any payment: received ≥ deposit →
`deposit_paid` (and the 24-hour hold is over), everything → `paid`.

**EasyKash: built, switched off for now** (`App\Services\EasyKash`, `App\Services\OnlinePayments`, config `services.easykash`, env
`EASYKASH_API_KEY`, `EASYKASH_HMAC_SECRET`, `EASYKASH_PAYMENT_OPTIONS` (default cards, wallets, Meeza, Apple Pay),
`EASYKASH_REFERENCE_PREFIX`). From the Direct Payment (Hosted) docs:
- **Pay:** `POST https://back.easykash.net/api/directpayv1/pay`, header `authorization: <API key>`. The amount is sent
  **in the currency the guest booked in** (EGP rounded to the pound as shown, USD to the cent: `Booking::chargeFor()`),
  so EasyKash never converts it again and the guest sees no rate. `customerReference` = prefix + (100000 + row id).
- **Confirm booking** → when online payment is on, the JSON `redirect` is the EasyKash page for what is due now
  (deposit or full). EasyKash down → the booking stands, the voucher says so and offers "Pay now".
- **Callback:** `POST /payments/easykash/callback` (no CSRF; set this URL in EasyKash → Integration Settings).
  `signatureHash` = HMAC-SHA512 (hex, HMAC secret) of ProductCode + Amount + ProductType + PaymentMethod + status +
  easykashRef + customerReference, checked with `hash_equals`. Bad signature 403, unknown reference 404.
- **Return:** `GET /booking/{ref}/payment/return` asks the **inquiry API** (`POST /api/cash-api/inquire`): PAID is
  recorded at once, FAILED/EXPIRED/CANCELED marks the attempt failed, NEW stays pending (a Fawry/Aman voucher) for the
  callback. Then the voucher shows paid / pending / not completed.
- **Recording** (`OnlinePayments::complete()`, under a lock on the attempt, so callback and return can't double it):
  a `payments` row (method online, USD amount, EasyKash ref), `syncPaymentTotals()`, a line in the team notes (plus a
  warning when EasyKash reports another amount, the booking is cancelled, or it is overpaid), and
  `App\Mail\PaymentReceived` to the guest and the team. Money EasyKash took is always recorded.
- **Pay now:** `POST /booking/{ref}/pay` (voucher page): the rest of the deposit, otherwise the balance / full total.
  Same access as the voucher; opening the email's signed link now also lets that browser pay.

**Voucher / booking details** (`booking/confirmation.blade.php`): a **Payment summary** box (total, deposit, paid so
far, remaining, balance due by … (60 days before departure)), the warning or "balance overdue" message, and the
button **Pay the deposit now / Pay the remaining balance now / Pay now · amount** (no-print; without EasyKash, "Our team
will contact you …"). Badge "Confirmed · Deposit paid" / "Balance overdue". Deposit policy table (prints too).
**My bookings** (`dashboard.js`): "Deposit paid" / "Balance overdue" tags, "Remaining balance: … · Balance due by …"
and a "Pay balance" button to the voucher.

**Emails:** booking email: a "Your deposit plan" block (deposit, paid, remaining, due by) and the deposit
cancellation policy; with EasyKash on, "What happens next" offers "Pay … now" instead of "nothing to pay online".
New `PaymentReceived` (guest + team) and `BalanceReminder` (guest, team copy; team-only "overdue"). Booked currency
only for the guest, no rate.

**Reminders and automatic cancellation:** `php artisan bookings:balance-reminders`, scheduled daily 09:00 Cairo
(`routes/console.php`, `App\Services\BalanceReminders`):
- 7 and 3 days before the due date the guest is reminded (team copied); a missed run sends only the nearest reminder.
- The guest has the whole due date. At the first run after it (09:00 Cairo the next morning), a deposit booking with
  anything left to pay is **cancelled**: status cancelled, cabins back on sale, the money received **kept** (no
  refund recorded; payment status stays "deposit paid"), a line in the team notes, `App\Mail\BookingCancelled` to
  the guest with reason `balance` ("… was not received, so the booking was cancelled … the … already paid is not
  refunded"), and a "[Cancelled · balance not paid]" notice to the team. Checked again under a lock, so a balance
  recorded just before the run keeps the booking.
- A booking staff **restore** after its due date is never cancelled again by this command (their decision).
- `payment_status` `overdue` only shows between the end of the due date and that run.

**Admin:** badges "Deposit paid (15%)" and "Balance overdue"; Payment filter has both; new **Payment plan** filter
(Deposit · balance due (soonest due date first) / Deposit bookings / Full payment); the list's Due column shows
"by 14 Oct 2026" (red once passed); the booking page shows a deposit box (deposit, missing part, balance due by, days
left / overdue) and the EasyKash attempts. Staff still record offline payments as before (the deposit or balance by
bank transfer, cash …), which update the status the same way.

**Translations:** `lang/{en,ar}/site.php` (`booking.plan_*`, `booking.confirm_pay`, `booking.errors.deposit_not_available`,
new `payment.*`, `confirmation.deposit_paid` / `balance_overdue`, `account.payment_deposit_paid` …),
`lang/{en,ar}/emails.php` (deposit, paid, reminder keys). RTL checked in a browser.

**Tests:** new `DepositBookingTest` (22): the 90-day rule in Cairo time, saved amounts and due date, full plan by
default, 422 at 90 days, partial → deposit_paid → paid and the hold ending, voucher + email wording (en, ar), reminders
7/3 once each, catch-up, cancellation after the due date with the deposit kept, balance recorded just in time, no
re-cancel after a restore, the staff receipt email (en, ar, ticked / unticked), admin badge/filter; and, for the
switched-off EasyKash: link in EGP, EasyKash down, signed callback once, forged/unknown callbacks, inquiry on return,
failed payment, access to "Pay now". `BilingualContentTest` lists `online_payments` as not content.

**Deploy:** `php artisan migrate`; `npm run build:css` was run (new classes in `public/assets/css/site.css`); set
`EASYKASH_API_KEY` and `EASYKASH_HMAC_SECRET` in `.env` and the callback URL in EasyKash; make sure the server cron
runs `schedule:run` (it already does for the hold; the new daily command cancels unpaid balances, so it must run);
`config:cache` again if the server caches config. EasyKash: leave the two keys empty while payment stays manual.

**Still to decide:** the terms (`config/cruise_terms.php`, "Booking & payment") don't mention the deposit plan yet
(its policy table is shown at checkout, on the voucher and in the emails); they still say "There is no online
payment on this website", which stays true while EasyKash is off.

## Step 64: A hero design for Arabic pages and one for English pages (2026-12-16)

**Why:** the homepage hero had one photo for both languages. The uploaded campaign design has Arabic offer text in
it, so English pages showed Arabic text behind the English headline. The admin can now upload a separate English
design (wide for computers + portrait for phones), and each page shows the design of its own language.

**Database:** migration `2026_12_16_000003_add_english_hero_images_to_home_sections` adds to `home_sections`
`image_path_en` and `image_mobile_path_en` (nullable, after `image_mobile_path`). Nothing is moved: for the hero the
existing `image_path` / `image_mobile_path` **are the Arabic design** (what the site shows today), and they stay the
fallback, so the current photo doesn't disappear after the deploy. (Request names → columns: `hero_image_ar` =
`image_path`, `hero_image_en` = `image_path_en`, mobile versions = `image_mobile_path` / `image_mobile_path_en`.)
`config/home.php`: the hero has two new fields, `image_en` and `image_mobile_en`; other sections keep one photo for
both languages.

**Which design is shown** (`HomeSection::imagePath()` / `mobileImagePath()`, from `app()->getLocale()`):

| Page | Computer (wide) | Phone / portrait tablet |
|---|---|---|
| Arabic | Arabic design → default photo (`hero-home.jpg`) | Arabic portrait → Arabic wide, cropped |
| English | English design → Arabic design → default photo | English portrait → (English wide uploaded: English wide, cropped; otherwise Arabic portrait → Arabic wide) |

Once an English wide design exists, English phones never get the Arabic portrait design (it would bring back the
Arabic offer text). The `<img>` keeps `loading="eager" fetchpriority="high"` and the WebP `srcset`; the portrait
`<source>` and the `hero-portrait` box (`--hero-m-h`, theme.css, iOS Safari included) now follow the chosen
language's portrait design. The page's link-preview image (`Seo::defaultImage()`) follows the language too.

**Model:** `upload($column)` / `uploadUrl($column)` read one column (admin form); `hasUpload()` /
`hasMobileUpload()` still mean the Arabic/default columns; `imageUrl()`, `imageWebUrl()`, `imageSrcset()`,
`imageMobileSrcset()`, `imageMobileHeightRatio()` take an optional `$lang` (default: the page's). Removed
`imageMobileUrl()` (only the admin form used it, now `uploadUrl('image_mobile_path')`).

**Admin → Homepage → Hero** (`admin/home-sections/hero-design.blade.php`, included once per language): two sections,
**Hero design — Arabic version** and **Hero design — English version**, each with the wide design and the portrait
design: a preview of what that language's pages show now (faded, with an "Arabic design" badge, while the English
one falls back), a status line, upload, a "Remove / Delete" box, the size hints (headline side: right for Arabic,
left for English) and the portrait safe-zone tips. Then **Photo description** (English + Arabic alt text). Other
sections keep their single photo form. The homepage list's thumbnail shows the Arabic design.
`HomeSectionController::IMAGES` maps the four upload fields to columns and file names (`home-hero-…`,
`home-hero-mobile-…`, `home-hero-en-…`, `home-hero-mobile-en-…` in `public/uploads/home/`, plus their WebP copies).
Validation: `image`, `mimes:jpg,jpeg,png,webp`, max 5 MB, for each; uploading or removing one deletes the old file
and its copies. `php artisan media:webp` covers the English designs too.

**Translations:** new `lang/en/admin_hero.php` and `lang/ar/admin_hero.php` (same keys; the panel shows in English
like the other `admin_*` files).

**Tests:** `HomeContentTest::test_hero_has_an_arabic_and_an_english_design` (admin form, the Arabic design in both
languages, English wide only (no Arabic portrait on English pages), English portrait, PDF refused, delete → back to
Arabic, files removed). Full suite: 561 passed. Checked in a browser (artisan serve on a throwaway SQLite copy):
Arabic and English homepages at 1440 px and 390 px each show their own design, no console errors; admin form
screenshot checked.

**Deploy:** `php artisan migrate`. No CSS build needed (the homepage has no new classes; the admin panel uses the
Tailwind CDN). Then upload the English design in Admin → Homepage → Hero; until then English pages keep showing the Arabic one.

## Step 65: Cruise cards: no cut-off price or button, dates and prices in line (2026-12-16)

**Problem:** on laptops (the `/cruises` grid next to the filters at 1280–1440 px, the homepage grid at 1024 px) the
card foot (price + WhatsApp + "Select sailing") was one row that didn't fit: with an EGP price ("EGP 125,302") the
button was pushed past the card edge and cut by its `overflow-hidden` ("Select saili"). The dates table sat right
under the title, so it moved with the length of the title and route.

**The card** is one template for every page: `SC.ui.sailingCard` in `public/assets/js/core.js` (homepage "Upcoming
sailings", `/cruises` grid and list views, My account → favourites). Changes:
- **Foot:** `.sail-foot` (a CSS container) > `.sail-foot-row` (price block, then `.sail-actions`). When the foot's
  content is narrower than 360 px, the price takes the first row and the buttons a second full-width row
  ("Select sailing" stretches); wider, all on one row as before. A container query on the foot's own width
  (`public/assets/css/theme.css`, "Sailing card"), so every card of a row gets the same layout whatever its price,
  and it also covers the list view's side column and phones. The price itself never wraps (`whitespace-nowrap`).
  The widest one-row foot measured is 319 px (English, label unwrapped), so 360 px leaves room for longer prices.
- **Alignment:** the card is `flex flex-col h-full`, its body `flex-1 flex flex-col`, and the dates table
  (Departs / Returns / Length) sits at the bottom of the body (`mt-auto`). "Also departs …" moved above the dates.
  Dates, prices and buttons are now on the same line across a row.
- **Title:** `.sail-title`: at most 3 lines (ellipsis; the full name is in its `title` attribute), with room for 2
  kept (`min-height: 2.75em`) so routes start level.

**Checked** in a browser on `artisan serve`: homepage and `/cruises` (grid) at 1024, 1280, 1366, 1440 and 390 px,
in English and Arabic (RTL), USD and EGP (40 combinations), plus the list view at 1280/1024/768/390 and phones at
375/430: no element of the foot outside its card, and in each row the same card height, dates top and button top.
Full suite: 561 passed.

**Deploy:** only `core.js` and `theme.css` (both served with a version stamp, no build step). No new Tailwind
classes, so no `npm run build:css`.

## Step 66: Agent requests: search, country filter and sort; password reset link for agents (2026-12-16)

**Why:** with 100+ applications, finding one agent (usually to help them sign in) meant paging through the list.

**Admin → Agents → Agent requests** (`Admin\AgentRequestController::index`, `admin/agent-requests/index.blade.php`):
- **Search** (`?q=`) under the status tabs: company name (Arabic or English, as typed), contact name, email, or mobile.
  A mobile is found however it is typed: "+20 100 123 4567", "01001234567", "201001234567" or part of it (numbers are
  stored as `phone_dial` + `phone` without the leading 0, so 9 digits or more are matched on their last 9).
- **Country** (`?country=EG`): only the countries the applications are from, named in English, A to Z.
- **Sort** (`?sort=`): newest first (default), oldest first, company name A–Z.
- Kept in the address: the status tabs keep the search, country and sort; the page links keep everything
  (`withQueryString()`); the form keeps the tab. Empty fields and the default sort are left out of the address.
  **Clear (×)** removes the search, country and sort and stays on the tab. The tab counts are of what matches the
  search and country ("Accepted (3)"), and a line says how many requests match; no match → a hint to try part of the
  name, email or number.

**Password reset link** (`POST /admin/agent-requests/{id}/reset-link`, `sendResetLink()`, admins only like the rest
of the section, throttle 10/min): on an accepted application whose account is still an agent, under "Edit account /
Send new password", **Send password reset link** with an **Email language** (English / العربية; default the site
language). It is the website's own "Forgot password?" email (`App\Notifications\ResetPassword`, Laravel's password
broker): a link to `/reset-password/…`, valid 60 minutes, at most one per minute per account. A confirm dialog,
then "A password reset link was emailed to … It arrives within a few minutes and works for 60 minutes." (or: sent
less than a minute ago / no account). Unlike **Send new password** (a temporary password, the old one stops at
once), the current password keeps working until the agent chooses a new one; a line under the buttons explains both.
The email is queued like the customers' one (the server's `schedule:run` cron sends it).

**Translations:** new `lang/en/admin_agent_requests.php` and `lang/ar/admin_agent_requests.php` (same keys: the list
page, the filters, the reset link; the panel shows in English like the other `admin_*` files). The bar uses
logical sides (`start` / `ps-`), so it also lays out right-to-left.

**Tests:** `AgentRequestsTest::test_requests_are_searched_filtered_and_sorted` (company in English and Arabic,
contact, email in another case, 4 ways of typing a mobile, no match, country + tab counts, tab links keeping the
filters, the 3 sorts, form keeping the tab, bad values ignored, page 2 link keeping the search) and
`test_an_accepted_agent_gets_a_password_reset_link` (Arabic email, password unchanged, token saved, once a minute,
language required, none without an account, supervisors refused). Full suite: 563 passed. Checked in a browser on
a throwaway SQLite copy with 40 sample requests (mail to the log): search, sort, tabs, Clear, country, mobile
search, and the reset link (confirm, message, Arabic email with the link in the log).

**Deploy:** nothing to migrate or build.
