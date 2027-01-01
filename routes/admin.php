<?php

use App\Http\Controllers\Admin\AgentController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\AgentRequestController;
use App\Http\Controllers\Admin\AssistantConversationController;
use App\Http\Controllers\Admin\AssistantTicketsController;
use App\Http\Controllers\Admin\BookingController;
use App\Http\Controllers\Admin\BookingPauseController;
use App\Http\Controllers\Admin\ContactController;
use App\Http\Controllers\Admin\CruiseArchiveController;
use App\Http\Controllers\Admin\CurrencySettingController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\HomeSectionController;
use App\Http\Controllers\Admin\MediaLibraryController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\PortTaxSettingController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ResourceController;
use App\Http\Controllers\Admin\SailingController;
use App\Http\Controllers\Admin\SiteSettingController;
use App\Support\AgentDocuments;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin panel — /admin (registered in bootstrap/app.php)
|--------------------------------------------------------------------------
| Staff (admins, supervisors and sellers) can open the dashboard and bookings; a seller only sees and works on
| the bookings assigned to them (checked in Admin\BookingController), and the contact messages assigned to them
| (Admin\ContactController). Everything else is for admins and
| supervisors, except that supervisors can't delete anything (Middleware\AuthorizeDeletes, every DELETE here)
| and don't get the people sections at all: Customers, Admins & staff and Agents are for admins only (gate
| "manage-users", also the super admin), every screen and action of them.
*/

Route::get('/', DashboardController::class)->name('dashboard');

// Bookings: created on the website; the team records offline payments here
Route::get('bookings', [BookingController::class, 'index'])->name('bookings.index');
Route::get('bookings/{booking:reference}', [BookingController::class, 'show'])->name('bookings.show');
Route::patch('bookings/{booking:reference}', [BookingController::class, 'update'])->name('bookings.update');
Route::post('bookings/{booking:reference}/payments', [BookingController::class, 'storePayment'])->name('bookings.payments.store');
// A payment's receipts (private files): staff who can see the booking
Route::get('bookings/{booking:reference}/payments/{payment}/receipts/{receipt}', [BookingController::class, 'receipt'])->name('bookings.payments.receipt');

// The bell in the top bar (JSON, polled by assets/js/admin-notifications.js): every staff member, their own only
Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
// Every notification of mine, a page at a time ("View all" in the bell)
Route::get('notifications/all', [NotificationController::class, 'history'])->name('notifications.history');
Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
Route::post('notifications/{id}/read', [NotificationController::class, 'read'])->name('notifications.read')->whereUuid('id');

// Contact messages (opening one marks it as read): admins and supervisors see all of them, anyone else only the ones
// assigned to them (step 61, Gate "view-contact-message", checked in Admin\ContactController)
Route::get('contact-messages', [ContactController::class, 'index'])->name('contact-messages.index');
Route::get('contact-messages/{contactMessage}', [ContactController::class, 'show'])->name('contact-messages.show')->whereNumber('contactMessage');
Route::post('contact-messages/{contactMessage}/unread', [ContactController::class, 'unread'])->name('contact-messages.unread')->whereNumber('contactMessage');

// Analytics (App\Reports\AnalyticsReport): charts over a period, Print / PDF and Excel; staff, as the reports
Route::get('analytics', [AnalyticsController::class, 'show'])->name('analytics');
Route::get('analytics/export', [AnalyticsController::class, 'export'])->name('analytics.export');

// Reports (app/Reports, docs/reports-plan.pdf): staff; a seller's figures cover the bookings assigned to them
Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
Route::get('reports/{key}', [ReportController::class, 'show'])->name('reports.show')->where('key', '[a-z-]+');
Route::get('reports/{key}/export', [ReportController::class, 'export'])->name('reports.export')->where('key', '[a-z-]+');

Route::middleware('can:manage-content')->group(function () {
    // Admins and supervisors: assign bookings to sellers, and remove payment entries (a delete: admins only).
    // Cancelling a booking: admins only (gate cancel-bookings, step 37).
    Route::post('bookings/{booking:reference}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel')->middleware('can:cancel-bookings');
    // Restoring a cancelled booking to confirmed: the same people as cancelling
    Route::post('bookings/{booking:reference}/restore', [BookingController::class, 'restore'])->name('bookings.restore')->middleware('can:cancel-bookings');
    // Declining an agent's request to reconfirm their cancelled booking (restoring it approves the request): the same people
    Route::post('bookings/{booking:reference}/reconfirm/decline', [BookingController::class, 'declineReconfirm'])->name('bookings.reconfirm.decline')->middleware('can:cancel-bookings');
    Route::delete('bookings/{booking:reference}/payments/{payment}', [BookingController::class, 'destroyPayment'])->name('bookings.payments.destroy');
    // The admin discount on a booking (step 46): admins only (gate discount-bookings)
    Route::put('bookings/{booking:reference}/discount', [BookingController::class, 'applyDiscount'])->name('bookings.discount.apply')->middleware('can:discount-bookings');
    Route::delete('bookings/{booking:reference}/discount', [BookingController::class, 'removeDiscount'])->name('bookings.discount.remove')->middleware('can:discount-bookings');
    Route::patch('bookings/{booking:reference}/seller', [BookingController::class, 'assignSeller'])->name('bookings.seller')->middleware('can:assign-bookings');

    // "Pause All Cruise Bookings (B2C & B2B Price Update Mode)": the switch on the cruises list (App\Support\BookingPause)
    Route::put('booking-pause', [BookingPauseController::class, 'update'])->name('booking-pause.update');
    // One cruise: the "Bookings" column's Pause / Resume button (Cruise::isBookingAvailable())
    Route::patch('cruises/{cruise}/booking-pause', [BookingPauseController::class, 'cruise'])->name('cruises.booking-pause');

    // Sailings already back (return date before today), a year at a time; the cruises list keeps the rest
    Route::get('cruises/archive', CruiseArchiveController::class)->name('cruises.archive');

    // Sailings of a cruise, with their tiered price grid (single / double / 3rd guest per cabin)
    Route::get('cruises/{cruise}/sailings', [SailingController::class, 'index'])->name('cruises.sailings.index');
    Route::get('cruises/{cruise}/sailings/create', [SailingController::class, 'create'])->name('cruises.sailings.create');
    Route::post('cruises/{cruise}/sailings', [SailingController::class, 'store'])->name('cruises.sailings.store');
    Route::get('sailings/{sailing}/edit', [SailingController::class, 'edit'])->name('sailings.edit');
    Route::put('sailings/{sailing}', [SailingController::class, 'update'])->name('sailings.update');
    Route::delete('sailings/{sailing}', [SailingController::class, 'destroy'])->name('sailings.destroy');

    // Homepage content: hero and the sections below it (config/home.php)
    Route::get('home-sections', [HomeSectionController::class, 'index'])->name('home-sections.index');
    Route::get('home-sections/{key}/edit', [HomeSectionController::class, 'edit'])->name('home-sections.edit')->where('key', '[a-z-]+');
    Route::put('home-sections/{key}', [HomeSectionController::class, 'update'])->name('home-sections.update')->where('key', '[a-z-]+');

    // Cruise pages: the same for the ship page, cruises list, cruise details and destinations (config/pages.php)
    Route::get('pages', [HomeSectionController::class, 'pages'])->name('pages.index');
    Route::get('pages/{page}/{key}/edit', [HomeSectionController::class, 'editPage'])->name('pages.edit')->where(['page' => '[a-z]+', 'key' => '[a-z_-]+']);
    Route::put('pages/{page}/{key}', [HomeSectionController::class, 'updatePage'])->name('pages.update')->where(['page' => '[a-z]+', 'key' => '[a-z_-]+']);

    // Footer & contact: description, phones, email, address, WhatsApp and social links (config/site.php)
    Route::get('footer', [SiteSettingController::class, 'edit'])->name('site-settings.edit');
    Route::put('footer', [SiteSettingController::class, 'update'])->name('site-settings.update');

    // Currency: EGP rate of the website's USD / EGP switch (live API or the admin's rate)
    Route::get('currency', [CurrencySettingController::class, 'edit'])->name('currency.edit');
    Route::put('currency', [CurrencySettingController::class, 'update'])->name('currency.update');
    Route::post('currency/refresh', [CurrencySettingController::class, 'refresh'])->middleware('throttle:10,1')->name('currency.refresh');

    // Port & departure taxes: USD per adult / child added to every booking (PricingService::portTaxPerGuest())
    Route::get('port-tax', [PortTaxSettingController::class, 'edit'])->name('port-tax.edit');
    Route::put('port-tax', [PortTaxSettingController::class, 'update'])->name('port-tax.update');

    // Messages from the website's "Contact us" page: assigning one to a staff member (step 61), deleting (admins).
    // Listing, opening and "Mark as unread" are above, outside this group: the person a message is assigned to too.
    Route::patch('contact-messages/{contactMessage}/assign', [ContactController::class, 'assign'])->name('contact-messages.assign')->whereNumber('contactMessage')->middleware('can:assign-contact-messages');
    Route::delete('contact-messages/{contactMessage}', [ContactController::class, 'destroy'])->name('contact-messages.destroy')->whereNumber('contactMessage');

    // Website chat tickets: the package, renewing it, past packages. Super admin only for now (Gate in AppServiceProvider)
    Route::middleware('can:manage-assistant-tickets')->group(function () {
        Route::get('assistant-tickets', [AssistantTicketsController::class, 'index'])->name('assistant-tickets.index');
    });

    // Website chat assistant: chats visitors had (steps, tokens, cost), on / off switch, limits. Super admin only.
    Route::middleware('can:manage-assistant')->group(function () {
        Route::get('assistant', [AssistantConversationController::class, 'index'])->name('assistant.index');
        Route::put('assistant/status', [AssistantConversationController::class, 'toggle'])->name('assistant.toggle');
        Route::put('assistant/audience', [AssistantConversationController::class, 'audience'])->name('assistant.audience');
        Route::put('assistant/limits', [AssistantConversationController::class, 'limits'])->name('assistant.limits');
        // The tickets package (Admin → Assistant tickets): new package or renewal
        Route::post('assistant/package', [AssistantConversationController::class, 'package'])->name('assistant.package');
        Route::get('assistant/{conversation}', [AssistantConversationController::class, 'show'])->name('assistant.show')->whereNumber('conversation');
        Route::delete('assistant/{conversation}', [AssistantConversationController::class, 'destroy'])->name('assistant.destroy')->whereNumber('conversation');
    });

    // People sections (Customers, Admins & staff, Agents): admins only. Their lists and forms are the generic screens
    // below, closed the same way (Resource::$viewAbility).
    Route::middleware('can:manage-users')->group(function () {
        // Customers: details page and spreadsheet export
        Route::get('customers/export', [CustomerController::class, 'export'])->name('customers.export');
        Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('customers.show')->whereNumber('customer');

        // Applications from the website's "Become an agent" page (its texts: pages.edit with page "agents").
        // Approving makes a website account (role "agent") and emails its sign-in details.
        Route::get('agent-requests', [AgentRequestController::class, 'index'])->name('agent-requests.index');
        Route::get('agent-requests/{agentRequest}', [AgentRequestController::class, 'show'])->name('agent-requests.show')->whereNumber('agentRequest');
        Route::patch('agent-requests/{agentRequest}', [AgentRequestController::class, 'update'])->name('agent-requests.update')->whereNumber('agentRequest');
        Route::post('agent-requests/{agentRequest}/approve', [AgentRequestController::class, 'approve'])->name('agent-requests.approve')->whereNumber('agentRequest');
        Route::post('agent-requests/{agentRequest}/credentials', [AgentRequestController::class, 'resendCredentials'])->name('agent-requests.credentials')->middleware('throttle:10,1')->whereNumber('agentRequest');
        // Step 66: a password reset link for an accepted agent (the website's "Forgot password?" email)
        Route::post('agent-requests/{agentRequest}/reset-link', [AgentRequestController::class, 'sendResetLink'])->name('agent-requests.reset-link')->middleware('throttle:10,1')->whereNumber('agentRequest');
        // Its commercial register and tax card (private files, App\Support\AgentDocuments): open, add or replace one
        Route::get('agent-requests/{agentRequest}/documents/{document}', [AgentRequestController::class, 'document'])->name('agent-requests.document')->whereNumber('agentRequest')->whereIn('document', AgentDocuments::names());
        Route::post('agent-requests/{agentRequest}/documents/{document}', [AgentRequestController::class, 'uploadDocument'])->name('agent-requests.document.store')->whereNumber('agentRequest')->whereIn('document', AgentDocuments::names());

        // An agent's documents and statement: bookings, original price, commission, net, paid and due
        Route::get('agents/{agent}', [AgentController::class, 'show'])->name('agents.show')->whereNumber('agent');
        Route::get('agents/{agent}/documents/{document}', [AgentController::class, 'document'])->name('agents.document')->whereNumber('agent')->whereIn('document', AgentDocuments::names());
    });

    // Media library behind every photo field: images on the server + photo URLs in use (JSON pages)
    Route::get('media-library', MediaLibraryController::class)->name('media-library');

    // Generic CRUD screens (config/admin.php). A resource with its own $viewAbility (people, agents) is closed without
    // it; one with an $ability is read-only without it.
    foreach (collect(config('admin.resources'))->flatten() as $resource) {
        $write = $resource::$ability ? ['can:'.$resource::$ability] : [];
        $view = $resource::$viewAbility ? ['can:'.$resource::$viewAbility] : [];

        Route::prefix($resource::$slug)->name($resource::$slug.'.')->middleware($view)->group(function () use ($resource, $write) {
            Route::get('/', [ResourceController::class, 'index'])->name('index')->defaults('resource', $resource);
            Route::get('create', [ResourceController::class, 'create'])->name('create')->defaults('resource', $resource)->middleware($write);
            Route::post('/', [ResourceController::class, 'store'])->name('store')->defaults('resource', $resource)->middleware($write);
            Route::get('{id}/edit', [ResourceController::class, 'edit'])->name('edit')->defaults('resource', $resource)->whereNumber('id')->middleware($write);
            Route::put('{id}', [ResourceController::class, 'update'])->name('update')->defaults('resource', $resource)->whereNumber('id')->middleware($write);
            // One field saved from the index table (fields marked ->inline(), e.g. a route port's Order)
            Route::patch('{id}/inline', [ResourceController::class, 'inline'])->name('inline')->defaults('resource', $resource)->whereNumber('id')->middleware($write);
            Route::delete('{id}', [ResourceController::class, 'destroy'])->name('destroy')->defaults('resource', $resource)->whereNumber('id')->middleware($write);
        });
    }

});
