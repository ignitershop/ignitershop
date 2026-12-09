<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use Config\Database;
use IgniterShop\Catalog\Entities\StockMovement;
use IgniterShop\Catalog\Enums\StockReason;
use IgniterShop\Catalog\Exceptions\InsufficientStockException;
use IgniterShop\Catalog\Libraries\StockReference;
use IgniterShop\Catalog\Models\StockMovementModel;
use IgniterShop\Core\Services\RunsInTransaction;
use InvalidArgumentException;

/**
 * The only way a variant's stock changes. Every change is one atomic
 * UPDATE of product_variants plus a stock_movements row, in one
 * transaction (or in the caller's, e.g. placing an order):
 *
 * - adjust(): adds a signed number of pieces (`stock_on_hand + ?`); with a
 *   floor the update is guarded and refused when the stock would end below
 *   it, so two orders can never sell the same last piece;
 * - set(): sets the stock to a count (a stocktake, an import), locking the
 *   row to learn what it was, and records the difference.
 *
 * After each change `catalog.stockChanged` fires with the movement and the
 * product id. It fires inside the caller's transaction, so a listener must
 * not assume the change is committed (queue work rather than send mail).
 */
class StockService
{
    use RunsInTransaction;

    public const string EVENT = 'catalog.stockChanged';

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private readonly BaseConnection $db;

    private readonly StockMovementModel $movements;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?BaseConnection $db = null, ?StockMovementModel $movements = null)
    {
        $this->db        = $db ?? Database::connect();
        $this->movements = $movements ?? model(StockMovementModel::class, false);
    }

    /**
     * Adds $delta pieces (negative to take them).
     *
     * @param int|null $floor the stock may not end below this (0: never oversell); null for no guard
     *
     * @return int the stock after the change
     *
     * @throws InsufficientStockException when the guard refused the change
     * @throws InvalidArgumentException   for an unknown variant
     */
    public function adjust(
        int $variantId,
        int $delta,
        StockReason $reason,
        ?StockReference $reference = null,
        ?string $note = null,
        ?int $userId = null,
        ?int $floor = null,
    ): int {
        if ($delta === 0) {
            return $this->current($variantId, false);
        }

        return $this->transaction($this->db, function () use ($variantId, $delta, $reason, $reference, $note, $userId, $floor): int {
            $sql   = 'UPDATE ' . $this->variantsTable() . ' SET stock_on_hand = stock_on_hand + ?, updated_at = ? WHERE id = ?';
            $binds = [$delta, Time::now()->toDateTimeString(), $variantId];

            if ($floor !== null) {
                $sql .= ' AND stock_on_hand >= ?';
                $binds[] = $floor - $delta;
            }

            $this->db->query($sql, $binds);

            if ($this->db->affectedRows() !== 1) {
                $this->current($variantId, false);

                throw new InsufficientStockException($variantId);
            }

            [$productId, $after] = $this->read($variantId, false);

            $this->record($variantId, $productId, $delta, $after, $reason, $reference, $note, $userId);

            return $after;
        });
    }

    /**
     * Sets the stock to $quantity and records the difference; nothing is
     * recorded when it already is $quantity.
     *
     * @return int the stock after the change ($quantity)
     *
     * @throws InvalidArgumentException for an unknown variant
     */
    public function set(
        int $variantId,
        int $quantity,
        StockReason $reason,
        ?StockReference $reference = null,
        ?string $note = null,
        ?int $userId = null,
    ): int {
        return $this->transaction($this->db, function () use ($variantId, $quantity, $reason, $reference, $note, $userId): int {
            [$productId, $before] = $this->read($variantId, true);

            if ($before === $quantity) {
                return $quantity;
            }

            $this->db->query(
                'UPDATE ' . $this->variantsTable() . ' SET stock_on_hand = ?, updated_at = ? WHERE id = ?',
                [$quantity, Time::now()->toDateTimeString(), $variantId],
            );

            $this->record($variantId, $productId, $quantity - $before, $quantity, $reason, $reference, $note, $userId);

            return $quantity;
        });
    }

    /**
     * The variant's stock on hand now.
     *
     * @throws InvalidArgumentException for an unknown variant
     */
    public function current(int $variantId, bool $lock = false): int
    {
        return $this->read($variantId, $lock)[1];
    }

    /**
     * @return array{int, int} product id, stock on hand
     *
     * @throws InvalidArgumentException
     */
    private function read(int $variantId, bool $lock): array
    {
        $result = $this->db->query(
            'SELECT product_id, stock_on_hand FROM ' . $this->variantsTable() . ' WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''),
            [$variantId],
        );
        $row = $result instanceof BaseResult ? $result->getRowArray() : null;

        if ($row === null) {
            throw new InvalidArgumentException('Unknown variant ' . $variantId . '.');
        }

        return [(int) $row['product_id'], (int) $row['stock_on_hand']];
    }

    private function record(
        int $variantId,
        int $productId,
        int $change,
        int $after,
        StockReason $reason,
        ?StockReference $reference,
        ?string $note,
        ?int $userId,
    ): void {
        $note = $note === null ? null : mb_substr(trim($note), 0, 255);

        $id = $this->movements->insert([
            'variant_id'      => $variantId,
            'change'          => $change,
            'stock_after'     => $after,
            'reason'          => $reason->value,
            'reference_type'  => $reference?->type,
            'reference_id'    => $reference?->id,
            'reference_label' => $reference?->label === null ? null : mb_substr($reference->label, 0, 64),
            'note'            => $note === '' ? null : $note,
            'user_id'         => $userId,
        ]);

        $movement = $this->movements->find($id);
        assert($movement instanceof StockMovement);

        Events::trigger(self::EVENT, $movement, $productId);
    }

    private function variantsTable(): string
    {
        return $this->db->escapeIdentifiers($this->db->prefixTable('product_variants'));
    }
}
