<?php

declare(strict_types=1);

namespace IgniterShop\Languages\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Languages\Contracts\TranslationCoverageInterface;

/**
 * The languages the shop runs in.
 *
 * The installation's available languages are `App::$supportedLocales`
 * (each needs its language files); the default one is
 * `App::$defaultLocale`. Of the others, the admin switches on the ones the
 * shop offers (Settings › Languages, stored as `setting('Languages.enabled')`).
 */
class Languages extends BaseConfig
{
    /**
     * Enabled languages besides the default one. Empty: only the default.
     *
     * @var list<string>
     */
    public array $enabled = [];

    /**
     * Classes that count the records without a translation in a language.
     * A domain appends its own from its Config/Registrar.php:
     *
     *     public static function Languages(): array
     *     {
     *         return ['coverageProviders' => [['class' => ProductCoverage::class, 'order' => 10]]];
     *     }
     *
     * Listed by `order` (lower first, 100 when left out or when the entry
     * is just the class name), not in the order the domains are loaded.
     *
     * @var list<array{class: class-string<TranslationCoverageInterface>, order?: int}|class-string<TranslationCoverageInterface>>
     */
    public array $coverageProviders = [];
}
