<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Models;

use CodeIgniter\Model;
use Override;

/**
 * Base of the *_translations models: rows come back as plain objects (the
 * shape michalsn/codeigniter-translatable expects) and the locale must be
 * one the app supports.
 */
abstract class TranslationModel extends Model
{
    protected $primaryKey    = 'id';
    protected $returnType    = 'object';
    protected $useTimestamps = true;

    /**
     * Table keeping the former slugs (owner key, locale, slug), so old
     * URLs redirect to the current one; null when slugs have no history.
     */
    protected ?string $slugRedirectsTable = null;

    public function slugRedirectsTable(): ?string
    {
        return $this->slugRedirectsTable;
    }

    #[Override]
    protected function initialize(): void
    {
        $this->validationRules['locale'] = [
            'label' => 'Catalog.fields.locale',
            'rules' => 'required|in_list[' . implode(',', config('App')->supportedLocales) . ']',
        ];
    }
}
