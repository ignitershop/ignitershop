<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Catalog\Libraries\SafeSvg;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class SafeSvgTest extends CIUnitTestCase
{
    private const string OPEN = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 100 100">';

    #[DataProvider('provideOrdinarySvgsAreAccepted')]
    public function testOrdinarySvgsAreAccepted(string $svg): void
    {
        $this->assertTrue(SafeSvg::isSafe($svg));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideOrdinarySvgsAreAccepted(): iterable
    {
        return [
            'logo' => ['<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . self::OPEN
                . '<title>Logo</title><defs><linearGradient id="g"><stop offset="0" stop-color="#000"/><stop offset="1" stop-color="#fff"/></linearGradient>'
                . '<style>.a{fill:url(#g)}</style></defs>'
                . '<g class="a"><path d="M0 0h100v100H0z"/><circle cx="50" cy="50" r="20" fill="url(#g)"/></g>'
                . '<use xlink:href="#g"/><use href="#g"/><text x="10" y="90" font-family="serif">Shop &amp; Co</text></svg>'],
            'embedded raster'    => [self::OPEN . '<image href="data:image/png;base64,iVBORw0KGgo=" width="10" height="10"/></svg>'],
            'harmless animation' => [self::OPEN . '<rect width="10" height="10"><animate attributeName="opacity" from="0" to="1" dur="1s"/></rect></svg>'],
            'editor metadata'    => [self::OPEN . '<metadata><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#"/></metadata>'
                . '<sodipodi:namedview xmlns:sodipodi="http://sodipodi.sourceforge.net/DTD/sodipodi-0.dtd" pagecolor="#ffffff"/></svg>'],
        ];
    }

    #[DataProvider('provideUnsafeOrBrokenSvgsAreRefused')]
    public function testUnsafeOrBrokenSvgsAreRefused(string $svg): void
    {
        $this->assertFalse(SafeSvg::isSafe($svg));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideUnsafeOrBrokenSvgsAreRefused(): iterable
    {
        $link = static fn (string $attribute, string $href): string => self::OPEN . '<a ' . $attribute . '="' . $href . '"><rect width="100" height="100"/></a></svg>';

        return [
            'decimal reference javascript: in xlink:href' => [$link('xlink:href', '&#106;avascript:alert(document.domain)')],
            'hex reference javascript: in href'           => [$link('href', '&#x6A;avascript:alert(document.domain)')],
            'padded reference'                            => [$link('href', '&#0000106;avascript:alert(1)')],
            'plain javascript:'                           => [$link('href', 'javascript:alert(1)')],
            'whitespace before javascript:'               => [$link('href', ' &#9;javascript:alert(1)')],
            'data: html'                                  => [$link('href', 'data:text/html;base64,PHNjcmlwdD4=')],
            'external link'                               => [$link('href', 'https://example.com/')],
            'external use'                                => [self::OPEN . '<use href="https://example.com/sprite.svg#a"/></svg>'],
            'script'                                      => [self::OPEN . '<script>alert(1)</script></svg>'],
            'prefixed svg script'                         => [self::OPEN . '<svg:script xmlns:svg="http://www.w3.org/2000/svg">alert(1)</svg:script></svg>'],
            'xhtml script'                                => [self::OPEN . '<h:script xmlns:h="http://www.w3.org/1999/xhtml">alert(1)</h:script></svg>'],
            'onload'                                      => ['<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'],
            'onclick upper case'                          => [self::OPEN . '<rect ONCLICK="alert(1)"/></svg>'],
            'foreignObject'                               => [self::OPEN . '<foreignObject><div xmlns="http://www.w3.org/1999/xhtml">x</div></foreignObject></svg>'],
            'set href'                                    => [self::OPEN . '<a><set attributeName="href" to="javascript:alert(1)"/><rect width="100" height="100"/></a></svg>'],
            'animate xlink:href'                          => [self::OPEN . '<a xlink:href="#x"><animate attributeName="xlink:href" values="javascript:alert(1)"/></a></svg>'],
            'set an event handler'                        => [self::OPEN . '<rect><set attributeName="onmouseover" to="alert(1)"/></rect></svg>'],
            'animateTransform href'                       => [self::OPEN . '<a><animateTransform attributeName="href" values="javascript:alert(1)"/></a></svg>'],
            'external entity'                             => ['<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]>'
                . self::OPEN . '<text>&x;</text></svg>'],
            'doctype'               => ['<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">' . self::OPEN . '</svg>'],
            'xml stylesheet'        => ['<?xml-stylesheet type="text/xsl" href="#x"?>' . self::OPEN . '</svg>'],
            'xml:base'              => [self::OPEN . '<a xml:base="javascript:alert(1)//" href="#x"/></svg>'],
            'malformed'             => [self::OPEN . '<rect></svg>'],
            'not xml'               => ['<svg onload=alert(1)>'],
            'empty'                 => [''],
            'html root'             => ['<html xmlns="http://www.w3.org/1999/xhtml"><body><svg xmlns="http://www.w3.org/2000/svg"/></body></html>'],
            'svg without namespace' => ['<svg><rect/></svg>'],
        ];
    }
}
