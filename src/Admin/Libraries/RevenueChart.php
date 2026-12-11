<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Libraries;

use CodeIgniter\I18n\Time;

/**
 * Geometry of the revenue-by-day bar chart, drawn as server-rendered SVG.
 *
 * No JavaScript and no style attributes, so it passes the strict CSP:
 * colours come from `currentColor` and Tabler text classes, tooltips from
 * SVG <title> elements. Coordinates are in the viewBox; the SVG scales to
 * the card width.
 *
 * @internal
 */
final readonly class RevenueChart
{
    public const int WIDTH         = 720;
    public const int HEIGHT        = 240;
    public const int PLOT_LEFT     = 64;
    public const int PLOT_RIGHT    = 8;
    public const int PLOT_TOP      = 12;
    public const int PLOT_BOTTOM   = 28;
    public const int BAR_GAP       = 2;
    public const int CORNER_RADIUS = 4;
    public const int TICK_COUNT    = 4;

    /**
     * @param array<string, array{gross: int, orders: int}> $days Y-m-d => figures, oldest first
     */
    public function __construct(private array $days)
    {
    }

    /**
     * Everything the view draws.
     *
     * @return array{
     *     width: int,
     *     height: int,
     *     baseline: float,
     *     plotLeft: int,
     *     plotRight: int,
     *     ticks: list<array{y: float, cents: int}>,
     *     bars: list<array{day: string, x: float, width: float, path: string|null, hitX: float, hitWidth: float, gross: int, orders: int, label: string|null}>
     * }
     */
    public function layout(): array
    {
        $count     = max(1, count($this->days));
        $plotRight = self::WIDTH - self::PLOT_RIGHT;
        $plotWidth = $plotRight - self::PLOT_LEFT;
        $baseline  = (float) (self::HEIGHT - self::PLOT_BOTTOM);
        $plotTop   = (float) self::PLOT_TOP;
        $max       = $this->axisMax();
        $slot      = $plotWidth / $count;
        $barWidth  = max(1.0, $slot - self::BAR_GAP);
        $labelStep = $count > 14 ? 7 : 1;
        $ticks     = [];

        for ($i = 0; $i <= self::TICK_COUNT; $i++) {
            $cents   = intdiv($max * $i, self::TICK_COUNT);
            $ticks[] = ['y' => $this->round($baseline - ($baseline - $plotTop) * $i / self::TICK_COUNT), 'cents' => $cents];
        }

        $bars  = [];
        $index = 0;

        foreach ($this->days as $day => $figures) {
            $x      = self::PLOT_LEFT + $slot * $index + self::BAR_GAP / 2;
            $height = $max === 0 ? 0.0 : ($baseline - $plotTop) * $figures['gross'] / $max;
            // The last day (today) is always labelled, then every
            // $labelStep days back from it.
            $labelled = ($count - 1 - $index) % $labelStep === 0;

            $bars[] = [
                'day'      => (string) $day,
                'x'        => $this->round($x),
                'width'    => $this->round($barWidth),
                'path'     => $figures['gross'] > 0 ? $this->barPath($x, $barWidth, $baseline, max(1.0, $height)) : null,
                'hitX'     => $this->round(self::PLOT_LEFT + $slot * $index),
                'hitWidth' => $this->round($slot),
                'gross'    => $figures['gross'],
                'orders'   => $figures['orders'],
                'label'    => $labelled ? Time::parse((string) $day)->toLocalizedString(lang('App.formats.dayMonth')) : null,
            ];
            $index++;
        }

        return [
            'width'     => self::WIDTH,
            'height'    => self::HEIGHT,
            'baseline'  => $baseline,
            'plotLeft'  => self::PLOT_LEFT,
            'plotRight' => $plotRight,
            'ticks'     => $ticks,
            'bars'      => $bars,
        ];
    }

    /**
     * Top of the y axis in cents: the highest day rounded up to a "nice"
     * step (1, 2 or 5 × a power of ten euros) times TICK_COUNT. Integers only.
     */
    public function axisMax(): int
    {
        $highest = 0;

        foreach ($this->days as $figures) {
            $highest = max($highest, $figures['gross']);
        }

        if ($highest === 0) {
            return 0;
        }

        $rawStep = intdiv($highest + self::TICK_COUNT - 1, self::TICK_COUNT);
        $power   = 100; // one euro

        while (true) {
            foreach ([1, 2, 5] as $factor) {
                if ($factor * $power >= $rawStep) {
                    return $factor * $power * self::TICK_COUNT;
                }
            }

            $power *= 10;
        }
    }

    /**
     * A bar anchored to the baseline with rounded top corners only.
     */
    private function barPath(float $x, float $width, float $baseline, float $height): string
    {
        $radius = min((float) self::CORNER_RADIUS, $width / 2, $height);
        $top    = $baseline - $height;
        $right  = $x + $width;

        return sprintf(
            'M%s %sV%sQ%s %s %s %sH%sQ%s %s %s %sV%sZ',
            $this->number($x),
            $this->number($baseline),
            $this->number($top + $radius),
            $this->number($x),
            $this->number($top),
            $this->number($x + $radius),
            $this->number($top),
            $this->number($right - $radius),
            $this->number($right),
            $this->number($top),
            $this->number($right),
            $this->number($top + $radius),
            $this->number($baseline),
        );
    }

    private function round(float $value): float
    {
        return round($value, 2);
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
