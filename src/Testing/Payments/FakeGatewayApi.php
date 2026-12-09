<?php

declare(strict_types=1);

namespace IgniterShop\Testing\Payments;

use IgniterShop\Payments\Exceptions\GatewayException;
use IgniterShop\Payments\Exceptions\GatewayOutcomeUnknownException;
use RuntimeException;

/**
 * The fake gateway behind FakeGateway: it records every call (`create`,
 * `status`, `refund`) with what the driver sent, and answers with the
 * queued answers in order, or a queued failure (a GatewayException, as
 * a real driver throws when its gateway refuses or cannot be reached, or
 * a GatewayOutcomeUnknownException for a timeout).
 */
class FakeGatewayApi
{
    /**
     * @var list<array{action: string, data: array<string, mixed>}>
     */
    public array $requests = [];

    /**
     * @var list<array<string, mixed>|GatewayException>
     */
    private array $queue = [];

    /**
     * @param string $allowedIp the only address notifications are accepted from
     * @param string $secret    what a notification has to carry
     */
    public function __construct(
        public string $allowedIp = '192.0.2.10',
        public string $secret = 'test-secret-value',
        public string $currency = 'EUR',
    ) {
    }

    /**
     * Queues the answer to the next call.
     *
     * @param array<string, mixed> $answer
     */
    public function respond(array $answer): self
    {
        $this->queue[] = $answer;

        return $this;
    }

    /**
     * Makes the next call fail as if the gateway were unreachable.
     */
    public function failWith(string $message): self
    {
        $this->queue[] = new GatewayException($message);

        return $this;
    }

    /**
     * Makes the next call time out: the gateway may have carried it out.
     */
    public function timeOut(string $message = 'The fake gateway timed out.'): self
    {
        $this->queue[] = new GatewayOutcomeUnknownException($message);

        return $this;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     *
     * @throws GatewayException
     */
    public function call(string $action, array $data): array
    {
        $this->requests[] = ['action' => $action, 'data' => $data];

        $next = array_shift($this->queue);

        if ($next === null) {
            throw new RuntimeException('FakeGatewayApi: no answer queued for ' . $action);
        }

        if ($next instanceof GatewayException) {
            throw $next;
        }

        return $next;
    }

    /**
     * @return array{action: string, data: array<string, mixed>}
     */
    public function lastRequest(): array
    {
        $last = end($this->requests);

        if ($last === false) {
            throw new RuntimeException('No request was made.');
        }

        return $last;
    }

    /**
     * What the driver sent with the last call.
     *
     * @return array<string, mixed>
     */
    public function lastData(): array
    {
        return $this->lastRequest()['data'];
    }
}
