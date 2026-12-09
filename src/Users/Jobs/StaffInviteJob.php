<?php

declare(strict_types=1);

namespace IgniterShop\Users\Jobs;

use CodeIgniter\Queue\BaseJob;
use CodeIgniter\Queue\Interfaces\JobInterface;
use IgniterShop\Users\Libraries\StaffInviteMailer;
use RuntimeException;

/**
 * Sends one staff invite. Payload: {user_id, locale, ip_address,
 * user_agent}. Registered as `staff-invite` in the domain Registrar.
 *
 * @internal
 */
final class StaffInviteJob extends BaseJob implements JobInterface
{
    protected int $tries      = 3;
    protected int $retryAfter = 300;

    public function process(): void
    {
        $userId = (int) ($this->data['user_id'] ?? 0);

        if ($userId < 1) {
            throw new RuntimeException('StaffInviteJob: missing user_id.');
        }

        (new StaffInviteMailer())->send($userId, [
            'locale'     => (string) ($this->data['locale'] ?? ''),
            'ip_address' => (string) ($this->data['ip_address'] ?? ''),
            'user_agent' => (string) ($this->data['user_agent'] ?? ''),
        ]);
    }
}
