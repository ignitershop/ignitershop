<?php

declare(strict_types=1);

namespace IgniterShop\Pages\Models;

use CodeIgniter\Model;
use IgniterShop\Audit\Models\Auditable;
use Override;

/**
 * Rows come back as plain objects, the shape michalsn/codeigniter-translatable
 * expects. The locale must be one the app supports.
 */
class PageTranslationModel extends Model
{
    use Auditable;

    /**
     * Lowercase ASCII letters and digits separated by single hyphens.
     */
    public const string SLUG_RULE = 'regex_match[/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/]';

    /**
     * Well below MEDIUMTEXT; a legal page is tens of kilobytes at most.
     */
    public const int BODY_MAX_LENGTH = 200000;

    protected $table         = 'page_translations';
    protected $primaryKey    = 'id';
    protected $returnType    = 'object';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'page_id',
        'locale',
        'title',
        'slug',
        'body',
        'meta_title',
        'meta_description',
    ];
    protected $validationRules = [
        'page_id'          => 'required|is_natural_no_zero',
        'title'            => ['label' => 'Pages.fields.title', 'rules' => 'required|max_length[191]'],
        'slug'             => ['label' => 'Pages.fields.slug', 'rules' => 'required|max_length[191]|' . self::SLUG_RULE],
        'body'             => ['label' => 'Pages.fields.body', 'rules' => 'permit_empty|max_length[200000]'],
        'meta_title'       => ['label' => 'Pages.fields.meta_title', 'rules' => 'permit_empty|max_length[191]'],
        'meta_description' => ['label' => 'Pages.fields.meta_description', 'rules' => 'permit_empty|max_length[255]'],
    ];
    protected $validationMessages = [
        'slug' => ['regex_match' => 'Pages.validation.slug'],
    ];

    #[Override]
    protected function initialize(): void
    {
        $this->validationRules['locale'] = [
            'label' => 'Pages.fields.locale',
            'rules' => 'required|in_list[' . implode(',', config('App')->supportedLocales) . ']',
        ];

        $this->initAuditable('page', 'page_id', 'locale');
    }
}
