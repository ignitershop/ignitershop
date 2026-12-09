<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * The about page (`/about`), edited in Settings › About us and stored by
 * codeigniter4/settings under `About`. These are the defaults; .env can
 * override them (`about.title`). Without a title the page is a 404 and
 * the footer does not link it.
 */
class About extends BaseConfig
{
    public string $eyebrow = '';

    /**
     * The big headline; $accent continues it in the accent colour.
     */
    public string $title = '';

    public string $accent = '';

    /**
     * Paragraphs separated by an empty line, plain text.
     */
    public string $text = '';

    /**
     * A picture under public/ beside the text, with its alt text. Without
     * one a placeholder shows the alt text.
     */
    public string $photo = '';

    public string $photoAlt = '';

    /**
     * How a piece is made: numbered steps, one `title | text` per line,
     * under $stepsTitle.
     */
    public string $stepsTitle = '';

    public string $steps = '';

    /**
     * Signs the letter (the text after its first paragraph), e.g. the
     * names of the people behind the shop.
     */
    public string $signature = '';

    /**
     * Figures in a row, one `value | label` per line.
     */
    public string $stats = '';

    /**
     * People, one `name | role | phone | photo path` per line.
     */
    public string $people = '';

    /**
     * Dark band at the bottom with a button.
     */
    public string $ctaTitle = '';

    public string $ctaText  = '';
    public string $ctaLabel = '';
    public string $ctaUrl   = '';

    /**
     * Meta description of the page. Empty: the beginning of the text.
     */
    public string $metaDescription = '';

    /**
     * Sections hidden from the page (Settings › About us, "Show on the
     * site"): keys of AboutSettings::FIELDS sections, e.g. `['facts']`.
     *
     * @var list<string>
     */
    public array $hidden = [];
}
