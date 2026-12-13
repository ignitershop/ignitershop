<?php

declare(strict_types=1);

return [
    'menu'           => 'E-mail',
    'title'          => 'Odosielanie e-mailov',
    'intro'          => 'Cez čo e-shop posiela e-maily zákazníkom a vám: potvrdenia objednávok, faktúry, obnovu hesla.',
    'formHasErrors'  => 'Formulár obsahuje chyby.',
    'save'           => 'Uložiť',
    'saved'          => 'Nastavenia e-mailu boli uložené.',
    'noFields'       => 'Nič netreba vypĺňať.',
    'noKeyWarning'   => 'Server nemá nastavený šifrovací kľúč, preto sa heslo k SMTP nedá uložiť. Požiadajte správcu servera, aby ho nastavil. Poskytovateľ bez hesla funguje aj tak.',
    'passwordStored' => 'Heslo je uložené. Vyplňte len pri zmene.',
    'forgetPassword' => 'Zmazať uložené heslo',
    'groups'         => [
        'connection' => 'Poskytovateľ a pripojenie',
        'sender'     => 'Odosielateľ',
    ],
    'fields' => [
        'provider'     => 'Poskytovateľ',
        'host'         => 'SMTP server',
        'port'         => 'Port',
        'encryption'   => 'Šifrovanie',
        'username'     => 'Prihlasovacie meno',
        'password'     => 'Heslo',
        'heloHostname' => 'Doména odosielajúceho servera',
        'fromEmail'    => 'E-mail odosielateľa',
        'fromName'     => 'Meno odosielateľa',
        'replyTo'      => 'Odpovede posielať na',
    ],
    'hints' => [
        'port'         => 'Zvyčajne 587 so šifrovaním STARTTLS, alebo 465 s TLS.',
        'username'     => 'Prázdne: server sa neprihlasuje (napríklad relay, ktorý dôveruje IP adrese servera).',
        'password'     => 'Uloží sa zašifrované a už sa nezobrazí.',
        'heloHostname' => 'Doména, ktorou sa e-shop predstaví SMTP serveru, napríklad doména e-shopu. Prázdne: doména adresy e-shopu.',
        'fromEmail'    => 'Prázdne: {0}',
        'fromName'     => 'Prázdne: {0}',
        'replyTo'      => 'Kam prídu odpovede zákazníkov. Prázdne: na adresu odosielateľa.',
    ],
    'placeholders' => [
        'host'         => 'smtp.example.com',
        'port'         => '587',
        'username'     => 'obchod@example.com',
        'heloHostname' => 'example.com',
        'fromEmail'    => 'obchod@example.com',
        'fromName'     => 'Ukážkový obchod',
        'replyTo'      => 'podpora@example.com',
        'testTo'       => 'jana@example.com',
    ],
    'encryption' => [
        'tls'  => 'STARTTLS (port 587)',
        'ssl'  => 'TLS (port 465)',
        'none' => 'Bez šifrovania',
    ],
    'providers' => [
        'env' => [
            'label'       => 'Podľa nastavení servera',
            'description' => 'E-maily idú cez poštový server, ktorý nastavil správca servera. Tu nič netreba vypĺňať.',
        ],
        'smtp' => [
            'label'       => 'Vlastný SMTP server',
            'description' => 'Ľubovoľný SMTP server: hosting, firemný server alebo služba ako Resend, Postmark či Brevo.',
        ],
        'google_workspace' => [
            'label'       => 'Google Workspace (SMTP relay)',
            'description' => 'Posiela cez smtp-relay.gmail.com, port 587, STARTTLS. V Admin konzole Google zapnite Aplikácie › Google Workspace › Gmail › Smerovanie › SMTP relay, povoľte IP adresu servera a odosielateľov z vašej domény. Prihlásenie vyplňte len vtedy, ak server nemá pevnú IP adresu (adresa používateľa a heslo aplikácie).',
        ],
    ],
    'test' => [
        'title'   => 'Skúšobný e-mail',
        'hint'    => 'Pošle e-mail s uloženými nastaveniami. Najprv uložte zmeny.',
        'to'      => 'Príjemca',
        'send'    => 'Poslať skúšobný e-mail',
        'subject' => 'Skúšobný e-mail z e-shopu',
        'body'    => 'Ak ste tento e-mail dostali, odosielanie e-mailov z e-shopu funguje.',
        'via'     => 'Odoslané cez: {0}',
        'sent'    => 'Skúšobný e-mail bol odoslaný na {0}. Skontrolujte schránku aj spam.',
        'failed'  => 'E-mail sa nepodarilo odoslať.',
    ],
    'validation' => [
        'host'  => 'Zadajte názov servera alebo IP adresu, napr. smtp.example.com.',
        'noKey' => 'Heslo sa nedá uložiť, server nemá nastavený šifrovací kľúč (encryption.key).',
    ],
    'account' => [
        'helpLine' => 'Máte otázky k objednávke? Stačí odpovedať na ktorýkoľvek náš e-mail.',
    ],
    'email' => [
        'signature' => [
            'line'    => '',
            'name'    => '',
            'tagline' => '',
        ],
        'helpLine' => 'Máte otázky? Stačí odpovedať na tento e-mail.',
        'social'   => [
            'label' => '',
        ],
    ],
    'seller' => [
        'companyId' => 'IČO',
        'taxId'     => 'DIČ',
        'vatId'     => 'IČ DPH',
        'contact'   => 'Kontakt',
    ],
];
