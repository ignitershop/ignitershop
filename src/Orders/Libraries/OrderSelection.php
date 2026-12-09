<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Libraries;

/**
 * The orders checked in the admin list (order_ids[]), as unique positive
 * integers. Anything else in the request is dropped.
 *
 * @internal
 */
final class OrderSelection
{
    /**
     * @return list<int>
     */
    public static function ids(mixed $value): array
    {
        $ids = [];

        foreach (is_array($value) ? $value : [] as $id) {
            if (is_string($id) && ctype_digit($id) && strlen($id) <= 10 && (int) $id > 0) {
                $ids[(int) $id] = (int) $id;
            }
        }

        return array_values($ids);
    }
}
