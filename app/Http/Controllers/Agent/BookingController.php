<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\AgentReconfirm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Agent portal → Bookings (/agent/bookings): the bookings the signed-in agent made at agent rates (bookings.agent_id),
 * with where each stands and what is paid and still due; one booking with its payments; and the request to reconfirm
 * a booking cancelled for non-payment (App\Services\AgentReconfirm: the team restores it).
 * Another agent's booking, or a customer's, is a 404. Amounts are in USD, as booked.
 */
class BookingController extends Controller
{
    public const PER_PAGE = 20;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'stage' => ['nullable', Rule::in(Booking::STAGES)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $agent = $request->user();
        $stage = $filters['stage'] ?? null;
        $search = trim($filters['q'] ?? '');

        $bookings = $agent->agentBookings()
            ->with(['sailing.cruise', 'travellers'])
            ->when($stage, fn (Builder $q) => $q->atStage($stage))
            // The reference, the contact email, or a traveller's name ("Noura Alq": every word in the first or last name)
            ->when($search !== '', function (Builder $q) use ($search) {
                $like = fn (string $text) => '%'.addcslashes($text, '%_\\').'%';
                $words = preg_split('/\s+/', $search);
                $q->where(fn (Builder $q) => $q->where('reference', 'like', $like($search))
                    ->orWhere('contact_email', 'like', $like($search))
                    ->orWhereHas('travellers', function (Builder $t) use ($words, $like) {
                        foreach ($words as $word) {
                            $t->where(fn (Builder $t) => $t->where('first_name', 'like', $like($word))->orWhere('last_name', 'like', $like($word)));
                        }
                    }));
            })
            ->latest()
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Tabs: how many at each stage, over all of the agent's bookings
        $counts = $agent->agentBookings()->get(['id', 'status', 'amount_paid', 'grand_total'])->countBy(fn (Booking $b) => $b->stage());

        return view('agent.bookings.index', [
            'bookings' => $bookings,
            'stage' => $stage,
            'search' => $search,
            'counts' => $counts,
            'total' => $counts->sum(),
        ]);
    }

    public function show(Request $request, Booking $booking, AgentReconfirm $reconfirm): View
    {
        $this->own($request, $booking);
        $booking->load(['sailing.cruise.ship', 'cabins.cabinCategory', 'cabinCategory', 'travellers', 'payments']);

        return view('agent.bookings.show', [
            'booking' => $booking,
            'reconfirm' => $reconfirm->check($booking),
        ]);
    }

    public function reconfirm(Request $request, Booking $booking, AgentReconfirm $reconfirm): RedirectResponse
    {
        $this->own($request, $booking);
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:1000'],
            'accept_price_change' => ['nullable', 'boolean'],
        ]);

        $reconfirm->request($booking, $request->user(), $data['note'] ?? null, $request->boolean('accept_price_change'));

        return redirect()->route('agent.bookings.show', $booking)->with('status', __('agent.reconfirm.sent', ['ref' => $booking->reference]));
    }

    /** Only the agent's own bookings: anything else is not found. */
    private function own(Request $request, Booking $booking): void
    {
        abort_unless($booking->agent_id === $request->user()->id, 404);
    }
}
