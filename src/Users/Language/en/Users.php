<?php

declare(strict_types=1);

return [
    'emailIgnore'       => 'If you did not request this e-mail, you can safely ignore it.',
    'magicLinkSent'     => 'If an account exists for this address, we have just sent it an e-mail with a login link. The link is valid for {0} minutes.',
    'magicLinkMailBody' => 'Click the button below to log in. The link is valid for {0} minutes.',
    'devLogin'          => [
        'title'      => 'Development: sign in as',
        'loggedInAs' => 'Signed in as {0}.',
    ],
    'twoFactor' => [
        'expired'         => 'The code has expired. Request a new one.',
        'tooManyAttempts' => 'Too many wrong codes. Request a new one.',
    ],
    'activation' => [
        'expired'         => 'The code is no longer valid. A new one is on its way to your e-mail; if it does not arrive, reload this page in a few minutes.',
        'tooManyAttempts' => 'Too many wrong codes. A new one is on its way to your e-mail; if it does not arrive, reload this page in a few minutes.',
    ],
    'password' => [
        'title'  => 'Set your password',
        'intro'  => 'Choose a new password before you continue.',
        'submit' => 'Save password',
        'saved'  => 'Your password is saved.',
    ],
    'placeholders' => [
        'email'      => 'jane@example.com',
        'username'   => 'jane.doe',
        'token'      => '123456',
        'staffEmail' => 'colleague@example.com',
    ],
    'staff' => [
        'nav'                => 'Staff',
        'title'              => 'Staff',
        'new'                => 'Invite staff member',
        'newIntro'           => 'We will send an e-mail with a login link. After logging in, the staff member sets their own password.',
        'sendInvite'         => 'Send invite',
        'empty'              => 'No staff yet.',
        'email'              => 'E-mail',
        'group'              => 'Role',
        'status'             => 'Status',
        'lastActive'         => 'Last active',
        'actions'            => 'Actions',
        'active'             => 'Active',
        'inactive'           => 'Deactivated',
        'resetPending'       => 'Awaiting a new password',
        'you'                => 'you',
        'never'              => 'never',
        'changeGroup'        => 'Change role',
        'changeGroupConfirm' => 'Change the role of this staff member? Their permissions change right away.',
        'deactivate'         => 'Deactivate',
        'activate'           => 'Activate',
        'forceReset'         => 'Force password reset',
        'deactivateConfirm'  => 'Deactivate this account? The staff member will not be able to log in.',
        'forceResetConfirm'  => 'The staff member will have to set a new password on their next request. Continue?',
        'invited'            => 'An invite to {0} is on its way.',
        'groupChanged'       => 'The role is changed.',
        'deactivated'        => 'The account is deactivated.',
        'activated'          => 'The account is active again.',
        'resetForced'        => 'The staff member will set a new password on their next request.',
        'banMessage'         => 'Your account is deactivated.',
        'groups'             => [
            'superadmin' => 'Super admin',
            'admin'      => 'Admin',
        ],
        'errors' => [
            'self'           => 'You cannot change your own account this way.',
            'lastSuperadmin' => 'This is the last active super admin; the shop needs at least one.',
            'emailTaken'     => 'An account with this e-mail already exists.',
            'group'          => 'Invalid role.',
            'notStaff'       => 'This user is not a staff member.',
        ],
        // php spark staff:create
        'cli' => [
            'emailPrompt'  => 'E-mail',
            'invalidEmail' => 'This is not a valid e-mail address.',
            'created'      => 'Staff account {0} ({1}) created.',
            'password'     => 'One-time password: {0}',
            'next'         => 'Sign in at {0}: the login asks for a code sent to this e-mail, then for a new password. Configure e-mail (email.* in .env) first.',
        ],
        'invite' => [
            'subject'  => 'Your invite to the {0} admin',
            'body'     => 'You have been invited to the {0} shop admin. Click the button below to log in and set your password.',
            'validity' => 'The link is valid for {0} days and works only once.',
            'button'   => 'Log in',
        ],
    ],
];
