<?php

declare(strict_types=1);

namespace Tests\Support\Core;

/**
 * Cells for the slot renderer tests.
 */
final class FakeSlotCells
{
    public function first(string $name): string
    {
        return '[first ' . $name . ']';
    }

    public function second(string $name): string
    {
        return '[second ' . $name . ']';
    }

    public function empty(): string
    {
        return '';
    }
}
