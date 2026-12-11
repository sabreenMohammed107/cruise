<?php

namespace App\Http\Middleware;

use App\Exceptions\BookingsPausedException;
use App\Models\Sailing;
use App\Support\BookingPause;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses booking requests while bookings are paused (App\Support\BookingPause): for the whole site, or for the cruise
 * of the sailing in the request ("sailing": its code, as the booking page sends it). On every route that makes a
 * booking (routes/web.php: booking.confirm, assistant.booking; the chat's sailing is in its saved draft, so only
 * BookingService sees it). Reading pages (GET) is never blocked here: the pages show the notice themselves. Checking
 * a promo code (booking.promo) books nothing and stays open, so a stale booking page can't drop the guest's claimed
 * flash code. BookingService::confirm() checks both again, whatever the route.
 */
class BlockBookingsWhenPaused
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $code = $request->input('sailing');
        $cruise = is_string($code) && $code !== '' ? Sailing::with('cruise')->where('code', $code)->first()?->cruise : null;
        if ($scope = BookingPause::refusal($cruise)) {
            throw new BookingsPausedException($scope);
        }

        return $next($request);
    }
}
