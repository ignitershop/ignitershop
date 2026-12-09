<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use IgniterShop\Cart\Entities\Cart;
use IgniterShop\Cart\Exceptions\CartException;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Catalog\Libraries\Money;
use IgniterShop\Core\Services\RunsInTransaction;
use IgniterShop\Inquiries\Config\Inquiries as InquiriesConfig;
use IgniterShop\Inquiries\Entities\Inquiry;
use IgniterShop\Inquiries\Enums\InquiryStatus;
use IgniterShop\Inquiries\Exceptions\InquiryException;
use IgniterShop\Inquiries\Libraries\InquiryMailer;
use IgniterShop\Inquiries\Libraries\InquiryPhotos;
use IgniterShop\Inquiries\Models\InquiryModel;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Tax\Entities\TaxClass;
use IgniterShop\Tax\Models\TaxClassModel;

/**
 * The life of a request of any type after it was sent (InquiryRequests):
 *
 * - quote(): the seller's quote (gross unit price, VAT class, production
 *   time, validity, message), sent or revised; the customer gets the
 *   signed link
 * - accept(): the customer puts the quote into the cart, once, before it
 *   expires; the cart line stores no price (InquiryCartLines prices it)
 * - decline(), expire(), markOrdered()
 *
 * Status changes fire `inquiry.statusChanged` (Inquiry, from, to) and a
 * quote `inquiry.quoted` (Inquiry, changes); the Audit domain logs both.
 * Every status update is conditional on the status read, so two staff
 * members (or a staff member and the customer) cannot both win.
 *
 * @internal
 */
final readonly class InquiryService
{
    use RunsInTransaction;

    private InquiriesConfig $config;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    private InquiryModel $inquiries;
    private InquiryPhotos $photos;
    private InquiryMailer $mailer;

    public function __construct(?InquiriesConfig $config = null, ?InquiryPhotos $photos = null, ?InquiryMailer $mailer = null)
    {
        $this->config    = $config ?? InquiriesConfig::current();
        $this->db        = db_connect();
        $this->inquiries = model(InquiryModel::class, false);
        $this->photos    = $photos ?? new InquiryPhotos($this->config);
        $this->mailer    = $mailer ?? new InquiryMailer();
    }

    /**
     * Validation rules of the quote form.
     *
     * @return array<string, array{label: string, rules: string}>
     */
    public function quoteRules(): array
    {
        return [
            'price'           => ['label' => 'Inquiries.fields.price', 'rules' => 'required|max_length[20]'],
            'tax_class_id'    => ['label' => 'Inquiries.fields.taxClass', 'rules' => 'required|is_natural_no_zero|is_not_unique[tax_classes.id]'],
            'production_days' => ['label' => 'Inquiries.fields.productionDays', 'rules' => 'required|is_natural_no_zero|less_than_equal_to[' . $this->config->maxProductionDays . ']'],
            'valid_until'     => ['label' => 'Inquiries.fields.validUntil', 'rules' => 'required|valid_date[Y-m-d]'],
            'quote_message'   => ['label' => 'Inquiries.fields.quoteMessage', 'rules' => 'permit_empty|max_length[5000]'],
        ];
    }

    /**
     * Sends a quote, or revises the one sent (a new revision; the customer
     * can only accept the revision they saw).
     *
     * @param array<string, mixed> $input price (euros, "1 249,90"), tax_class_id, production_days, valid_until (Y-m-d), quote_message
     *
     * @throws InquiryException
     */
    public function quote(Inquiry $inquiry, array $input, ?int $userId): Inquiry
    {
        $from = $inquiry->status();

        if (! $from->canQuote() || $inquiry->isOrdered()) {
            throw InquiryException::forKey('status', 'cannotQuote', [$from->label()]);
        }

        $clean      = self::clean($input, array_keys($this->quoteRules()));
        $validation = service('validation', null, false);

        if (! $validation->setRules($this->quoteRules())->run($clean)) {
            throw InquiryException::withErrors($validation->getErrors());
        }

        if (! Money::isValidEuros($clean['price']) || Money::toCents($clean['price']) < 1) {
            throw InquiryException::forKey('price', 'price');
        }

        $validUntil = Time::createFromFormat('Y-m-d', $clean['valid_until']);
        $today      = Time::today();

        if ($validUntil->format('Y-m-d') !== $clean['valid_until']
            || $clean['valid_until'] < $today->toDateString()
            || $clean['valid_until'] > $today->addDays($this->config->maxValidityDays)->toDateString()) {
            throw InquiryException::forKey('valid_until', 'validUntil', [$this->config->maxValidityDays]);
        }

        $taxClass = model(TaxClassModel::class, false)->find((int) $clean['tax_class_id']);

        if (! $taxClass instanceof TaxClass) {
            throw InquiryException::forKey('tax_class_id', 'taxClass');
        }

        $now = Time::now()->toDateTimeString();
        $row = [
            'status'          => InquiryStatus::Quoted->value,
            'price_gross'     => Money::toCents($clean['price']),
            'tax_class_id'    => (int) $taxClass->id,
            'production_days' => (int) $clean['production_days'],
            'valid_until'     => $clean['valid_until'],
            'quote_message'   => $clean['quote_message'] === '' ? null : $clean['quote_message'],
            'quote_revision'  => $inquiry->quote_revision + 1,
            'quoted_at'       => $now,
            'quoted_by'       => $userId,
        ];

        if ($from !== InquiryStatus::Quoted) {
            $row['status_changed_at'] = $now;
        }

        $this->update($inquiry, $from, $row);

        $before  = $inquiry;
        $inquiry = $this->reload($inquiry->id);

        Events::trigger('inquiry.quoted', $inquiry, [
            'price_gross'     => $before->price_gross,
            'tax_class_id'    => $before->tax_class_id,
            'production_days' => $before->production_days,
            'valid_until'     => $before->valid_until,
        ]);

        if ($from !== InquiryStatus::Quoted) {
            Events::trigger('inquiry.statusChanged', $inquiry, $from, InquiryStatus::Quoted);
        }

        $this->mailer->queue($inquiry->id, InquiryMailer::QUOTE);

        return $inquiry;
    }

    /**
     * The seller will not make it. The customer is told, with the message.
     *
     * @throws InquiryException
     */
    public function decline(Inquiry $inquiry, ?string $message): Inquiry
    {
        $from = $inquiry->status();

        if (! $from->canDecline() || $inquiry->isOrdered() || $this->hasOrderLine($inquiry->id)) {
            throw InquiryException::forKey('status', 'cannotDecline', [$from->label()]);
        }

        $message = trim((string) $message);

        if (mb_strlen($message) > 5000) {
            throw InquiryException::forKey('decline_message', 'declineMessage');
        }

        $this->update($inquiry, $from, [
            'status'            => InquiryStatus::Declined->value,
            'decline_message'   => $message === '' ? null : $message,
            'status_changed_at' => Time::now()->toDateTimeString(),
        ]);

        $inquiry = $this->reload($inquiry->id);

        Events::trigger('inquiry.statusChanged', $inquiry, $from, InquiryStatus::Declined);
        $this->mailer->queue($inquiry->id, InquiryMailer::DECLINED);

        return $inquiry;
    }

    /**
     * The customer's "Order": accepts the quote (once, only the revision
     * they saw, only while it is valid) and puts it into the cart. An
     * accepted quote that was not ordered yet can be put into a cart again,
     * which moves the line there; it is never accepted twice.
     *
     * @throws InquiryException
     */
    public function accept(Inquiry $inquiry, int $revision, Cart $cart, ?Time $now = null): Inquiry
    {
        $now ??= Time::now();

        if ($revision !== $inquiry->quote_revision) {
            throw InquiryException::forKey('quote', 'revisionChanged');
        }

        if ($this->hasOrderLine($inquiry->id) || $inquiry->isOrdered()) {
            throw InquiryException::forKey('quote', 'alreadyOrdered');
        }

        $again = $inquiry->canBeAddedAgain($now);

        if (! $again && ! $inquiry->canBeAccepted($now)) {
            throw InquiryException::forKey('quote', $inquiry->hasQuote() && ! $inquiry->isValidOn($now) ? 'expired' : 'cannotAccept');
        }

        try {
            $this->transaction($this->db, function () use ($inquiry, $revision, $cart, $again, $now): void {
                if (! $again) {
                    $this->inquiries
                        ->where('quote_revision', $revision)
                        ->where('order_id')
                        ->where('status', InquiryStatus::Quoted->value)
                        ->update($inquiry->id, [
                            'status'            => InquiryStatus::Accepted->value,
                            'accepted_at'       => $now->toDateTimeString(),
                            'status_changed_at' => $now->toDateTimeString(),
                        ]);

                    if ($this->db->affectedRows() !== 1) {
                        throw InquiryException::forKey('quote', 'cannotAccept');
                    }
                }

                (new CartService())->addInquiryItem($cart, $inquiry->id, $inquiry->quantity);
            });
        } catch (CartException $e) {
            throw InquiryException::withErrors($e->getErrors());
        }

        $accepted = $this->reload($inquiry->id);

        if (! $again) {
            Events::trigger('inquiry.statusChanged', $accepted, InquiryStatus::Quoted, InquiryStatus::Accepted);
            $this->mailer->queue($accepted->id, InquiryMailer::ACCEPTED);
        }

        return $accepted;
    }

    /**
     * Quotes (sent or accepted, not ordered) whose last valid day is over
     * become expired. Run daily by `inquiries:expire`.
     *
     * @return int how many expired
     */
    public function expire(?Time $now = null): int
    {
        $today   = ($now ?? Time::now())->toDateString();
        $expired = 0;

        foreach ($this->inquiries->expiring($today) as $inquiry) {
            if ($this->hasOrderLine($inquiry->id)) {
                continue;
            }

            $from = $inquiry->status();

            $this->inquiries
                ->where('status', $from->value)
                ->where('order_id')
                ->update($inquiry->id, [
                    'status'            => InquiryStatus::Expired->value,
                    'status_changed_at' => Time::now()->toDateTimeString(),
                ]);

            if ($this->db->affectedRows() === 1) {
                $expired++;
                Events::trigger('inquiry.statusChanged', $this->reload($inquiry->id), $from, InquiryStatus::Expired);
            }
        }

        return $expired;
    }

    /**
     * Deletes the photos of requests that were never ordered, once they
     * were declined or expired Inquiries::$closedPhotoDays ago, or were
     * received Inquiries::$photoRetentionDays ago. The request stays,
     * without photos. Run daily by `inquiries:prune`.
     *
     * @return int how many requests lost their photos
     */
    public function prunePhotos(?Time $now = null): int
    {
        $now ??= Time::now();
        $closedBefore   = $this->config->closedPhotoDays === null ? null : $now->subDays($this->config->closedPhotoDays)->toDateTimeString();
        $receivedBefore = $this->config->photoRetentionDays === null ? null : $now->subDays($this->config->photoRetentionDays)->toDateTimeString();
        $pruned         = 0;

        foreach ($this->inquiries->withPhotosToPrune($closedBefore, $receivedBefore) as $inquiry) {
            if ($this->hasOrderLine($inquiry->id)) {
                continue;
            }

            $this->inquiries
                ->where('order_id')
                ->where('photos IS NOT NULL')
                ->update($inquiry->id, ['photos' => null]);

            if ($this->db->affectedRows() === 1) {
                $this->photos->deleteAll($inquiry->photoPaths());
                $pruned++;
            }
        }

        return $pruned;
    }

    /**
     * Links the quotes ordered in an order to it (on `order.placed`).
     */
    public function markOrdered(Order $order): void
    {
        $rows = $this->db->table('order_items')
            ->select('inquiry_id')
            ->where('order_id', $order->id)
            ->where('inquiry_id IS NOT NULL')
            ->get()
            ->getResultArray();

        foreach ($rows as $row) {
            $this->inquiries
                ->where('order_id')
                ->update((int) $row['inquiry_id'], [
                    'order_id'   => $order->id,
                    'ordered_at' => Time::now()->toDateTimeString(),
                ]);
        }
    }

    /**
     * The stored photo of an inquiry by its position (0-based), or null.
     */
    public function photoFile(Inquiry $inquiry, int $index): ?string
    {
        $paths = $inquiry->photoPaths();

        return isset($paths[$index]) ? $this->photos->file($paths[$index]) : null;
    }

    private function hasOrderLine(int $inquiryId): bool
    {
        return $this->db->table('order_items')->where('inquiry_id', $inquiryId)->countAllResults() > 0;
    }

    /**
     * Updates the row only while it still has the status read.
     *
     * @param array<string, mixed> $row
     *
     * @throws InquiryException when someone else changed it first
     */
    private function update(Inquiry $inquiry, InquiryStatus $from, array $row): void
    {
        $this->inquiries->where('status', $from->value)->where('order_id')->update($inquiry->id, $row);

        if ($this->db->affectedRows() !== 1) {
            throw InquiryException::forKey('status', 'changedMeanwhile');
        }
    }

    private function reload(int $id): Inquiry
    {
        $inquiry = $this->inquiries->find($id);
        assert($inquiry instanceof Inquiry);

        return $inquiry;
    }

    /**
     * Trimmed strings for the given fields; anything else is dropped.
     *
     * @param array<string, mixed> $input
     * @param list<string>         $fields
     *
     * @return array<string, string>
     */
    private static function clean(array $input, array $fields): array
    {
        $clean = [];

        foreach ($fields as $field) {
            $value         = $input[$field] ?? '';
            $clean[$field] = is_scalar($value) ? trim((string) $value) : '';
        }

        return $clean;
    }
}
