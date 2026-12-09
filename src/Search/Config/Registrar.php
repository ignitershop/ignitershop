<?php

declare(strict_types=1);

namespace IgniterShop\Search\Config;

use IgniterShop\Search\Jobs\ReindexJob;

/**
 * Registers the domain's queue job. `jobHandlers` is a keyed array, so it
 * is merged into the app's Queue config.
 *
 * @internal
 */
final class Registrar
{
    /**
     * @return array{jobHandlers: array<string, class-string>}
     */
    public static function Queue(): array
    {
        return [
            'jobHandlers' => [
                ReindexJob::NAME => ReindexJob::class,
            ],
        ];
    }
}
