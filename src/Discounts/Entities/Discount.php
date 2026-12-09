<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;
use IgniterShop\Discounts\Enums\DiscountScope;
use IgniterShop\Discounts\Enums\DiscountType;
use IgniterShop\Discounts\Libraries\DiscountMath;

/**
 * A discount rule. `value` is basis points for a percentage, gross cents
 * for a fixed amount and 0 for free shipping; `code` is upper case, null
 * for an automatic discount.
 *
 * @property string|null $code
 * @property Time|null   $ends_at
 * @property bool        $first_order_only
 * @property int         $id
 * @property bool        $is_active
 * @property bool        $logged_in_only
 * @property int|null    $min_goods_gross
 * @property string      $scope
 * @property Time|null   $starts_at
 * @property string      $type
 * @property int|null    $usage_limit
 * @property int|null    $usage_limit_per_customer
 * @property int         $used_count
 * @property int         $value
 */
class Discount extends Entity
{
    public const string STATUS_ACTIVE    = 'active';
    public const string STATUS_INACTIVE  = 'inactive';
    public const string STATUS_SCHEDULED = 'scheduled';
    public const string STATUS_EXPIRED   = 'expired';
    public const string STATUS_USED_UP   = 'used_up';
    public const array STATUSES          = [self::STATUS_ACTIVE, self::STATUS_INACTIVE, self::STATUS_SCHEDULED, self::STATUS_EXPIRED, self::STATUS_USED_UP];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'                       => 'int',
        'code'                     => '?string',
        'value'                    => 'int',
        'min_goods_gross'          => '?int',
        'usage_limit'              => '?int',
        'usage_limit_per_customer' => '?int',
        'used_count'               => 'int',
        'first_order_only'         => 'bool',
        'logged_in_only'           => 'bool',
        'is_active'                => 'bool',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['starts_at', 'ends_at', 'created_at', 'updated_at'];

    public function type(): DiscountType
    {
        return DiscountType::from((string) $this->attributes['type']);
    }

    public function scope(): DiscountScope
    {
        return DiscountScope::tryFrom((string) $this->attributes['scope']) ?? DiscountScope::Order;
    }

    public function isAutomatic(): bool
    {
        return $this->__get('code') === null;
    }

    /**
     * Name in the current locale, falling back to another locale, then to
     * a generic name.
     */
    public function name(): string
    {
        $translations = $this->attributes['translations'] ?? [];

        if (is_array($translations) && $translations !== []) {
            $locale      = is_cli() ? config('App')->defaultLocale : service('request')->getLocale();
            $translation = $translations[$locale] ?? reset($translations);
            $name        = is_array($translation) ? ($translation['name'] ?? null) : ($translation->name ?? null);

            if (is_string($name) && $name !== '') {
                return $name;
            }
        }

        return lang('Discounts.defaultName');
    }

    /**
     * The value for people: "10 %", "5,00 €" or "free shipping".
     */
    public function valueLabel(): string
    {
        helper('money');

        return match ($this->type()) {
            DiscountType::Percentage   => DiscountMath::basisPointsToPercent($this->__get('value')) . ' %',
            DiscountType::FixedAmount  => format_money($this->__get('value')),
            DiscountType::FreeShipping => DiscountType::FreeShipping->label(),
        };
    }

    /**
     * active, inactive, scheduled, expired or used_up, at the given time.
     */
    public function status(?Time $now = null): string
    {
        $now ??= Time::now();
        $starts = $this->__get('starts_at');
        $ends   = $this->__get('ends_at');
        $limit  = $this->__get('usage_limit');

        return match (true) {
            $this->__get('is_active') !== true                      => self::STATUS_INACTIVE,
            $ends instanceof Time && $ends->isBefore($now)          => self::STATUS_EXPIRED,
            $limit !== null && $this->__get('used_count') >= $limit => self::STATUS_USED_UP,
            $starts instanceof Time && $starts->isAfter($now)       => self::STATUS_SCHEDULED,
            default                                                 => self::STATUS_ACTIVE,
        };
    }

    /**
     * Tabler badge class of the status.
     */
    public function statusBadge(): string
    {
        return match ($this->status()) {
            self::STATUS_ACTIVE    => 'bg-green-lt',
            self::STATUS_SCHEDULED => 'bg-blue-lt',
            default                => 'bg-secondary-lt',
        };
    }
}
