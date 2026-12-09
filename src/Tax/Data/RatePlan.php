<?php

declare(strict_types=1);

namespace IgniterShop\Tax\Data;

/**
 * What a change of a class's rates does to its rows: worked out by
 * RateSchedule, written by TaxClassAdmin.
 */
final readonly class RatePlan
{
    /**
     * @param array<int, array{rate?: string, valid_from?: string, valid_to?: string|null}> $updates row id => new values
     * @param array{rate: string, valid_from: string, valid_to: string|null}|null           $insert  the new dated rate
     * @param int|null                                                                      $delete  id of the row to remove
     */
    public function __construct(
        public array $updates = [],
        public ?array $insert = null,
        public ?int $delete = null,
    ) {
    }
}
