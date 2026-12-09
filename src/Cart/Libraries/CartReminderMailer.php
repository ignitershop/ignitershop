<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Libraries;

use CodeIgniter\I18n\Time;
use IgniterShop\Cart\Config\CartReminders;
use IgniterShop\Cart\Data\CartLine;
use IgniterShop\Cart\Data\ReminderCandidate;
use IgniterShop\Cart\Services\CartReminderService;
use IgniterShop\Catalog\Entities\ProductImage;
use IgniterShop\Catalog\Libraries\ImageRenditions;
use IgniterShop\Catalog\Models\ProductImageModel;
use IgniterShop\Settings\Services\SellerSettings;
use RuntimeException;

/**
 * The abandoned cart reminder e-mail. queue() pushes a job
 * (CartReminderJob, `cart-reminder`); the queue worker calls send(), which
 * checks the cart once more (still open, still allowed, not unsubscribed)
 * and renders the mail in the cart's language, with the signed restore and
 * unsubscribe links and the List-Unsubscribe headers (RFC 8058).
 *
 * @internal
 */
final readonly class CartReminderMailer
{
    public const string JOB = 'cart-reminder';

    /**
     * Seller details shown in the footer, in this order.
     *
     * @var list<string>
     */
    private const array SELLER_FIELDS = ['companyName', 'street', 'zip', 'city', 'companyId', 'taxId', 'vatId', 'email', 'phone'];

    private CartReminders $config;

    public function __construct(?CartReminders $config = null)
    {
        $this->config = $config ?? CartReminders::current();
    }

    /**
     * @see CartReminderJob
     */
    public function queue(int $cartId, int $number): bool
    {
        $result = service('queue')->push($this->config->mailQueue, self::JOB, [
            'cart_id' => $cartId,
            'number'  => $number,
        ]);

        if (! $result->getStatus()) {
            log_message('error', 'Cart reminder: could not queue the e-mail for cart {id}: {error}', [
                'id'    => $cartId,
                'error' => (string) $result->getError(),
            ]);
        }

        return $result->getStatus();
    }

    /**
     * Sends the reminder now, unless reminders were switched off or the
     * cart no longer qualifies.
     *
     * @throws RuntimeException when the mail cannot be sent (the queue retries)
     */
    public function send(int $cartId, int $number): void
    {
        if (! $this->config->enabled) {
            return;
        }

        $reminders = new CartReminderService($this->config);
        $candidate = $reminders->candidate($cartId, $number);

        if (! $candidate instanceof ReminderCandidate) {
            return;
        }

        $locale   = $reminders->locale($candidate->cart);
        $language = service('language');
        $previous = $language->getLocale();
        $language->setLocale($locale);

        try {
            $links       = new CartReminderLinks($this->config);
            $unsubscribe = $links->unsubscribeUrl($candidate->email);

            $email = service('email');
            $email->clear(true);
            $email->setTo($candidate->email)
                ->setSubject($this->subject())
                ->setMessage($this->render($candidate, $locale));
            $email->setHeader('List-Unsubscribe', '<' . $unsubscribe . '>');
            $email->setHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');

            $replyTo = $this->seller()['email'] ?? null;

            if ($replyTo !== null) {
                $email->setReplyTo($replyTo);
            }

            if (! $email->send(false)) {
                throw new RuntimeException('Cart reminder: the e-mail for cart ' . $cartId . ' was not sent. ' . $email->printDebugger(['headers']));
            }
        } finally {
            $language->setLocale($previous);
        }
    }

    public function subject(): string
    {
        return lang('Cart.reminder.mail.subject', [$this->brand()]);
    }

    /**
     * The HTML body, in the current language.
     */
    public function render(ReminderCandidate $candidate, string $locale): string
    {
        helper('money');

        $links   = new CartReminderLinks($this->config);
        $expires = Time::now()->addHours(max(1, $this->config->linkLifetimeHours));

        return view('IgniterShop\Cart\Views\Email\reminder', [
            'subject'        => $this->subject(),
            'locale'         => $locale,
            'brand'          => $this->brand(),
            'seller'         => $this->seller(),
            'lines'          => $this->lines($candidate->totals->lines),
            'subtotal'       => $candidate->totals->subtotalGross,
            'restoreUrl'     => $links->restoreUrl($candidate->cart),
            'unsubscribeUrl' => $links->unsubscribeUrl($candidate->email),
            'expires'        => $expires->toLocalizedString(lang('App.formats.dateTime')),
            'imageWidth'     => $this->config->imageWidth,
        ], ['saveData' => false]);
    }

    /**
     * @param list<CartLine> $lines
     *
     * @return list<array{name: string, variant: string|null, quantity: int, unitPrice: int, lineTotal: int, image: string|null}>
     */
    private function lines(array $lines): array
    {
        $images = $this->imagesByProduct(array_values(array_unique(array_map(static fn (CartLine $line): int => $line->productId, $lines))));
        $rows   = [];

        foreach ($lines as $line) {
            $rows[] = [
                'name'      => $line->name,
                'variant'   => $line->variantLabel,
                'quantity'  => $line->quantity,
                'unitPrice' => $line->unitPriceGross,
                'lineTotal' => $line->lineTotalGross,
                'image'     => $this->imageUrl($images[$line->productId] ?? [], $line->variantId),
            ];
        }

        return $rows;
    }

    /**
     * @param list<int> $productIds
     *
     * @return array<int, list<ProductImage>>
     */
    private function imagesByProduct(array $productIds): array
    {
        $grouped = [];

        foreach (model(ProductImageModel::class, false)->ofProducts($productIds) as $image) {
            $grouped[$image->product_id][] = $image;
        }

        return $grouped;
    }

    /**
     * The smallest JPEG rendition of the variant's first image, else of the
     * product's first general image, else of its first image at all.
     *
     * @param list<ProductImage> $images
     */
    private function imageUrl(array $images, ?int $variantId): ?string
    {
        $own     = array_values(array_filter($images, static fn (ProductImage $image): bool => $variantId !== null && $image->variant_id === $variantId));
        $general = array_values(array_filter($images, static fn (ProductImage $image): bool => $image->variant_id === null));
        $image   = $own[0] ?? $general[0] ?? $images[0] ?? null;

        if (! $image instanceof ProductImage) {
            return null;
        }

        $renditions = new ImageRenditions();
        $widths     = $renditions->widths($image->width);

        return $widths === [] ? null : $renditions->url($image->path, $widths[0], ImageRenditions::JPEG);
    }

    /**
     * The shop's name (Settings › Shop) for the header and subject.
     */
    private function brand(): string
    {
        return (string) setting('Shop.name');
    }

    /**
     * The seller's details from the Seller settings; empty ones are left
     * out.
     *
     * @return array<string, string>
     */
    private function seller(): array
    {
        $settings = new SellerSettings();
        $seller   = [];

        foreach (self::SELLER_FIELDS as $field) {
            $value = trim((string) $settings->get($field));

            if ($value !== '') {
                $seller[$field] = $value;
            }
        }

        return $seller;
    }
}
