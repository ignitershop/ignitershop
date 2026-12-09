<?php

declare(strict_types=1);

namespace IgniterShop\Tax\Entities;

use CodeIgniter\Entity\Entity;
use IgniterShop\Tax\Models\TaxClassTranslationModel;
use NumberFormatter;

/**
 * One dated VAT rate of a tax class.
 *
 * The rate stays a string ("23.00") on purpose: it is DECIMAL(5,2) in the
 * database and must never pass through a float on its way to VAT math.
 *
 * The name of the class comes from two places. `name` is either a language
 * key (seeded classes: `Tax.classes.standard`) or a plain name (a class
 * made in the admin); names typed in the admin per language are in
 * tax_class_translations, by class code, and win over it.
 *
 * @property string      $code
 * @property int         $id
 * @property string      $name
 * @property string      $rate
 * @property string      $valid_from
 * @property string|null $valid_to
 */
class TaxClass extends Entity
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'         => '?int',
        'code'       => 'string',
        'name'       => 'string',
        'rate'       => 'string',
        'valid_from' => 'string',
        'valid_to'   => '?string',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['created_at', 'updated_at'];

    /**
     * Names typed in the admin, locale => name; null until they are read.
     *
     * @var array<string, string>|null
     */
    private ?array $names = null;

    /**
     * Name of the class in a language (the current one when null), e.g.
     * "Standard rate": the name typed in the admin for that language,
     * else the seeded language key in that language, else the name in the
     * shop's default language.
     */
    public function getLabel(?string $locale = null): string
    {
        $locale ??= service('language')->getLocale();
        $default = config('App')->defaultLocale;
        $names   = $this->names();

        return $names[$locale]
            ?? $this->seededName($locale)
            ?? $names[$default]
            ?? $this->seededName($default)
            ?? $this->name;
    }

    /**
     * The name the admin form starts with for a language: empty when the
     * class has none of its own there.
     */
    public function nameIn(string $locale): string
    {
        return $this->names()[$locale] ?? $this->seededName($locale) ?? ($locale === config('App')->defaultLocale ? $this->name : '');
    }

    /**
     * Hands over names already read (a list of classes reads them at once).
     *
     * @param array<string, string> $names locale => name
     */
    public function withNames(array $names): static
    {
        $this->names = $names;

        return $this;
    }

    /**
     * The rate for display, without trailing zeros and with the decimal
     * mark of the language: "23.00" => "23", "5.50" => "5,5" in Slovak.
     */
    public function rateLabel(?string $locale = null): string
    {
        $rate = str_contains($this->rate, '.') ? rtrim(rtrim($this->rate, '0'), '.') : $this->rate;
        $mark = (new NumberFormatter($locale ?? service('language')->getLocale(), NumberFormatter::DECIMAL))
            ->getSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL);

        return str_replace('.', $mark, $rate);
    }

    /**
     * The translation of `name` when it is a language key that exists in
     * the language. Only strings shaped like a key are looked up, so a name
     * typed by an admin never reaches the language file loader.
     */
    public function seededName(string $locale): ?string
    {
        if (preg_match('/\A[A-Za-z][A-Za-z0-9]*(\.[A-Za-z0-9_]+)+\z/', $this->name) !== 1) {
            return null;
        }

        $line = lang($this->name, [], $locale);

        return is_string($line) && $line !== $this->name ? $line : null;
    }

    /**
     * @return array<string, string>
     */
    private function names(): array
    {
        return $this->names ??= model(TaxClassTranslationModel::class)->namesFor($this->code);
    }
}
