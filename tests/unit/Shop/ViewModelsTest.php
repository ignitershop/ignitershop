<?php

declare(strict_types=1);

namespace Tests\Unit\Shop;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Catalog\Entities\ProductVariant;
use IgniterShop\Shop\Enums\ProductSort;
use IgniterShop\Shop\Enums\StockState;
use IgniterShop\Shop\ViewModels\PageMeta;
use IgniterShop\Shop\ViewModels\Pagination;
use IgniterShop\Shop\ViewModels\PriceTag;
use IgniterShop\Shop\ViewModels\ProductView;
use IgniterShop\Shop\ViewModels\VariantView;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class ViewModelsTest extends CIUnitTestCase
{
    /**
     * @param array<string, int|string> $attributes
     */
    #[DataProvider('provideStockState')]
    public function testStockState(array $attributes, StockState $expected): void
    {
        $this->assertSame($expected, StockState::of(new ProductVariant($attributes)));
    }

    /**
     * @return iterable<string, array{array<string, int|string>, StockState}>
     */
    public static function provideStockState(): iterable
    {
        yield 'untracked' => [['track_stock' => 0, 'stock_on_hand' => 0, 'allow_backorder' => 0], StockState::InStock];

        yield 'on hand' => [['track_stock' => 1, 'stock_on_hand' => 3, 'allow_backorder' => 0], StockState::InStock];

        yield 'sold out' => [['track_stock' => 1, 'stock_on_hand' => 0, 'allow_backorder' => 0], StockState::OutOfStock];

        yield 'oversold' => [['track_stock' => 1, 'stock_on_hand' => -2, 'allow_backorder' => 0], StockState::OutOfStock];

        yield 'backorder' => [['track_stock' => 1, 'stock_on_hand' => 0, 'allow_backorder' => 1], StockState::Backorder];

        yield 'made to order, sold out' => [['track_stock' => 1, 'stock_on_hand' => 0, 'allow_backorder' => 0, 'availability' => 'made_to_order'], StockState::MadeToOrder];

        yield 'made to order, on hand' => [['track_stock' => 1, 'stock_on_hand' => 4, 'allow_backorder' => 0, 'availability' => 'made_to_order'], StockState::MadeToOrder];

        yield 'made to order, untracked' => [['track_stock' => 0, 'stock_on_hand' => 0, 'allow_backorder' => 0, 'availability' => 'made_to_order'], StockState::MadeToOrder];

        yield 'unknown availability' => [['track_stock' => 1, 'stock_on_hand' => 0, 'allow_backorder' => 0, 'availability' => 'whatever'], StockState::OutOfStock];
    }

    public function testMadeToOrderCanBeBoughtAndShipsLater(): void
    {
        $this->assertTrue(StockState::MadeToOrder->isPurchasable());
        $this->assertTrue(StockState::MadeToOrder->shipsLater());
        $this->assertTrue(StockState::Backorder->shipsLater());
        $this->assertFalse(StockState::InStock->shipsLater());
    }

    public function testMadeToOrderLabelNamesTheLeadTime(): void
    {
        $language = service('language');
        $default  = $language->getLocale();

        try {
            // Plural forms that English does not have
            $language->setLocale('sk');
            $this->assertSame('Na objednávku – dodanie do 10 pracovných dní', StockState::MadeToOrder->label(10));
            $this->assertSame('Na objednávku – dodanie do 1 pracovného dňa', StockState::MadeToOrder->label(1));
            $this->assertSame('Na objednávku', StockState::MadeToOrder->label());

            $language->setLocale('en');
            $this->assertSame('Made to order – ships within 10 working days', StockState::MadeToOrder->label(10));
            $this->assertSame('Made to order – ships within 1 working day', StockState::MadeToOrder->label(1));
        } finally {
            $language->setLocale($default);
        }
        $this->assertSame(lang('Shop.stock.in_stock'), StockState::InStock->label(10));

        $view = new VariantView(1, 'SKU', 'SKU', new PriceTag(1000), StockState::MadeToOrder, leadTimeDays: 7);
        $this->assertSame(lang('Catalog.availability.madeToOrderDays', [7]), $view->stockLabel());
    }

    public function testOnlyOutOfStockCannotBeBought(): void
    {
        $this->assertTrue(StockState::InStock->isPurchasable());
        $this->assertTrue(StockState::Backorder->isPurchasable());
        $this->assertFalse(StockState::OutOfStock->isPurchasable());
    }

    public function testPagination(): void
    {
        $pagination = new Pagination(2, 24, 50);

        $this->assertSame(24, $pagination->offset());
        $this->assertSame(3, $pagination->pageCount());
        $this->assertTrue($pagination->hasPrevious());
        $this->assertTrue($pagination->hasNext());

        $last = new Pagination(3, 24, 48);
        $this->assertSame(2, $last->pageCount());
        $this->assertFalse($last->hasNext());

        $empty = new Pagination(1, 24, 0);
        $this->assertSame(1, $empty->pageCount());
        $this->assertFalse($empty->hasPrevious());
        $this->assertFalse($empty->hasNext());
    }

    public function testPaginationRefusesNonsense(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Pagination(0, 24, 10);
    }

    public function testPageFromQuery(): void
    {
        $this->assertSame(3, Pagination::pageFrom('3'));
        $this->assertSame(1, Pagination::pageFrom(null));
        $this->assertSame(1, Pagination::pageFrom('0'));
        $this->assertSame(1, Pagination::pageFrom('-2'));
        $this->assertSame(1, Pagination::pageFrom('2abc'));
        $this->assertSame(1, Pagination::pageFrom(['2']));
        $this->assertSame(1, Pagination::pageFrom('99999999999'));
    }

    public function testSortFromQuery(): void
    {
        $this->assertSame(ProductSort::PriceAsc, ProductSort::fromQuery('price_asc'));
        $this->assertSame(ProductSort::Newest, ProductSort::fromQuery('newest'));
        // Anything else is the default, the recommended order
        $this->assertSame(ProductSort::Recommended, ProductSort::default());
        $this->assertSame(ProductSort::Recommended, ProductSort::fromQuery('cheapest'));
        $this->assertSame(ProductSort::Recommended, ProductSort::fromQuery(null));
        $this->assertSame(ProductSort::Recommended, ProductSort::fromQuery(['price_asc']));
    }

    public function testMetaDescriptionIsPlainAndShort(): void
    {
        $this->assertSame('Bold text and more', PageMeta::summarise("<b>Bold</b> text\n\n and   more"));

        $long    = str_repeat('Čučoriedkový džem ', 20);
        $summary = PageMeta::summarise($long);

        $this->assertLessThanOrEqual(PageMeta::DESCRIPTION_LENGTH, mb_strlen($summary));
        // Cut after a whole word.
        $this->assertStringEndsWith('ý…', $summary);
        $this->assertStringStartsWith(mb_substr($summary, 0, -1) . ' ', $long);
    }

    public function testProductPreselectsTheFirstVariantThatCanBeBought(): void
    {
        $product = $this->product([StockState::OutOfStock, StockState::Backorder, StockState::InStock]);

        $this->assertTrue($product->hasChoice());
        $this->assertTrue($product->isPurchasable());
        $this->assertSame(2, $product->preselectedVariantId());

        $soldOut = $this->product([StockState::OutOfStock]);

        $this->assertFalse($soldOut->hasChoice());
        $this->assertFalse($soldOut->isPurchasable());
        $this->assertNull($soldOut->preselectedVariantId());
    }

    /**
     * @param list<StockState> $states
     */
    private function product(array $states): ProductView
    {
        $variants = [];

        foreach ($states as $index => $state) {
            $variants[] = new VariantView($index + 1, 'SKU-' . $index, 'SKU-' . $index, new PriceTag(1000), $state);
        }

        return new ProductView(1, 'Name', 'name', '', '', 'Name', '', $variants);
    }

    public function testAPriceAlsoWithoutVat(): void
    {
        $plain = new PriceTag(96);
        $this->assertFalse($plain->showsNet());

        $net = (new PriceTag(123, 246, 185))->withNet('23.00');

        $this->assertTrue($net->showsNet());
        $this->assertSame([123, 100], [$net->priceGross, $net->priceNet]);
        $this->assertSame([246, 200], [$net->compareAtGross, $net->compareAtNet]);
        $this->assertSame(150, $net->lowestPriorNet);
    }
}
