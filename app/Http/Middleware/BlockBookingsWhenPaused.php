<?php

namespace App\Http\Middleware;

use App\Exceptions\BookingsPausedException;
use App\Support\BookingPause;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses booking requests while bookings are paused (App\Support\BookingPause): every route that makes a booking
 * (routes/web.php: booking.confirm, assistant.booking). Reading pages (GET) is never blocked here: the booking page shows
 * the notice itself. Checking a promo code (booking.promo) books nothing and stays open, so a stale booking page can't
 * drop the guest's claimed flash code. BookingService::confirm() checks again, whatever the route.
 */
class BlockBookingsWhenPaused
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && BookingPause::active()) {
            throw new BookingsPausedException;
        }

        return $next($request);
    }
}
