<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Jobs;

use CodeIgniter\Queue\BaseJob;
use CodeIgniter\Queue\Interfaces\JobInterface;
use IgniterShop\Returns\Libraries\ReturnsMailer;
use RuntimeException;

/**
 * Sends one withdrawal or complaint e-mail. Payload: {kind, id, mail}, see
 * ReturnsMailer. Registered as `returns-mail` in the domain Registrar.
 *
 * @internal
 */
final class ReturnsMailJob extends BaseJob implements JobInterface
{
    protected int $tries      = 3;
    protected int $retryAfter = 300;

    public function process(): void
    {
        $kind = (string) ($this->data['kind'] ?? '');
        $id   = (int) ($this->data['id'] ?? 0);
        $mail = (string) ($this->data['mail'] ?? '');

        if ($kind === '' || $id < 1 || $mail === '') {
            throw new RuntimeException('ReturnsMailJob: missing kind, id or mail.');
        }

        (new ReturnsMailer())->send($kind, $id, $mail);
    }
}
