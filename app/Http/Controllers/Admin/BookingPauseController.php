<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cruise;
use App\Support\BookingPause;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Admin → Cruises, for admins and supervisors (gate manage-content):
 *   - update(): "Pause All Cruise Bookings (B2C & B2B Price Update Mode)", saved in site_settings
 *     (App\Support\BookingPause). The switch is at the top of the cruises list; the banner on every admin page.
 *   - cruise(): bookings paused for one cruise (cruises.is_booking_paused), the list's Pause / Resume button. The cruise
 *     form has the same checkbox. Saving the cruise drops the website's cached cruise list (AppServiceProvider).
 * Both apply from the next request: nothing to clear.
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

    public function cruise(Request $request, Cruise $cruise): RedirectResponse
    {
        $paused = (bool) $request->validate(['paused' => ['required', 'boolean']])['paused'];
        $cruise->forceFill(['is_booking_paused' => $paused])->save();

        return redirect()->to(url()->previous(route('admin.cruises.index')))
            ->with('status', __('admin_booking_pause.'.($paused ? 'cruise_saved_on' : 'cruise_saved_off'), ['cruise' => $cruise->name]));
    }
}
