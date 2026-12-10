<?php

declare(strict_types=1);

return [
    'saved'   => 'Produkt je uložený v obľúbených.',
    'removed' => 'Produkt sme odstránili z obľúbených.',
    'errors'  => [
        'productUnavailable' => 'Tento produkt sa nedá uložiť do obľúbených.',
        'full'               => 'V obľúbených môžete mať najviac {0} produktov. Najprv niektorý odstráňte.',
        'signIn'             => 'Ak si chcete ukladať obľúbené produkty, prihláste sa.',
        'tooMany'            => 'Príliš veľa zmien naraz. Skúste to o chvíľu znova.',
    ],
    // The heart on cards, the product page and the wishlist page
    'button' => [
        'add'         => 'Uložiť do obľúbených',
        'remove'      => 'Odstrániť z obľúbených',
        'addNamed'    => 'Uložiť do obľúbených: {0}',
        'removeNamed' => 'Odstrániť z obľúbených: {0}',
        'save'        => 'Do obľúbených',
        'saved'       => 'V obľúbených',
        'signIn'      => 'Prihláste sa a ukladajte si obľúbené produkty',
    ],
    'header' => [
        'count' => '{0, plural, =0{žiadny produkt} one{# produkt} few{# produkty} other{# produktov}}',
    ],
    // Karta na prehľade účtu
    'account' => [
        'saved' => '{0, plural, one{# uložený produkt} few{# uložené produkty} other{# uložených produktov}}',
        'show'  => 'Zobraziť obľúbené',
    ],
    'page' => [
        'title'        => 'Obľúbené',
        'intro'        => 'Produkty, ktoré sa vám páčia. Kedykoľvek sa k nim vráťte.',
        'empty'        => 'Zatiaľ tu nič nemáte. Produkty si uložíte srdiečkom.',
        'browse'       => 'Prezrieť si obchod',
        'signIn'       => 'Obľúbené produkty si môžu ukladať prihlásení zákazníci.',
        'signInButton' => 'Prihlásiť sa',
        'guestNote'    => 'Zoznam máte uložený v tomto prehliadači. Po prihlásení ho presunieme do vášho účtu.',
        'priceFrom'    => 'od {0}',
    ],
    'unsubscribe' => [
        'title'   => 'Odhlásenie z ponúk',
        'confirm' => 'Naozaj už nechcete dostávať ponuky a novinky e-mailom? Tým odvoláte svoj súhlas so zasielaním marketingových e-mailov.',
        'button'  => 'Odhlásiť sa',
        'done'    => 'Hotovo. Ponuky a novinky vám už posielať nebudeme. Súhlas môžete kedykoľvek znova udeliť vo svojom účte.',
    ],
    // The offer e-mail
    'mail' => [
        'subject'     => 'Zľava na {0} z vašich obľúbených',
        'heading'     => 'Produkt z vašich obľúbených je teraz lacnejší',
        'body'        => 'Máte v obľúbených {0}. Pripravili sme pre vás zľavu {1}.',
        'codeLabel'   => 'Pri objednávke zadajte zľavový kód:',
        'validUntil'  => 'Kód platí do {0}.',
        'validFromTo' => 'Kód platí od {0} do {1}.',
        'button'      => 'Pozrieť produkt',
        'why'         => 'Tento e-mail dostávate, lebo máte produkt v obľúbených a súhlasili ste so zasielaním ponúk.',
        'unsubscribe' => 'Nechcem dostávať ponuky',
    ],
    // Marketing › Wishlists › offer form
    'offer' => [
        'title'            => 'Zľava na {0}',
        'audience'         => 'Produkt je v {0, plural, one{# zozname} other{# zoznamoch}} obľúbených; e-mail môže dostať {1, plural, =0{nikto} one{# zákazník} few{# zákazníci} other{# zákazníkov}} so súhlasom s ponukami.',
        'discountName'     => 'Obľúbené: {0}',
        'formHasErrors'    => 'Formulár obsahuje chyby.',
        'previous'         => 'Predchádzajúce ponuky',
        'sentCount'        => 'odoslané {0} z {1}',
        'submit'           => 'Vytvoriť zľavu',
        'cancel'           => 'Späť',
        'created'          => 'Zľavový kód {0} je vytvorený.',
        'createdAndQueued' => 'Zľavový kód {0} je vytvorený a e-mail ide {1, plural, one{# zákazníkovi} other{# zákazníkom}}.',
        'openDiscount'     => 'Otvoriť zľavu',
        'fields'           => [
            'type'                     => 'Typ zľavy',
            'percent'                  => 'Percentá',
            'amount'                   => 'Suma',
            'code'                     => 'Kód',
            'starts_at'                => 'Platí od',
            'ends_at'                  => 'Platí do',
            'usage_limit'              => 'Počet použití spolu',
            'usage_limit_per_customer' => 'Použití na zákazníka',
            'logged_in_only'           => 'Len pre prihlásených zákazníkov',
            'send'                     => 'Poslať e-mail zákazníkom so súhlasom ({0})',
        ],
        'placeholders' => [
            'percent'                  => 'napr. 10',
            'amount'                   => 'napr. 5,00',
            'code'                     => 'vygeneruje sa',
            'usage_limit'              => 'bez obmedzenia',
            'usage_limit_per_customer' => 'bez obmedzenia',
        ],
        'hints' => [
            'code' => 'Prázdne pole vytvorí náhodný kód.',
            'send' => 'Dostanú ho len zákazníci s účtom, ktorí majú produkt v obľúbených a súhlasili so zasielaním ponúk. Hostia sa nikdy neoslovujú.',
        ],
        'errors' => [
            'percent' => 'Zadajte percentá od 0,01 do 100.',
            'amount'  => 'Zadajte sumu, napr. 5,00.',
            'dates'   => 'Koniec platnosti musí byť po jej začiatku.',
            'past'    => 'Koniec platnosti musí byť v budúcnosti.',
        ],
    ],
    // Marketing › Wishlists
    'admin' => [
        'menu'          => 'Obľúbené',
        'title'         => 'Obľúbené produkty',
        'intro'         => 'Ktoré produkty si zákazníci ukladajú do obľúbených. Pre obľúbené produkty môžete vytvoriť zľavu a poslať ju zákazníkom.',
        'period'        => 'Obdobie',
        'allTime'       => 'Celé obdobie',
        'lastDays'      => '{0, plural, one {Posledný # deň} few {Posledné # dni} other {Posledných # dní}}',
        'filter'        => 'Filtrovať',
        'empty'         => 'V tomto období si nikto nič neuložil.',
        'total'         => '{0, plural, one{# produkt} few{# produkty} other{# produktov}}',
        'offerButton'   => 'Ponúknuť zľavu',
        'reachableHint' => 'Oslovení: zákazníci s účtom, ktorí majú produkt v obľúbených a súhlasili so zasielaním ponúk. Hostia sa počítajú, ale e-mail nedostanú.',
        'onLists'       => 'V obľúbených: {0, plural, one{# zoznam} few{# zoznamy} other{# zoznamov}}.',
        'showInsights'  => 'Prehľad obľúbených',
        'columns'       => [
            'product'   => 'Produkt',
            'lists'     => 'Zoznamy',
            'members'   => 'Zákazníci',
            'guests'    => 'Hostia',
            'reachable' => 'Oslovení',
            'lastSaved' => 'Naposledy uložené',
        ],
        'settings' => [
            'title'  => 'Nastavenia',
            'save'   => 'Uložiť',
            'saved'  => 'Nastavenia obľúbených sú uložené.',
            'fields' => [
                'guestsEnabled' => 'Obľúbené aj pre neprihlásených',
                'maxItems'      => 'Najviac produktov v zozname',
            ],
            'hints' => [
                'guestsEnabled' => 'Hosť má zoznam uložený v cookie prehliadača; po prihlásení sa presunie do účtu. Vypnuté: srdiečko vyzve na prihlásenie.',
                'maxItems'      => 'Od 1 do 1000.',
            ],
            'placeholders' => [
                'maxItems' => 'napr. 100',
            ],
            'legalTitle' => 'Súkromie',
            'legal'      => 'Cookie s obľúbenými hosťa je nevyhnutná pre funkciu, o ktorú požiadal (uloženie produktu), a obsahuje len náhodný identifikátor. Ponuky e-mailom dostanú len zákazníci so súhlasom so zasielaním marketingových e-mailov; každý e-mail obsahuje odkaz na odvolanie súhlasu.',
        ],
    ],
    'prune' => [
        'invalidDays' => 'Počet dní musí byť kladné celé číslo.',
        'done'        => 'Zmazaných zoznamov hostí: {0} (bez zmeny {1} dní).',
    ],
];
