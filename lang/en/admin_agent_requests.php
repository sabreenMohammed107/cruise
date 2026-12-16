<?php

// Admin → Agent requests (Admin\AgentRequestController, admin/agent-requests/*): the list's search, country filter
// and sort, and the password reset link for accepted agents (step 66). The panel shows in English; Arabic in
// lang/ar/admin_agent_requests.php (same keys).
return [
    'title' => 'Agent requests',
    'intro' => 'Applications from the website\'s "Become our agent" page.',
    'view_page' => 'View page',
    'edit_texts' => 'Edit page texts',
    'tabs_label' => 'Status',
    'all' => 'All',

    'filters' => [
        'label' => 'Search and filter agent requests',
        'search' => 'Search',
        'search_placeholder' => 'Company, contact name, email or mobile',
        'country' => 'Country',
        'any_country' => 'All countries',
        'sort' => 'Sort by',
        'sort_newest' => 'Newest first',
        'sort_oldest' => 'Oldest first',
        'sort_company' => 'Company name (A–Z)',
        'apply' => 'Search',
        'clear' => 'Clear',
        'results' => '{0} No requests match|{1} 1 request matches|[2,*] :count requests match',
    ],

    'columns' => [
        'company' => 'Company',
        'contact' => 'Contact',
        'status' => 'Status',
        'received' => 'Received',
        'actions' => 'Actions',
    ],
    'open' => 'Open',
    'empty' => 'No applications yet.',
    'empty_status' => 'No applications with this status.',
    'empty_search' => 'No applications match your search. Check the spelling, try part of the name, email or number, or clear the search.',

    'reset' => [
        'button' => 'Send password reset link',
        'lang' => 'Email language',
        'confirm' => 'Email a password reset link to :email? Their current password keeps working until they choose a new one.',
        'help' => 'Reset link: the agent chooses a new password (the link works for :minutes minutes). New password: a temporary password is made and emailed, and the current one stops working at once.',
        'sent' => 'A password reset link was emailed to :email. It arrives within a few minutes and works for :minutes minutes.',
        'throttled' => 'A reset link was sent to this agent less than a minute ago. Wait a minute before sending another.',
        'failed' => 'The reset link could not be sent: no website account has this email.',
        'no_account' => 'This application has no agent account.',
    ],
];
