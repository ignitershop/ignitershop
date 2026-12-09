<?php

declare(strict_types=1);

namespace IgniterShop\Tax\Libraries;

use DateTimeImmutable;
use IgniterShop\Tax\Data\RatePlan;
use IgniterShop\Tax\Entities\TaxClass;
use IgniterShop\Tax\Exceptions\TaxClassValidationException;

/**
 * The dated rates of one tax class, and what changing them means.
 *
 * Orders, invoices and the price history were made with the rate of their
 * day, so a rate that is or was in force is never edited: a new rate closes
 * the period before it (valid_to = the day before) and opens its own. Only
 * a rate that has not started yet may be corrected or removed.
 *
 * The class only works out a plan (RatePlan); it reads and writes nothing.
 * Dates are Y-m-d strings, which compare like dates; valid_to is the last
 * day of a period, inclusive, and null while it has no end.
 */
final class RateSchedule
{
    /**
     * Oldest first.
     *
     * @var list<TaxClass>
     */
    private array $periods;

    /**
     * @param list<TaxClass> $periods the rows of one class, in any order
     */
    public function __construct(array $periods)
    {
        usort($periods, static fn (TaxClass $a, TaxClass $b): int => $a->valid_from <=> $b->valid_from);

        $this->periods = $periods;
    }

    /**
     * @return list<TaxClass> oldest first
     */
    public function periods(): array
    {
        return $this->periods;
    }

    /**
     * The period in force on a day, or null.
     */
    public function inForce(string $date): ?TaxClass
    {
        foreach (array_reverse($this->periods) as $period) {
            if ($period->valid_from <= $date && ($period->valid_to === null || $period->valid_to >= $date)) {
                return $period;
            }
        }

        return null;
    }

    /**
     * The rate in force on a day ("23.00"), or null.
     */
    public function rateOn(string $date): ?string
    {
        return $this->inForce($date)?->rate;
    }

    /**
     * Periods that start after the day: the planned changes.
     *
     * @return list<TaxClass>
     */
    public function upcoming(string $today): array
    {
        return array_values(array_filter($this->periods, static fn (TaxClass $period): bool => $period->valid_from > $today));
    }

    public function find(int $id): ?TaxClass
    {
        foreach ($this->periods as $period) {
            if ($period->id === $id) {
                return $period;
            }
        }

        return null;
    }

    /**
     * Whether two periods share a day.
     */
    public function hasOverlap(): bool
    {
        foreach ($this->periods as $index => $period) {
            $next = $this->periods[$index + 1] ?? null;

            if ($next === null) {
                break;
            }

            if ($period->valid_to === null || $period->valid_to >= $next->valid_from) {
                return true;
            }
        }

        return false;
    }

    /**
     * A new rate from a day on: closes the period that day falls into and
     * takes over its end, so a change put before a planned one ends the day
     * before that one starts.
     *
     * @param string $rate "20.00"
     *
     * @throws TaxClassValidationException when the day is in the past, a rate already
     *                                     starts that day, or the rate is the one in force then
     */
    public function planChange(string $rate, string $from, string $today): RatePlan
    {
        if ($this->periods === []) {
            return new RatePlan(insert: ['rate' => $rate, 'valid_from' => $from, 'valid_to' => null]);
        }

        if ($from < $today) {
            throw TaxClassValidationException::forField('valid_from', 'past');
        }

        $previous = null;
        $next     = null;

        foreach ($this->periods as $period) {
            if ($period->valid_from === $from) {
                throw TaxClassValidationException::forField('valid_from', $from > $today ? 'takenUpcoming' : 'takenToday');
            }

            if ($period->valid_from < $from) {
                $previous = $period;
            } elseif ($next === null) {
                $next = $period;
            }
        }

        $updates = [];

        if ($previous !== null && ($previous->valid_to === null || $previous->valid_to >= $from)) {
            if (self::sameRate($previous->rate, $rate)) {
                throw TaxClassValidationException::forField('rate', 'sameRate');
            }

            $updates[$previous->id] = ['valid_to' => self::dayBefore($from)];
        }

        return new RatePlan($updates, [
            'rate'       => $rate,
            'valid_from' => $from,
            'valid_to'   => $next === null ? null : self::dayBefore($next->valid_from),
        ]);
    }

    /**
     * Another rate or first day for a period that has not started yet. The
     * day stays between the periods around it, and the period before ends
     * the day before the new first day.
     *
     * @throws TaxClassValidationException when the period has started, the day is in the
     *                                     past or outside the periods around it
     */
    public function planCorrection(int $id, string $rate, string $from, string $today): RatePlan
    {
        [$period, $previous, $next] = $this->upcomingWithNeighbours($id, $today);

        if ($from < $today) {
            throw TaxClassValidationException::forField('valid_from', 'past');
        }

        if (($previous !== null && $from <= $previous->valid_from) || ($next !== null && $from >= $next->valid_from)) {
            throw TaxClassValidationException::forField('valid_from', 'order');
        }

        $updates = [$period->id => ['rate' => $rate, 'valid_from' => $from]];

        if ($previous !== null && self::meets($previous, $period, $from)) {
            $updates[$previous->id] = ['valid_to' => self::dayBefore($from)];
        }

        return new RatePlan($updates);
    }

    /**
     * Takes a period that has not started yet away; the period before it
     * goes on to where the removed one ended.
     *
     * @throws TaxClassValidationException when the period has started or is the only one
     */
    public function planRemoval(int $id, string $today): RatePlan
    {
        [$period, $previous] = $this->upcomingWithNeighbours($id, $today);

        if (count($this->periods) === 1) {
            throw TaxClassValidationException::forField('class', 'onlyPeriod');
        }

        $updates = [];

        if ($previous !== null && self::meets($previous, $period, $period->valid_from)) {
            $updates[$previous->id] = ['valid_to' => $period->valid_to];
        }

        return new RatePlan($updates, null, $period->id);
    }

    /**
     * The schedule as it will be once the plan is written.
     */
    public function with(RatePlan $plan): self
    {
        $periods = [];

        foreach ($this->periods as $period) {
            if ($period->id === $plan->delete) {
                continue;
            }

            $periods[] = new TaxClass([...$period->toRawArray(), ...($plan->updates[$period->id] ?? [])]);
        }

        if ($plan->insert !== null) {
            $first     = $this->periods[0] ?? null;
            $periods[] = new TaxClass(['code' => $first->code ?? '', 'name' => $first->name ?? '', ...$plan->insert]);
        }

        return new self($periods);
    }

    /**
     * @return array{TaxClass, TaxClass|null, TaxClass|null} the period, the one before and the one after
     *
     * @throws TaxClassValidationException when there is no such period or it has started
     */
    private function upcomingWithNeighbours(int $id, string $today): array
    {
        foreach ($this->periods as $index => $period) {
            if ($period->id !== $id) {
                continue;
            }

            if ($period->valid_from <= $today) {
                break;
            }

            return [$period, $this->periods[$index - 1] ?? null, $this->periods[$index + 1] ?? null];
        }

        throw TaxClassValidationException::forField('class', 'notUpcoming');
    }

    /**
     * Whether the period before ends where the next one starts (or runs
     * into its new first day), so its end follows that day.
     */
    private static function meets(TaxClass $previous, TaxClass $period, string $from): bool
    {
        return $previous->valid_to === null
            || $previous->valid_to === self::dayBefore($period->valid_from)
            || $previous->valid_to >= $from;
    }

    private static function sameRate(string $a, string $b): bool
    {
        return VatCalculator::toBasisPoints($a) === VatCalculator::toBasisPoints($b);
    }

    private static function dayBefore(string $date): string
    {
        return (new DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d');
    }
}
