<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

use IgniterShop\Catalog\Config\RichText as RichTextConfig;
use IgniterShop\Catalog\Contracts\RichTextInterface;
use InvalidArgumentException;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
use Override;
use Stringable;

/**
 * Descriptions written in Markdown (CommonMark): **bold**, *italic*,
 * lists, headings, links, quotes. What is stored is text, never HTML:
 *
 * - raw HTML in the text is escaped, so it shows as typed;
 * - javascript:, vbscript:, file: and data: links are dropped;
 * - external links get rel="nofollow noopener noreferrer";
 * - images render as their alt text (no hotlinking or tracking pixels,
 *   and the CSP would block them anyway);
 * - headings move down by Config\RichText::$headingOffset levels;
 * - a single line break stays a line break, as in the plain-text
 *   descriptions written before.
 */
class MarkdownText implements RichTextInterface
{
    private readonly MarkdownConverter $converter;

    public function __construct(?RichTextConfig $config = null)
    {
        $config ??= config(RichTextConfig::class);

        $environment = new Environment([
            'html_input'         => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level'  => $config->maxNesting,
            'renderer'           => ['soft_break' => "<br>\n"],
            'external_link'      => [
                'internal_hosts'     => self::internalHosts(),
                'open_in_new_window' => false,
                'nofollow'           => 'external',
                'noopener'           => 'external',
                'noreferrer'         => 'external',
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new ExternalLinkExtension());
        $environment->addRenderer(Heading::class, self::headingRenderer($config->headingOffset), 10);
        $environment->addRenderer(Image::class, self::imageRenderer(), 10);

        $this->converter = new MarkdownConverter($environment);
    }

    #[Override]
    public function toHtml(string $text): string
    {
        if (trim($text) === '') {
            return '';
        }

        return trim((string) $this->converter->convert($text));
    }

    #[Override]
    public function toText(string $text): string
    {
        $html = $this->toHtml($text);

        // Keep words apart where blocks and line breaks were
        $html  = (string) preg_replace('#<br\s*/?>|</(p|li|h[1-6]|blockquote)>#i', ' ', $html);
        $plain = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // HTML typed into the text was escaped above; plain text drops it too
        $plain = strip_tags((string) preg_replace('#<br\s*/?>|</(p|li|h[1-6]|blockquote|div)>#i', ' ', $plain));

        return trim((string) preg_replace('/\s+/u', ' ', $plain));
    }

    /**
     * @return list<string>
     */
    private static function internalHosts(): array
    {
        $host = parse_url((string) config('App')->baseURL, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? [$host] : [];
    }

    private static function headingRenderer(int $offset): NodeRendererInterface
    {
        return new readonly class ($offset) implements NodeRendererInterface {
            public function __construct(private int $offset)
            {
            }

            public function render(Node $node, ChildNodeRendererInterface $childRenderer): Stringable
            {
                if (! $node instanceof Heading) {
                    throw new InvalidArgumentException('Expected a heading, got ' . $node::class . '.');
                }

                $level = min(6, max(1, $node->getLevel() + $this->offset));

                return new HtmlElement('h' . $level, [], $childRenderer->renderNodes($node->children()));
            }
        };
    }

    private static function imageRenderer(): NodeRendererInterface
    {
        return new class () implements NodeRendererInterface {
            public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
            {
                // The alt text, already escaped by the text renderer
                return $childRenderer->renderNodes($node->children());
            }
        };
    }
}
