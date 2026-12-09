<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;
use IgniterShop\Catalog\Enums\StockReason;

/**
 * One change of a variant's stock (see StockService).
 *
 * @property int         $change          signed: + in, - out
 * @property Time|null   $created_at
 * @property int         $id
 * @property string|null $note
 * @property string      $reason
 * @property int|null    $reference_id
 * @property string|null $reference_label
 * @property string|null $reference_type
 * @property int         $stock_after
 * @property int|null    $user_id
 * @property int         $variant_id
 */
class StockMovement extends Entity
{
    public const string REFERENCE_ORDER = 'order';

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'           => '?int',
        'variant_id'   => 'int',
        'change'       => 'int',
        'stock_after'  => 'int',
        'reference_id' => '?int',
        'user_id'      => '?int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['created_at'];

    public function reasonEnum(): ?StockReason
    {
        return StockReason::tryFrom($this->reason);
    }

    /**
     * The reason's label; an unknown reason (from an extension) as it is.
     */
    public function reasonLabel(): string
    {
        return $this->reasonEnum()?->label() ?? $this->reason;
    }

    /**
     * "+3" or "−2".
     */
    public function signedChange(): string
    {
        return ($this->change > 0 ? '+' : ($this->change < 0 ? '−' : '')) . abs($this->change);
    }

    public function isIncrease(): bool
    {
        return $this->change > 0;
    }
}
