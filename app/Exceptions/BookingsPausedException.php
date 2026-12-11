<?php

namespace App\Exceptions;

use App\Support\BookingPause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A booking refused because bookings are paused (App\Support\BookingPause). Thrown by
 * Middleware\BlockBookingsWhenPaused and by BookingService::confirm(); Laravel calls render() for the response:
 *
 *   - JSON / AJAX (booking.js, the chat, any API client): 423 Locked, with "message" in the page language (shown by
 *     SC.apiError), "reply" (read by assistant.js), "reason": "booking_paused" and "messages" in both languages;
 *   - a plain form post: back to the previous page (the cruises list without one) with the notice as "status".
 */
class BookingsPausedException extends RuntimeException
{
    public const STATUS = 423;

    public function __construct()
    {
        parent::__construct(BookingPause::message('en'));
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        $message = BookingPause::message();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'reply' => $message,
                'error' => true,
                'reason' => 'booking_paused',
                'messages' => BookingPause::messages(),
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
