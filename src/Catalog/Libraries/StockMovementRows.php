<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

use CodeIgniter\Router\Exceptions\RouterException;
use CodeIgniter\Shield\Models\UserModel;
use IgniterShop\Catalog\Config\Stock;
use IgniterShop\Catalog\Entities\StockMovement;

/**
 * Stock movements as rows for the admin: the reference linked through
 * Stock::$referenceRoutes, the user by e-mail, the variant by SKU.
 *
 * @phpstan-type Row array{date: string, change: string, increase: bool, after: int, reason: string, reference: string, referenceUrl: string|null, user: string, note: string, sku: string}
 *
 * @internal
 */
final class StockMovementRows
{
    /**
     * @param list<StockMovement> $movements
     *
     * @return list<Row>
     */
    public static function from(array $movements): array
    {
        if ($movements === []) {
            return [];
        }

        $users  = self::users(array_values(array_unique(array_filter(array_map(static fn (StockMovement $movement): ?int => $movement->user_id, $movements)))));
        $skus   = self::skus(array_values(array_unique(array_map(static fn (StockMovement $movement): int => $movement->variant_id, $movements))));
        $routes = config(Stock::class)->referenceRoutes;

        return array_map(static fn (StockMovement $movement): array => [
            'date'         => $movement->created_at?->toDateTimeString() ?? '',
            'change'       => $movement->signedChange(),
            'increase'     => $movement->isIncrease(),
            'after'        => $movement->stock_after,
            'reason'       => $movement->reasonLabel(),
            'reference'    => self::referenceLabel($movement),
            'referenceUrl' => self::referenceUrl($movement, $routes),
            'user'         => $movement->user_id === null ? lang('Catalog.stock.system') : ($users[$movement->user_id] ?? '#' . $movement->user_id),
            'note'         => (string) $movement->note,
            'sku'          => $skus[$movement->variant_id] ?? '',
        ], $movements);
    }

    private static function referenceLabel(StockMovement $movement): string
    {
        if ($movement->reference_type === null) {
            return '';
        }

        return $movement->reference_label ?? ($movement->reference_id === null ? '' : '#' . $movement->reference_id);
    }

    /**
     * @param array<string, string> $routes
     */
    private static function referenceUrl(StockMovement $movement, array $routes): ?string
    {
        $route = $routes[(string) $movement->reference_type] ?? null;

        if ($route === null || $movement->reference_id === null) {
            return null;
        }

        try {
            $url = url_to($route, $movement->reference_id);
        } catch (RouterException) {
            return null;
        }

        return $url;
    }

    /**
     * @param list<int> $userIds
     *
     * @return array<int, string>
     */
    private static function users(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $names = [];

        foreach (model(UserModel::class, false)->withDeleted()->whereIn('id', $userIds)->findAll() as $user) {
            $names[(int) $user->id] = (string) ($user->email ?? $user->username ?? $user->id);
        }

        return $names;
    }

    /**
     * @param list<int> $variantIds
     *
     * @return array<int, string>
     */
    private static function skus(array $variantIds): array
    {
        $rows = db_connect()->table('product_variants')->select('id, sku')->whereIn('id', $variantIds)->get()->getResultArray();

        return array_map(strval(...), array_column($rows, 'sku', 'id'));
    }
}
