<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Core\Config\Slots;
use IgniterShop\Core\Libraries\SlotRenderer;
use Tests\Support\Core\FakeSlotCells;

/**
 * @internal
 */
final class SlotRendererTest extends CIUnitTestCase
{
    public function testRendersTheCellsOfTheSlotByOrderWithTheParameters(): void
    {
        $renderer = $this->renderer([
            ['slot' => 'page.show', 'cell' => FakeSlotCells::class . '::second', 'order' => 20],
            ['slot' => 'other.show', 'cell' => FakeSlotCells::class . '::empty', 'order' => 1],
            ['slot' => 'page.show', 'cell' => FakeSlotCells::class . '::first', 'order' => 10],
        ]);

        $this->assertSame('[first Ada][second Ada]', $renderer->render('page.show', ['name' => 'Ada']));
    }

    public function testEqualOrdersAreSortedByTheCellAndMissingOrdersComeLast(): void
    {
        $renderer = $this->renderer([
            ['slot' => 'page.show', 'cell' => FakeSlotCells::class . '::empty'],
            ['slot' => 'page.show', 'cell' => FakeSlotCells::class . '::second', 'order' => 10],
            ['slot' => 'page.show', 'cell' => '\\' . FakeSlotCells::class . '::first', 'order' => 10],
        ]);

        $this->assertSame([
            FakeSlotCells::class . '::first',
            FakeSlotCells::class . '::second',
            FakeSlotCells::class . '::empty',
        ], $renderer->cells('page.show'));
    }

    public function testACellRegisteredTwiceRendersOnce(): void
    {
        $renderer = $this->renderer([
            ['slot' => 'page.show', 'cell' => FakeSlotCells::class . '::first', 'order' => 10],
            ['slot' => 'page.show', 'cell' => FakeSlotCells::class . '::first', 'order' => 30],
        ]);

        $this->assertSame('[first Ada]', $renderer->render('page.show', ['name' => 'Ada']));
    }

    public function testASlotWithoutCellsRendersNothing(): void
    {
        $renderer = $this->renderer([
            ['slot' => 'page.show', 'cell' => ''],
            ['slot' => 'other.show', 'cell' => FakeSlotCells::class . '::first'],
        ]);

        $this->assertSame('', $renderer->render('page.show', ['name' => 'Ada']));
        $this->assertSame('', $renderer->render('unknown.slot'));
    }

    public function testADisabledCellIsLeftOut(): void
    {
        $config        = new Slots();
        $config->cells = [
            ['slot' => 'page.show', 'cell' => FakeSlotCells::class . '::first', 'order' => 10],
            ['slot' => 'page.show', 'cell' => '\\' . FakeSlotCells::class . '::second', 'order' => 20],
        ];
        $config->disabled = ['\\' . FakeSlotCells::class . '::first', FakeSlotCells::class . '::second'];
        $renderer         = new SlotRenderer($config);

        $this->assertSame([], $renderer->cells('page.show'));
        $this->assertSame('', $renderer->render('page.show', ['name' => 'Ada']));

        $config->disabled = [strtoupper(FakeSlotCells::class) . '::first'];

        $this->assertSame([FakeSlotCells::class . '::second'], $renderer->cells('page.show'));
    }

    public function testARegistrarCanDisableACell(): void
    {
        $cell   = FakeSlotCells::class . '::registrarDisabled';
        $config = new Slots();

        $this->assertContains($cell, $config->disabled);

        $config->cells = [
            ['slot' => 'page.show', 'cell' => $cell, 'order' => 5],
            ['slot' => 'page.show', 'cell' => FakeSlotCells::class . '::first', 'order' => 10],
        ];

        $this->assertSame([FakeSlotCells::class . '::first'], (new SlotRenderer($config))->cells('page.show'));
    }

    public function testTheHelperUsesTheSlotsConfig(): void
    {
        $config        = config(Slots::class);
        $before        = $config->cells;
        $config->cells = [['slot' => 'test.helper', 'cell' => FakeSlotCells::class . '::first']];

        try {
            $this->assertSame('[first Ada]', slot('test.helper', ['name' => 'Ada']));
        } finally {
            $config->cells = $before;
        }
    }

    /**
     * @param list<array{slot: string, cell: string, order?: int}> $cells
     */
    private function renderer(array $cells): SlotRenderer
    {
        $config        = new Slots();
        $config->cells = $cells;

        return new SlotRenderer($config);
    }
}
