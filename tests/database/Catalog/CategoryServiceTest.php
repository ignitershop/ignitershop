<?php

declare(strict_types=1);

namespace Tests\Database\Catalog;

use CodeIgniter\Database\Exceptions\DatabaseException;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Models\CategoryModel;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;

/**
 * @internal
 */
final class CategoryServiceTest extends DatabaseTestCase
{
    protected array $testsWithoutTransaction = [
        'testCategoryWithChildrenCannotBeDeleted',
    ];
    private CategoryService $categories;

    protected function setUp(): void
    {
        parent::setUp();

        $this->categories = new CategoryService();
    }

    public function testCreateWithTranslationsAndSlugs(): void
    {
        $id = $this->categories->create([], [
            Locales::default() => ['name' => 'Oblečenie'],
            Locales::second()  => ['name' => 'Clothing'],
        ]);

        $this->seeInDatabase('categories', ['id' => $id, 'parent_id' => null, 'is_active' => 1]);
        $this->seeInDatabase('category_translations', ['category_id' => $id, 'locale' => Locales::default(), 'slug' => 'oblecenie']);
        $this->seeInDatabase('category_translations', ['category_id' => $id, 'locale' => Locales::second(), 'slug' => 'clothing']);
    }

    public function testSlugIsUniquePerLocaleAcrossTheTree(): void
    {
        $women = $this->categories->create([], [Locales::default() => ['name' => 'Ženy']]);
        $men   = $this->categories->create([], [Locales::default() => ['name' => 'Muži']]);
        $this->categories->create(['parent_id' => $women], [Locales::default() => ['name' => 'Tričká']]);
        $second = $this->categories->create(['parent_id' => $men], [Locales::default() => ['name' => 'Tričká']]);

        $this->seeInDatabase('category_translations', ['category_id' => $second, 'locale' => Locales::default(), 'slug' => 'tricka-2']);
    }

    public function testTreeIsNestedAndOrdered(): void
    {
        $clothing = $this->categories->create(['position' => 2], [Locales::default() => ['name' => 'Oblečenie']]);
        $gifts    = $this->categories->create(['position' => 1], [Locales::default() => ['name' => 'Darčeky']]);
        $shirts   = $this->categories->create(['parent_id' => $clothing], [Locales::default() => ['name' => 'Tričká']]);
        $this->categories->create(['parent_id' => $clothing, 'is_active' => 0], [Locales::default() => ['name' => 'Skryté']]);

        $tree = model(CategoryModel::class, false)->tree();

        $this->assertCount(2, $tree);
        $this->assertSame($gifts, $tree[0]['category']->id);
        $this->assertSame($clothing, $tree[1]['category']->id);
        $this->assertSame('Oblečenie', $tree[1]['category']->translate(Locales::default())->name);
        $this->assertCount(1, $tree[1]['children']);
        $this->assertSame($shirts, $tree[1]['children'][0]['category']->id);

        $this->assertCount(2, model(CategoryModel::class, false)->tree(false)[1]['children']);
    }

    public function testMoveUnderAnotherCategory(): void
    {
        $clothing = $this->categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $shirts   = $this->categories->create([], [Locales::default() => ['name' => 'Tričká']]);

        $this->categories->move($shirts, $clothing, 3);

        $this->seeInDatabase('categories', ['id' => $shirts, 'parent_id' => $clothing, 'position' => 3]);

        $this->categories->move($shirts, null);

        $this->seeInDatabase('categories', ['id' => $shirts, 'parent_id' => null]);
    }

    public function testPlaceReordersALevelAndNumbersItFromZero(): void
    {
        $a = $this->categories->create(['position' => 5], [Locales::default() => ['name' => 'A']]);
        $b = $this->categories->create(['position' => 7], [Locales::default() => ['name' => 'B']]);
        $c = $this->categories->create(['position' => 9], [Locales::default() => ['name' => 'C']]);

        $this->categories->place($c, null, 0);

        $this->assertSame([$c, $a, $b], $this->level(null));
        $this->seeInDatabase('categories', ['id' => $c, 'position' => 0]);
        $this->seeInDatabase('categories', ['id' => $a, 'position' => 1]);
        $this->seeInDatabase('categories', ['id' => $b, 'position' => 2]);
    }

    public function testPlaceMovesUnderAnotherParentAtTheGivenIndex(): void
    {
        $clothing = $this->categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $shirts   = $this->categories->create(['parent_id' => $clothing, 'position' => 0], [Locales::default() => ['name' => 'Tričká']]);
        $hoodies  = $this->categories->create(['parent_id' => $clothing, 'position' => 1], [Locales::default() => ['name' => 'Mikiny']]);
        $hats     = $this->categories->create([], [Locales::default() => ['name' => 'Čiapky']]);

        $this->categories->place($hats, $clothing, 1);

        $this->assertSame([$shirts, $hats, $hoodies], $this->level($clothing));
        $this->assertSame([$clothing], $this->level(null));
    }

    public function testPlaceIntoAnEmptyBranchAndPastTheEnd(): void
    {
        $clothing = $this->categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $shirts   = $this->categories->create([], [Locales::default() => ['name' => 'Tričká']]);
        $hats     = $this->categories->create([], [Locales::default() => ['name' => 'Čiapky']]);

        $this->categories->place($shirts, $clothing, 0);
        // An index past the last child puts it at the end
        $this->categories->place($hats, $clothing, 99);

        $this->assertSame([$shirts, $hats], $this->level($clothing));
        $this->seeInDatabase('categories', ['id' => $hats, 'parent_id' => $clothing, 'position' => 1]);
    }

    public function testPlaceRefusesACycle(): void
    {
        $a = $this->categories->create([], [Locales::default() => ['name' => 'A']]);
        $b = $this->categories->create(['parent_id' => $a], [Locales::default() => ['name' => 'B']]);

        foreach ([$a, $b] as $newParent) {
            try {
                $this->categories->place($a, $newParent, 0);
                $this->fail('A cycle was accepted.');
            } catch (CatalogValidationException $e) {
                $this->assertArrayHasKey('parent_id', $e->getErrors());
            }
        }

        $this->seeInDatabase('categories', ['id' => $a, 'parent_id' => null]);
    }

    public function testATranslationIsDeletedButNeverTheDefaultOne(): void
    {
        $hats = $this->categories->create([], [Locales::default() => ['name' => 'Čiapky'], Locales::second() => ['name' => 'Hats']]);

        $this->categories->deleteTranslation($hats, Locales::second());
        // Nothing to delete is fine
        $this->categories->deleteTranslation($hats, Locales::second());

        $this->dontSeeInDatabase('category_translations', ['category_id' => $hats, 'locale' => Locales::second()]);

        $this->expectException(CatalogValidationException::class);
        $this->categories->deleteTranslation($hats, Locales::default());
    }

    public function testANewCategoryGoesToTheEndOfItsLevel(): void
    {
        $clothing = $this->categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $shirts   = $this->categories->create(['parent_id' => $clothing], [Locales::default() => ['name' => 'Tričká']]);
        $hoodies  = $this->categories->create(['parent_id' => $clothing], [Locales::default() => ['name' => 'Mikiny']]);
        $gifts    = $this->categories->create([], [Locales::default() => ['name' => 'Darčeky']]);

        $this->assertSame([$shirts, $hoodies], $this->level($clothing));
        $this->assertSame([$clothing, $gifts], $this->level(null));
        $this->seeInDatabase('categories', ['id' => $hoodies, 'position' => 1]);
    }

    public function testCannotMoveUnderItselfOrADescendant(): void
    {
        $a = $this->categories->create([], [Locales::default() => ['name' => 'A']]);
        $b = $this->categories->create(['parent_id' => $a], [Locales::default() => ['name' => 'B']]);
        $c = $this->categories->create(['parent_id' => $b], [Locales::default() => ['name' => 'C']]);

        $this->assertSame([$b, $c], model(CategoryModel::class, false)->descendantIds($a));

        foreach ([$a, $c] as $newParent) {
            try {
                $this->categories->move($a, $newParent);
                $this->fail('A cycle was accepted.');
            } catch (CatalogValidationException $e) {
                $this->assertArrayHasKey('parent_id', $e->getErrors());
            }
        }

        $this->seeInDatabase('categories', ['id' => $a, 'parent_id' => null]);
    }

    public function testUnknownParentIsRefused(): void
    {
        $this->expectException(CatalogValidationException::class);

        $this->categories->create(['parent_id' => 999_999], [Locales::default() => ['name' => 'Sirota']]);
    }

    public function testCategoryWithChildrenCannotBeDeleted(): void
    {
        $parent = $this->categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $this->categories->create(['parent_id' => $parent], [Locales::default() => ['name' => 'Tričká']]);

        $this->expectException(DatabaseException::class);

        model(CategoryModel::class, false)->delete($parent);
    }

    /**
     * Ids of the children of a parent (null for the top level) in their order.
     *
     * @return list<int>
     */
    private function level(?int $parentId): array
    {
        $rows = $this->db->table('categories')
            ->select('id')
            ->where('parent_id', $parentId)
            ->orderBy('position', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }
}
