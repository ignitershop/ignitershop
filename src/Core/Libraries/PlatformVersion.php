<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

use Composer\InstalledVersions;
use Stringable;

/**
 * The installed version of IgniterShop, as Composer recorded it.
 *
 * A release shows its tag (`0.1.0`, `v1.2.0-beta1`). A development install
 * (a branch, a path repository) shows `dev` and, when Composer knows the
 * commit, its short hash (`dev@1a2b3c4`): the branch name a path repository
 * records is the one it had when the lock file was written, so it is left
 * out. Without Composer's metadata the version is `dev`.
 *
 * Meant for the admin and the command line only: a version on the
 * storefront or in a response header tells an attacker which fixes are
 * missing.
 */
final readonly class PlatformVersion implements Stringable
{
    /**
     * The Composer package of the platform.
     */
    public const string PACKAGE = 'ignitershop/ignitershop';

    /**
     * What a development install shows.
     */
    public const string DEV = 'dev';

    /**
     * @param string|null $prettyVersion The version as Composer shows it (`1.2.0`, `dev-main`, `1.x-dev`)
     * @param string|null $reference     The commit (or dist reference) Composer installed
     */
    public function __construct(private ?string $prettyVersion, private ?string $reference = null)
    {
    }

    /**
     * Stringable: the label.
     */
    public function __toString(): string
    {
        return $this->label();
    }

    /**
     * The version of the installed `ignitershop/ignitershop`.
     */
    public static function installed(): self
    {
        if (! class_exists(InstalledVersions::class) || ! InstalledVersions::isInstalled(self::PACKAGE)) {
            return new self(null);
        }

        return new self(
            InstalledVersions::getPrettyVersion(self::PACKAGE),
            InstalledVersions::getReference(self::PACKAGE),
        );
    }

    /**
     * Whether a tagged release is installed, not a branch or a path.
     */
    public function isRelease(): bool
    {
        $version = trim((string) $this->prettyVersion);

        return $version !== ''
            && ! str_starts_with($version, 'dev-')
            && ! str_ends_with($version, '-dev')
            && $version !== self::DEV;
    }

    /**
     * The version to show: the release, or `dev` with the short commit.
     */
    public function label(): string
    {
        if ($this->isRelease()) {
            return trim((string) $this->prettyVersion);
        }

        $reference = trim((string) $this->reference);

        return preg_match('/\A[0-9a-f]{7,40}\z/i', $reference) === 1
            ? self::DEV . '@' . strtolower(substr($reference, 0, 7))
            : self::DEV;
    }
}
