<?php

declare(strict_types=1);

return [
    'saved'   => 'The product is saved to your wishlist.',
    'removed' => 'The product was removed from your wishlist.',
    'errors'  => [
        'productUnavailable' => 'This product cannot be saved to your wishlist.',
        'full'               => 'Your wishlist can hold at most {0} products. Remove one first.',
        'signIn'             => 'Sign in to save products to your wishlist.',
        'tooMany'            => 'Too many changes at once. Please try again in a moment.',
    ],
    // The heart on cards, the product page and the wishlist page
    'button' => [
        'add'         => 'Save to wishlist',
        'remove'      => 'Remove from wishlist',
        'addNamed'    => 'Save to wishlist: {0}',
        'removeNamed' => 'Remove from wishlist: {0}',
        'save'        => 'Save',
        'saved'       => 'Saved',
        'signIn'      => 'Sign in to save products to your wishlist',
    ],
    'header' => [
        'count' => '{0, plural, =0{no products} one{# product} other{# products}}',
    ],
    // The card on the account dashboard
    'account' => [
        'saved' => '{0, plural, one{# saved product} other{# saved products}}',
        'show'  => 'Show wishlist',
    ],
    'page' => [
        'title'        => 'Wishlist',
        'intro'        => 'Products you like. Come back to them any time.',
        'empty'        => 'Nothing here yet. Save products with the heart.',
        'browse'       => 'Browse the shop',
        'signIn'       => 'Signed-in customers can save products to a wishlist.',
        'signInButton' => 'Sign in',
        'guestNote'    => 'Your wishlist is kept in this browser. When you sign in, we move it to your account.',
        'priceFrom'    => 'from {0}',
    ],
    'unsubscribe' => [
        'title'   => 'Unsubscribe from offers',
        'confirm' => 'Do you really no longer want offers and news by e-mail? This withdraws your consent to marketing e-mails.',
        'button'  => 'Unsubscribe',
        'done'    => 'Done. We will not send you offers and news any more. You can give your consent again in your account at any time.',
    ],
    // The offer e-mail
    'mail' => [
        'subject'     => 'A discount on {0} from your wishlist',
        'heading'     => 'A product on your wishlist is now cheaper',
        'body'        => '{0} is on your wishlist. Here is a discount of {1} for you.',
        'codeLabel'   => 'Enter this discount code when you order:',
        'validUntil'  => 'The code is valid until {0}.',
        'validFromTo' => 'The code is valid from {0} to {1}.',
        'button'      => 'View the product',
        'why'         => 'You get this e-mail because the product is on your wishlist and you agreed to receive offers.',
        'unsubscribe' => 'I do not want offers',
    ],
    // Marketing › Wishlists › offer form
    'offer' => [
        'title'            => 'Discount on {0}',
        'audience'         => 'On {0, plural, one{# wishlist} other{# wishlists}}; {1, plural, =0{nobody} one{# customer} other{# customers}} with consent to offers may get the e-mail.',
        'discountName'     => 'Wishlist: {0}',
        'formHasErrors'    => 'The form has errors.',
        'previous'         => 'Earlier offers',
        'sentCount'        => '{0} of {1} sent',
        'submit'           => 'Create discount',
        'cancel'           => 'Back',
        'created'          => 'Discount code {0} is created.',
        'createdAndQueued' => 'Discount code {0} is created and the e-mail goes to {1, plural, one{# customer} other{# customers}}.',
        'openDiscount'     => 'Open the discount',
        'fields'           => [
            'type'                     => 'Discount type',
            'percent'                  => 'Percent',
            'amount'                   => 'Amount',
            'code'                     => 'Code',
            'starts_at'                => 'Valid from',
            'ends_at'                  => 'Valid until',
            'usage_limit'              => 'Uses in total',
            'usage_limit_per_customer' => 'Uses per customer',
            'logged_in_only'           => 'Signed-in customers only',
            'send'                     => 'E-mail it to customers with consent ({0})',
        ],
        'placeholders' => [
            'percent'                  => 'e.g. 10',
            'amount'                   => 'e.g. 5.00',
            'code'                     => 'generated',
            'usage_limit'              => 'no limit',
            'usage_limit_per_customer' => 'no limit',
        ],
        'hints' => [
            'code' => 'Leave it empty for a random code.',
            'send' => 'Only customers with an account who have the product on their wishlist and agreed to receive offers get it. Guests are never contacted.',
        ],
        'errors' => [
            'percent' => 'Enter a percentage from 0.01 to 100.',
            'amount'  => 'Enter an amount, e.g. 5.00.',
            'dates'   => 'The end must be after the start.',
            'past'    => 'The end must be in the future.',
        ],
    ],
    // Marketing › Wishlists
    'admin' => [
        'menu'          => 'Wishlists',
        'title'         => 'Wishlisted products',
        'intro'         => 'Which products customers save to their wishlists. For a popular product you can create a discount and e-mail it to the customers.',
        'period'        => 'Period',
        'allTime'       => 'All time',
        'lastDays'      => '{0, plural, one {Last day} other {Last # days}}',
        'filter'        => 'Filter',
        'empty'         => 'Nobody saved anything in this period.',
        'total'         => '{0, plural, one{# product} other{# products}}',
        'offerButton'   => 'Offer a discount',
        'reachableHint' => 'Reachable: customers with an account who have the product on their wishlist and agreed to receive offers. Guests are counted but never e-mailed.',
        'onLists'       => 'On {0, plural, one{# wishlist} other{# wishlists}}.',
        'showInsights'  => 'Wishlist insights',
        'columns'       => [
            'product'   => 'Product',
            'lists'     => 'Wishlists',
            'members'   => 'Customers',
            'guests'    => 'Guests',
            'reachable' => 'Reachable',
            'lastSaved' => 'Last saved',
        ],
        'settings' => [
            'title'  => 'Settings',
            'save'   => 'Save',
            'saved'  => 'Wishlist settings saved.',
            'fields' => [
                'guestsEnabled' => 'Wishlist for guests too',
                'maxItems'      => 'Most products on a list',
            ],
            'hints' => [
                'guestsEnabled' => 'A guest\'s list is kept in a browser cookie and moved to the account on sign-in. Off: the heart asks them to sign in.',
                'maxItems'      => 'From 1 to 1000.',
            ],
            'placeholders' => [
                'maxItems' => 'e.g. 100',
            ],
            'legalTitle' => 'Privacy',
            'legal'      => 'A guest\'s wishlist cookie is strictly necessary for the feature they asked for (saving a product) and holds only a random id. Offers by e-mail go only to customers who consented to marketing e-mails; each e-mail has a link to withdraw the consent.',
        ],
    ],
    'prune' => [
        'invalidDays' => 'The number of days must be a positive whole number.',
        'done'        => 'Guest wishlists deleted: {0} (unchanged for {1} days).',
    ],
];
