<?php

declare(strict_types=1);

return [
    'menu'           => 'E-mail',
    'title'          => 'Sending e-mail',
    'intro'          => 'How the shop sends e-mail to customers and to you: order confirmations, invoices, password resets.',
    'formHasErrors'  => 'The form has errors.',
    'save'           => 'Save',
    'saved'          => 'The e-mail settings were saved.',
    'noFields'       => 'Nothing to fill in.',
    'noKeyWarning'   => 'The server has no encryption key, so an SMTP password cannot be stored. Ask the server administrator to set one. A provider without a password still works.',
    'passwordStored' => 'A password is stored. Fill in only to change it.',
    'forgetPassword' => 'Delete the stored password',
    'groups'         => [
        'connection' => 'Provider and connection',
        'sender'     => 'Sender',
    ],
    'fields' => [
        'provider'     => 'Provider',
        'host'         => 'SMTP server',
        'port'         => 'Port',
        'encryption'   => 'Encryption',
        'username'     => 'Username',
        'password'     => 'Password',
        'heloHostname' => 'Sending server domain',
        'fromEmail'    => 'Sender e-mail',
        'fromName'     => 'Sender name',
        'replyTo'      => 'Send replies to',
    ],
    'hints' => [
        'port'         => 'Usually 587 with STARTTLS, or 465 with TLS.',
        'username'     => 'Empty: no login (for example a relay that trusts the server\'s IP address).',
        'password'     => 'Stored encrypted and never shown again.',
        'heloHostname' => 'The domain the shop greets the SMTP server with, for example the shop\'s domain. Empty: the domain of the shop\'s address.',
        'fromEmail'    => 'Empty: {0}',
        'fromName'     => 'Empty: {0}',
        'replyTo'      => 'Where customers\' replies go. Empty: the sender address.',
    ],
    'placeholders' => [
        'host'         => 'smtp.example.com',
        'port'         => '587',
        'username'     => 'shop@example.com',
        'heloHostname' => 'example.com',
        'fromEmail'    => 'shop@example.com',
        'fromName'     => 'Example Shop',
        'replyTo'      => 'support@example.com',
        'testTo'       => 'jane@example.com',
    ],
    'encryption' => [
        'tls'  => 'STARTTLS (port 587)',
        'ssl'  => 'TLS (port 465)',
        'none' => 'No encryption',
    ],
    'providers' => [
        'env' => [
            'label'       => 'Server settings',
            'description' => 'E-mail goes out through the mail server the server administrator has set up. Nothing to fill in here.',
        ],
        'smtp' => [
            'label'       => 'Custom SMTP server',
            'description' => 'Any SMTP server: your hosting, a company server, or a service such as Resend, Postmark or Brevo.',
        ],
        'google_workspace' => [
            'label'       => 'Google Workspace (SMTP relay)',
            'description' => 'Sends through smtp-relay.gmail.com, port 587, STARTTLS. In the Google Admin console turn on Apps › Google Workspace › Gmail › Routing › SMTP relay service, allow the server\'s IP address and senders from your domains. Fill in a login only when the server has no fixed IP address (a user\'s address and an app password).',
        ],
    ],
    'test' => [
        'title'   => 'Test e-mail',
        'hint'    => 'Sends an e-mail with the saved settings. Save your changes first.',
        'to'      => 'Recipient',
        'send'    => 'Send test e-mail',
        'subject' => 'Test e-mail from the shop',
        'body'    => 'If you received this e-mail, the shop can send e-mail.',
        'via'     => 'Sent through: {0}',
        'sent'    => 'The test e-mail was sent to {0}. Check the inbox and the spam folder.',
        'failed'  => 'The e-mail could not be sent.',
    ],
    'validation' => [
        'host'  => 'Enter a host name or an IP address, e.g. smtp.example.com.',
        'noKey' => 'The password cannot be stored: the server has no encryption key (encryption.key).',
    ],
    'account' => [
        'helpLine' => 'Questions about an order? Just reply to any e-mail we sent you.',
    ],
    'email' => [
        'signature' => [
            'line'    => '',
            'name'    => '',
            'tagline' => '',
        ],
        'helpLine' => 'Questions? Just reply to this e-mail.',
        'social'   => [
            'label' => '',
        ],
    ],
    'seller' => [
        'companyId' => 'Company ID',
        'taxId'     => 'Tax ID',
        'vatId'     => 'VAT ID',
        'contact'   => 'Contact',
    ],
];
