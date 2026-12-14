<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\User;
use App\Notifications\BookingAssignedNotification;
use App\Notifications\NewBookingCreatedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The bell in the admin panel: a new website booking notifies the staff who assign bookings (admins, supervisors),
 * an assignment notifies the person it was given to, and each staff member reads and marks only their own
 * notifications (Admin\NotificationController, App\Services\StaffNotifier).
 */
class StaffNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-30 10:00:00');
        Mail::fake();
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function make(string $email, UserRole $role, string $first = 'Test'): User
    {
        $user = User::create(['first_name' => $first, 'last_name' => $role->label(), 'email' => $email, 'password' => 'password1']);
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    private function book(): Booking
    {
        $ref = $this->postJson('/booking/confirm', [
            'sailing' => 'RSD-261213',
            'cabins' => [['cabin' => 'balcony', 'guests' => ['adult' => 2, 'child' => 0, 'infant' => 0], 'travellers' => [
                'adult-1' => ['first' => 'Noura', 'last' => 'Alqahtani', 'dob' => '1991-03-02', 'gender' => 'Female', 'nationality' => 'Saudi Arabia'],
                'adult-2' => ['first' => 'Khalid', 'last' => 'Alqahtani', 'dob' => '1988-07-19', 'gender' => 'Male', 'nationality' => 'Saudi Arabia'],
            ]]],
            'contact' => ['email' => 'noura@example.com', 'dial' => '+966', 'phone' => '055 123 4567'],
            'agreed' => true,
        ])->assertCreated()->json('reference');

        return Booking::where('reference', $ref)->firstOrFail();
    }

    private function booking(): Booking
    {
        $booking = Booking::where('reference', 'SC2611-K4P2Q')->firstOrFail();
        $booking->forceFill(['seller_id' => null])->save();

        return $booking;
    }

    private function assign(Booking $booking, ?User $to)
    {
        return $this->patch(route('admin.bookings.seller', $booking), ['seller_id' => $to?->id ?? ''])->assertSessionHasNoErrors();
    }

    // --- New booking ------------------------------------------------------------------------------------------

    public function test_a_website_booking_notifies_admins_and_supervisors_but_not_sellers_or_customers(): void
    {
        Notification::fake();
        $admin = $this->user('admin@safercruise.test');
        $supervisor = $this->user('supervisor@safercruise.test');
        $otherSupervisor = $this->make('sup2@example.com', UserRole::Supervisor);
        $seller = $this->user('seller@safercruise.test');
        $customer = $this->user('reem@example.com');
        $agent = $this->make('agent@example.com', UserRole::Agent);

        $booking = $this->book();

        foreach ([$admin, $supervisor, $otherSupervisor] as $staff) {
            Notification::assertSentTo($staff, NewBookingCreatedNotification::class, function ($n, $channels) use ($booking, $staff) {
                $data = $n->toArray($staff);

                return $channels === ['database']
                    && $data['type'] === 'new_booking'
                    && $data['booking_reference'] === $booking->reference
                    && $data['cruise_name'] === $booking->sailing->cruise->name
                    && $data['customer_name'] === 'Noura Alqahtani'
                    && $data['grand_total'] === (float) $booking->grand_total
                    && $data['currency'] === 'USD'
                    && $data['url'] === route('admin.bookings.show', $booking->reference)
                    && str_starts_with($data['message'], "New booking {$booking->reference}: Noura Alqahtani, {$booking->sailing->cruise->name}, $");
            });
        }
        foreach ([$seller, $customer, $agent] as $notStaff) {
            Notification::assertNotSentTo($notStaff, NewBookingCreatedNotification::class);
        }
    }

    public function test_the_notification_is_stored_and_shown_in_the_bell(): void
    {
        $admin = $this->user('admin@safercruise.test');
        $booking = $this->book();

        $this->assertSame(1, $admin->unreadNotifications()->count());
        $this->assertSame(0, $this->user('seller@safercruise.test')->notifications()->count());

        $this->actingAs($admin, 'admin')->getJson(route('admin.notifications.index'))->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('items.0.type', 'new_booking')
            ->assertJsonPath('items.0.booking_reference', $booking->reference)
            ->assertJsonPath('items.0.url', route('admin.bookings.show', $booking->reference))
            ->assertJsonPath('items.0.read', false);

        // The bell in the top bar, with its unread badge and the poller script
        $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('id="admin-notifications"', false)
            ->assertSee('assets/js/admin-notifications.js?v=', false)
            ->assertSeeInOrder(['data-notif-badge', '>1</span>'], false);
    }

    public function test_a_notification_failure_never_stops_the_booking(): void
    {
        Schema::drop('notifications');

        $booking = $this->book();

        $this->assertNotNull($booking->confirmed_at);
    }

    // --- Assignment -------------------------------------------------------------------------------------------

    public function test_assigning_a_booking_notifies_the_person_it_is_given_to(): void
    {
        Notification::fake();
        $admin = $this->user('admin@safercruise.test');
        $supervisor = $this->user('supervisor@safercruise.test');
        $seller = $this->user('seller@safercruise.test');
        $booking = $this->booking();

        $this->actingAs($admin, 'admin');
        $this->assign($booking, $seller);

        Notification::assertSentTo($seller, BookingAssignedNotification::class, function ($n, $channels) use ($booking, $admin, $seller) {
            $data = $n->toArray($seller);

            return $channels === ['database']
                && $data['type'] === 'booking_assigned'
                && $data['booking_reference'] === 'SC2611-K4P2Q'
                && $data['cruise_name'] === $booking->sailing->cruise->name
                && $data['assigned_by'] === $admin->name
                && $data['url'] === route('admin.bookings.show', 'SC2611-K4P2Q')
                && $data['message'] === "{$admin->name} assigned booking SC2611-K4P2Q ({$booking->sailing->cruise->name}) to you.";
        });
        Notification::assertSentToTimes($seller, BookingAssignedNotification::class, 1);

        // Saved again to the same person: nothing new
        $this->assign($booking, $seller);
        Notification::assertSentToTimes($seller, BookingAssignedNotification::class, 1);

        // A supervisor gives it to an admin: the admin is told
        $this->actingAs($supervisor, 'admin');
        $this->assign($booking, $admin);
        Notification::assertSentTo($admin, BookingAssignedNotification::class, fn ($n) => $n->toArray($admin)['assigned_by'] === $supervisor->name);
        Notification::assertNotSentTo($supervisor, BookingAssignedNotification::class);
    }

    public function test_no_notification_when_assigning_to_oneself_or_unassigning(): void
    {
        Notification::fake();
        $admin = $this->user('admin@safercruise.test');
        $seller = $this->user('seller@safercruise.test');
        $booking = $this->booking();

        $this->actingAs($admin, 'admin');
        $this->assign($booking, $admin);
        $this->assertSame($admin->id, $booking->fresh()->seller_id);

        $this->assign($booking, null);
        $this->assertNull($booking->fresh()->seller_id);

        Notification::assertNothingSentTo($admin);
        Notification::assertNothingSentTo($seller);
        Notification::assertNotSentTo($this->user('supervisor@safercruise.test'), BookingAssignedNotification::class);
    }

    // --- The bell's endpoints ---------------------------------------------------------------------------------

    public function test_a_seller_sees_only_their_own_notifications_and_cannot_mark_someone_elses(): void
    {
        $admin = $this->user('admin@safercruise.test');
        $seller = $this->user('seller@safercruise.test');
        $booking = $this->booking();

        $this->actingAs($admin, 'admin');
        $this->assign($booking, $seller);
        $admin->notify(new NewBookingCreatedNotification($booking));
        $adminNote = $admin->notifications()->firstOrFail();

        $this->actingAs($seller, 'admin');
        $this->getJson(route('admin.notifications.index'))->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.type', 'booking_assigned')
            ->assertJsonMissing(['id' => $adminNote->id]);

        // Another person's notification: 404, and it stays unread
        $this->postJson(route('admin.notifications.read', $adminNote->id))->assertNotFound();
        $this->assertNull($adminNote->fresh()->read_at);

        // Mark all as read: only the seller's own
        $this->postJson(route('admin.notifications.read-all'))->assertOk()->assertJsonPath('unread_count', 0);
        $this->assertNull($adminNote->fresh()->read_at);
        $this->assertSame(0, $seller->unreadNotifications()->count());
    }

    public function test_mark_one_and_mark_all_as_read(): void
    {
        $admin = $this->user('admin@safercruise.test');
        $booking = $this->booking();
        foreach (range(1, 3) as $i) {
            $admin->notify(new NewBookingCreatedNotification($booking));
        }
        [$one, $two, $three] = $admin->notifications()->get()->all();

        $this->actingAs($admin, 'admin');
        $this->postJson(route('admin.notifications.read', $one->id))->assertOk()->assertJsonPath('unread_count', 2);
        $this->assertNotNull($one->fresh()->read_at);
        $this->assertNull($two->fresh()->read_at);

        $this->getJson(route('admin.notifications.index'))->assertJsonPath('unread_count', 2)->assertJsonCount(3, 'items');

        $this->postJson(route('admin.notifications.read-all'))->assertOk()->assertJsonPath('unread_count', 0);
        $this->assertSame(0, DatabaseNotification::whereNull('read_at')->count());
        $this->assertNotNull($three->fresh()->read_at);

        // An id that isn't a notification
        $this->postJson(route('admin.notifications.read', '9d5a0c2e-0000-4000-8000-000000000000'))->assertNotFound();
    }

    public function test_the_list_holds_the_latest_15(): void
    {
        $admin = $this->user('admin@safercruise.test');
        $booking = $this->booking();
        foreach (range(1, 18) as $i) {
            $admin->notify(new NewBookingCreatedNotification($booking));
        }

        $this->actingAs($admin, 'admin')->getJson(route('admin.notifications.index'))
            ->assertJsonPath('unread_count', 18)->assertJsonCount(15, 'items');
    }

    // --- History page and clean-up ----------------------------------------------------------------------------

    public function test_the_history_page_lists_my_notifications_with_filters_and_pages(): void
    {
        $admin = $this->user('admin@safercruise.test');
        $seller = $this->user('seller@safercruise.test');
        $booking = $this->booking();
        foreach (range(1, 26) as $i) {
            $admin->notify(new NewBookingCreatedNotification($booking));
        }
        $supervisor = $this->user('supervisor@safercruise.test');
        $admin->notify(new BookingAssignedNotification($booking, $supervisor));
        $seller->notify(new BookingAssignedNotification($booking, $admin));
        $admin->notifications()->where('type', NewBookingCreatedNotification::class)->limit(3)->get()->each->markAsRead();

        $this->actingAs($admin, 'admin');
        // The bell links to it
        $this->get(route('admin.dashboard'))->assertSee(route('admin.notifications.history'), false)->assertSee('View all notifications');

        $page = $this->get(route('admin.notifications.history'))->assertOk()
            ->assertSee('All (27)')->assertSee('Unread (24)')->assertSee('New bookings (26)')->assertSee('Bookings assigned to me (1)')
            ->assertSee('Read notifications are kept 90 days.');
        $this->assertSame(25, substr_count($page->getContent(), 'data-notif-id='));
        $this->assertSame(2, substr_count($this->get(route('admin.notifications.history', ['page' => 2]))->getContent(), 'data-notif-id='));

        $this->get(route('admin.notifications.history', ['show' => 'booking_assigned']))->assertOk()
            ->assertSee("{$supervisor->name} assigned booking SC2611-K4P2Q")->assertSee('All (27)')
            ->assertDontSee('New booking SC2611-K4P2Q')->assertDontSee("{$admin->name} assigned booking");
        $this->get(route('admin.notifications.history', ['show' => 'unread']))->assertOk()->assertSee('data-read="0"', false)->assertDontSee('data-read="1"', false);
        $this->get(route('admin.notifications.history', ['show' => 'nope']))->assertSessionHasErrors('show');

        // Mark all as read from the page: back with a message (the seller's stays unread)
        $this->from(route('admin.notifications.history'))->post(route('admin.notifications.read-all'))
            ->assertRedirect(route('admin.notifications.history'))->assertSessionHas('status', '24 notifications marked as read.');
        $this->assertSame(0, $admin->unreadNotifications()->count());
        $this->assertSame(1, $seller->unreadNotifications()->count());

        // A seller's page has only the seller's
        $this->actingAs($seller, 'admin')->get(route('admin.notifications.history'))->assertOk()
            ->assertSee('All (1)')->assertSee("{$admin->name} assigned booking SC2611-K4P2Q");
    }

    public function test_old_read_notifications_are_pruned_and_unread_ones_kept(): void
    {
        $admin = $this->user('admin@safercruise.test');
        $booking = $this->booking();
        $make = function (int $daysAgo, bool $read) use ($admin, $booking) {
            $before = DatabaseNotification::pluck('id');
            $admin->notify(new NewBookingCreatedNotification($booking));
            $n = DatabaseNotification::whereNotIn('id', $before)->sole();
            $n->forceFill(['created_at' => now()->subDays($daysAgo), 'read_at' => $read ? now()->subDays($daysAgo) : null])->save();

            return $n->id;
        };
        $oldRead = $make(91, true);
        $oldUnread = $make(200, false);
        $recentRead = $make(30, true);

        $this->artisan('notifications:prune')->expectsOutput('Deleted 1 read notification(s) older than 90 days.')->assertSuccessful();
        $left = DatabaseNotification::pluck('id')->all();
        $this->assertNotContains($oldRead, $left);
        $this->assertContains($oldUnread, $left);
        $this->assertContains($recentRead, $left);

        // 0 = keep everything
        config(['cruise.notifications_keep_days' => 0]);
        $this->travel(400)->days();
        $this->artisan('notifications:prune')->assertSuccessful();
        $this->assertCount(2, DatabaseNotification::all());
    }

    public function test_signed_out_gets_401(): void
    {
        $this->getJson(route('admin.notifications.index'))->assertUnauthorized();
        $this->postJson(route('admin.notifications.read-all'))->assertUnauthorized();
    }
}
