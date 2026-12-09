<?php

declare(strict_types=1);

namespace Tests\Database\Shop;

use IgniterShop\Shop\Libraries\VisibleCategoryTree;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Shop\StorefrontFixtures;

/**
 * @internal
 */
final class VisibleCategoryTreeTest extends DatabaseTestCase
{
    use StorefrontFixtures;

    protected $seed = TaxRatesSeeder::class;

    public function testAnInactiveCategoryHidesEverythingBelowIt(): void
    {
        $top    = $this->category('Doplnky');
        $hidden = $this->category('Skryté', $top, ['is_active' => 0]);
        $below  = $this->category('Pod skrytým', $hidden);
        $child  = $this->category('Čiapky', $top);

        $tree = new VisibleCategoryTree();

        $this->assertTrue($tree->isVisible($top));
        $this->assertTrue($tree->isVisible($child));
        $this->assertFalse($tree->isVisible($hidden));
        $this->assertFalse($tree->isVisible($below));
        $this->assertSame([], $tree->trailIds($below));
    }

    public function testACycleInCorruptDataIsInvisible(): void
    {
        $first  = $this->category('Prvá');
        $second = $this->category('Druhá', $first);
        $this->db->table('categories')->where('id', $first)->update(['parent_id' => $second]);

        $tree = new VisibleCategoryTree();

        $this->assertFalse($tree->isVisible($first));
        $this->assertFalse($tree->isVisible($second));
    }

    public function testChildrenTrailAndDescendants(): void
    {
        $top    = $this->category('Doplnky');
        $second = $this->category('Šály', $top, ['position' => 2]);
        $first  = $this->category('Čiapky', $top, ['position' => 1]);
        $deep   = $this->category('Zimné', $first);
        $other  = $this->category('Tričká');

        $tree = new VisibleCategoryTree();

        $this->assertSame([$first, $second], $tree->childIds($top));
        $this->assertSame([$top, $other], $tree->childIds(null));
        $this->assertSame([$top, $first, $deep], $tree->trailIds($deep));
        $this->assertSame([$top, $second, $first, $deep], $tree->withDescendants($top));
        $this->assertSame([], $tree->withDescendants(999999));
    }

    public function testASectionForBusinessesCoversEverythingBelowIt(): void
    {
        $shop     = $this->category('Darčeky');
        $business = $this->category('Pre firmy', null, ['is_business' => 1]);
        $pens     = $this->category('Perá', $business);

        $tree = new VisibleCategoryTree();

        $this->assertTrue($tree->hasBusinessSections());
        $this->assertTrue($tree->isBusiness($pens));
        $this->assertFalse($tree->isBusiness($shop));
        $this->assertSame([$shop], $tree->retailScope());
    }

    public function testWithoutASectionForBusinessesThereIsNoRetailScope(): void
    {
        $this->category('Darčeky');

        $tree = new VisibleCategoryTree();

        $this->assertFalse($tree->hasBusinessSections());
        $this->assertNull($tree->retailScope());
    }

    public function testCategoriesWithProductsIncludeTheirParents(): void
    {
        $top   = $this->category('Doplnky');
        $child = $this->category('Čiapky', $top);
        $this->category('Prázdna');
        $draftOnly = $this->category('Len koncept');

        $this->product('HAT-1', 1000, [$child]);
        $this->product('DRAFT-1', 1000, [$draftOnly], 'draft');

        $this->assertSame([$top, $child], (new VisibleCategoryTree())->withProducts());
    }

    public function testThePrimaryCategoryIsTheFirstVisibleOne(): void
    {
        $hidden  = $this->category('Skryté', null, ['is_active' => 0]);
        $visible = $this->category('Viditeľné');
        $retail  = $this->category('Obchod');
        $firm    = $this->category('Pre firmy', null, ['is_business' => 1]);

        $product  = $this->product('MUG-1', 1000, [$hidden, $visible]);
        $promo    = $this->product('PEN-1', 1000, [$firm, $retail]);
        $shopOnly = $this->product('TEE-1', 1000, [$retail, $firm]);

        $tree = new VisibleCategoryTree();

        $this->assertSame($visible, $tree->primaryOf($product));
        $this->assertSame([$promo], $tree->inBusinessSections([$product, $promo, $shopOnly]));
    }

    public function testTheTreeIsReadOnce(): void
    {
        $this->category('Doplnky');
        $tree = new VisibleCategoryTree();
        $tree->all();

        $queries = $this->countQueries(static function () use ($tree): void {
            $tree->childIds(null);
            $tree->retailScope();
            $tree->trailIds(1);
        });

        $this->assertSame(0, $queries);
    }
}
