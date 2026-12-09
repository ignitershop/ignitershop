<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Omnibus (EU 2019/2161): the lowest price a variant had in the N days
 * before a price reduction.
 *
 * The window is [before - N days, before). Counted are the price in force
 * when the window opens (the last entry at or before its start) and every
 * price that started inside it. A price starting exactly at `before` is the
 * reduction itself and is left out.
 *
 * @internal
 */
final class LowestPriorPrice
{
    public const int DAYS = 30;

    /**
     * @param iterable<array{price_gross: int, valid_from: DateTimeInterface}> $history in any order
     *
     * @return int|null cents, or null when the variant had no price in the window
     */
    public static function find(iterable $history, DateTimeInterface $before, int $days = self::DAYS): ?int
    {
        if ($days < 1) {
            throw new InvalidArgumentException('The Omnibus window must be at least one day.');
        }

        $until = DateTimeImmutable::createFromInterface($before);
        $from  = $until->modify(sprintf('-%d days', $days));

        $inForceAtStart = null;
        $startedAt      = null;
        $lowest         = null;

        foreach ($history as $entry) {
            $validFrom = DateTimeImmutable::createFromInterface($entry['valid_from']);
            $price     = $entry['price_gross'];

            if ($validFrom >= $until) {
                continue;
            }

            if ($validFrom <= $from) {
                // Keep only the latest entry that started before the window.
                if ($startedAt === null || $validFrom >= $startedAt) {
                    $startedAt      = $validFrom;
                    $inForceAtStart = $price;
                }

                continue;
            }

            $lowest = $lowest === null ? $price : min($lowest, $price);
        }

        if ($inForceAtStart !== null) {
            $lowest = $lowest === null ? $inForceAtStart : min($lowest, $inForceAtStart);
        }

        return $lowest;
    }
}
