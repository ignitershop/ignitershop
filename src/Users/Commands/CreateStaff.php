<?php

declare(strict_types=1);

namespace IgniterShop\Users\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use IgniterShop\Users\Config\AuthGroups;
use IgniterShop\Users\Exceptions\StaffException;
use IgniterShop\Users\Services\StaffService;
use Override;

/**
 * Creates a staff account from the command line, with a random one-time
 * password it prints once. A new shop gets its first superadmin this way;
 * later staff are invited from the admin (admin/staff), which e-mails them
 * a login link instead.
 *
 * The password has to be changed at the first login, and staff logins ask
 * for a code sent by e-mail, so the shop's e-mail must work.
 *
 * @internal
 */
final class CreateStaff extends BaseCommand
{
    protected $group       = 'Users';
    protected $name        = 'staff:create';
    protected $description = 'Creates a staff account with a one-time password, e.g. the first superadmin of a new shop.';
    protected $usage       = 'staff:create <email> [--group superadmin|admin]';
    protected $arguments   = [
        'email' => 'E-mail of the staff member, their login.',
    ];
    protected $options = [
        '--group' => 'Role: superadmin (default) or admin.',
    ];

    #[Override]
    public function run(array $params): int
    {
        $email = trim((string) ($params[0] ?? ''));

        if ($email === '') {
            $email = trim(CLI::prompt(lang('Users.staff.cli.emailPrompt'), null, 'required'));
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            CLI::error(lang('Users.staff.cli.invalidEmail'));

            return EXIT_USER_INPUT;
        }

        $group    = $params['group'] ?? CLI::getOption('group');
        $group    = is_string($group) && $group !== '' ? $group : AuthGroups::SUPERADMIN;
        $password = self::password();

        try {
            (new StaffService())->create($email, $group, $password);
        } catch (StaffException $e) {
            CLI::error($e->getMessage());

            return EXIT_USER_INPUT;
        }

        CLI::write(lang('Users.staff.cli.created', [$email, $group]), 'green');
        CLI::write(lang('Users.staff.cli.password', [$password]), 'yellow');
        CLI::write(lang('Users.staff.cli.next', [url_to('login')]));

        return EXIT_SUCCESS;
    }

    /**
     * 24 URL-safe characters from 18 random bytes (144 bits).
     */
    private static function password(): string
    {
        return strtr(base64_encode(random_bytes(18)), '+/', '-_');
    }
}
