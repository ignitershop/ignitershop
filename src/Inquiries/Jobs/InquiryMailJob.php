<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Jobs;

use CodeIgniter\Queue\BaseJob;
use CodeIgniter\Queue\Interfaces\JobInterface;
use IgniterShop\Inquiries\Libraries\InquiryMailer;
use RuntimeException;

/**
 * Sends one inquiry e-mail. Payload: {id, mail}, see InquiryMailer.
 * Registered as `inquiry-mail` in the domain Registrar.
 *
 * @internal
 */
final class InquiryMailJob extends BaseJob implements JobInterface
{
    protected int $tries      = 3;
    protected int $retryAfter = 300;

    public function process(): void
    {
        $id   = (int) ($this->data['id'] ?? 0);
        $mail = (string) ($this->data['mail'] ?? '');

        if ($id < 1 || $mail === '') {
            throw new RuntimeException('InquiryMailJob: missing id or mail.');
        }

        (new InquiryMailer())->send($id, $mail);
    }
}
