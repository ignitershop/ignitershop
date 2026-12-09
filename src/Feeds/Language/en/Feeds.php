<?php

declare(strict_types=1);

return [
    // Product name with the variant's option values, e.g. "Tote bag – green"
    'variantTitle' => '{0} – {1}',
    'google'       => [
        'description' => 'Products of {0}',
    ],
    'admin' => [
        'nav'         => 'Product feeds',
        'title'       => 'Product feeds',
        'intro'       => 'Feeds for comparison and shopping sites such as Google Merchant Center. Register the feed URL with the site; the feed is refreshed every hour.',
        'feed'        => 'Feed',
        'url'         => 'URL',
        'generated'   => 'Generated',
        'items'       => 'Items',
        'skipped'     => 'Skipped',
        'never'       => 'Not yet',
        'enabled'     => 'Enabled',
        'disabled'    => 'Disabled',
        'disabledUrl' => 'A disabled feed is not available at this address. To turn it on, ask the server administrator.',
        'protected'   => 'Protected by a token',
        'copy'        => 'Copy',
        'copied'      => 'Copied',
        'regenerate'  => 'Regenerate',
        'regenerated' => 'Feed {0} regenerated: {1, plural, one {# item} other {# items}}.',
        'failed'      => 'Feed {0} could not be generated.',
        'empty'       => 'No feed is configured.',
        'warnings'    => 'Skipped variants',
        'examples'    => 'For example: {0}',
        'reasons'     => [
            'no_image'    => '{0} without an image',
            'no_price'    => '{0} without a price',
            'no_category' => '{0} without a visible category',
        ],
    ],
];
