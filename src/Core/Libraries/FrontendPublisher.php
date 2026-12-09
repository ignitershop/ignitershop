<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

use CodeIgniter\Publisher\Publisher;
use DomainException;
use IgniterShop\Core\Bundles\FrontendBundle;

/**
 * Copies a front-end library over to public/assets/vendor/, so the browser
 * never loads anything from a CDN. The source is a package that Composer
 * installed into vendor/ (an installation's own fonts, say), or a folder
 * shipped inside a package ($sourceRoot), as the platform's libraries are.
 */
abstract class FrontendPublisher extends Publisher
{
    /**
     * The libraries the platform ships (htmx, Alpine, Tabler, Inter, a
     * subset of Tabler Icons), see its README.md.
     */
    public const string BUNDLED = __DIR__ . '/../../../resources/libraries';

    /**
     * Directory $vendorPath is relative to; vendor/ when empty.
     */
    protected string $sourceRoot = '';

    /**
     * Source directory, relative to $sourceRoot (vendor/ by default).
     */
    protected string $vendorPath = '';

    /**
     * Destination directory, relative to public/assets/vendor/.
     */
    protected string $publicPath = '';

    public function __construct(?string $source = null, ?string $destination = null)
    {
        if ($this->vendorPath === '') {
            throw new DomainException('Invalid relative source path.');
        }

        if ($this->publicPath === '') {
            throw new DomainException('Invalid relative destination path.');
        }

        $root = $this->sourceRoot === '' ? dirname(COMPOSER_PATH) : rtrim($this->sourceRoot, '\\/');

        $this->source      = $root . '/' . ltrim($this->vendorPath, '\\/');
        $this->destination = FrontendBundle::base() . ltrim($this->publicPath, '\\/');

        if (! is_dir($this->destination)) {
            mkdir($this->destination, 0o775, true);
        }

        parent::__construct($source, $destination);
    }
}
