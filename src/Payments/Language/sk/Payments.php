<?php

declare(strict_types=1);

return [
    'invalidDriver' => 'Typ platby „{0}“ nie je k dispozícii.',
    'unknownMethod' => 'Spôsob platby „{0}“ neexistuje alebo nie je aktívny.',
    'bankTransfer'  => [
        'instructions' => 'Uhraďte prosím sumu objednávky bankovým prevodom do {due_days, plural, one {# dňa} other {# dní}}. Pri platbe uveďte referenciu {reference}.',
        'beneficiary'  => 'Príjemca',
        'iban'         => 'IBAN',
        'bic'          => 'BIC (SWIFT)',
        'reference'    => 'Referencia platby',
        'amount'       => 'Suma',
    ],
    'paymentQr' => [
        'note' => 'Objednávka {0}',
    ],
    'cashOnDelivery' => [
        'instructions' => 'Sumu objednávky zaplatíte kuriérovi pri prevzatí zásielky.',
    ],
    'drivers' => [
        'bankTransfer'   => 'Bankový prevod',
        'cashOnDelivery' => 'Dobierka',
    ],
    'admin' => [
        'nav'              => 'Platby',
        'title'            => 'Spôsoby platby',
        'new'              => 'Nový spôsob platby',
        'empty'            => 'Zatiaľ žiadne spôsoby platby.',
        'created'          => 'Spôsob platby sme vytvorili.',
        'updated'          => 'Spôsob platby sme uložili.',
        'save'             => 'Uložiť',
        'cancel'           => 'Zrušiť',
        'formHasErrors'    => 'Formulár obsahuje chyby.',
        'status'           => 'Stav',
        'active'           => 'Aktívny',
        'inactive'         => 'Neaktívny',
        'driverNotAllowed' => 'Tento typ platby už nie je k dispozícii, preto ho nie je možné zmeniť.',
        'allShipping'      => 'všetky',
        'restrictShipping' => 'Len s vybranými spôsobmi dopravy',
        'fields'           => [
            'name'                   => 'Názov',
            'description'            => 'Popis',
            'code'                   => 'Kód',
            'driver'                 => 'Typ platby',
            'fee'                    => 'Poplatok s DPH',
            'allowed_shipping_codes' => 'Povolená doprava',
            'position'               => 'Poradie',
            'is_active'              => 'Aktívny',
        ],
        'placeholders' => [
            'name'        => 'Bankový prevod',
            'description' => 'Zaplaťte na náš účet, tovar odošleme po prijatí platby.',
            'code'        => 'bank_transfer',
            'fee'         => '1,50',
            'position'    => '10',
        ],
        'hints' => [
            'fee'             => 'V mene obchodu vrátane DPH, napríklad 1,50.',
            'code'            => 'Nechajte prázdne a vytvorí sa z názvu. Malé písmená, číslice a podčiarkovník; neskôr sa nedá zmeniť.',
            'allowedShipping' => 'Bez zaškrtnutia vyššie je platba možná s každou dopravou. Napríklad dobierka nedáva zmysel s osobným odberom (platba v hotovosti na mieste môže vyžadovať registračnú pokladnicu).',
        ],
        'validation' => [
            'driverLocked'    => 'Typ tohto spôsobu platby už nie je k dispozícii, preto ho nie je možné zmeniť.',
            'driver'          => 'Vyberte typ platby zo zoznamu.',
            'code'            => 'Kód môže obsahovať len malé písmená, číslice a podčiarkovník.',
            'allowedShipping' => 'Vyberte aspoň jeden existujúci spôsob dopravy.',
            'defaultName'     => 'Názov v predvolenom jazyku je povinný.',
        ],
    ],
    'notice' => [
        'title'  => 'Bankový prevod nemá nastavený účet',
        'text'   => 'Bankový prevod je zapnutý, ale nie je nastavený IBAN, preto ho zákazníci nemôžu vybrať. Zadajte IBAN v časti Nastavenia › Firemné údaje (alebo nastavte payments.bankIban v .env).',
        'action' => 'Nastaviť IBAN',
    ],
    'coverage' => [
        'methods' => 'Spôsoby platby',
    ],
    // The default methods php spark app:init seeds, in every language
    'seed' => [
        'bankTransfer'   => ['name' => 'Bankový prevod', 'description' => 'Platba vopred na účet. Objednávku odošleme po prijatí platby.'],
        'cashOnDelivery' => ['name' => 'Dobierka', 'description' => 'Platba v hotovosti alebo kartou pri prevzatí.'],
    ],
];
