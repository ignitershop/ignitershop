<?php

declare(strict_types=1);

return [
    'nav'         => 'História zmien',
    'title'       => 'História zmien',
    'empty'       => 'Žiadne záznamy.',
    'filter'      => 'Filtrovať',
    'allUsers'    => 'Všetci používatelia',
    'allSubjects' => 'Všetky objekty',
    'system'      => 'systém',
    'total'       => 'Spolu {0, plural, one {# záznam} few {# záznamy} other {# záznamov}}',
    'fields'      => [
        'date'      => 'Dátum',
        'user'      => 'Používateľ',
        'action'    => 'Akcia',
        'subject'   => 'Objekt',
        'subjectId' => 'ID objektu',
        'changes'   => 'Zmeny',
        'ip'        => 'IP adresa',
        'dateFrom'  => 'Od',
        'dateTo'    => 'Do',
    ],
    'placeholders' => [
        'subjectId' => 'ID',
    ],
    'subjects' => [
        'product'         => 'Produkt',
        'product_variant' => 'Variant',
        'category'        => 'Kategória',
        'page'            => 'Stránka',
        'order'           => 'Objednávka',
        'customer'        => 'Zákazník',
        'withdrawal'      => 'Odstúpenie od zmluvy',
        'complaint'       => 'Reklamácia',
        'inquiry'         => 'Požiadavka na mieru',
        'settings'        => 'Nastavenia',
        'user'            => 'Používateľ',
        'shipping_method' => 'Spôsob dopravy',
        'payment_method'  => 'Spôsob platby',
        'tax_class'       => 'Daňová trieda',
    ],
    'actions' => [
        'product' => [
            'created' => 'Produkt vytvorený',
            'updated' => 'Produkt upravený',
            'deleted' => 'Produkt archivovaný',
        ],
        'product_variant' => [
            'created' => 'Variant vytvorený',
            'updated' => 'Variant upravený',
            'deleted' => 'Variant zmazaný',
        ],
        'category' => [
            'created' => 'Kategória vytvorená',
            'updated' => 'Kategória upravená',
            'deleted' => 'Kategória zmazaná',
        ],
        'page' => [
            'created' => 'Stránka vytvorená',
            'updated' => 'Stránka upravená',
            'deleted' => 'Stránka zmazaná',
        ],
        'order' => [
            'status'         => 'Stav objednávky zmenený',
            'payment'        => 'Stav platby zmenený',
            'shipment'       => 'Zásielka vytvorená',
            'refund'         => 'Peniaze vrátené cez platobnú bránu',
            'refundResolved' => 'Vrátenie s neznámym výsledkom vyriešené po overení v bráne',
            'note'           => 'Interná poznámka pridaná',
            'noteDeleted'    => 'Interná poznámka zmazaná',
            'contact'        => 'Kontaktné údaje upravené',
        ],
        'customer' => [
            'updated'    => 'Zákazník upravený',
            'exported'   => 'Export údajov zákazníka',
            'anonymised' => 'Zákazník anonymizovaný',
        ],
        'shipping_method' => [
            'created' => 'Spôsob dopravy vytvorený',
            'updated' => 'Spôsob dopravy upravený',
            'deleted' => 'Spôsob dopravy zmazaný',
        ],
        'payment_method' => [
            'created' => 'Spôsob platby vytvorený',
            'updated' => 'Spôsob platby upravený',
            'deleted' => 'Spôsob platby zmazaný',
        ],
        'tax_class' => [
            'created' => 'Sadzba DPH vytvorená',
            'updated' => 'Daňová trieda upravená',
            'deleted' => 'Sadzba DPH zmazaná',
        ],
        'settings' => [
            'updated' => 'Nastavenia zmenené',
        ],
        'withdrawal' => [
            'status' => 'Stav odstúpenia od zmluvy zmenený',
        ],
        'complaint' => [
            'status' => 'Stav reklamácie zmenený',
        ],
        'inquiry' => [
            'status' => 'Stav požiadavky na mieru zmenený',
            'quoted' => 'Cenová ponuka odoslaná',
        ],
        'user' => [
            'invited'             => 'Zamestnanec pozvaný',
            'created'             => 'Účet zamestnanca vytvorený',
            'group'               => 'Rola zmenená',
            'deactivated'         => 'Účet deaktivovaný',
            'activated'           => 'Účet aktivovaný',
            'passwordResetForced' => 'Vynútená zmena hesla',
            'passwordSet'         => 'Heslo nastavené',
            'passwordChanged'     => 'Heslo zmenené',
            'deleted'             => 'Účet zmazaný',
            'login'               => 'Prihlásenie',
            'logout'              => 'Odhlásenie',
            'loginFailed'         => 'Neúspešné prihlásenie',
            'twoFactorLocked'     => 'Prihlásenie ukončené po priveľa nesprávnych kódoch',
        ],
    ],
];
