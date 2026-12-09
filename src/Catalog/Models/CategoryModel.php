<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Models;

use CodeIgniter\Model;
use IgniterShop\Audit\Models\Auditable;
use IgniterShop\Catalog\Entities\Category;
use Michalsn\CodeIgniterTranslatable\Traits\HasTranslations;
use Override;

/**
 * The category tree is an adjacency list (parent_id). A shop has tens of
 * categories, so the whole tree is read in one query and assembled in PHP;
 * that keeps writes trivial and needs no nested-set bookkeeping.
 *
 * Create and move categories through CategoryService, which generates
 * slugs and refuses to make a category its own ancestor.
 */
class CategoryModel extends Model
{
    use Auditable;
    use HasTranslations;
    use SignalsChanges;

    protected $table           = 'categories';
    protected $primaryKey      = 'id';
    protected $returnType      = Category::class;
    protected $useTimestamps   = true;
    protected $allowedFields   = ['parent_id', 'position', 'is_active', 'is_business', 'image_path', 'image_width', 'image_height', 'image_has_webp'];
    protected $validationRules = [
        'id'        => 'permit_empty|is_natural_no_zero',
        'parent_id' => ['label' => 'Catalog.fields.parent', 'rules' => 'permit_empty|is_natural_no_zero|is_not_unique[categories.id]'],
        'position'  => 'permit_empty|integer',
        'is_active' => 'permit_empty|in_list[0,1]',
    ];

    /**
     * Ids of every category below the given one, at any depth.
     *
     * @return list<int>
     */
    public function descendantIds(int $categoryId): array
    {
        $childrenOf = [];

        foreach ($this->builder()->select('id, parent_id')->get()->getResultArray() as $row) {
            if ($row['parent_id'] !== null) {
                $childrenOf[(int) $row['parent_id']][] = (int) $row['id'];
            }
        }

        $descendants = [];
        $queue       = $childrenOf[$categoryId] ?? [];

        while ($queue !== []) {
            $id = array_shift($queue);

            // A corrupt cycle in the data must not loop forever.
            if (in_array($id, $descendants, true)) {
                continue;
            }

            $descendants[] = $id;
            $queue         = [...$queue, ...$childrenOf[$id] ?? []];
        }

        return $descendants;
    }

    /**
     * The whole tree with translations for the current locale, as nested
     * arrays ordered by position.
     *
     * @return list<array{category: Category, children: list<mixed>}>
     */
    public function tree(bool $activeOnly = true): array
    {
        if ($activeOnly) {
            $this->where('is_active', 1);
        }

        /** @var list<Category> $categories */
        $categories = $this->orderBy('position', 'ASC')->orderBy('id', 'ASC')->findAll();

        $byParent = [];

        foreach ($categories as $category) {
            $byParent[$category->parent_id ?? 0][] = $category;
        }

        return self::branch($byParent, 0, []);
    }

    #[Override]
    protected function initialize(): void
    {
        $this->initTranslations(CategoryTranslationModel::class);
        $this->initAuditable('category');
        $this->initChangeEvents('catalog.categoryChanged');
    }

    /**
     * @param array<int, list<Category>> $byParent
     * @param list<int>                  $path     ids above this branch, to stop on a cycle
     *
     * @return list<array{category: Category, children: list<mixed>}>
     */
    private static function branch(array $byParent, int $parentId, array $path): array
    {
        $nodes = [];

        foreach ($byParent[$parentId] ?? [] as $category) {
            if (in_array($category->id, $path, true)) {
                continue;
            }

            $nodes[] = [
                'category' => $category,
                'children' => self::branch($byParent, $category->id, [...$path, $category->id]),
            ];
        }

        return $nodes;
    }
}
