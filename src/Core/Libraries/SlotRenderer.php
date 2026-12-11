<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

use IgniterShop\Core\Config\Slots;

/**
 * Renders the cells registered for a page slot (Config\Slots), lowest
 * `order` first; equal orders are sorted by the cell name, so the result
 * does not depend on the order the domains are discovered in.
 *
 * @internal
 */
final readonly class SlotRenderer
{
    private Slots $config;

    public function __construct(?Slots $config = null)
    {
        $this->config = $config ?? config(Slots::class);
    }

    /**
     * The cells of a slot, as `Class::method`, in the order they render.
     *
     * @return list<string>
     */
    public function cells(string $slot): array
    {
        $disabled = array_map(self::key(...), $this->config->disabled);

        return OrderedList::names(
            array_filter(
                $this->config->cells,
                static fn (array $entry): bool => $entry['slot'] === $slot && ! in_array(self::key($entry['cell']), $disabled, true),
            ),
            'cell',
        );
    }

    private static function key(string $cell): string
    {
        return strtolower(ltrim($cell, '\\'));
    }

    /**
     * The HTML of every cell of the slot, one after another.
     *
     * @param array<string, mixed> $params passed to each cell by name
     */
    public function render(string $slot, array $params = []): string
    {
        $html = '';

        foreach ($this->cells($slot) as $cell) {
            $html .= view_cell($cell, $params);
        }

        return $html;
    }
}
