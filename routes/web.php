<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Agent\BookingController as AgentBookingController;
use App\Http\Controllers\Agent\DashboardController as AgentDashboardController;
use App\Http\Controllers\Agent\DocumentController as AgentDocumentController;
use App\Http\Controllers\Agent\ReportController as AgentReportController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\AssistantReportController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CruiseController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PreBoardingGuideController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\TermsController;
use App\Http\Middleware\BlockBookingsWhenPaused;
use App\Http\Middleware\EnsureAgent;
use App\Support\AgentDocuments;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public site (legacy-html pages)
|--------------------------------------------------------------------------
*/
Route::get('/', [PageController::class, 'home'])->name('home');
// For search engines: public pages + bookable cruises (public/robots.txt points here)
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/ship', [PageController::class, 'ship'])->name('ship');
Route::get('/destinations', [PageController::class, 'destinations'])->name('destinations.index');
Route::get('/cruises', [PageController::class, 'catalog'])->name('cruises.index');
Route::get('/cruises/{cruise:slug}', [CruiseController::class, 'show'])->name('cruises.show');
// The cruise photo for the booking voucher and its PDF, from this site (App\Support\VoucherImage)
Route::get('/cruises/{cruise:slug}/voucher-photo.jpg', [CruiseController::class, 'voucherPhoto'])->middleware('throttle:60,1')->name('voucher.photo');

// Visas, check-in, prohibited items, kids policy: Admin → Cruise pages → Pre-boarding guide
Route::get('/pre-boarding-guide', PreBoardingGuideController::class)->name('guide');

// Terms & conditions and cancellation policy (config/cruise_terms.php): a page, and the sections for the pop-up
Route::get('/terms', [TermsController::class, 'show'])->name('terms.index');
Route::get('/terms/data', [TermsController::class, 'data'])->name('terms.data');

// Header USD / EGP switch (display only; App\Services\CurrencyService)
Route::post('/currency', CurrencyController::class)->middleware('throttle:30,1')->name('currency.update');

Route::post('/newsletter',[NewsletterController::class, 'store'])->middleware('throttle:10,1')->name('newsletter.store');

// Contact us: messages land in Admin → Contact messages
Route::get('/contact', [ContactController::class, 'show'])->name('contact');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,1')->name('contact.store');

// Become an agent: texts from Admin → Cruise pages, applications in Admin → Agents
Route::get('/agents', [AgentController::class, 'show'])->name('agents');
Route::post('/agents', [AgentController::class, 'store'])->middleware('throttle:5,1')->name('agents.store');

// Chat assistant (Claude + read-only tools, App\Services\Assistant): 10 messages a minute, 60 an hour per visitor
Route::post('/assistant/message', [AssistantController::class, 'message'])->middleware('throttle:assistant')->name('assistant.message');
// The chat's "Confirm booking" button (a booking prepared by the prepare_booking tool). Refused while bookings are
// paused (Admin → Cruises, App\Support\BookingPause), like the booking page's
Route::post('/assistant/booking', [AssistantController::class, 'book'])->middleware(['throttle:10,1', BlockBookingsWhenPaused::class])->name('assistant.booking');
Route::post('/assistant/reset', [AssistantController::class, 'reset'])->middleware('throttle:10,1')->name('assistant.reset');
// Reports the chat made for the signed-in user: Excel, print / PDF, save as template (owner only)
Route::middleware(['auth:web', 'throttle:30,1'])->prefix('assistant/reports/{report}')->name('assistant.reports.')->where(['report' => '[0-9]+'])->group(function () {
    Route::get('excel', [AssistantReportController::class, 'excel'])->name('excel');
    Route::get('print', [AssistantReportController::class, 'print'])->name('print');
    Route::post('template', [AssistantReportController::class, 'template'])->name('template');
});

// Booking: guests → review (payment plan, step 63) → confirm → EasyKash when online payment is on
Route::get('/booking', [BookingController::class, 'show'])->name('booking.show');
Route::post('/booking/promo', [BookingController::class, 'promo'])->middleware('throttle:20,1')->name('booking.promo');
// Step 48: "Claim" in the flash offer pop-up keeps the code in the session for the booking pages
Route::post('/flash-offer/claim', [BookingController::class, 'claimFlash'])->middleware('throttle:20,1')->name('flash.claim');
// Refused while bookings are paused (Admin → Cruises, App\Support\BookingPause); BookingService::confirm() checks again
Route::post('/booking/confirm', [BookingController::class, 'confirm'])->middleware(['throttle:10,1', BlockBookingsWhenPaused::class])->name('booking.confirm');
Route::get('/booking/{booking:reference}/confirmation', [BookingController::class, 'confirmation'])->name('booking.confirmation');
// Step 63, online payment (EasyKash): "Pay now" on the voucher, the guest's return from EasyKash, EasyKash's callback
Route::post('/booking/{booking:reference}/pay', [BookingController::class, 'pay'])->middleware('throttle:10,1')->name('booking.pay');
Route::get('/booking/{booking:reference}/payment/return', [BookingController::class, 'paymentReturn'])->middleware('throttle:30,1')->name('booking.payment.return');
Route::post('/payments/easykash/callback', [\App\Http\Controllers\EasyKashController::class, 'callback'])->middleware('throttle:120,1')->name('payments.easykash.callback');

/*
|--------------------------------------------------------------------------
| Sign in / account (dashboard.html)
|--------------------------------------------------------------------------
*/
// The website's sign-in uses the "web" guard explicitly; the admin panel has its own ("admin", bootstrap/app.php)
Route::middleware('guest:web')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:5,1');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:5,1');

    // Forgot password: emailed link (PasswordResetController)
    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLinkEmail'])->middleware('throttle:3,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
});
Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth:web')->name('logout');

/*
|--------------------------------------------------------------------------
| Agent portal (B2B): signed-in agents only (EnsureAgent)
|--------------------------------------------------------------------------
*/
// Their own bookings (bookings.agent_id), a request to reconfirm one cancelled for non-payment (the team restores it,
// App\Services\AgentReconfirm), and their reports (App\Services\AgentStatement)
Route::middleware(['auth:web', EnsureAgent::class])->prefix('agent')->name('agent.')->group(function () {
    // The dashboard: figures, the last months, what needs doing, next departures
    Route::get('/', AgentDashboardController::class)->name('dashboard');
    Route::get('/bookings', [AgentBookingController::class, 'index'])->name('bookings');
    Route::get('/bookings/{booking:reference}', [AgentBookingController::class, 'show'])->name('bookings.show');
    Route::post('/bookings/{booking:reference}/reconfirm', [AgentBookingController::class, 'reconfirm'])->middleware('throttle:5,1')->name('bookings.reconfirm');
    Route::get('/reports', AgentReportController::class)->name('reports');
    // Their company's commercial register and tax card (private files, App\Support\AgentDocuments): their own only
    Route::get('/documents', [AgentDocumentController::class, 'index'])->name('documents');
    Route::get('/documents/{document}', [AgentDocumentController::class, 'show'])->name('documents.show')->whereIn('document', AgentDocuments::names());
    Route::post('/documents/{document}', [AgentDocumentController::class, 'store'])->middleware('throttle:10,1')->name('documents.store')->whereIn('document', AgentDocuments::names());
});

Route::middleware('auth:web')->prefix('account')->name('account')->group(function () {
    Route::get('/', [AccountController::class, 'show']);
    Route::put('/profile', [AccountController::class, 'updateProfile'])->middleware('throttle:20,1')->name('.profile');
    // Low limit: the form checks the current password, so it must not allow guessing it
    Route::put('/password', [AccountController::class, 'updatePassword'])->middleware('throttle:5,1')->name('.password');
    Route::post('/favorites/{cruise:slug}', [AccountController::class, 'addFavorite'])->name('.favorites.store');
    Route::delete('/favorites/{cruise:slug}', [AccountController::class, 'removeFavorite'])->name('.favorites.destroy');
});
