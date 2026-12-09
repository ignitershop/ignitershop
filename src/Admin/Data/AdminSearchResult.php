<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Data;

/**
 * One hit of the admin's global search: already translated texts, the page
 * it opens and a Tabler icon (outline). Results are shown grouped by
 * `group`, the translated name of the group.
 */
final readonly class AdminSearchResult
{
    public function __construct(
        public string $group,
        public string $title,
        public string $url,
        public string $subtitle = '',
        public string $icon = 'search',
    ) {
    }
}
