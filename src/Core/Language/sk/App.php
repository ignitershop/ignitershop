<?php

declare(strict_types=1);

return [
    'staffAccount'  => 'Účty zamestnancov nemajú zákaznícky účet. Toto je váš profil; ak chcete nakupovať, použite samostatný zákaznícky účet s iným e-mailom.',
    'staffCheckout' => 'Účty zamestnancov nenakupujú. Ak chcete nakupovať, prihláste sa samostatným zákazníckym účtom s iným e-mailom.',
    'admin'         => [
        'close'         => 'Zavrieť',
        'logout'        => 'Odhlásiť sa',
        'confirmTitle'  => 'Naozaj?',
        'confirm'       => 'Áno, pokračovať',
        'cancel'        => 'Zrušiť',
        'requestFailed' => 'Akciu sa nepodarilo dokončiť. Skúste to znova.',
        'noMatches'     => 'Filtrom nič nezodpovedá.',
        'clearFilters'  => 'Zrušiť filtre',
        'actions'       => 'Akcie',
        'status'        => 'Stav',
        'pagination'    => [
            'label'    => 'Stránky',
            'previous' => 'Predchádzajúca',
            'next'     => 'Ďalšia',
            'page'     => 'Strana {0} z {1}',
        ],
    ],
    // Parts of admin forms (docs/admin-ui.md, "Basics first")
    'form' => [
        'advanced'     => 'Rozšírené',
        'advancedHint' => 'nepovinné, inak sa použije predvolené',
    ],
    // Language tabs of admin forms (Core\Views\Admin\translation_tabs)
    'translations' => [
        'add'           => 'Pridať jazyk',
        'remove'        => 'Odstrániť preklad',
        'removeConfirm' => 'Odstrániť tento preklad? Po uložení sa zmaže.',
        'optional'      => 'Preklad je nepovinný. Kým chýba, obchod v tomto jazyku zobrazí text v predvolenom jazyku.',
        'hasErrors'     => 'Táto záložka obsahuje chyby',
    ],
    'lightbox' => [
        'title'     => 'Náhľad',
        'counter'   => '{0} / {1}',
        'original'  => 'Otvoriť originál v novom okne',
        'close'     => 'Zavrieť (Esc)',
        'prev'      => 'Predchádzajúci',
        'next'      => 'Ďalší',
        'zoom'      => 'Kliknutím priblížite',
        'download'  => 'Stiahnuť',
        'document'  => 'Náhľad dokumentu',
        'noPreview' => 'Tento súbor nemá náhľad. Stiahnite si ho.',
    ],
    'init' => [
        'version'       => 'IgniterShop {0}',
        'publishing'    => 'Publikujem front-end assety…',
        'migrating'     => 'Spúšťam migrácie…',
        'seeding'       => 'Vkladám základné dáta (DPH, platby, doprava, právne stránky)…',
        'devUsers'      => 'Vytváram dev používateľov (len vo vývoji)…',
        'clearingCache' => 'Mažem cache…',
        'done'          => 'Aplikácia je pripravená.',
    ],
    // ICU date patterns for displayed dates (numeric, so they do not
    // depend on the locale a date object was created in)
    'formats' => [
        'date'            => 'd. M. yyyy',
        'dayMonth'        => 'd. M.',
        'dateTime'        => 'd. M. yyyy HH:mm',
        'dateTimeSeconds' => 'd. M. yyyy HH:mm:ss',
        'timeSeconds'     => 'HH:mm:ss',
    ],
];
