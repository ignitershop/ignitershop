<?php

declare(strict_types=1);

return [
    'saved'  => 'Nastavenia cookies sú uložené.',
    'banner' => [
        'title'         => 'Cookies',
        'textAnalytics' => 'Nevyhnutné cookies používame, aby obchod fungoval. S vaším súhlasom použijeme aj analytické cookies na meranie návštevnosti ({0}). Súhlas môžete kedykoľvek odvolať.',
        'textMarketing' => 'Nevyhnutné cookies používame, aby obchod fungoval. S vaším súhlasom použijeme aj marketingové cookies na meranie a zobrazovanie reklamy ({0}). Súhlas môžete kedykoľvek odvolať.',
        'textBoth'      => 'Nevyhnutné cookies používame, aby obchod fungoval. S vaším súhlasom použijeme aj analytické cookies na meranie návštevnosti ({0}) a marketingové cookies na meranie a zobrazovanie reklamy ({1}). Súhlas môžete kedykoľvek odvolať.',
        'more'          => 'Viac o cookies',
        'customise'     => 'Nastaviť podľa seba',
        'save'          => 'Uložiť moju voľbu',
        'acceptAll'     => 'Prijať všetko',
        'rejectAll'     => 'Odmietnuť voliteľné',
    ],
    'categories' => [
        'necessary' => [
            'title'       => 'Nevyhnutné',
            'description' => 'Košík, prihlásenie, ochrana formulárov a zapamätanie tejto voľby. Bez nich obchod nefunguje, preto sú vždy zapnuté.',
        ],
        'analytics' => [
            'title'       => 'Analytické',
            'description' => 'Pomáhajú nám pochopiť, ako sa obchod používa, aby sme ho mohli zlepšovať ({0}).',
        ],
        'marketing' => [
            'title'       => 'Marketingové',
            'description' => 'Meranie účinnosti reklamy a jej zobrazovanie podľa vašich záujmov ({0}).',
        ],
    ],
    'page' => [
        'title'            => 'Nastavenia cookies',
        'intro'            => 'Tu môžete kedykoľvek zmeniť alebo odvolať súhlas s voliteľnými cookies. Odvolanie neovplyvní spracovanie pred ním.',
        'current'          => 'Vaša aktuálna voľba: {0} (od {1}).',
        'currentAnalytics' => 'analytické {0}',
        'currentMarketing' => 'marketingové {0}',
        'noOptional'       => 'Nepoužívame žiadne voliteľné cookies.',
        'yes'              => 'áno',
        'no'               => 'nie',
        'tools'            => 'Čo používame',
        'toolNecessary'    => 'Vlastné nevyhnutné cookies obchodu (relácia, košík, ochrana formulárov, táto voľba).',
        'toolUmami'        => 'Umami: anonymná štatistika návštevnosti bez cookies a bez osobných údajov, preto nepotrebuje súhlas.',
        'toolGa'           => 'Google Analytics 4 (analytické, len so súhlasom).',
        'toolAds'          => 'Google Ads (marketingové, len so súhlasom).',
        'toolMeta'         => 'Meta pixel – Facebook a Instagram (marketingové, len so súhlasom).',
    ],
    'admin' => [
        'menu'          => 'Cookies a meranie',
        'title'         => 'Cookies a meranie',
        'intro'         => 'Nástroje na meranie a reklamu. Google a Meta sa načítajú až po súhlase návštevníka (Google Consent Mode v2), Umami bez cookies beží vždy. Prázdne pole = nástroj sa nepoužíva.',
        'formHasErrors' => 'Formulár obsahuje chyby.',
        'save'          => 'Uložiť',
        'saved'         => 'Nastavenia merania boli uložené.',
        'askAgain'      => 'Po uložení požiadať všetkých návštevníkov znova o súhlas',
        'askAgainHint'  => 'Zapnite, keď pridáte nový nástroj alebo účel. Aktuálna verzia súhlasu: {0}.',
        'records'       => 'Za posledných 30 dní: {0} rozhodnutí, z toho {1} so súhlasom s analytickými a {2} s marketingovými cookies.',
        'fields'        => [
            'ga4Ids'         => 'Google Analytics 4 – ID merania',
            'googleAdsId'    => 'Google Ads – ID konverzie',
            'metaPixelId'    => 'Meta pixel – ID',
            'umamiSrc'       => 'Umami – adresa skriptu',
            'umamiWebsiteId' => 'Umami – ID webu',
        ],
        'hints' => [
            'ga4Ids'         => 'Napríklad G-ABC123XYZ. Viac ID oddeľte čiarkou.',
            'googleAdsId'    => 'Napríklad AW-123456789.',
            'metaPixelId'    => 'Len číslice, napríklad 123456789012345.',
            'umamiSrc'       => 'Napríklad https://umami.example.com/script.js (len https).',
            'umamiWebsiteId' => 'UUID webu z Umami.',
        ],
        'placeholders' => [
            'ga4Ids'         => 'G-ABC123XYZ',
            'googleAdsId'    => 'AW-123456789',
            'metaPixelId'    => '123456789012345',
            'umamiSrc'       => 'https://umami.example.com/script.js',
            'umamiWebsiteId' => '1a2b3c4d-1234-5678-9abc-123456789abc',
        ],
        'invalid' => [
            'ga4Ids'         => 'Zadajte ID v tvare G-XXXXXXX, viac oddelených čiarkou.',
            'googleAdsId'    => 'Zadajte ID v tvare AW-123456789.',
            'metaPixelId'    => 'ID pixelu obsahuje len číslice (5 až 20).',
            'umamiSrc'       => 'Zadajte adresu začínajúcu https://.',
            'umamiWebsiteId' => 'Zadajte UUID, napríklad 1a2b3c4d-1234-5678-9abc-123456789abc.',
            'umamiBoth'      => 'Pre Umami vyplňte adresu skriptu aj ID webu.',
        ],
    ],
];
