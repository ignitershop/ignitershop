<?php

declare(strict_types=1);

namespace IgniterShop\Languages\Libraries;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Languages\Contracts\TranslationCoverageInterface;
use IgniterShop\Languages\Data\MissingTranslations;

/**
 * Coverage of the usual layout: a table of records and a `<x>_translations`
 * table with one row per record and locale. A domain subclasses it and
 * sets the tables; narrow() can leave records out (archived, deleted).
 */
abstract class TableTranslationCoverage implements TranslationCoverageInterface
{
    /**
     * Table of the records, e.g. products.
     */
    protected string $table = '';

    /**
     * Their translations, e.g. product_translations.
     */
    protected string $translationTable = '';

    /**
     * Column of the translations that points to the record, e.g. product_id.
     */
    protected string $foreignKey = '';

    /**
     * Language line of the label, e.g. Catalog.coverage.products.
     */
    protected string $label = '';

    /**
     * Named admin route that lists the records; null: no link.
     */
    protected ?string $route = null;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    protected BaseConnection $db;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function missing(string $locale): array
    {
        $total = $this->narrow($this->db->table($this->table))->countAllResults();

        if ($total === 0) {
            return [];
        }

        $missing = $this->narrow($this->db->table($this->table))
            ->whereNotIn(
                $this->table . '.id',
                fn (BaseBuilder $translated): BaseBuilder => $translated->select($this->foreignKey)->from($this->translationTable)->where('locale', $locale),
            )
            ->countAllResults();

        if ($missing === 0) {
            return [];
        }

        return [new MissingTranslations(
            lang($this->label),
            $missing,
            $total,
            $this->route === null ? null : $this->url($locale),
        )];
    }

    /**
     * Leaves out records that need no translation; all by default.
     *
     * @param BaseBuilder<BaseConnection<object|resource, object|resource>> $builder
     *
     * @return BaseBuilder<BaseConnection<object|resource, object|resource>>
     */
    protected function narrow(BaseBuilder $builder): BaseBuilder
    {
        return $builder;
    }

    /**
     * The admin list of the records; override to add a filter.
     */
    protected function url(string $locale): string
    {
        return url_to((string) $this->route);
    }
}
