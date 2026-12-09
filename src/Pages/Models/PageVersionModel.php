<?php

declare(strict_types=1);

namespace IgniterShop\Pages\Models;

use CodeIgniter\Model;

/**
 * Published bodies of a page, one row per locale and version. Rows are
 * only inserted, by PageService; an order points at one of them.
 */
class PageVersionModel extends Model
{
    protected $table         = 'page_versions';
    protected $primaryKey    = 'id';
    protected $returnType    = 'object';
    protected $useTimestamps = false;
    protected $allowedFields = ['page_id', 'locale', 'version', 'title', 'body', 'published_at'];
}
