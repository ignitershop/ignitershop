<?php

declare(strict_types=1);

namespace Tests\Unit\Admin;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Admin\Libraries\RevenueChart;

/**
 * @internal
 */
final class RevenueChartTest extends CIUnitTestCase
{
    public function testAxisMaxIsANiceStepTimesTheTickCount(): void
    {
        $this->assertSame(0, (new RevenueChart($this->days([0, 0])))->axisMax());
        // 123,45 € / 4 ticks = 30,87 € per tick, rounded up to 50 €.
        $this->assertSame(20_000, (new RevenueChart($this->days([12_345, 500])))->axisMax());
        // 4,00 € fits 1 € steps exactly.
        $this->assertSame(400, (new RevenueChart($this->days([400])))->axisMax());
        $this->assertSame(800, (new RevenueChart($this->days([401])))->axisMax());
        $this->assertSame(4_000_000, (new RevenueChart($this->days([3_000_000])))->axisMax());
    }

    public function testLayoutDrawsABarPerDayWithLabelsCountedBackFromToday(): void
    {
        $values     = array_fill(0, 30, 0);
        $values[29] = 20_000;
        $values[0]  = 5_000;

        $layout = (new RevenueChart($this->days($values)))->layout();

        $this->assertCount(30, $layout['bars']);
        $this->assertCount(RevenueChart::TICK_COUNT + 1, $layout['ticks']);
        $this->assertSame(0, $layout['ticks'][0]['cents']);
        // 200 € / 4 ticks = 50 € steps.
        $this->assertSame(20_000, $layout['ticks'][RevenueChart::TICK_COUNT]['cents']);
        $this->assertSame(5_000, $layout['ticks'][1]['cents']);

        $today = $layout['bars'][29];
        $this->assertNotNull($today['path']);
        $this->assertStringStartsWith('M', (string) $today['path']);
        $this->assertNotNull($today['label']);
        $this->assertNull($layout['bars'][1]['path'], 'a day without sales has no bar');
        $this->assertNotNull($layout['bars'][22]['label']);
        $this->assertNull($layout['bars'][23]['label']);

        // The highest day reaches the top of the plot.
        $this->assertStringContainsString('V' . (RevenueChart::PLOT_TOP + RevenueChart::CORNER_RADIUS), (string) $today['path']);
    }

    public function testDayLabelsFollowTheLanguageOfTheAdmin(): void
    {
        $original = service('language')->getLocale();

        try {
            service('language')->setLocale('sk');
            $slovak = (new RevenueChart($this->days([0, 100])))->layout()['bars'][1]['label'];

            service('language')->setLocale('en');
            $english = (new RevenueChart($this->days([0, 100])))->layout()['bars'][1]['label'];
        } finally {
            service('language')->setLocale($original);
        }

        $this->assertSame('19. 11.', $slovak);
        $this->assertSame('19/11', $english);
    }

    /**
     * @param list<int> $values gross cents, oldest first, ending 2026-11-19
     *
     * @return array<string, array{gross: int, orders: int}>
     */
    private function days(array $values): array
    {
        $days  = [];
        $start = strtotime('2026-11-19') - (count($values) - 1) * 86_400;

        foreach ($values as $i => $gross) {
            $days[date('Y-m-d', $start + $i * 86_400)] = ['gross' => $gross, 'orders' => $gross > 0 ? 1 : 0];
        }

        return $days;
    }
}
