<?php

declare(strict_types=1);

return [
    'staffAccount'  => 'Staff accounts have no customer account. This is your profile; to shop, use a separate customer account with another e-mail.',
    'staffCheckout' => 'Staff accounts do not place orders. To shop, sign in with a separate customer account that uses another e-mail.',
    'admin'         => [
        'close'         => 'Close',
        'logout'        => 'Log out',
        'confirmTitle'  => 'Are you sure?',
        'confirm'       => 'Yes, continue',
        'cancel'        => 'Cancel',
        'requestFailed' => 'The action could not be completed. Please try again.',
        'noMatches'     => 'Nothing matches the filters.',
        'clearFilters'  => 'Clear filters',
        'actions'       => 'Actions',
        'status'        => 'Status',
        'pagination'    => [
            'label'    => 'Pages',
            'previous' => 'Previous',
            'next'     => 'Next',
            'page'     => 'Page {0} of {1}',
        ],
    ],
    // Parts of admin forms (docs/admin-ui.md, "Basics first")
    'form' => [
        'advanced'     => 'Advanced',
        'advancedHint' => 'optional, defaults are used otherwise',
    ],
    // Language tabs of admin forms (Core\Views\Admin\translation_tabs)
    'translations' => [
        'add'           => 'Add language',
        'remove'        => 'Remove translation',
        'removeConfirm' => 'Remove this translation? It is deleted when you save.',
        'optional'      => 'A translation is optional. Until there is one, the shop shows the text in the default language.',
        'hasErrors'     => 'This tab has errors',
    ],
    'lightbox' => [
        'title'     => 'Preview',
        'counter'   => '{0} / {1}',
        'original'  => 'Open the original in a new tab',
        'close'     => 'Close (Esc)',
        'prev'      => 'Previous',
        'next'      => 'Next',
        'zoom'      => 'Click to zoom',
        'download'  => 'Download',
        'document'  => 'Document preview',
        'noPreview' => 'This file has no preview. Download it instead.',
    ],
    'init' => [
        'version'       => 'IgniterShop {0}',
        'publishing'    => 'Publishing front-end assets…',
        'migrating'     => 'Running migrations…',
        'seeding'       => 'Seeding the base data (VAT, payments, shipping, legal pages)…',
        'devUsers'      => 'Seeding dev users (development only)…',
        'clearingCache' => 'Clearing cache…',
        'done'          => 'Application initialized.',
    ],
    // ICU date patterns for displayed dates (numeric, so they do not
    // depend on the locale a date object was created in)
    'formats' => [
        'date'            => 'dd/MM/yyyy',
        'dayMonth'        => 'dd/MM',
        'dateTime'        => 'dd/MM/yyyy HH:mm',
        'dateTimeSeconds' => 'dd/MM/yyyy HH:mm:ss',
        'timeSeconds'     => 'HH:mm:ss',
    ],
];
