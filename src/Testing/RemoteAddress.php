<?php

declare(strict_types=1);

namespace IgniterShop\Testing;

/**
 * The client address of the next feature test requests (REMOTE_ADDR in the
 * superglobals service). Without it test requests come from 0.0.0.0. Call
 * resetRemoteAddress() in tearDown().
 */
trait RemoteAddress
{
    protected function fromAddress(string $address): void
    {
        service('superglobals')->setServer('REMOTE_ADDR', $address);
    }

    protected function resetRemoteAddress(): void
    {
        service('superglobals')->unsetServer('REMOTE_ADDR');
    }
}
