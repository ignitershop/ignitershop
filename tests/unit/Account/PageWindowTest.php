<?php

declare(strict_types=1);

namespace Tests\Unit\Account;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Account\Libraries\PageWindow;

/**
 * @internal
 */
final class PageWindowTest extends CIUnitTestCase
{
    public function testFewPagesAreAllShown(): void
    {
        $this->assertSame([1, 2, 3], PageWindow::pages(2, 3));
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], PageWindow::pages(4, 7));
        $this->assertSame([1], PageWindow::pages(1, 1));
    }

    public function testManyPagesGetGapsAroundTheCurrentOne(): void
    {
        $this->assertSame([1, 2, 3, null, 12], PageWindow::pages(2, 12));
        $this->assertSame([1, null, 4, 5, 6, null, 12], PageWindow::pages(5, 12));
        $this->assertSame([1, null, 11, 12], PageWindow::pages(12, 12));
    }

    public function testAGapOfOnePageShowsThatPage(): void
    {
        $this->assertSame([1, 2, 3, 4, 5, null, 12], PageWindow::pages(4, 12));
        $this->assertSame([1, null, 9, 10, 11, 12], PageWindow::pages(10, 12));
    }
}
