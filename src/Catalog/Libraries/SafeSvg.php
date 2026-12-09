<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Whether an SVG is safe to serve from public/: it is checked after XML
 * parsing (no network, no DTD, no entities), so character references such
 * as `&#106;avascript:` are seen as the browser sees them.
 *
 * Refused: anything that does not parse, a DOCTYPE or entity declaration,
 * a processing instruction (`<?xml-stylesheet?>`), a root other than an SVG
 * `<svg>`, scripts, foreignObject and other embedding elements, elements of
 * the XHTML or MathML namespaces, event handler attributes, animations
 * that target a link or an event handler, `xml:base`, and any link (`href`,
 * `xlink:href`, `src`, …) other than a same-document fragment (`#id`) or
 * a data: raster image.
 *
 * @internal
 */
final class SafeSvg
{
    public const string SVG_NAMESPACE = 'http://www.w3.org/2000/svg';

    /**
     * Elements never accepted, by lower-case local name, in any namespace.
     *
     * @var list<string>
     */
    private const array FORBIDDEN_ELEMENTS = [
        'script', 'foreignobject', 'iframe', 'embed', 'object', 'handler', 'listener', 'audio', 'video', 'base',
    ];

    /**
     * Namespaces whose elements a browser may run or navigate from.
     *
     * @var list<string>
     */
    private const array FORBIDDEN_NAMESPACES = [
        'http://www.w3.org/1999/xhtml',
        'http://www.w3.org/1998/Math/MathML',
        'http://www.w3.org/1999/XSL/Transform',
    ];

    /**
     * Animation elements, whose `attributeName` must not be a link or an
     * event handler.
     *
     * @var list<string>
     */
    private const array ANIMATIONS = ['animate', 'set', 'animatetransform', 'animatemotion', 'animatecolor'];

    /**
     * Attributes holding a URL, by lower-case local name.
     *
     * @var list<string>
     */
    private const array URL_ATTRIBUTES = ['href', 'src', 'action', 'formaction', 'data', 'codebase'];

    /**
     * A link value that is accepted: a same-document fragment, or a raster
     * image embedded as base64.
     */
    private const string SAFE_URL = '/\A(?:#[^\s]*|data:image\/(?:png|jpe?g|gif|webp|avif);base64,[a-z0-9+\/=\s]*)\z/i';

    public static function isSafe(string $svg): bool
    {
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $svg) === 1) {
            return false;
        }

        $document = self::parse($svg);

        if ($document === null || $document->doctype !== null) {
            return false;
        }

        $root = $document->documentElement;

        if (! $root instanceof DOMElement || $root->localName !== 'svg' || $root->namespaceURI !== self::SVG_NAMESPACE) {
            return false;
        }

        $xpath = new DOMXPath($document);
        $nodes = $xpath->query('//processing-instruction() | //*');

        if ($nodes === false) {
            return false;
        }

        // A processing instruction (an XSLT or CSS stylesheet) is refused too
        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement || ! self::isSafeElement($node)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The parsed document, or null when it is not well-formed XML.
     */
    private static function parse(string $svg): ?DOMDocument
    {
        if (trim($svg) === '') {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $document = new DOMDocument();
            $loaded   = $document->loadXML($svg, LIBXML_NONET);
            $errors   = libxml_get_errors();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $loaded && $errors === [] ? $document : null;
    }

    private static function isSafeElement(DOMElement $element): bool
    {
        $name = strtolower((string) $element->localName);

        if (in_array($name, self::FORBIDDEN_ELEMENTS, true) || in_array($element->namespaceURI, self::FORBIDDEN_NAMESPACES, true)) {
            return false;
        }

        if (in_array($name, self::ANIMATIONS, true) && ! self::isSafeAnimation($element)) {
            return false;
        }

        foreach ($element->attributes as $attribute) {
            if (! self::isSafeAttribute($attribute)) {
                return false;
            }
        }

        return true;
    }

    private static function isSafeAnimation(DOMElement $element): bool
    {
        foreach ($element->attributes as $attribute) {
            if (strtolower((string) $attribute->localName) !== 'attributename') {
                continue;
            }

            $target = strtolower(trim($attribute->value));
            $target = str_contains($target, ':') ? substr($target, (int) strrpos($target, ':') + 1) : $target;

            if (str_starts_with($target, 'on') || in_array($target, self::URL_ATTRIBUTES, true)) {
                return false;
            }
        }

        return true;
    }

    private static function isSafeAttribute(DOMAttr $attribute): bool
    {
        $name = strtolower((string) $attribute->localName);

        if (str_starts_with($name, 'on')) {
            return false;
        }

        // xml:base would change what every relative link resolves to
        if ($name === 'base' && $attribute->namespaceURI === 'http://www.w3.org/XML/1998/namespace') {
            return false;
        }

        if (! in_array($name, self::URL_ATTRIBUTES, true)) {
            return true;
        }

        return preg_match(self::SAFE_URL, trim($attribute->value)) === 1;
    }
}
