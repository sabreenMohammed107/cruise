<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use App\Services\AgentStatement;
use App\Support\TestAccounts;
use Illuminate\View\View;

/**
 * An agent's statement (Admin → Agents → View): every booking they made at agent rates with its original price,
 * commission, net total, paid and due, and the totals. Cancelled bookings are listed but left out of the totals.
 * The commission is taken off the price at booking time (nothing is paid out to the agent), so "due" is what the agent
 * still owes.
 * The list and the edit form are the generic screens (Admin\Resources\AgentResource).
 */
class AgentController extends Controller
{
    public function show(User $agent): View
    {
        // Agents, and former agents who still have agent bookings
        abort_unless($agent->isAgent() || $agent->agentBookings()->exists(), 404);
        // The super admin's test accounts: for the super admin only (App\Support\TestAccounts)
        abort_if(in_array($agent->id, TestAccounts::hiddenFrom(request()->user()), true), 404);

        $bookings = $agent->agentBookings()->with(['sailing.cruise', 'cabinCategory', 'cabins.cabinCategory', 'agentTier'])->latest()->get();

        return view('admin.agents.show', [
            'agent' => $agent->load('agentTier'),
            'bookings' => $bookings,
            // The same figures as the agent's own reports page (agent portal)
            'totals' => AgentStatement::totals($bookings),
            // The promo column only when a booking used a code (cancelled ones too, as they are listed)
            'hasPromo' => $bookings->contains(fn (Booking $b) => (float) $b->discount_total > 0),
        ]);
    }
}
