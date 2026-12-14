<?php

namespace App\Notifications;

use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * In-panel notification (bell in layouts/admin): a contact message was assigned to this staff member by someone else
 * (step 61). Sent by Admin\ContactController::assign() (App\Services\StaffNotifier::contactMessageAssigned).
 *
 * Database channel only, not queued (see NewBookingCreatedNotification). The text is in the panel's language (English).
 */
class ContactMessageAssignedNotification extends Notification
{
    public function __construct(public ContactMessage $contactMessage, public User $assignedBy) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $message = $this->contactMessage;

        return [
            'type' => 'contact_message_assigned',
            'contact_message_id' => $message->id,
            'sender_name' => $message->name,
            'assigned_by' => $this->assignedBy->name,
            'url' => route('admin.contact-messages.show', $message),
            'message' => __('admin_contact_messages.notification.message', ['by' => $this->assignedBy->name, 'sender' => $message->name]),
        ];
    }
}
