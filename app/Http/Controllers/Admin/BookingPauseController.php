<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\BookingPause;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Admin → Cruises: "Pause All Cruise Bookings (B2C & B2B Price Update Mode)", for admins and supervisors
 * (gate manage-content). Saved in site_settings (App\Support\BookingPause); applies from the next request, nothing to
 * clear. The switch is at the top of the cruises list (admin/cruises/booking-pause); the banner on every admin page.
 */
class BookingPauseController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $paused = $request->validate(['paused' => ['required', 'boolean']])['paused'];
        BookingPause::set((bool) $paused, $request->user('admin'));

        return redirect()->to(url()->previous(route('admin.cruises.index')))
            ->with('status', __('admin_booking_pause.'.($paused ? 'saved_on' : 'saved_off')));
    }
}
