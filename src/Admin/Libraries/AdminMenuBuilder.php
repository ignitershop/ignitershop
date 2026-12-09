<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Libraries;

use CodeIgniter\Shield\Entities\User;
use IgniterShop\Admin\Config\AdminMenu;

/**
 * Turns the AdminMenu config into the sidebar the user may see: entries
 * without permission or without a route are dropped, empty sections too,
 * and the entry of the current page is marked active.
 *
 * @internal
 */
final readonly class AdminMenuBuilder
{
    public function __construct(private AdminMenu $config)
    {
    }

    /**
     * @param callable(string): bool $matches Whether a url_is() pattern matches the current page
     *
     * @return list<array{title: string|null, items: list<array{label: string, url: string, icon: string, active: bool}>}>
     */
    public function build(?User $user, callable $matches): array
    {
        if (! $user instanceof User) {
            return [];
        }

        $order   = array_flip(array_keys($this->config->sections));
        $visible = [];

        foreach ($this->config->items as $index => $item) {
            if (! array_key_exists($item['section'], $order)) {
                continue;
            }

            if (isset($item['permission']) && ! $user->can($item['permission'])) {
                continue;
            }

            $url = route_to($item['route']);

            if ($url === false) {
                continue;
            }

            $visible[] = [
                'item'  => $item,
                'url'   => url_to($item['route']),
                'sort'  => [$order[$item['section']], $item['order'] ?? 100, $index],
                'match' => $matches($item['match']) ? strlen($item['match']) : -1,
            ];
        }

        usort($visible, static fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        // The longest matching pattern wins: admin/orders/shipments over admin/orders*
        $best   = max([-1, ...array_column($visible, 'match')]);
        $menu   = [];
        $marked = false;

        foreach ($visible as $entry) {
            $section = $entry['item']['section'];
            $active  = ! $marked && $best >= 0 && $entry['match'] === $best;
            $marked  = $marked || $active;

            $menu[$section] ??= [
                'title' => $this->config->sections[$section] === null ? null : lang($this->config->sections[$section]),
                'items' => [],
            ];
            $menu[$section]['items'][] = [
                'label'  => lang($entry['item']['label']),
                'url'    => $entry['url'],
                'icon'   => $entry['item']['icon'],
                'active' => $active,
            ];
        }

        return array_values($menu);
    }
}
