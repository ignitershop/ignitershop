<?php

declare(strict_types=1);

namespace IgniterShop\Languages\Services;

use IgniterShop\Core\Libraries\OrderedList;
use IgniterShop\Languages\Config\Languages;
use IgniterShop\Languages\Contracts\TranslationCoverageInterface;
use IgniterShop\Languages\Data\MissingTranslations;

/**
 * Missing translations of every registered provider
 * (`Config\Languages::$coverageProviders`) for the enabled languages.
 *
 * @internal
 */
final class TranslationCoverage
{
    /**
     * @param list<TranslationCoverageInterface>|null $providers
     */
    public function __construct(private ?array $providers = null, private readonly ShopLanguages $languages = new ShopLanguages())
    {
    }

    /**
     * @return list<MissingTranslations>
     */
    public function missing(string $locale): array
    {
        $missing = [];

        foreach ($this->providers() as $provider) {
            array_push($missing, ...$provider->missing($locale));
        }

        return $missing;
    }

    /**
     * Every enabled language besides the default one, with what it lacks.
     *
     * @return array<string, list<MissingTranslations>> locale => missing (empty when complete)
     */
    public function enabled(): array
    {
        $result = [];

        foreach ($this->languages->additional() as $locale) {
            $result[$locale] = $this->missing($locale);
        }

        return $result;
    }

    /**
     * @return list<TranslationCoverageInterface>
     */
    private function providers(): array
    {
        if ($this->providers === null) {
            $this->providers = [];

            foreach (OrderedList::classes(config(Languages::class)->coverageProviders) as $class) {
                $provider = new $class();

                if ($provider instanceof TranslationCoverageInterface) {
                    $this->providers[] = $provider;
                }
            }
        }

        return $this->providers;
    }
}
