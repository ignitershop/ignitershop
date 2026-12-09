<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

use IgniterShop\Catalog\Enums\Availability;

/**
 * A product in a listing, priced by its cheapest variant.
 *
 * In search results the name and the description snippet are safe HTML
 * with the matched words in <mark> (see Highlight::toHtml()). They travel
 * on the card, not as separate view variables: the view renderer keeps
 * variables set for an include, so a highlight passed that way would
 * show up on every later card rendered without one.
 *
 * @internal
 */
final readonly class ProductCard
{
    /**
     * @param bool               $priceVaries        whether other variants cost more, shown as "from"
     * @param ImageView|null     $image              the main image
     * @param string|null        $highlightedName    safe HTML; null for the escaped name
     * @param string|null        $highlightedSnippet safe HTML; null for the escaped short description
     * @param bool               $madeToOrder        every variant is made to order
     * @param int|null           $leadTimeDays       the longest lead time of its variants, working days
     * @param ProductRating|null $rating             published rating, null without any
     * @param int|null           $quickVariantId     the only variant, when it can be ordered: the card adds it to the cart in one click
     * @param string|null        $badge              the product's own badge ("Bestseller"), null without one
     * @param bool               $isNew              added within Shop::$newBadgeDays
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public string $shortDescription,
        public PriceTag $price,
        public bool $priceVaries,
        public ?ImageView $image = null,
        public ?string $highlightedName = null,
        public ?string $highlightedSnippet = null,
        public bool $madeToOrder = false,
        public ?int $leadTimeDays = null,
        public ?ProductRating $rating = null,
        public ?int $quickVariantId = null,
        public ?string $badge = null,
        public bool $isNew = false,
    ) {
    }

    /**
     * The same card with the name and the snippet as safe HTML.
     */
    public function withHighlights(string $nameHtml, string $snippetHtml): self
    {
        return new self($this->id, $this->name, $this->slug, $this->shortDescription, $this->price, $this->priceVaries, $this->image, $nameHtml, $snippetHtml, $this->madeToOrder, $this->leadTimeDays, $this->rating, $this->quickVariantId, $this->badge, $this->isNew);
    }

    /**
     * The sticker on the photo: the product's own badge, else "Made to
     * order", else "New", else none.
     */
    public function sticker(): ?string
    {
        return match (true) {
            $this->badge !== null => $this->badge,
            $this->madeToOrder    => lang('Shop.card.madeToOrder'),
            $this->isNew          => lang('Shop.card.new'),
            default               => null,
        };
    }

    /**
     * "Made to order – ships within 10 working days" for a product made to
     * order, else null.
     */
    public function availabilityNote(): ?string
    {
        return $this->madeToOrder ? Availability::madeToOrderNote($this->leadTimeDays) : null;
    }

    /**
     * The name as safe HTML.
     */
    public function nameHtml(): string
    {
        return $this->highlightedName ?? esc($this->name);
    }

    /**
     * The short description as safe HTML; empty when there is none.
     */
    public function snippetHtml(): string
    {
        return $this->highlightedSnippet ?? esc($this->shortDescription);
    }
}
