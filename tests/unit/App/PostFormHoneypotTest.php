<?php

declare(strict_types=1);

namespace Tests\Unit\App;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Core\Filters\PostFormHoneypot;

/**
 * @internal
 */
final class PostFormHoneypotTest extends CIUnitTestCase
{
    public function testOnlyPostFormsGetTheHoneypot(): void
    {
        $response = service('response')->setBody(
            '<html><head></head><body>'
            . '<form method="get" action="/search"><input name="q"></form>'
            . '<form action="/filter"><input name="sort"></form>'
            . '<form method="POST" action="/cart"><input name="quantity"></form>'
            . '</body></html>',
        );

        (new PostFormHoneypot())->after(service('request'), $response);

        $body  = (string) $response->getBody();
        $field = 'name="' . config('Honeypot')->name . '"';

        $this->assertSame(1, substr_count($body, $field));
        $this->assertMatchesRegularExpression('#<form method="POST" action="/cart">.*' . preg_quote($field, '#') . '.*</form>#s', $body);
        $this->assertStringNotContainsString('data-no-honeypot', $body);
        $this->assertSame(3, substr_count($body, '</form>'));
    }
}
