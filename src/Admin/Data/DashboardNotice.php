<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Data;

/**
 * A notice at the top of the dashboard: already translated texts and an
 * optional link to where it is dealt with.
 */
final readonly class DashboardNotice
{
    public const string WARNING = 'warning';
    public const string INFO    = 'info';

    public function __construct(
        public string $title,
        public string $text,
        public ?string $url = null,
        public ?string $action = null,
        public string $type = self::WARNING,
        public string $icon = 'alert-triangle',
    ) {
    }
}
