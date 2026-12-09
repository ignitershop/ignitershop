<?php

declare(strict_types=1);

namespace Tests\Unit\Tax;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Tax\Entities\TaxClass;
use IgniterShop\Tax\Exceptions\TaxClassValidationException;
use IgniterShop\Tax\Libraries\RateSchedule;
use IgniterShop\Tax\Libraries\VatCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The dated rates of one class: which rate applies on a day, and what a
 * change, a correction and a removal do to the periods.
 *
 * @internal
 */
final class RateScheduleTest extends CIUnitTestCase
{
    private const string TODAY = '2026-12-05';

    public function testRateOnADayFollowsThePeriods(): void
    {
        $schedule = $this->schedule([
            [2, '23.00', '2025-01-01', null],
            [1, '20.00', '2020-01-01', '2024-12-31'],
        ]);

        $this->assertNull($schedule->rateOn('2019-12-31'));
        $this->assertSame('20.00', $schedule->rateOn('2020-01-01'));
        $this->assertSame('20.00', $schedule->rateOn('2024-12-31'));
        $this->assertSame('23.00', $schedule->rateOn('2025-01-01'));
        $this->assertSame('23.00', $schedule->rateOn('2099-01-01'));
        $this->assertSame(2, $schedule->inForce(self::TODAY)?->id);
        $this->assertSame([], $schedule->upcoming(self::TODAY));
        $this->assertFalse($schedule->hasOverlap());
    }

    public function testAClassThatEndedHasNoRateAfterwards(): void
    {
        $schedule = $this->schedule([[1, '10.00', '2020-01-01', '2020-12-31']]);

        $this->assertNull($schedule->rateOn('2021-01-01'));
        $this->assertNull($schedule->inForce(self::TODAY));
    }

    public function testAChangeClosesTheOpenPeriodTheDayBeforeAndOpensANewOne(): void
    {
        $schedule = $this->schedule([[1, '0.00', '2000-01-01', null]]);

        $plan = $schedule->planChange('20.00', '2027-01-01', self::TODAY);

        $this->assertSame([1 => ['valid_to' => '2026-12-31']], $plan->updates);
        $this->assertSame(['rate' => '20.00', 'valid_from' => '2027-01-01', 'valid_to' => null], $plan->insert);
        $this->assertNull($plan->delete);

        $after = $schedule->with($plan);

        $this->assertFalse($after->hasOverlap());
        $this->assertSame('0.00', $after->rateOn('2026-12-31'));
        $this->assertSame('20.00', $after->rateOn('2027-01-01'));
        $this->assertSame('0.00', $after->rateOn(self::TODAY));
        $this->assertCount(1, $after->upcoming(self::TODAY));
    }

    public function testAChangeFromTodayAppliesToday(): void
    {
        $schedule = $this->schedule([[1, '0.00', '2000-01-01', null]]);

        $after = $schedule->with($schedule->planChange('20.00', self::TODAY, self::TODAY));

        $this->assertSame('20.00', $after->rateOn(self::TODAY));
        $this->assertSame('0.00', $after->rateOn('2026-12-04'));
        $this->assertSame([], $after->upcoming(self::TODAY));
    }

    public function testAChangeAcrossAMonthAndYearBoundaryEndsThePeriodOnTheRightDay(): void
    {
        $schedule = $this->schedule([[1, '10.00', '2020-01-01', null]]);

        $this->assertSame([1 => ['valid_to' => '2027-02-28']], $schedule->planChange('12.00', '2027-03-01', self::TODAY)->updates);
        $this->assertSame([1 => ['valid_to' => '2028-02-29']], $schedule->planChange('12.00', '2028-03-01', self::TODAY)->updates);
    }

    public function testAChangeBeforeAPlannedOneEndsTheDayBeforeIt(): void
    {
        $schedule = $this->schedule([
            [1, '20.00', '2020-01-01', '2027-06-30'],
            [2, '23.00', '2027-07-01', null],
        ]);

        $plan = $schedule->planChange('21.00', '2027-01-01', self::TODAY);

        $this->assertSame([1 => ['valid_to' => '2026-12-31']], $plan->updates);
        $this->assertSame(['rate' => '21.00', 'valid_from' => '2027-01-01', 'valid_to' => '2027-06-30'], $plan->insert);

        $after = $schedule->with($plan);

        $this->assertFalse($after->hasOverlap());
        $this->assertSame('20.00', $after->rateOn('2026-12-31'));
        $this->assertSame('21.00', $after->rateOn('2027-06-30'));
        $this->assertSame('23.00', $after->rateOn('2027-07-01'));
    }

    public function testAChangeAfterAPlannedOneClosesThePlannedOne(): void
    {
        $schedule = $this->schedule([
            [1, '20.00', '2020-01-01', '2027-06-30'],
            [2, '23.00', '2027-07-01', null],
        ]);

        $plan = $schedule->planChange('25.00', '2028-01-01', self::TODAY);

        $this->assertSame([2 => ['valid_to' => '2027-12-31']], $plan->updates);
        $this->assertSame(['rate' => '25.00', 'valid_from' => '2028-01-01', 'valid_to' => null], $plan->insert);
        $this->assertFalse($schedule->with($plan)->hasOverlap());
    }

    public function testAChangeAfterAClassEndedLeavesTheEndAlone(): void
    {
        $schedule = $this->schedule([[1, '10.00', '2020-01-01', '2020-12-31']]);

        $plan = $schedule->planChange('12.00', '2027-01-01', self::TODAY);

        $this->assertSame([], $plan->updates);
        $this->assertSame(['rate' => '12.00', 'valid_from' => '2027-01-01', 'valid_to' => null], $plan->insert);
    }

    public function testTheFirstRateOfAClassMayStartInThePast(): void
    {
        $plan = (new RateSchedule([]))->planChange('20.00', '2020-01-01', self::TODAY);

        $this->assertSame([], $plan->updates);
        $this->assertSame(['rate' => '20.00', 'valid_from' => '2020-01-01', 'valid_to' => null], $plan->insert);
    }

    /**
     * @param list<array{int, string, string, string|null}> $periods
     */
    #[DataProvider('provideAChangeIsRefused')]
    public function testAChangeIsRefused(array $periods, string $rate, string $from, string $field, string $key): void
    {
        try {
            $this->schedule($periods)->planChange($rate, $from, self::TODAY);
            $this->fail('The change was not refused.');
        } catch (TaxClassValidationException $e) {
            $this->assertSame([$field => lang('Tax.admin.validation.' . $key)], $e->getErrors());
        }
    }

    /**
     * @return iterable<string, array{list<array{int, string, string, string|null}>, string, string, string, string}>
     */
    public static function provideAChangeIsRefused(): iterable
    {
        $open    = [[1, '20.00', '2020-01-01', null]];
        $planned = [[1, '20.00', '2020-01-01', '2027-06-30'], [2, '23.00', '2027-07-01', null]];

        return [
            'in the past'                         => [$open, '23.00', '2026-12-04', 'valid_from', 'past'],
            'the rate already in force'           => [$open, '20.00', '2027-01-01', 'rate', 'sameRate'],
            'the same rate written differently'   => [$open, '20', '2027-01-01', 'rate', 'sameRate'],
            'the day a planned rate starts'       => [$planned, '25.00', '2027-07-01', 'valid_from', 'takenUpcoming'],
            'the day the rate in force started'   => [[[1, '20.00', self::TODAY, null]], '23.00', self::TODAY, 'valid_from', 'takenToday'],
            'the planned rate again, later on'    => [$planned, '23.00', '2027-08-01', 'rate', 'sameRate'],
            'history cannot be rewritten in 2021' => [$planned, '5.00', '2021-01-01', 'valid_from', 'past'],
        ];
    }

    public function testAPlannedRateIsCorrectedAndThePeriodBeforeFollowsItsFirstDay(): void
    {
        $schedule = $this->schedule([
            [1, '20.00', '2020-01-01', '2027-06-30'],
            [2, '23.00', '2027-07-01', null],
        ]);

        $plan = $schedule->planCorrection(2, '22.00', '2027-04-01', self::TODAY);

        $this->assertSame([2 => ['rate' => '22.00', 'valid_from' => '2027-04-01'], 1 => ['valid_to' => '2027-03-31']], $plan->updates);
        $this->assertNull($plan->insert);

        $after = $schedule->with($plan);

        $this->assertFalse($after->hasOverlap());
        $this->assertSame('20.00', $after->rateOn('2027-03-31'));
        $this->assertSame('22.00', $after->rateOn('2027-04-01'));

        $later = $schedule->with($schedule->planCorrection(2, '23.00', '2027-10-01', self::TODAY));

        $this->assertSame('20.00', $later->rateOn('2027-09-30'));
        $this->assertSame('23.00', $later->rateOn('2027-10-01'));
        $this->assertFalse($later->hasOverlap());
    }

    public function testAPlannedRateBetweenTwoOthersKeepsItsEnd(): void
    {
        $schedule = $this->schedule([
            [1, '20.00', '2020-01-01', '2027-06-30'],
            [2, '23.00', '2027-07-01', '2027-12-31'],
            [3, '25.00', '2028-01-01', null],
        ]);

        $after = $schedule->with($schedule->planCorrection(2, '22.00', '2027-09-01', self::TODAY));

        $this->assertFalse($after->hasOverlap());
        $this->assertSame('20.00', $after->rateOn('2027-08-31'));
        $this->assertSame('22.00', $after->rateOn('2027-12-31'));
        $this->assertSame('25.00', $after->rateOn('2028-01-01'));
    }

    /**
     * @param list<array{int, string, string, string|null}> $periods
     */
    #[DataProvider('provideACorrectionIsRefused')]
    public function testACorrectionIsRefused(array $periods, int $id, string $from, string $field, string $key): void
    {
        try {
            $this->schedule($periods)->planCorrection($id, '22.00', $from, self::TODAY);
            $this->fail('The correction was not refused.');
        } catch (TaxClassValidationException $e) {
            $this->assertSame([$field => lang('Tax.admin.validation.' . $key)], $e->getErrors());
        }
    }

    /**
     * @return iterable<string, array{list<array{int, string, string, string|null}>, int, string, string, string}>
     */
    public static function provideACorrectionIsRefused(): iterable
    {
        $three = [
            [1, '20.00', '2020-01-01', '2027-06-30'],
            [2, '23.00', '2027-07-01', '2027-12-31'],
            [3, '25.00', '2028-01-01', null],
        ];

        return [
            'the rate in force'                 => [$three, 1, '2027-01-01', 'class', 'notUpcoming'],
            'a rate that started today'         => [[[1, '20.00', '2020-01-01', '2026-12-04'], [2, '23.00', self::TODAY, null]], 2, '2027-01-01', 'class', 'notUpcoming'],
            'an unknown period'                 => [$three, 99, '2027-01-01', 'class', 'notUpcoming'],
            'moved into the past'               => [$three, 2, '2026-12-04', 'valid_from', 'past'],
            'moved onto the next planned rate'  => [$three, 2, '2028-01-01', 'valid_from', 'order'],
            'moved behind the next planned one' => [$three, 2, '2028-06-01', 'valid_from', 'order'],
            'moved before the planned before'   => [$three, 3, '2027-07-01', 'valid_from', 'order'],
        ];
    }

    public function testRemovingAPlannedRateLetsTheOneBeforeGoOn(): void
    {
        $schedule = $this->schedule([
            [1, '20.00', '2020-01-01', '2027-06-30'],
            [2, '23.00', '2027-07-01', null],
        ]);

        $plan = $schedule->planRemoval(2, self::TODAY);

        $this->assertSame([1 => ['valid_to' => null]], $plan->updates);
        $this->assertSame(2, $plan->delete);

        $after = $schedule->with($plan);

        $this->assertCount(1, $after->periods());
        $this->assertSame('20.00', $after->rateOn('2030-01-01'));
    }

    public function testRemovingAPlannedRateBetweenTwoOthersClosesTheGap(): void
    {
        $schedule = $this->schedule([
            [1, '20.00', '2020-01-01', '2027-06-30'],
            [2, '23.00', '2027-07-01', '2027-12-31'],
            [3, '25.00', '2028-01-01', null],
        ]);

        $after = $schedule->with($schedule->planRemoval(2, self::TODAY));

        $this->assertFalse($after->hasOverlap());
        $this->assertSame('20.00', $after->rateOn('2027-12-31'));
        $this->assertSame('25.00', $after->rateOn('2028-01-01'));
    }

    public function testARateInForceOrPastIsNeverRemoved(): void
    {
        $schedule = $this->schedule([
            [1, '20.00', '2020-01-01', '2024-12-31'],
            [2, '23.00', '2025-01-01', null],
        ]);

        foreach ([1, 2] as $id) {
            try {
                $schedule->planRemoval($id, self::TODAY);
                $this->fail('The removal was not refused.');
            } catch (TaxClassValidationException $e) {
                $this->assertSame(['class' => lang('Tax.admin.validation.notUpcoming')], $e->getErrors());
            }
        }
    }

    public function testOverlapsAreFound(): void
    {
        $this->assertTrue($this->schedule([[1, '20.00', '2020-01-01', null], [2, '23.00', '2025-01-01', null]])->hasOverlap());
        $this->assertTrue($this->schedule([[1, '20.00', '2020-01-01', '2025-01-01'], [2, '23.00', '2025-01-01', null]])->hasOverlap());
        $this->assertFalse($this->schedule([[1, '20.00', '2020-01-01', '2024-12-31'], [2, '23.00', '2025-01-01', null]])->hasOverlap());
        // A gap is not an overlap.
        $this->assertFalse($this->schedule([[1, '20.00', '2020-01-01', '2022-12-31'], [2, '23.00', '2025-01-01', null]])->hasOverlap());
    }

    public function testAChangeRepairsAnOpenPeriodLeftBeforeAPlannedOne(): void
    {
        // Seeded by hand: the first period was never closed.
        $schedule = $this->schedule([[1, '20.00', '2020-01-01', null], [2, '23.00', '2027-07-01', null]]);

        $after = $schedule->with($schedule->planCorrection(2, '23.00', '2027-07-02', self::TODAY));

        $this->assertFalse($after->hasOverlap());
        $this->assertSame('20.00', $after->rateOn('2027-07-01'));
    }

    #[DataProvider('provideRatesAreStoredWithTwoDecimals')]
    public function testRatesAreStoredWithTwoDecimals(string $typed, string $stored): void
    {
        $this->assertSame($stored, VatCalculator::normaliseRate($typed));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideRatesAreStoredWithTwoDecimals(): iterable
    {
        return [
            'whole'           => ['20', '20.00'],
            'one decimal'     => ['5.5', '5.50'],
            'decimal comma'   => ['5,5', '5.50'],
            'two decimals'    => ['23.25', '23.25'],
            'spaces around'   => [' 19 ', '19.00'],
            'zero'            => ['0', '0.00'],
            'hundred'         => ['100', '100.00'],
            'a float trap'    => ['0.07', '0.07'],
            'another one'     => ['8.1', '8.10'],
            'leading zeros'   => ['007', '7.00'],
            'hundred decimal' => ['100,00', '100.00'],
        ];
    }

    #[DataProvider('provideInvalidRatesAreRefused')]
    public function testInvalidRatesAreRefused(string $typed): void
    {
        $this->expectException(InvalidArgumentException::class);

        VatCalculator::normaliseRate($typed);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidRatesAreRefused(): iterable
    {
        return [
            'empty'          => [''],
            'negative'       => ['-1'],
            'above hundred'  => ['100.01'],
            'three decimals' => ['20.005'],
            'text'           => ['abc'],
            'percent sign'   => ['20 %'],
            'exponent'       => ['1e1'],
            'two marks'      => ['1,2.3'],
            'four digits'    => ['1000'],
        ];
    }

    /**
     * @param list<array{int, string, string, string|null}> $periods id, rate, valid_from, valid_to
     */
    private function schedule(array $periods): RateSchedule
    {
        return new RateSchedule(array_map(
            static fn (array $period): TaxClass => new TaxClass(['id' => $period[0], 'code' => 'standard', 'name' => 'Tax.classes.standard', 'rate' => $period[1], 'valid_from' => $period[2], 'valid_to' => $period[3]]),
            $periods,
        ));
    }
}
