@use('App\Support\Format')
{{-- $assignees (AppServiceProvider): admins and supervisors get an "Assigned to" picker on each row (admins,
     supervisors, sellers); sellers just see the name.
     $reconfirmChecks (Reconfirm requests tab only, else null): App\Services\AgentReconfirm::check() by booking id, for
     the "Request" column: when the agent asked, today's price against the booked one, and what stands in the way. --}}
@php
  $reconfirmChecks ??= null;
  $cairo = fn ($date) => $date?->copy()->setTimezone(config('cruise.hold_timezone'));
@endphp
<div class="overflow-x-auto">
  <table class="w-full text-sm">
    <thead class="bg-ocean-50 text-ocean-800">
      <tr>
        <th class="text-start font-semibold p-3">Reference</th>
        <th class="text-start font-semibold p-3">Sailing</th>
        <th class="text-start font-semibold p-3">Guests</th>
        <th class="text-end font-semibold p-3">Total</th>
        <th class="text-end font-semibold p-3">Due</th>
        <th class="text-start font-semibold p-3">Status</th>
        @if ($reconfirmChecks !== null)
          <th class="text-start font-semibold p-3">Request</th>
        @endif
        <th class="text-start font-semibold p-3">Assigned to</th>
        <th class="text-start font-semibold p-3">Booked</th>
      </tr>
    </thead>
    <tbody>
      @forelse ($bookings as $b)
        <tr class="border-t border-line hover:bg-page">
          <td class="p-3"><a href="{{ route('admin.bookings.show', $b) }}" class="font-bold text-ocean-700 hover:underline tabular">{{ $b->reference }}</a><p class="text-xs text-muted">{{ $b->contact_email }}</p>
            {{-- Channel: agent (company · type at booking time) or B2C --}}
            @if ($b->isAgentBooking())
              <span class="inline-flex items-center gap-1 mt-1 rounded-full bg-[#E8F6EF] text-[#12805C] text-xs font-semibold px-2 py-0.5" title="Booked by an agent at agent rates">
                Agent · {{ $b->agent?->company_name ?: ($b->agent?->name ?? 'deleted account') }}@if ($b->agentTier) · {{ $b->agentTier->name }}@endif
              </span>
            @else
              <span class="inline-block mt-1 rounded-full bg-ocean-50 text-ocean-700 text-xs font-semibold px-2 py-0.5" title="Customer or guest checkout, public prices">B2C</span>
            @endif
          </td>
          <td class="p-3">{{ $b->sailing->cruise->name }}<p class="text-xs text-muted">{{ Format::date($b->sailing->departure_date) }} · {{ $b->cabinSummary() }}</p></td>
          <td class="p-3 whitespace-nowrap">{{ Format::guests($b->adults, $b->children, $b->infants) }}</td>
          <td class="p-3 text-end tabular">{{ Format::money($b->grand_total) }}@if ((float) $b->agent_discount_total > 0)<p class="text-xs font-semibold text-[#12805C] whitespace-nowrap" title="Agent commission, already taken off the total">Commission {{ Format::money($b->agent_discount_total, 2) }}</p>@endif @if ($b->inDisplayCurrency())<p class="text-xs font-semibold text-[#5B2A86] whitespace-nowrap" title="What the guest saw, at the rate of the booking day">{{ $b->money($b->grand_total) }}</p>@endif</td>
          <td class="p-3 text-end tabular font-bold">{{ $b->status === \App\Enums\BookingStatus::Cancelled ? '—' : Format::money($b->amountDue()) }}
            {{-- Step 63: a deposit booking's balance is due by this date --}}
            @if ($b->isDepositPlan() && $b->balance_due_date && $b->status !== \App\Enums\BookingStatus::Cancelled && $b->amountDue() > 0)
              <p class="text-xs font-semibold whitespace-nowrap {{ $b->balanceDatePassed() ? 'text-[#C42F2F]' : 'text-muted' }}" title="Deposit booking: balance due 60 days before departure" data-balance-due>by {{ Format::date($b->balance_due_date) }}</p>
            @endif
          </td>
          <td class="p-3"><div class="flex flex-wrap gap-1">@include('admin.partials.badge', ['status' => $b])@include('admin.partials.badge', ['status' => $b->payment_status])@include('admin.partials.currency-tag', ['booking' => $b])@if ($b->reconfirm_requested_at && $b->status === \App\Enums\BookingStatus::Cancelled)<span class="tag tag-sun" data-reconfirm-tag>Reconfirm requested</span>@endif</div></td>
          @if ($reconfirmChecks !== null)
            @php
              $check = $reconfirmChecks[$b->id] ?? null;
              $price = $check['price'] ?? null;
            @endphp
            <td class="p-3 min-w-56" data-reconfirm-row="{{ $b->reference }}">
              @if ($b->reconfirm_requested_at)
                <p class="font-semibold whitespace-nowrap" title="Cairo time">Asked {{ Format::date($cairo($b->reconfirm_requested_at), 'j M, H:i') }}</p>
                <p class="text-xs text-muted">{{ $b->reconfirm_requested_at->diffForHumans() }}</p>
              @endif
              <div class="mt-1 flex flex-wrap gap-1">
                @if (($check['reason'] ?? null) === 'blocked')
                  <span class="tag bg-[#FDF0F0] text-[#8E1F1F]" data-reconfirm-blocked title="The sailing has departed or was cancelled">Can't be restored</span>
                @elseif (! $price)
                  <span class="tag tag-sun" data-reconfirm-price="unknown" title="A cabin type is no longer offered on this sailing">Price unknown</span>
                @elseif ($check['priceChanged'])
                  <span class="tag tag-sun tabular" data-reconfirm-price="changed" title="{{ Format::money($price['old'], 2) }} when booked, {{ Format::money($price['new'], 2) }} today">Price changed {{ ($price['diff'] > 0 ? '+' : '').Format::money($price['diff'], 2) }}</span>
                @else
                  <span class="tag tag-lagoon tabular" data-reconfirm-price="same" title="Today's price is the booked price">Same price {{ Format::money($price['new'], 2) }}</span>
                @endif
                @if ($check['unavailable'] ?? false)
                  <span class="tag bg-[#FDF0F0] text-[#8E1F1F]" data-reconfirm-unavailable>Cabins not available</span>
                @endif
              </div>
              @if ($b->reconfirm_request_note)
                <p class="mt-1 text-xs text-muted line-clamp-2" title="{{ $b->reconfirm_request_note }}">“{{ $b->reconfirm_request_note }}”</p>
              @endif
            </td>
          @endif
          <td class="p-3">
            @if ($assignees->isNotEmpty())
              <form method="POST" action="{{ route('admin.bookings.seller', $b) }}">
                @csrf @method('PATCH')
                <label for="seller-{{ $b->id }}" class="sr-only">Assigned to, for {{ $b->reference }}</label>
                <select id="seller-{{ $b->id }}" name="seller_id" onchange="this.form.submit()" class="field !py-1.5 !px-2 !w-auto text-xs min-w-32">
                  <option value="">Unassigned</option>
                  @include('admin.bookings.assignee-options', ['selected' => $b->seller_id, 'assignedUser' => $b->seller])
                </select>
                <noscript><button class="btn btn-ghost btn-sm">Save</button></noscript>
              </form>
            @else
              <span class="{{ $b->seller ? 'font-semibold' : 'text-muted' }}">{{ $b->seller?->name ?? 'Unassigned' }}</span>
            @endif
          </td>
          <td class="p-3 whitespace-nowrap text-muted">{{ Format::date($b->confirmed_at ?? $b->created_at, 'j M, H:i') }}</td>
        </tr>
      @empty
        <tr><td colspan="{{ $reconfirmChecks !== null ? 9 : 8 }}" class="p-8 text-center text-muted">{{ $empty ?? 'No bookings match.' }}</td></tr>
      @endforelse
    </tbody>
  </table>
</div>
