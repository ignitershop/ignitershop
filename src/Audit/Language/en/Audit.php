<?php

declare(strict_types=1);

return [
    'nav'         => 'Change history',
    'title'       => 'Change history',
    'empty'       => 'No entries.',
    'filter'      => 'Filter',
    'allUsers'    => 'All users',
    'allSubjects' => 'All subjects',
    'system'      => 'system',
    'total'       => '{0, plural, one {# entry} other {# entries}} in total',
    'fields'      => [
        'date'      => 'Date',
        'user'      => 'User',
        'action'    => 'Action',
        'subject'   => 'Subject',
        'subjectId' => 'Subject ID',
        'changes'   => 'Changes',
        'ip'        => 'IP address',
        'dateFrom'  => 'From',
        'dateTo'    => 'To',
    ],
    'placeholders' => [
        'subjectId' => 'ID',
    ],
    'subjects' => [
        'product'         => 'Product',
        'product_variant' => 'Variant',
        'category'        => 'Category',
        'page'            => 'Page',
        'order'           => 'Order',
        'customer'        => 'Customer',
        'withdrawal'      => 'Withdrawal',
        'complaint'       => 'Complaint',
        'inquiry'         => 'Made-to-measure request',
        'settings'        => 'Settings',
        'user'            => 'User',
        'shipping_method' => 'Shipping method',
        'payment_method'  => 'Payment method',
        'tax_class'       => 'Tax class',
    ],
    'actions' => [
        'product' => [
            'created' => 'Product created',
            'updated' => 'Product edited',
            'deleted' => 'Product archived',
        ],
        'product_variant' => [
            'created' => 'Variant created',
            'updated' => 'Variant edited',
            'deleted' => 'Variant deleted',
        ],
        'category' => [
            'created' => 'Category created',
            'updated' => 'Category updated',
            'deleted' => 'Category deleted',
        ],
        'page' => [
            'created' => 'Page created',
            'updated' => 'Page edited',
            'deleted' => 'Page deleted',
        ],
        'order' => [
            'status'         => 'Order status changed',
            'payment'        => 'Payment status changed',
            'shipment'       => 'Shipment created',
            'refund'         => 'Refunded through the payment gateway',
            'refundResolved' => 'Refund with an unknown result settled after checking the gateway',
            'note'           => 'Internal note added',
            'noteDeleted'    => 'Internal note deleted',
            'contact'        => 'Contact details edited',
        ],
        'customer' => [
            'updated'    => 'Customer edited',
            'exported'   => 'Customer data exported',
            'anonymised' => 'Customer anonymised',
        ],
        'shipping_method' => [
            'created' => 'Shipping method created',
            'updated' => 'Shipping method edited',
            'deleted' => 'Shipping method deleted',
        ],
        'payment_method' => [
            'created' => 'Payment method created',
            'updated' => 'Payment method edited',
            'deleted' => 'Payment method deleted',
        ],
        'tax_class' => [
            'created' => 'Tax rate created',
            'updated' => 'Tax class edited',
            'deleted' => 'Tax rate deleted',
        ],
        'settings' => [
            'updated' => 'Settings changed',
        ],
        'withdrawal' => [
            'status' => 'Withdrawal status changed',
        ],
        'complaint' => [
            'status' => 'Complaint status changed',
        ],
        'inquiry' => [
            'status' => 'Made-to-measure request status changed',
            'quoted' => 'Quote sent',
        ],
        'user' => [
            'invited'             => 'Staff member invited',
            'created'             => 'Staff account created',
            'group'               => 'Role changed',
            'deactivated'         => 'Account deactivated',
            'activated'           => 'Account activated',
            'passwordResetForced' => 'Password reset forced',
            'passwordSet'         => 'Password set',
            'passwordChanged'     => 'Password changed',
            'deleted'             => 'Account deleted',
            'login'               => 'Login',
            'logout'              => 'Logout',
            'loginFailed'         => 'Failed login',
            'twoFactorLocked'     => 'Login ended after too many wrong codes',
        ],
    ],
];
