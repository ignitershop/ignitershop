<?php

declare(strict_types=1);

namespace IgniterShop\Languages\Contracts;

use IgniterShop\Languages\Data\MissingTranslations;

/**
 * Tells which records of a domain have no translation in a language, so
 * the admin can warn before customers see untranslated texts. Registered
 * in `Config\Languages::$coverageProviders`.
 */
interface TranslationCoverageInterface
{
    /**
     * @return list<MissingTranslations> one entry per kind of record; none when all are translated
     */
    public function missing(string $locale): array;
}
