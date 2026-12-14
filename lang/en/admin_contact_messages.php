<?php

// Admin → Contact messages: the list, one message, and assigning it to a staff member (step 61,
// App\Http\Controllers\Admin\ContactController). The panel shows in English; Arabic in
// lang/ar/admin_contact_messages.php (same keys).
return [
    'title' => 'Contact messages',
    'intro' => 'Sent from the website\'s "Contact us" page. Opening a message marks it as read.',
    'intro_mine' => 'Messages from the website\'s "Contact us" page assigned to you to follow up. Opening a message marks it as read.',

    'filters' => [
        'label' => 'Show',
        'all' => 'All',
        'unread' => 'Unread (:count)',
        'mine' => 'Assigned to me (:count)',
        'unassigned' => 'Unassigned (:count)',
        'staff' => 'Assigned to',
        'staff_any' => 'Any staff member',
        'apply' => 'Filter',
    ],

    'columns' => [
        'from' => 'From',
        'message' => 'Message',
        'assigned_to' => 'Assigned To',
        'received' => 'Received',
        'actions' => 'Actions',
    ],

    'unassigned' => 'Unassigned',
    'new' => 'New',
    'open' => 'Open',
    'you' => '(you)',

    'empty' => [
        'all' => 'No messages yet.',
        'unread' => 'No unread messages.',
        'filtered' => 'No messages match these filters.',
        'mine' => 'No messages are assigned to you yet.',
    ],

    'show' => [
        'page_title' => 'Message from :name',
        'received_on' => 'Received :date',
        'email' => 'Email',
        'phone' => 'Phone',
        'received' => 'Received',
        'message' => 'Message',
        'whatsapp' => 'WhatsApp',
        'call' => 'Call',
        'reply' => 'Reply by email',
        'reply_subject' => 'Re: your message to Safer Cruise',
        'mark_unread' => 'Mark as unread',
        'delete' => 'Delete message',
        'delete_confirm' => 'Delete this message? This cannot be undone.',
    ],

    'assign' => [
        'heading' => 'Assign to Staff',
        'field' => 'Staff member',
        'none' => 'Unassigned',
        'row_label' => 'Assigned to, for the message from :name',
        'save' => 'Save',
        'help' => 'Any admin, supervisor or seller. They get a notification in the bell and can open this message, reply and mark it unread.',
        'by' => 'Assigned by :name on :date',
        'by_unknown' => 'Assigned on :date',
        'nobody' => 'Nobody is following this message up yet.',
        'saved' => 'Message assigned to :name.',
        'removed' => 'The message is no longer assigned to anyone.',
        'invalid' => 'Choose an admin, supervisor or seller.',
        'no_longer_staff' => ':name (no longer staff)',
    ],

    // Admin → Dashboard: the "Messages assigned to me" card
    'dashboard' => [
        'label' => 'Messages assigned to me',
        'unread' => ':count unread',
        'all_read' => 'All read',
        'open' => 'View messages',
    ],

    'status' => [
        'marked_unread' => 'Message marked as unread.',
        'deleted' => 'Message deleted.',
    ],

    // The bell and Notifications page (Admin\NotificationController)
    'notification' => [
        'message' => ':by assigned the message from :sender to you.',
        'filter' => 'Messages assigned to me',
        'kind' => 'Message assigned to me',
        'open' => 'Open message',
    ],
];
