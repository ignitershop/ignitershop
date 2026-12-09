<?php

declare(strict_types=1);

namespace IgniterShop\Core\Publishers;

use IgniterShop\Core\Libraries\FrontendPublisher;
use Override;

/**
 * Tabler Icons, the outline set. Views inline them with icon('name').
 *
 * The package ships the icons the platform itself uses. An installation
 * that wants any icon of the set requires npm-asset/tabler-icons (see the
 * building-a-shop guide); the full set is then published instead.
 *
 * @internal
 */
final class TablerIconsPublisher extends FrontendPublisher
{
    /**
     * The outline icons of npm-asset/tabler-icons, relative to vendor/.
     */
    public const string FULL_SET = 'npm-asset/tabler-icons/icons/outline';

    protected string $sourceRoot = self::BUNDLED;
    protected string $vendorPath = 'tabler-icons/outline';
    protected string $publicPath = 'tabler-icons/outline';

    public function __construct(?string $source = null, ?string $destination = null)
    {
        if (is_dir(dirname(COMPOSER_PATH) . '/' . self::FULL_SET)) {
            $this->sourceRoot = '';
            $this->vendorPath = self::FULL_SET;
        }

        parent::__construct($source, $destination);
    }

    #[Override]
    public function publish(): bool
    {
        return $this
            ->addPath('/', false)
            ->retainPattern('*.svg')
            ->copy(true);
    }
}
