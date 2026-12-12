<?php

declare(strict_types=1);

return [
    'saved'  => 'Your cookie settings are saved.',
    'banner' => [
        'title'         => 'Cookies',
        'textAnalytics' => 'We use strictly necessary cookies so the shop works. With your consent we also use analytics cookies to measure visits ({0}). You can withdraw your consent at any time.',
        'textMarketing' => 'We use strictly necessary cookies so the shop works. With your consent we also use marketing cookies to measure and show ads ({0}). You can withdraw your consent at any time.',
        'textBoth'      => 'We use strictly necessary cookies so the shop works. With your consent we also use analytics cookies to measure visits ({0}) and marketing cookies to measure and show ads ({1}). You can withdraw your consent at any time.',
        'more'          => 'More about cookies',
        'customise'     => 'Choose for myself',
        'save'          => 'Save my choice',
        'acceptAll'     => 'Accept all',
        'rejectAll'     => 'Reject optional',
    ],
    'categories' => [
        'necessary' => [
            'title'       => 'Strictly necessary',
            'description' => 'Cart, sign-in, form protection and remembering this choice. The shop does not work without them, so they are always on.',
        ],
        'analytics' => [
            'title'       => 'Analytics',
            'description' => 'Help us understand how the shop is used so we can improve it ({0}).',
        ],
        'marketing' => [
            'title'       => 'Marketing',
            'description' => 'Measuring ads and showing them according to your interests ({0}).',
        ],
    ],
    'page' => [
        'title'            => 'Cookie settings',
        'intro'            => 'Here you can change or withdraw your consent to optional cookies at any time. Withdrawing does not affect processing before it.',
        'current'          => 'Your current choice: {0} (since {1}).',
        'currentAnalytics' => 'analytics {0}',
        'currentMarketing' => 'marketing {0}',
        'noOptional'       => 'We do not use any optional cookies.',
        'yes'              => 'yes',
        'no'               => 'no',
        'tools'            => 'What we use',
        'toolNecessary'    => 'The shop\'s own strictly necessary cookies (session, cart, form protection, this choice).',
        'toolUmami'        => 'Umami: anonymous visit statistics without cookies or personal data, so it needs no consent.',
        'toolGa'           => 'Google Analytics 4 (analytics, only with consent).',
        'toolAds'          => 'Google Ads (marketing, only with consent).',
        'toolMeta'         => 'Meta pixel – Facebook and Instagram (marketing, only with consent).',
    ],
    'admin' => [
        'menu'          => 'Cookies and measuring',
        'title'         => 'Cookies and measuring',
        'intro'         => 'Measuring and advertising tools. Google and Meta load only after the visitor consents (Google Consent Mode v2); Umami runs cookieless all the time. An empty field means the tool is not used.',
        'formHasErrors' => 'The form has errors.',
        'save'          => 'Save',
        'saved'         => 'The measuring settings were saved.',
        'askAgain'      => 'After saving, ask every visitor for consent again',
        'askAgainHint'  => 'Turn on when you add a tool or a purpose. Current consent version: {0}.',
        'records'       => 'Last 30 days: {0} choices, {1} consenting to analytics and {2} to marketing cookies.',
        'fields'        => [
            'ga4Ids'         => 'Google Analytics 4 – measurement id',
            'googleAdsId'    => 'Google Ads – conversion id',
            'metaPixelId'    => 'Meta pixel – id',
            'umamiSrc'       => 'Umami – script URL',
            'umamiWebsiteId' => 'Umami – website id',
        ],
        'hints' => [
            'ga4Ids'         => 'For example G-ABC123XYZ. Separate several with commas.',
            'googleAdsId'    => 'For example AW-123456789.',
            'metaPixelId'    => 'Digits only, for example 123456789012345.',
            'umamiSrc'       => 'For example https://umami.example.com/script.js (https only).',
            'umamiWebsiteId' => 'The website\'s UUID from Umami.',
        ],
        'placeholders' => [
            'ga4Ids'         => 'G-ABC123XYZ',
            'googleAdsId'    => 'AW-123456789',
            'metaPixelId'    => '123456789012345',
            'umamiSrc'       => 'https://umami.example.com/script.js',
            'umamiWebsiteId' => '1a2b3c4d-1234-5678-9abc-123456789abc',
        ],
        'invalid' => [
            'ga4Ids'         => 'Enter ids like G-XXXXXXX, several separated by commas.',
            'googleAdsId'    => 'Enter an id like AW-123456789.',
            'metaPixelId'    => 'The pixel id has digits only (5 to 20).',
            'umamiSrc'       => 'Enter a URL starting with https://.',
            'umamiWebsiteId' => 'Enter a UUID, for example 1a2b3c4d-1234-5678-9abc-123456789abc.',
            'umamiBoth'      => 'For Umami, fill in both the script URL and the website id.',
        ],
    ],
];
