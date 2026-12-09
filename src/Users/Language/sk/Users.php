<?php

declare(strict_types=1);

return [
    'emailIgnore'       => 'Ak ste o tento e-mail nežiadali, môžete ho ignorovať.',
    'magicLinkSent'     => 'Ak k tejto adrese existuje účet, práve sme naň poslali e-mail s odkazom na prihlásenie. Odkaz platí {0} minút.',
    'magicLinkMailBody' => 'Kliknutím na tlačidlo nižšie sa prihlásite. Odkaz platí {0} minút.',
    'devLogin'          => [
        'title'      => 'Vývoj: prihlásiť sa ako',
        'loggedInAs' => 'Prihlásený ako {0}.',
    ],
    'twoFactor' => [
        'expired'         => 'Platnosť kódu vypršala. Vyžiadajte si nový.',
        'tooManyAttempts' => 'Príliš veľa nesprávnych kódov. Vyžiadajte si nový.',
    ],
    'activation' => [
        'expired'         => 'Kód už nie je platný. Nový vám posielame e-mailom; ak nepríde, o pár minút túto stránku obnovte.',
        'tooManyAttempts' => 'Príliš veľa nesprávnych kódov. Nový vám posielame e-mailom; ak nepríde, o pár minút túto stránku obnovte.',
    ],
    'password' => [
        'title'  => 'Nastavte si heslo',
        'intro'  => 'Pred pokračovaním si zvoľte nové heslo.',
        'submit' => 'Uložiť heslo',
        'saved'  => 'Heslo je uložené.',
    ],
    'placeholders' => [
        'email'      => 'jana@example.com',
        'username'   => 'jana.novakova',
        'token'      => '123456',
        'staffEmail' => 'kolega@example.com',
    ],
    'staff' => [
        'nav'                => 'Zamestnanci',
        'title'              => 'Zamestnanci',
        'new'                => 'Pozvať zamestnanca',
        'newIntro'           => 'Pošleme e-mail s odkazom na prihlásenie. Po prihlásení si zamestnanec nastaví vlastné heslo.',
        'sendInvite'         => 'Poslať pozvánku',
        'empty'              => 'Zatiaľ žiadni zamestnanci.',
        'email'              => 'E-mail',
        'group'              => 'Rola',
        'status'             => 'Stav',
        'lastActive'         => 'Naposledy aktívny',
        'actions'            => 'Akcie',
        'active'             => 'Aktívny',
        'inactive'           => 'Deaktivovaný',
        'resetPending'       => 'Čaká na nové heslo',
        'you'                => 'vy',
        'never'              => 'nikdy',
        'changeGroup'        => 'Zmeniť rolu',
        'changeGroupConfirm' => 'Zmeniť rolu tohto zamestnanca? Jeho oprávnenia sa zmenia hneď.',
        'deactivate'         => 'Deaktivovať',
        'activate'           => 'Aktivovať',
        'forceReset'         => 'Vynútiť zmenu hesla',
        'deactivateConfirm'  => 'Deaktivovať tento účet? Zamestnanec sa nebude môcť prihlásiť.',
        'forceResetConfirm'  => 'Zamestnanec si bude musieť pri ďalšej požiadavke nastaviť nové heslo. Pokračovať?',
        'invited'            => 'Pozvánka pre {0} je na ceste.',
        'groupChanged'       => 'Rola je zmenená.',
        'deactivated'        => 'Účet je deaktivovaný.',
        'activated'          => 'Účet je znova aktívny.',
        'resetForced'        => 'Pri ďalšej požiadavke si zamestnanec nastaví nové heslo.',
        'banMessage'         => 'Váš účet je deaktivovaný.',
        'groups'             => [
            'superadmin' => 'Super admin',
            'admin'      => 'Admin',
        ],
        'errors' => [
            'self'           => 'Vlastný účet takto meniť nemôžete.',
            'lastSuperadmin' => 'Toto je posledný aktívny super admin; obchod musí mať aspoň jedného.',
            'emailTaken'     => 'Účet s týmto e-mailom už existuje.',
            'group'          => 'Neplatná rola.',
            'notStaff'       => 'Tento používateľ nie je zamestnanec.',
        ],
        // php spark staff:create
        'cli' => [
            'emailPrompt'  => 'E-mail',
            'invalidEmail' => 'Toto nie je platná e-mailová adresa.',
            'created'      => 'Účet zamestnanca {0} ({1}) je vytvorený.',
            'password'     => 'Jednorazové heslo: {0}',
            'next'         => 'Prihláste sa na {0}: prihlásenie si vypýta kód poslaný na tento e-mail a potom nové heslo. Najprv nastavte e-mail (email.* v .env).',
        ],
        'invite' => [
            'subject'  => 'Pozvánka do administrácie obchodu {0}',
            'body'     => 'Boli ste pozvaný do administrácie obchodu {0}. Kliknutím na tlačidlo nižšie sa prihlásite a nastavíte si heslo.',
            'validity' => 'Odkaz platí {0} dni a dá sa použiť iba raz.',
            'button'   => 'Prihlásiť sa',
        ],
    ],
];
