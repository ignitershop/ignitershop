<?php

declare(strict_types=1);

namespace Tests\Unit\Reviews;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Reviews\Libraries\AuthorName;

/**
 * @internal
 */
final class AuthorNameTest extends CIUnitTestCase
{
    public function testShortensTheSurname(): void
    {
        $this->assertSame('Jana N.', AuthorName::short('Jana', 'Nováková'));
        $this->assertSame('Jana N.', AuthorName::short('Jana Nováková'));
        $this->assertSame('Anna Mária Š.', AuthorName::short('Anna Mária Šimková'));
        $this->assertSame('Ľ.', AuthorName::short('', 'ľubomírová'));
        $this->assertSame('Jana', AuthorName::short('  Jana '));
        $this->assertSame('', AuthorName::short(null));
    }
}
