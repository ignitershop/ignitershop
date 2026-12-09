<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Catalog\Contracts\RichTextInterface;
use IgniterShop\Catalog\Libraries\MarkdownText;

/**
 * Formatting of product and category descriptions, see docs/rich-text.md.
 * Overridable in .env with the prefix `richText.`.
 */
class RichText extends BaseConfig
{
    /**
     * The renderer behind service('richText').
     *
     * @var class-string<RichTextInterface>
     */
    public string $renderer = MarkdownText::class;

    /**
     * Markdown headings are shifted down by this many levels, so "# Title"
     * in a description becomes an <h3> under the page's <h1> and the
     * "Description" <h2>.
     */
    public int $headingOffset = 2;

    /**
     * Deepest nesting of lists and quotes, against pathological input.
     */
    public int $maxNesting = 10;
}
