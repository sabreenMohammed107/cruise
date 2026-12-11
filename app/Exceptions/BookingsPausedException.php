<?php

namespace App\Exceptions;

use App\Support\BookingPause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A booking refused because bookings are paused (App\Support\BookingPause): for the whole site (SCOPE_ALL) or for the
 * cruise being booked (SCOPE_CRUISE, Cruise::isBookingAvailable()). Thrown by Middleware\BlockBookingsWhenPaused and
 * by BookingService::confirm(); Laravel calls render() for the response:
 *
 *   - JSON / AJAX (booking.js, the chat, any API client): 423 Locked, with "message" in the page language (shown by
 *     SC.apiError), "reply" (read by assistant.js), "reason" ("booking_paused" or "cruise_booking_paused") and
 *     "messages" in both languages;
 *   - a plain form post: back to the previous page (the cruises list without one) with the notice as "status".
 */
class BookingsPausedException extends RuntimeException
{
    public const STATUS = 423;

    public function __construct(public readonly string $scope = BookingPause::SCOPE_ALL)
    {
        parent::__construct(BookingPause::message('en', $scope));
    }

    /** The notice in the page language. */
    public function notice(): string
    {
        return BookingPause::message(null, $this->scope);
    }

    public function reason(): string
    {
        return $this->scope === BookingPause::SCOPE_CRUISE ? 'cruise_booking_paused' : 'booking_paused';
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        $message = $this->notice();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'reply' => $message,
                'error' => true,
                'reason' => $this->reason(),
                'messages' => BookingPause::messages($this->scope),
            ], self::STATUS, ['Cache-Control' => 'private, no-store']);
        }

        return redirect()->to(url()->previous(route('cruises.index')))->with('status', $message);
    }

    /** Expected while an admin updates prices: not an error for the log. */
    public function report(): bool
    {
        return true;
    }
}
