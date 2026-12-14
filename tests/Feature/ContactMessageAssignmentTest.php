<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\User;
use App\Notifications\ContactMessageAssignedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Step 61: Admin → Contact messages assigned to staff members (admins, supervisors, sellers), with a notification in
 * the bell, list filters, and access for the person a message is assigned to.
 */
class ContactMessageAssignmentTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function staff(string $who): User
    {
        return User::where('email', "{$who}@safercruise.test")->firstOrFail();
    }

    private function message(string $name = 'Reem Alharbi'): ContactMessage
    {
        return ContactMessage::create([
            'name' => $name, 'email' => 'reem@example.com', 'phone_dial' => '+966', 'phone' => '501234567',
            'message' => 'Is the balcony cabin available on the December sailing?',
        ]);
    }

    public function test_an_admin_assigns_a_message_and_the_staff_member_is_notified(): void
    {
        $admin = $this->staff('admin');
        $seller = $this->staff('seller');
        $message = $this->message();
        $this->actingAs($admin, 'admin');
        $this->travelTo(now()->setTime(10, 30));

        $this->get(route('admin.contact-messages.show', $message))->assertOk()
            ->assertSee('Assign to Staff')->assertSee('Nobody is following this message up yet.')
            ->assertSee('<option value="'.$seller->id.'"', false);

        $this->from(route('admin.contact-messages.show', $message))
            ->patch(route('admin.contact-messages.assign', $message), ['assigned_to' => $seller->id])
            ->assertRedirect(route('admin.contact-messages.show', $message))
            ->assertSessionHas('status', "Message assigned to {$seller->name}.");

        $message->refresh();
        $this->assertSame($seller->id, $message->assigned_to);
        $this->assertSame($admin->id, $message->assigned_by);
        $this->assertTrue($message->assigned_at->equalTo(now()));
        $this->assertTrue($message->assignedTo->is($seller));
        $this->assertTrue($message->assignedBy->is($admin));

        // Shown on the page: who, by whom and when
        $this->get(route('admin.contact-messages.show', $message))
            ->assertSee('<option value="'.$seller->id.'" selected>', false)
            ->assertSee("Assigned by {$admin->name} on");

        // The bell of the seller: the sender's name and a link to the message
        $notification = $seller->notifications()->sole();
        $this->assertSame(ContactMessageAssignedNotification::class, $notification->type);
        $this->assertSame('contact_message_assigned', $notification->data['type']);
        $this->assertSame('Reem Alharbi', $notification->data['sender_name']);
        $this->assertSame(route('admin.contact-messages.show', $message), $notification->data['url']);
        $this->assertSame("{$admin->name} assigned the message from Reem Alharbi to you.", $notification->data['message']);

        $this->actingAs($seller, 'admin')->getJson(route('admin.notifications.index'))->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('items.0.type', 'contact_message_assigned')
            ->assertJsonPath('items.0.url', route('admin.contact-messages.show', $message));
        $this->get(route('admin.notifications.history', ['show' => 'contact_message_assigned']))->assertOk()
            ->assertSee('Messages assigned to me (1)')->assertSee('Reem Alharbi');
    }

    public function test_saving_the_same_person_again_or_oneself_sends_no_notification(): void
    {
        Notification::fake();
        $admin = $this->staff('admin');
        $supervisor = $this->staff('supervisor');
        $message = $this->message();
        $this->actingAs($supervisor, 'admin');

        $this->patch(route('admin.contact-messages.assign', $message), ['assigned_to' => $admin->id])->assertRedirect();
        $first = $message->fresh()->assigned_at;
        $this->travel(5)->minutes();
        $this->patch(route('admin.contact-messages.assign', $message), ['assigned_to' => $admin->id])->assertRedirect();
        $this->assertTrue($message->fresh()->assigned_at->equalTo($first));
        Notification::assertSentToTimes($admin, ContactMessageAssignedNotification::class, 1);

        // Taking it yourself: assigned, no bell
        $this->patch(route('admin.contact-messages.assign', $message), ['assigned_to' => $supervisor->id])->assertRedirect();
        $this->assertSame($supervisor->id, $message->fresh()->assigned_to);
        Notification::assertNotSentTo($supervisor, ContactMessageAssignedNotification::class);
    }

    public function test_unassigning_clears_the_assignment(): void
    {
        Notification::fake();
        $message = $this->message();
        $this->actingAs($this->staff('admin'), 'admin');
        $this->patch(route('admin.contact-messages.assign', $message), ['assigned_to' => $this->staff('seller')->id]);

        $this->patch(route('admin.contact-messages.assign', $message), ['assigned_to' => ''])
            ->assertSessionHas('status', 'The message is no longer assigned to anyone.');

        $message->refresh();
        $this->assertNull($message->assigned_to);
        $this->assertNull($message->assigned_by);
        $this->assertNull($message->assigned_at);
    }

    public function test_only_staff_can_be_chosen_and_only_admins_and_supervisors_assign(): void
    {
        $message = $this->message();
        $customer = User::create(['first_name' => 'Web', 'last_name' => 'Guest', 'email' => 'guest@example.com', 'password' => 'password1']);
        $this->actingAs($this->staff('admin'), 'admin');

        $this->patch(route('admin.contact-messages.assign', $message), ['assigned_to' => $customer->id])
            ->assertSessionHasErrors(['assigned_to' => 'Choose an admin, supervisor or seller.']);
        $this->patch(route('admin.contact-messages.assign', $message), ['assigned_to' => 999999])->assertSessionHasErrors('assigned_to');
        $this->assertNull($message->fresh()->assigned_to);

        // A seller, even with the message assigned to them, can't reassign it
        $seller = $this->staff('seller');
        $message->assignTo($seller, $this->staff('admin'));
        $this->actingAs($seller, 'admin')->patch(route('admin.contact-messages.assign', $message), ['assigned_to' => ''])->assertForbidden();
        $this->assertSame($seller->id, $message->fresh()->assigned_to);
        $this->get(route('admin.contact-messages.show', $message))->assertOk()->assertDontSee('name="assigned_to"', false);
    }

    public function test_the_assigned_seller_opens_replies_and_marks_the_message_unread(): void
    {
        $seller = $this->staff('seller');
        $mine = $this->message('Omar Mine');
        $other = $this->message('Lina Other');
        $mine->assignTo($seller, $this->staff('admin'));
        $this->actingAs($seller, 'admin');

        // Their list and sidebar: only their message, no assignment filters
        $this->get(route('admin.contact-messages.index'))->assertOk()
            ->assertSee('Omar Mine')->assertDontSee('Lina Other')
            ->assertSee('Unread (1)')->assertDontSee('data-filter="unassigned"', false)->assertDontSee('id="filter-assigned"', false)
            ->assertSee('My messages');

        $this->get(route('admin.contact-messages.show', $mine))->assertOk()
            ->assertSee('Reply by email')->assertSee('mailto:reem@example.com', false)->assertSee('Mark as unread')
            ->assertDontSee('Delete message');
        $this->assertTrue($mine->fresh()->is_read);

        $this->post(route('admin.contact-messages.unread', $mine))->assertRedirect(route('admin.contact-messages.index'));
        $this->assertFalse($mine->fresh()->is_read);

        $this->get(route('admin.contact-messages.show', $other))->assertForbidden();
        $this->delete(route('admin.contact-messages.destroy', $mine))->assertForbidden();
    }

    public function test_the_list_shows_who_and_filters_by_assignment(): void
    {
        $admin = $this->staff('admin');
        $seller = $this->staff('seller');
        $this->message('Unassigned Una');
        $this->travel(1)->minutes();
        $this->message('Mine Mona')->assignTo($admin, $admin);
        $this->travel(1)->minutes();
        $this->message('Seller Sami')->assignTo($seller, $admin);
        $this->actingAs($admin, 'admin');
        $index = fn (array $q = []) => $this->get(route('admin.contact-messages.index', $q))->assertOk();

        $index()->assertSee('Assigned To')->assertSeeInOrder(['Seller Sami', $seller->name, 'Mine Mona', $admin->name, 'Unassigned Una', 'Unassigned'])
            ->assertSee('Assigned to me (1)')->assertSee('Unassigned (1)')->assertSee('id="filter-assigned"', false);

        $index(['assigned' => 'me'])->assertSee('Mine Mona')->assertDontSee('Seller Sami')->assertDontSee('Unassigned Una');
        $index(['assigned' => 'none'])->assertSee('Unassigned Una')->assertDontSee('Mine Mona')->assertDontSee('Seller Sami');
        $index(['assigned' => (string) $seller->id])->assertSee('Seller Sami')->assertDontSee('Mine Mona')
            ->assertSee('<option value="'.$seller->id.'" selected>', false);
        // Combined with "Unread"; an unknown value shows everything
        ContactMessage::where('name', 'Seller Sami')->update(['is_read' => true]);
        $index(['assigned' => (string) $seller->id, 'unread' => 1])->assertDontSee('Seller Sami')->assertSee('No messages match these filters.');
        $index(['assigned' => 'nobody'])->assertSee('Seller Sami')->assertSee('Mine Mona')->assertSee('Unassigned Una');
    }

    public function test_assigning_right_from_the_list_without_opening_the_message(): void
    {
        Notification::fake();
        $admin = $this->staff('admin');
        $seller = $this->staff('seller');
        $message = $this->message();
        $this->actingAs($admin, 'admin');
        $list = route('admin.contact-messages.index', ['assigned' => 'none', 'page' => 1]);

        // Each row has its own picker, saved on change, and the list doesn't mark the message read
        $this->get($list)->assertOk()
            ->assertSee('action="'.route('admin.contact-messages.assign', $message).'"', false)
            ->assertSee('id="assign-'.$message->id.'"', false)
            ->assertSee('Assigned to, for the message from Reem Alharbi');
        $this->assertFalse($message->fresh()->is_read);

        // Back to the same list, its filters kept
        $this->from($list)->patch(route('admin.contact-messages.assign', $message), ['assigned_to' => $seller->id])
            ->assertRedirect($list)->assertSessionHas('status', "Message assigned to {$seller->name}.");
        $this->assertSame($seller->id, $message->fresh()->assigned_to);
        $this->assertFalse($message->fresh()->is_read);
        Notification::assertSentTo($seller, ContactMessageAssignedNotification::class);

        $this->get(route('admin.contact-messages.index'))->assertSee('<option value="'.$seller->id.'" selected>', false);

        // A seller's list shows the name, no picker
        $this->actingAs($seller, 'admin')->get(route('admin.contact-messages.index'))->assertOk()
            ->assertSee('Reem Alharbi')->assertDontSee('id="assign-'.$message->id.'"', false);
    }

    public function test_the_dashboard_counts_the_messages_assigned_to_me(): void
    {
        $admin = $this->staff('admin');
        $seller = $this->staff('seller');
        $this->message('One')->assignTo($seller, $admin);
        $this->message('Two')->assignTo($seller, $admin);
        $this->message('Three')->assignTo($admin, $admin);
        $this->message('Nobody');
        ContactMessage::where('name', 'One')->update(['is_read' => true]);
        $card = fn (string $html) => \Illuminate\Support\Str::between($html, 'data-my-messages', '</a>');

        // Seller: their 2 messages, 1 unread; the card opens their list
        $html = $this->actingAs($seller, 'admin')->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('href="'.route('admin.contact-messages.index').'"', $html);
        $this->assertStringContainsString('>2</p>', $card($html));
        $this->assertStringContainsString('Messages assigned to me', $card($html));
        $this->assertStringContainsString('1 unread', $card($html));

        // Admin: only theirs (1, unread), not everyone's; the card opens the "Assigned to me" filter
        $html = $this->actingAs($admin, 'admin')->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('href="'.e(route('admin.contact-messages.index', ['assigned' => 'me'])).'"', $html);
        $this->assertStringContainsString('>1</p>', $card($html));
        $this->assertStringContainsString('1 unread', $card($html));

        // All read: "All read"; none at all: just 0
        ContactMessage::query()->update(['is_read' => true]);
        $this->assertStringContainsString('All read', $card($this->get(route('admin.dashboard'))->getContent()));
        $html = $this->actingAs($this->staff('supervisor'), 'admin')->get(route('admin.dashboard'))->getContent();
        $this->assertStringContainsString('>0</p>', $card($html));
        $this->assertStringNotContainsString('data-my-messages-unread', $card($html));
    }

    public function test_removing_the_staff_member_leaves_the_message_unassigned(): void
    {
        $seller = $this->staff('seller');
        $message = $this->message();
        $message->assignTo($seller, $this->staff('admin'));

        $seller->delete();

        $this->assertNull($message->fresh()->assigned_to);
    }

    public function test_the_words_exist_in_arabic(): void
    {
        $en = require lang_path('en/admin_contact_messages.php');
        $ar = require lang_path('ar/admin_contact_messages.php');
        $this->assertSame(array_keys(\Illuminate\Support\Arr::dot($en)), array_keys(\Illuminate\Support\Arr::dot($ar)));

        app()->setLocale('ar');
        $this->assertSame('تعيين إلى موظف', __('admin_contact_messages.assign.heading'));
        $this->assertSame('غير معيّن', __('admin_contact_messages.unassigned'));
        $this->assertSame('المعيّنة لي (2)', __('admin_contact_messages.filters.mine', ['count' => 2]));
    }
}
