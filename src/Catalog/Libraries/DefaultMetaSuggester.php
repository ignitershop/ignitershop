<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

use IgniterShop\Catalog\Config\Seo;
use IgniterShop\Catalog\Contracts\MetaSuggesterInterface;
use IgniterShop\Catalog\Data\MetaSubject;
use IgniterShop\Catalog\Data\MetaSuggestion;

/**
 * The default suggestion, following what search engines show:
 *
 * - title: "Name | Site" when it fits the title length, otherwise the name
 *   alone (cut at a word if even that is too long);
 * - description: the page's own text on one line, cut at a word to fit;
 *   without text, a sentence from the language file
 *   (`Catalog.seo.<kind>Description`) with the name and the site.
 */
class DefaultMetaSuggester implements MetaSuggesterInterface
{
    public function __construct(private readonly Seo $config)
    {
    }

    public function suggest(MetaSubject $subject): MetaSuggestion
    {
        $name = self::plain($subject->name);
        $site = $this->siteName();

        return new MetaSuggestion(
            $this->title($name, $site, $subject->locale),
            $this->description($subject, $name, $site),
        );
    }

    /**
     * Plain text on one line, cut at a word boundary to $length characters
     * with an ellipsis.
     */
    public static function shorten(string $text, int $length): string
    {
        $plain = self::plain($text);

        if (mb_strlen($plain) <= $length) {
            return $plain;
        }

        $cut       = mb_substr($plain, 0, $length - 1);
        $lastSpace = mb_strrpos($cut, ' ');

        if ($lastSpace !== false && $lastSpace > $length / 2) {
            $cut = mb_substr($cut, 0, $lastSpace);
        }

        return rtrim($cut, ' ,.;:-–|') . '…';
    }

    /**
     * "Name | Site" (the translatable `Catalog.seo.title`) when it fits $length
     * characters, otherwise the name alone, cut at a word if even that is too
     * long. Empty name: empty. Shared with other pages that are titled the
     * same way (the CMS pages).
     */
    public static function titleWithSite(string $name, string $site, string $locale, int $length): string
    {
        if ($name === '') {
            return '';
        }

        if ($site !== '') {
            $withSite = lang('Catalog.seo.title', [$name, $site], $locale);

            if (mb_strlen($withSite) <= $length) {
                return $withSite;
            }
        }

        return self::shorten($name, $length);
    }

    protected function title(string $name, string $site, string $locale): string
    {
        return self::titleWithSite($name, $site, $locale, $this->config->titleLength);
    }

    protected function description(MetaSubject $subject, string $name, string $site): string
    {
        $text = self::plain($subject->text);

        if ($text === '') {
            if ($name === '') {
                return '';
            }

            $key  = $subject->kind === MetaSubject::PRODUCT ? 'product' : 'category';
            $text = $site === ''
                ? lang('Catalog.seo.' . $key . 'DescriptionNoSite', [$name], $subject->locale)
                : lang('Catalog.seo.' . $key . 'Description', [$name, $site], $subject->locale);
        }

        return self::shorten($text, $this->config->descriptionLength);
    }

    protected function siteName(): string
    {
        if ($this->config->siteName !== '') {
            return $this->config->siteName;
        }

        // The Shop domain's setting, when it is installed
        $name = function_exists('setting') ? setting('Shop.name') : null;

        return is_string($name) ? trim($name) : '';
    }

    private static function plain(string $text): string
    {
        // Descriptions are Markdown; plain text passes through unchanged
        return service('richText')->toText($text);
    }
}
