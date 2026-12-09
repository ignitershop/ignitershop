<?php

declare(strict_types=1);

namespace IgniterShop\Tax\Data;

use IgniterShop\Tax\Entities\TaxClass;
use IgniterShop\Tax\Libraries\RateSchedule;

/**
 * A tax class as the admin shows it: its name, the rate in force today and
 * what is planned.
 */
final readonly class TaxClassSummary
{
    /**
     * @param TaxClass|null  $current  the rate in force today
     * @param list<TaxClass> $upcoming rates that start later, the nearest first
     * @param list<TaxClass> $periods  every dated rate, newest first
     */
    public function __construct(
        public string $code,
        public string $label,
        public ?TaxClass $current,
        public array $upcoming,
        public array $periods,
        public RateSchedule $schedule,
    ) {
    }

    /**
     * The row names are read from and logged against: the oldest one.
     */
    public function first(): TaxClass
    {
        return $this->schedule->periods()[0];
    }

    public function isCurrent(TaxClass $period): bool
    {
        return $this->current !== null && $this->current->id === $period->id;
    }

    public function isUpcoming(TaxClass $period): bool
    {
        return array_any($this->upcoming, static fn ($upcoming) => $upcoming->id === $period->id);
    }
}
