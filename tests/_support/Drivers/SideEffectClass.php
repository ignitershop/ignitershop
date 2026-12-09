<?php

declare(strict_types=1);

namespace Tests\Support\Drivers;

/**
 * Not a driver. Counts its constructions so tests can prove the driver
 * factories never instantiate a class before checking its interface.
 */
final class SideEffectClass
{
    public static int $constructed = 0;

    public function __construct()
    {
        self::$constructed++;
    }
}
