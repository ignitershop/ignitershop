<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

/**
 * Sorts the lists domain Registrars append to (search providers, quick
 * actions, dashboard notices, …), so the result does not depend on the
 * order CodeIgniter discovers the domains in.
 *
 * An entry carries an optional `order`; lower comes first and an entry
 * without one counts as DEFAULT, the same rule as the admin sidebar
 * (AdminMenu). Equal orders are settled by a name, never by the position
 * in the list.
 *
 * @internal
 */
final class OrderedList
{
    public const int DEFAULT = 100;

    /**
     * A list of classes, each entry either a class name or
     * `['class' => Name::class, 'order' => 10]`. Equal orders are sorted
     * by class name; a class listed twice is kept once, at its lowest
     * order.
     *
     * @param array<array-key, mixed> $entries
     *
     * @return list<string>
     */
    public static function classes(array $entries): array
    {
        return self::names($entries, 'class');
    }

    /**
     * The same for entries named by another key, e.g. view cells:
     * `'Name::method'` or `['cell' => 'Name::method', 'order' => 10]`.
     *
     * @param array<array-key, mixed> $entries
     *
     * @return list<string>
     */
    public static function names(array $entries, string $key): array
    {
        $orders = [];

        foreach ($entries as $entry) {
            $name = is_array($entry) ? ($entry[$key] ?? null) : $entry;

            if (! is_string($name) || $name === '') {
                continue;
            }

            $name  = ltrim($name, '\\');
            $order = is_array($entry) && is_int($entry['order'] ?? null) ? $entry['order'] : self::DEFAULT;

            $orders[$name] = min($orders[$name] ?? $order, $order);
        }

        $names = array_keys($orders);

        usort($names, static fn (string $a, string $b): int => [$orders[$a], $a] <=> [$orders[$b], $b]);

        return $names;
    }

    /**
     * A list of arrays sorted by their `order` key; equal orders are
     * sorted by the value of $tieBreaker (a key every item has, such as
     * its route).
     *
     * @template T of array<string, mixed>
     *
     * @param array<array-key, T> $items
     *
     * @return list<T>
     */
    public static function items(array $items, string $tieBreaker): array
    {
        $items = array_values($items);

        usort($items, static fn (array $a, array $b): int => [self::order($a), self::name($a, $tieBreaker)] <=> [self::order($b), self::name($b, $tieBreaker)]);

        return $items;
    }

    /**
     * @param array<string, mixed> $item
     */
    private static function order(array $item): int
    {
        return is_int($item['order'] ?? null) ? $item['order'] : self::DEFAULT;
    }

    /**
     * @param array<string, mixed> $item
     */
    private static function name(array $item, string $key): string
    {
        return is_scalar($item[$key] ?? null) ? (string) $item[$key] : '';
    }
}
