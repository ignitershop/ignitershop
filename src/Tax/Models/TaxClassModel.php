<?php

declare(strict_types=1);

namespace IgniterShop\Tax\Models;

use CodeIgniter\I18n\Time;
use CodeIgniter\Model;
use IgniterShop\Audit\Models\Auditable;
use IgniterShop\Tax\Entities\TaxClass;
use IgniterShop\Tax\Libraries\VatCalculator;

class TaxClassModel extends Model
{
    use Auditable;

    protected $table         = 'tax_classes';
    protected $primaryKey    = 'id';
    protected $returnType    = TaxClass::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'code',
        'name',
        'rate',
        'valid_from',
        'valid_to',
    ];
    protected $validationRules = [
        'id'         => 'permit_empty|is_natural_no_zero',
        'code'       => ['label' => 'Tax.fields.code', 'rules' => 'required|max_length[32]|regex_match[/\A[a-z][a-z0-9_]*\z/]'],
        'name'       => ['label' => 'Tax.fields.name', 'rules' => 'required|max_length[64]'],
        'rate'       => ['label' => 'Tax.fields.rate', 'rules' => 'required|regex_match[/\A\d{1,3}(\.\d{1,2})?\z/]|less_than_equal_to[100]'],
        'valid_from' => ['label' => 'Tax.fields.valid_from', 'rules' => 'required|valid_date[Y-m-d]'],
        'valid_to'   => ['label' => 'Tax.fields.valid_to', 'rules' => 'permit_empty|valid_date[Y-m-d]'],
    ];
    protected $validationMessages = [
        'code' => [
            'regex_match' => 'Tax.validation.code',
        ],
        'rate' => [
            'regex_match'        => 'Tax.validation.rate',
            'less_than_equal_to' => 'Tax.validation.rate',
        ],
    ];

    /**
     * The row of a class in force on a date (Y-m-d), or null when the class
     * has no rate for that day. valid_to is the last day, inclusive.
     */
    public function inForce(string $code, string $date): ?TaxClass
    {
        /** @var TaxClass|null $taxClass */
        $taxClass = $this->where('code', $code)
            ->where('valid_from <=', $date)
            ->groupStart()
            ->where('valid_to')
            ->orWhere('valid_to >=', $date)
            ->groupEnd()
            ->orderBy('valid_from', 'DESC')
            ->first();

        return $taxClass;
    }

    /**
     * Every dated rate of a class, oldest first.
     *
     * @return list<TaxClass>
     */
    public function periodsOf(string $code): array
    {
        /** @var list<TaxClass> $periods */
        $periods = $this->where('code', $code)->orderBy('valid_from', 'ASC')->findAll();

        return $periods;
    }

    /**
     * One row per class, for a choice of tax class (product form, quote):
     * the rate in force on the day (today when null), or for a class
     * without one its next rate, else its last. Highest rate first.
     *
     * A product points at one row of its class and pays the rate of the
     * class in force on the day, so which row it points at does not matter.
     * Offering the row in force keeps planned rates free of references, and
     * they can still be corrected or removed.
     *
     * @return list<TaxClass>
     */
    public function offered(?string $date = null): array
    {
        $date ??= Time::today()->toDateString();

        /** @var list<TaxClass> $rows */
        $rows    = $this->orderBy('code', 'ASC')->orderBy('valid_from', 'ASC')->findAll();
        $offered = [];

        foreach ($rows as $row) {
            $current = $offered[$row->code] ?? null;

            if ($current === null) {
                $offered[$row->code] = $row;

                continue;
            }

            $currentInForce = self::covers($current, $date);

            // Later rows replace an earlier one that is over; a row that
            // starts after the day only stands in while nothing is in force.
            if (! $currentInForce && ($current->valid_from <= $date || self::covers($row, $date))) {
                $offered[$row->code] = $row;
            }
        }

        $offered = array_values($offered);
        $names   = model(TaxClassTranslationModel::class)->namesByCode(array_map(static fn (TaxClass $class): string => $class->code, $offered));

        foreach ($offered as $class) {
            $class->withNames($names[$class->code] ?? []);
        }

        usort($offered, static fn (TaxClass $a, TaxClass $b): int => [VatCalculator::toBasisPoints($b->rate), $a->code] <=> [VatCalculator::toBasisPoints($a->rate), $b->code]);

        return $offered;
    }

    /**
     * The row offered() gives for the class of another of its rows, so a
     * form can preselect a product's class whichever row it points at.
     */
    public function offeredId(int $id, ?string $date = null): ?int
    {
        $row = $this->find($id);

        if (! $row instanceof TaxClass) {
            return null;
        }

        foreach ($this->offered($date) as $class) {
            if ($class->code === $row->code) {
                return (int) $class->id;
            }
        }

        return null;
    }

    protected function initialize(): void
    {
        $this->initAuditable('tax_class');
    }

    private static function covers(TaxClass $row, string $date): bool
    {
        return $row->valid_from <= $date && ($row->valid_to === null || $row->valid_to >= $date);
    }
}
