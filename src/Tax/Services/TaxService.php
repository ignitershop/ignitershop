<?php

declare(strict_types=1);

namespace IgniterShop\Tax\Services;

use CodeIgniter\I18n\Time;
use DateTimeInterface;
use IgniterShop\Tax\Entities\TaxClass;
use IgniterShop\Tax\Exceptions\TaxException;
use IgniterShop\Tax\Libraries\VatCalculator;
use IgniterShop\Tax\Models\TaxClassModel;

/**
 * Which VAT rate applies, and how much VAT a gross line contains.
 *
 * A product points at a tax_classes row, but the rate it pays is the one
 * of the same class *code* in force on the given day. That way scheduling a
 * new rate is adding a row with a later valid_from, and no product has to
 * be touched.
 *
 * @internal
 * @no-final mocked in tests
 */
class TaxService
{
    private readonly TaxClassModel $taxClasses;

    public function __construct(?TaxClassModel $taxClasses = null)
    {
        $this->taxClasses = $taxClasses ?? model(TaxClassModel::class, false);
    }

    /**
     * The row of the class in force on a date (today when null).
     *
     * @throws TaxException when the class does not exist or has no rate that day
     */
    public function classInForce(int $taxClassId, DateTimeInterface|string|null $on = null): TaxClass
    {
        $taxClass = $this->taxClasses->find($taxClassId);

        if (! $taxClass instanceof TaxClass) {
            throw TaxException::forUnknownClass($taxClassId);
        }

        return $this->inForce($taxClass->code, $on);
    }

    /**
     * The row of a class code in force on a date (today when null).
     *
     * @throws TaxException when the class has no rate that day
     */
    public function inForce(string $code, DateTimeInterface|string|null $on = null): TaxClass
    {
        $date     = self::toDate($on);
        $taxClass = $this->taxClasses->inForce($code, $date);

        if (! $taxClass instanceof TaxClass) {
            throw TaxException::forNoRateInForce($code, $date);
        }

        return $taxClass;
    }

    /**
     * The rate (e.g. "23.00") of a tax class in force on a date.
     */
    public function rateFor(int $taxClassId, DateTimeInterface|string|null $on = null): string
    {
        return $this->classInForce($taxClassId, $on)->rate;
    }

    /**
     * VAT contained in a gross line total, at the rate in force on a date.
     */
    public function vatFromGross(int $grossCents, int $taxClassId, DateTimeInterface|string|null $on = null): int
    {
        return VatCalculator::vatFromGross($grossCents, $this->rateFor($taxClassId, $on));
    }

    /**
     * A date as Y-m-d in the app timezone.
     */
    private static function toDate(DateTimeInterface|string|null $on): string
    {
        if ($on === null) {
            return Time::today()->toDateString();
        }

        if ($on instanceof DateTimeInterface) {
            return Time::createFromInstance($on)->setTimezone(config('App')->appTimezone)->toDateString();
        }

        return Time::parse($on)->toDateString();
    }
}
