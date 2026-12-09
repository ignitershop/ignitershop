<?php

/**
 * Revenue by day as server-rendered SVG (IgniterShop\Admin\Libraries\RevenueChart).
 * No script and no style attribute: colours are currentColor with Tabler
 * text classes, each day's tooltip is its <title>, and the same figures
 * are in the table below for screen readers and copying.
 *
 * @var array{
 *     width: int,
 *     height: int,
 *     baseline: float,
 *     plotLeft: int,
 *     plotRight: int,
 *     ticks: list<array{y: float, cents: int}>,
 *     bars: list<array{day: string, x: float, width: float, path: string|null, hitX: float, hitWidth: float, gross: int, orders: int, label: string|null}>
 * } $chart
 */
$dayLabel = static fn (string $day): string => \CodeIgniter\I18n\Time::parse($day)->toLocalizedString(lang('App.formats.date'));
$tooltip  = static fn (array $bar): string => lang('Admin.dashboard.chartTooltip', [$dayLabel($bar['day']), format_money($bar['gross']), $bar['orders']]);
$euros    = static fn (int $cents): string => preg_replace('/[.,]00(?=\D*$)/', '', format_money($cents)) ?? format_money($cents);
?>
<svg viewBox="0 0 <?= $chart['width']; ?> <?= $chart['height']; ?>" class="w-100 h-auto" role="img" aria-labelledby="revenue-chart-title" data-revenue-chart>
    <title id="revenue-chart-title"><?= esc(lang('Admin.dashboard.chartTitle')); ?></title>
    <g class="text-secondary" font-size="11" fill="currentColor">
        <?php foreach ($chart['ticks'] as $tick): ?>
            <line x1="<?= $chart['plotLeft']; ?>" x2="<?= $chart['plotRight']; ?>" y1="<?= $tick['y']; ?>" y2="<?= $tick['y']; ?>" stroke="currentColor" stroke-opacity="<?= $tick['cents'] === 0 ? '0.6' : '0.15'; ?>" stroke-width="1"/>
            <text x="<?= $chart['plotLeft'] - 6; ?>" y="<?= $tick['y']; ?>" text-anchor="end" dominant-baseline="middle"><?= esc($euros($tick['cents'])); ?></text>
        <?php endforeach; ?>
        <?php foreach ($chart['bars'] as $bar): ?>
            <?php if ($bar['label'] !== null): ?>
                <text x="<?= $bar['x'] + $bar['width'] / 2; ?>" y="<?= $chart['baseline'] + 18; ?>" text-anchor="middle"><?= esc($bar['label']); ?></text>
            <?php endif; ?>
        <?php endforeach; ?>
    </g>
    <g class="text-primary" fill="currentColor">
        <?php foreach ($chart['bars'] as $bar): ?>
            <g data-day="<?= esc($bar['day'], 'attr'); ?>">
                <title><?= esc($tooltip($bar)); ?></title>
                <rect x="<?= $bar['hitX']; ?>" y="0" width="<?= $bar['hitWidth']; ?>" height="<?= $chart['baseline']; ?>" fill="transparent"/>
                <?php if ($bar['path'] !== null): ?>
                    <path d="<?= esc($bar['path'], 'attr'); ?>"/>
                <?php endif; ?>
            </g>
        <?php endforeach; ?>
    </g>
</svg>
<details class="mt-2">
    <summary class="text-secondary small"><?= lang('Admin.dashboard.chartTable'); ?></summary>
    <div class="table-responsive">
        <table class="table table-sm mt-2 mb-0">
            <thead>
            <tr>
                <th><?= lang('Admin.dashboard.day'); ?></th>
                <th class="text-end"><?= lang('Admin.dashboard.orders'); ?></th>
                <th class="text-end"><?= lang('Admin.dashboard.revenue'); ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach (array_reverse($chart['bars']) as $bar): ?>
                <tr>
                    <td><?= esc($dayLabel($bar['day'])); ?></td>
                    <td class="text-end"><?= $bar['orders']; ?></td>
                    <td class="text-end"><?= esc(format_money($bar['gross'])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</details>
