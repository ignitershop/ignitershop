<?php

declare(strict_types=1);

return [
    'invalidDriver' => 'Payment type "{0}" is not available.',
    'unknownMethod' => 'Payment method "{0}" does not exist or is not active.',
    'bankTransfer'  => [
        'instructions' => 'Please pay the order total by bank transfer within {due_days, plural, one {# day} other {# days}}. Quote the payment reference {reference} with it.',
        'beneficiary'  => 'Beneficiary',
        'iban'         => 'IBAN',
        'bic'          => 'BIC (SWIFT)',
        'reference'    => 'Payment reference',
        'amount'       => 'Amount',
    ],
    'paymentQr' => [
        'note' => 'Order {0}',
    ],
    'cashOnDelivery' => [
        'instructions' => 'You pay the order total to the courier when the parcel arrives.',
    ],
    'drivers' => [
        'bankTransfer'   => 'Bank transfer',
        'cashOnDelivery' => 'Cash on delivery',
    ],
    'admin' => [
        'nav'              => 'Payments',
        'title'            => 'Payment methods',
        'new'              => 'New payment method',
        'empty'            => 'No payment methods yet.',
        'created'          => 'The payment method was created.',
        'updated'          => 'The payment method was saved.',
        'save'             => 'Save',
        'cancel'           => 'Cancel',
        'formHasErrors'    => 'The form has errors.',
        'status'           => 'Status',
        'active'           => 'Active',
        'inactive'         => 'Inactive',
        'driverNotAllowed' => 'This payment type is no longer available, so it cannot be changed.',
        'allShipping'      => 'all',
        'restrictShipping' => 'Only with the selected shipping methods',
        'fields'           => [
            'name'                   => 'Name',
            'description'            => 'Description',
            'code'                   => 'Code',
            'driver'                 => 'Type',
            'fee'                    => 'Fee incl. VAT',
            'allowed_shipping_codes' => 'Allowed shipping',
            'position'               => 'Position',
            'is_active'              => 'Active',
        ],
        'placeholders' => [
            'name'        => 'Bank transfer',
            'description' => 'Pay to our account; we ship once the payment arrives.',
            'code'        => 'bank_transfer',
            'fee'         => '1.50',
            'position'    => '10',
        ],
        'hints' => [
            'fee'             => 'In the shop\'s currency incl. VAT, e.g. 1.50.',
            'code'            => 'Leave it empty and it is made from the name. Lower-case letters, digits and underscores; it cannot be changed later.',
            'allowedShipping' => 'Unless ticked above, the method works with every shipping method. Cash on delivery, for example, makes no sense with a pickup (cash taken on site may need a cash register).',
        ],
        'validation' => [
            'driverLocked'    => 'This method\'s type is no longer available, so it cannot be changed.',
            'driver'          => 'Choose a type from the list.',
            'code'            => 'The code may contain only lower-case letters, digits and underscores.',
            'allowedShipping' => 'Choose at least one existing shipping method.',
            'defaultName'     => 'The name in the default language is required.',
        ],
    ],
    'notice' => [
        'title'  => 'Bank transfer has no account set',
        'text'   => 'Bank transfer is enabled, but no IBAN is set, so customers cannot choose it. Enter the IBAN in Settings › Company details (or set payments.bankIban in .env).',
        'action' => 'Set the IBAN',
    ],
    'coverage' => [
        'methods' => 'Payment methods',
    ],
    // The default methods php spark app:init seeds, in every language
    'seed' => [
        'bankTransfer'   => ['name' => 'Bank transfer', 'description' => 'Pay in advance to our account. We ship once the payment arrives.'],
        'cashOnDelivery' => ['name' => 'Cash on delivery', 'description' => 'Pay in cash or by card when the parcel arrives.'],
    ],
];
