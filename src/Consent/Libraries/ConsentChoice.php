<?php

declare(strict_types=1);

namespace IgniterShop\Consent\Libraries;

/**
 * A visitor's answer to the banner. Strictly necessary cookies need no
 * consent and are always on, so only the optional categories are kept.
 *
 * @internal
 */
final readonly class ConsentChoice
{
    public function __construct(
        public string $id,
        public int $version,
        public bool $analytics,
        public bool $marketing,
        public int $decidedAt,
    ) {
    }
}
