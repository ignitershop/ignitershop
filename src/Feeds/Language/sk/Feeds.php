<?php

declare(strict_types=1);

return [
    // Product name with the variant's option values, e.g. "Taška – zelená"
    'variantTitle' => '{0} – {1}',
    'google'       => [
        'description' => 'Produkty obchodu {0}',
    ],
    'admin' => [
        'nav'         => 'Produktové feedy',
        'title'       => 'Produktové feedy',
        'intro'       => 'Feedy pre porovnávače a nákupné služby, napríklad Google Merchant Center. Adresu feedu zadajte v danej službe; feed sa obnovuje každú hodinu.',
        'feed'        => 'Feed',
        'url'         => 'Adresa',
        'generated'   => 'Vygenerovaný',
        'items'       => 'Položky',
        'skipped'     => 'Vynechané',
        'never'       => 'Ešte nie',
        'enabled'     => 'Zapnutý',
        'disabled'    => 'Vypnutý',
        'disabledUrl' => 'Vypnutý feed nie je na tejto adrese dostupný. Ak ho chcete zapnúť, požiadajte správcu servera.',
        'protected'   => 'Chránený tokenom',
        'copy'        => 'Kopírovať',
        'copied'      => 'Skopírované',
        'regenerate'  => 'Obnoviť',
        'regenerated' => 'Feed {0} je obnovený: {1, plural, one {# položka} few {# položky} other {# položiek}}.',
        'failed'      => 'Feed {0} sa nepodarilo vygenerovať.',
        'empty'       => 'Nie je nastavený žiadny feed.',
        'warnings'    => 'Vynechané varianty',
        'examples'    => 'Napríklad: {0}',
        'reasons'     => [
            'no_image'    => '{0} bez obrázka',
            'no_price'    => '{0} bez ceny',
            'no_category' => '{0} bez viditeľnej kategórie',
        ],
    ],
];
