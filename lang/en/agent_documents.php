<?php

// An agent's commercial register and tax card (App\Support\AgentDocuments): the file fields on "Become an agent", in the
// agent portal and in the admin panel, and what the panel says about them. The portal page's own words:
// lang/en/agent.php (documents). Arabic: lang/ar/agent_documents.php (same keys).
return [
    'labels' => [
        'commercial_register' => 'Commercial register',
        'tax_card' => 'Tax card',
    ],

    // The file field (partials/file-field.blade.php, assets/js/file-fields.js)
    'choose' => 'Choose a file or drop it here',
    'replace' => 'Choose a file to replace the current one',
    'hint' => "PDF, JPG or PNG, up to :max\u{00A0}MB",
    'again' => 'Please choose this file again: the page can\'t keep it after a mistake.',
    'private' => 'These files are private: only our team can open them.',
    'sending' => 'Uploading…',
    'size' => [
        'kb' => ':size KB',
        'mb' => ':size MB',
    ],

    // :document is a label from above, in small letters
    'errors' => [
        'required' => 'Please upload the :document (PDF or photo).',
        'mimes' => 'The :document must be a PDF, JPG or PNG file.',
        'max' => 'The :document file is too large: the limit is :max MB. Please choose a smaller file.',
        'uploaded' => 'The :document did not reach us; it is probably larger than :max MB. Please choose a smaller file.',
        'failed' => 'The :document could not be saved. Please try again.',
        'too_large' => 'The files are too large to send together (about :max MB at once). Please choose smaller files.',
        'refused' => 'The files are too large to send. Please choose smaller files.',
        'busy' => 'Too many attempts. Please wait a minute, then send it again.',
        'offline' => 'Your application could not be sent. Check your connection or choose smaller files, then try again: your details are still here.',
    ],

    // Admin → Agents → Agent requests: the Approve button and App\Services\AgentAccounts. The panel shows both languages.
    'approval_blocked' => 'This agent can\'t be approved before the commercial register and the tax card are uploaded.',

    'admin' => [
        'title' => 'Company documents',
        'private' => 'Private files: opened by admins only, and by the agent in their own account.',
        'preview' => 'Preview',
        'download' => 'Download',
        'missing' => 'Not uploaded',
        'upload' => 'Upload',
        'replace' => 'Replace',
        'for_applicant' => 'If the applicant sends a document by email or WhatsApp, upload it here for them.',
        'approved_without' => 'This application was approved before the documents were asked for.',
        'on_account' => 'The documents on the agent\'s account',
        'from_before' => 'Agents who joined before the documents were asked for keep their account as it is. Add the files with Edit, or the agent can upload them in the agent portal under Company documents.',
        'form_new' => 'Both are needed to add an agent.',
        'form_edit' => 'Choose a file only to add or replace a document.',
    ],
];
