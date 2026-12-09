<?php

declare(strict_types=1);

namespace IgniterShop\Tax\Models;

use CodeIgniter\Model;

/**
 * Names of tax classes per language, keyed by the class code. Written by
 * TaxClassAdmin, which also puts the changes into the audit log.
 */
class TaxClassTranslationModel extends Model
{
    protected $table           = 'tax_class_translations';
    protected $primaryKey      = 'id';
    protected $returnType      = 'array';
    protected $useTimestamps   = true;
    protected $allowedFields   = ['code', 'locale', 'name'];
    protected $validationRules = [
        'code'   => ['label' => 'Tax.fields.code', 'rules' => 'required|max_length[32]|regex_match[/\A[a-z][a-z0-9_]*\z/]'],
        'locale' => ['label' => 'Tax.fields.locale', 'rules' => 'required|alpha_dash|max_length[5]'],
        'name'   => ['label' => 'Tax.fields.name', 'rules' => 'required|string|max_length[64]'],
    ];

    /**
     * The names of one class: locale => name.
     *
     * @return array<string, string>
     */
    public function namesFor(string $code): array
    {
        return $this->namesByCode([$code])[$code] ?? [];
    }

    /**
     * The names of several classes (of all when null): code => locale => name.
     *
     * @param list<string>|null $codes
     *
     * @return array<string, array<string, string>>
     */
    public function namesByCode(?array $codes = null): array
    {
        if ($codes === []) {
            return [];
        }

        $builder = $this->builder()->select('code, locale, name');

        if ($codes !== null) {
            $builder->whereIn('code', $codes);
        }

        $names = [];

        foreach ($builder->get()->getResultArray() as $row) {
            $names[(string) $row['code']][(string) $row['locale']] = (string) $row['name'];
        }

        return $names;
    }
}
