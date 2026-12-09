<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use IgniterShop\Cart\Config\CartReminders;
use IgniterShop\Cart\Data\ReminderCandidate;
use IgniterShop\Cart\Entities\Cart;
use IgniterShop\Cart\Libraries\CartReminderMailer;
use IgniterShop\Cart\Models\CartModel;

/**
 * Picks abandoned carts for a reminder e-mail and queues it
 * (docs/cart-reminders.md). A cart gets one when all of these hold:
 *
 * - it has no order and at least one line that can still be bought;
 * - it has an address: the e-mail typed at checkout, or its user's;
 * - its last change is older than $delayHours and newer than $maxAgeHours;
 * - it had no reminder yet, or exactly one more than
 *   $secondReminderAfterHours ago (when a second one is configured);
 * - the address did not unsubscribe (cart_reminder_optouts);
 * - no order was placed with the address since the cart was created;
 * - with $requireMarketingConsent: the cart or its customer has marketing
 *   consent, and an erased (anonymised) customer has none.
 *
 * Sending a reminder never counts as a change of the cart.
 *
 * @internal
 */
final readonly class CartReminderService
{
    private CartReminders $config;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    private ReminderOptouts $optouts;
    private CartCalculator $calculator;

    public function __construct(
        ?CartReminders $config = null,
        ?ReminderOptouts $optouts = null,
        ?CartCalculator $calculator = null,
    ) {
        $this->config     = $config ?? CartReminders::current();
        $this->db         = db_connect();
        $this->optouts    = $optouts ?? new ReminderOptouts($this->db);
        $this->calculator = $calculator ?? new CartCalculator();
    }

    public function isEnabled(): bool
    {
        return $this->config->enabled;
    }

    /**
     * Carts due for a reminder right now, oldest change first, at most
     * $batchSize of them.
     *
     * @return list<ReminderCandidate>
     */
    public function candidates(): array
    {
        $candidates = [];

        foreach ($this->dueCartIds() as $cartId) {
            $candidate = $this->candidate($cartId);

            if ($candidate instanceof ReminderCandidate) {
                $candidates[] = $candidate;
            }
        }

        return $candidates;
    }

    /**
     * The cart as a candidate when it is (still) due for a reminder; null
     * when any rule no longer holds. Used again by the mailer right before
     * sending, so a cart ordered or unsubscribed in the meantime gets none.
     */
    public function candidate(int $cartId, ?int $number = null): ?ReminderCandidate
    {
        $cart = model(CartModel::class, false)->find($cartId);

        if (! $cart instanceof Cart || $cart->isOrdered()) {
            return null;
        }

        $email = $this->recipient($cart);

        if ($email === null || $this->optouts->isOptedOut($email) || $this->orderedSince($email, $cart)) {
            return null;
        }

        if ($this->config->requireMarketingConsent && ! $this->hasConsent($cart)) {
            return null;
        }

        $totals = $this->calculator->calculate($cart, $this->locale($cart));

        if ($totals->lines === []) {
            return null;
        }

        return new ReminderCandidate($cart, $email, $number ?? ((int) $cart->reminder_count + 1), $totals);
    }

    /**
     * Marks each due cart as reminded and queues its e-mail. Returns the
     * carts handled; with $dryRun nothing is marked or queued.
     *
     * @return list<ReminderCandidate>
     */
    public function run(bool $dryRun = false): array
    {
        $candidates = $this->candidates();

        if ($dryRun) {
            return $candidates;
        }

        $mailer = new CartReminderMailer();
        $queued = [];

        foreach ($candidates as $candidate) {
            if (! $this->claim($candidate->cart)) {
                continue;
            }

            if (! $mailer->queue((int) $candidate->cart->id, $candidate->number)) {
                $this->release($candidate->cart);

                continue;
            }

            $queued[] = $candidate;
        }

        return $queued;
    }

    /**
     * The address a reminder for the cart goes to: the one typed at
     * checkout, else its user's.
     */
    public function recipient(Cart $cart): ?string
    {
        $email = $cart->email;

        if (($email === null || $email === '') && $cart->user_id !== null) {
            $user  = model(UserModel::class, false)->findById($cart->user_id);
            $email = $user instanceof User ? $user->email : null;
        }

        return is_string($email) && $email !== '' ? $email : null;
    }

    /**
     * The language of the cart's e-mail.
     */
    public function locale(Cart $cart): string
    {
        $locale = $cart->locale;

        return is_string($locale) && in_array($locale, config('App')->supportedLocales, true) ? $locale : config('App')->defaultLocale;
    }

    /**
     * Carts reminded in the last $days days, and how many of them were
     * ordered after all.
     *
     * @return array{sent: int, recovered: int}
     */
    public function stats(?int $days = null): array
    {
        $since = Time::now()->subDays($days ?? $this->config->statsDays)->toDateTimeString();
        $row   = $this->db->table('carts')
            ->select('COUNT(*) AS sent, COALESCE(SUM(CASE WHEN order_id IS NOT NULL THEN 1 ELSE 0 END), 0) AS recovered', false)
            ->where('reminder_sent_at >=', $since)
            ->get()
            ->getRowArray();

        return [
            'sent'      => (int) ($row['sent'] ?? 0),
            'recovered' => (int) ($row['recovered'] ?? 0),
        ];
    }

    /**
     * Ids of the open carts the SQL rules let through; the rest is checked
     * per cart in candidate().
     *
     * @return list<int>
     */
    private function dueCartIds(): array
    {
        $now     = Time::now();
        $items   = $this->db->escapeIdentifiers($this->db->prefixTable('cart_items'));
        $builder = $this->db->table('carts c')
            ->select('c.id')
            ->where('c.order_id')
            ->where('c.updated_at <=', $now->subHours(max(0, $this->config->delayHours))->toDateTimeString())
            ->where('c.updated_at >=', $now->subHours(max(1, $this->config->maxAgeHours))->toDateTimeString())
            ->groupStart()
            ->where('c.email IS NOT NULL', null, false)
            ->orWhere('c.user_id IS NOT NULL', null, false)
            ->groupEnd()
            ->where('EXISTS (SELECT 1 FROM ' . $items . ' ci WHERE ci.cart_id = c.id)', null, false)
            ->groupStart()
            ->where('c.reminder_count', 0);

        if ($this->config->secondReminderAfterHours > 0) {
            $builder->orGroupStart()
                ->where('c.reminder_count', 1)
                ->where('c.reminder_sent_at <=', $now->subHours($this->config->secondReminderAfterHours)->toDateTimeString())
                ->groupEnd();
        }

        $builder->groupEnd();

        if ($this->config->requireMarketingConsent) {
            $customers = $this->db->escapeIdentifiers($this->db->prefixTable('customers'));

            // The cart's own consent counts unless its customer was erased
            $builder->groupStart()
                ->groupStart()
                ->where('c.marketing_consent_at IS NOT NULL', null, false)
                ->where('NOT EXISTS (SELECT 1 FROM ' . $customers . ' ca WHERE ca.id = c.customer_id AND ca.anonymised_at IS NOT NULL)', null, false)
                ->groupEnd()
                ->orWhere('EXISTS (SELECT 1 FROM ' . $customers . ' cu WHERE cu.marketing_consent_at IS NOT NULL AND cu.anonymised_at IS NULL'
                    . ' AND (cu.id = c.customer_id OR cu.user_id = c.user_id))', null, false)
                ->groupEnd();
        }

        $rows = $builder->orderBy('c.updated_at', 'ASC')
            ->orderBy('c.id', 'ASC')
            ->limit(max(1, $this->config->batchSize))
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }

    private function hasConsent(Cart $cart): bool
    {
        if ($cart->hasMarketingConsent()) {
            // Unless its customer was erased
            return $cart->customer_id === null
                || $this->db->table('customers')->where('id', $cart->customer_id)->where('anonymised_at IS NOT NULL', null, false)->countAllResults() === 0;
        }

        if ($cart->customer_id === null && $cart->user_id === null) {
            return false;
        }

        $builder = $this->db->table('customers')
            ->where('marketing_consent_at IS NOT NULL', null, false)
            ->where('anonymised_at')
            ->groupStart();

        if ($cart->customer_id !== null) {
            $builder->orWhere('id', $cart->customer_id);
        }

        if ($cart->user_id !== null) {
            $builder->orWhere('user_id', $cart->user_id);
        }

        return $builder->groupEnd()->countAllResults() > 0;
    }

    /**
     * Whether an order was placed with the address after the cart was
     * created, e.g. from another device: the purchase is done.
     */
    private function orderedSince(string $email, Cart $cart): bool
    {
        $created = $cart->created_at;

        return $this->db->table('orders')
            ->where('email', $email)
            ->where('created_at >=', $created instanceof Time ? $created->toDateTimeString() : Time::now()->subHours($this->config->maxAgeHours)->toDateTimeString())
            ->countAllResults() > 0;
    }

    /**
     * Records the reminder on the cart unless another run already did (the
     * count must still be the one read). updated_at stays as it is.
     */
    private function claim(Cart $cart): bool
    {
        $this->db->table('carts')
            ->where('id', $cart->id)
            ->where('order_id')
            ->where('reminder_count', (int) $cart->reminder_count)
            ->update([
                'reminder_sent_at' => Time::now()->toDateTimeString(),
                'reminder_count'   => (int) $cart->reminder_count + 1,
            ]);

        return $this->db->affectedRows() === 1;
    }

    /**
     * Undoes claim() when the e-mail could not be queued, so the next run
     * tries again.
     */
    private function release(Cart $cart): void
    {
        $this->db->table('carts')
            ->where('id', $cart->id)
            ->update([
                'reminder_sent_at' => $cart->reminder_sent_at instanceof Time ? $cart->reminder_sent_at->toDateTimeString() : null,
                'reminder_count'   => (int) $cart->reminder_count,
            ]);
    }
}
