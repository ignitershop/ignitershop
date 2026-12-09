<?php

declare(strict_types=1);

namespace IgniterShop\Pages\Models;

use CodeIgniter\Model;
use IgniterShop\Audit\Models\Auditable;
use IgniterShop\Pages\Entities\Page;
use Michalsn\CodeIgniterTranslatable\Traits\HasTranslations;
use Override;

/**
 * Write pages through PageService: it generates slugs and records a
 * version whenever a published body changes.
 */
class PageModel extends Model
{
    use Auditable;
    use HasTranslations;

    protected $table           = 'pages';
    protected $primaryKey      = 'id';
    protected $returnType      = Page::class;
    protected $useTimestamps   = true;
    protected $allowedFields   = ['code', 'is_published', 'show_in_footer', 'position'];
    protected $validationRules = [
        'id'             => 'permit_empty|is_natural_no_zero',
        'code'           => ['label' => 'Pages.fields.code', 'rules' => 'permit_empty|max_length[50]|regex_match[/\A[a-z0-9_-]+\z/]|is_unique[pages.code,id,{id}]'],
        'is_published'   => 'permit_empty|in_list[0,1]',
        'show_in_footer' => 'permit_empty|in_list[0,1]',
        'position'       => ['label' => 'Pages.fields.position', 'rules' => 'permit_empty|integer'],
    ];
    protected $validationMessages = [
        'code' => [
            'regex_match' => 'Pages.validation.code',
            'is_unique'   => 'Pages.validation.codeTaken',
        ],
    ];

    #[Override]
    protected function initialize(): void
    {
        $this->initTranslations(PageTranslationModel::class);
        $this->initAuditable('page');
    }
}
