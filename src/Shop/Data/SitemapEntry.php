<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Data;

use CodeIgniter\I18n\Time;
use InvalidArgumentException;

/**
 * One page of the site, at its absolute URL in each locale it exists in.
 * Every URL becomes a <url> element that links to the others as hreflang
 * alternates.
 */
final readonly class SitemapEntry
{
    /**
     * @param array<string, string> $urls         locale => absolute URL
     * @param string|null           $lastModified a date or date-time Time can parse, e.g. a DATETIME column
     */
    public function __construct(
        public array $urls,
        public ?string $lastModified = null,
    ) {
        if ($urls === []) {
            throw new InvalidArgumentException('A sitemap entry needs at least one URL.');
        }
    }

    /**
     * lastmod in the W3C date-time format, or null when unknown.
     */
    public function lastModifiedW3c(): ?string
    {
        if ($this->lastModified === null || $this->lastModified === '') {
            return null;
        }

        return Time::parse($this->lastModified)->format(DATE_W3C);
    }
}
