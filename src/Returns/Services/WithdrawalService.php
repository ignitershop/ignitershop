<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Services;

use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Payments\Services\PaymentService;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;
use IgniterShop\Returns\Entities\Withdrawal;
use IgniterShop\Returns\Enums\WithdrawalStatus;
use IgniterShop\Returns\Exceptions\ReturnsException;
use IgniterShop\Returns\Libraries\IbanCipher;
use IgniterShop\Returns\Libraries\ReturnsMailer;
use IgniterShop\Returns\Libraries\WithdrawalWindow;
use IgniterShop\Returns\Models\WithdrawalModel;
use IgniterShop\Settings\Validation\SettingsRules;
use Michalsn\CodeIgniterUuid\Uuid;

/**
 * Submits withdrawals and changes their status.
 *
 * submit() checks the period and the items (made-to-measure lines and
 * pieces already withdrawn are refused), stores the record with the IBAN
 * encrypted, and queues the confirmation to the customer and the
 * notification to the seller. changeStatus() follows WithdrawalStatus,
 * fires `withdrawal.statusChanged` (Withdrawal, from, to) and e-mails the
 * customer.
 *
 * @internal
 */
final readonly class WithdrawalService
{
    private ReturnsConfig $config;
    private WithdrawalWindow $window;
    private WithdrawalModel $withdrawals;
    private ReturnsMailer $mailer;

    public function __construct(?ReturnsConfig $config = null, ?WithdrawalWindow $window = null, ?ReturnsMailer $mailer = null)
    {
        $this->config      = $config ?? config(ReturnsConfig::class);
        $this->window      = $window ?? new WithdrawalWindow($this->config);
        $this->mailer      = $mailer ?? new ReturnsMailer();
        $this->withdrawals = model(WithdrawalModel::class, false);
    }

    /**
     * Whether the refund goes to a bank account the customer has to give:
     * the order is paid, and not by card or through a gateway that refunds.
     */
    public function needsIban(Order $order): bool
    {
        return $order->isPaid() && $this->asksIban($order);
    }

    /**
     * Whether the form offers the IBAN field at all: not for card methods
     * and not for online gateways that refund to the payer themselves.
     */
    public function asksIban(Order $order): bool
    {
        if (in_array($order->payment_method_code, $this->config->cardPaymentMethods, true)) {
            return false;
        }

        $online = (new PaymentService())->online($order->payment_method_code);

        return $online === null || ! $online['driver']->supportsRefund();
    }

    /**
     * @param array<int|string, int|string> $quantities order item id => pieces to withdraw (0 or missing: none)
     *
     * @throws ReturnsException
     */
    public function submit(Order $order, array $quantities, ?string $reason, ?string $iban, bool $confirmed, ?string $ipAddress, string $locale): Withdrawal
    {
        if (! $this->window->isOpen($order)) {
            throw ReturnsException::forKey('withdrawal', 'withdrawalClosed');
        }

        if (! $confirmed) {
            throw ReturnsException::forKey('confirm', 'confirm');
        }

        $items = $this->items($order, $quantities);
        $iban  = trim((string) $iban);

        if ($iban !== '' && (! $this->asksIban($order) || ! SettingsRules::isValidIban($iban))) {
            throw ReturnsException::forKey('iban', 'iban');
        }

        if ($iban === '' && $this->needsIban($order)) {
            throw ReturnsException::forKey('iban', 'ibanRequired');
        }

        $reason = trim((string) $reason);
        $now    = Time::now();

        $id = $this->withdrawals->insert([
            'public_id'      => (new Uuid())->ulid()->toBase32(),
            'order_id'       => $order->id,
            'status'         => WithdrawalStatus::Received->value,
            'items'          => json_encode($items, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'reason'         => $reason === '' ? null : mb_substr($reason, 0, 2000),
            'iban_encrypted' => $iban === '' ? null : (new IbanCipher())->encrypt($iban),
            'name'           => mb_substr(trim((string) ($order->billing_address['name'] ?? '')), 0, 255),
            'email'          => $order->email,
            'locale'         => in_array($locale, config('App')->supportedLocales, true) ? $locale : $order->locale,
            'ip_address'     => $ipAddress,
            'submitted_at'   => $now->toDateTimeString(),
        ]);

        if ($id === false) {
            throw ReturnsException::withErrors($this->withdrawals->errors());
        }

        $withdrawal = $this->withdrawals->find($id);
        assert($withdrawal instanceof Withdrawal);

        $this->mailer->queue(ReturnsMailer::WITHDRAWAL, $withdrawal->id, ReturnsMailer::RECEIVED);
        $this->mailer->queue(ReturnsMailer::WITHDRAWAL, $withdrawal->id, ReturnsMailer::SELLER);

        Events::trigger('withdrawal.submitted', $withdrawal);

        return $withdrawal;
    }

    /**
     * @throws ReturnsException when the transition is not allowed
     */
    public function changeStatus(Withdrawal $withdrawal, WithdrawalStatus $to, ?string $resolution = null): Withdrawal
    {
        $from = $withdrawal->status();

        if (! $from->canChangeTo($to)) {
            throw ReturnsException::withErrors(['status' => lang('Returns.errors.transition', [$from->label(), $to->label()])]);
        }

        $resolution = trim((string) $resolution);

        if ($to === WithdrawalStatus::Rejected && $resolution === '') {
            throw ReturnsException::forKey('resolution', 'resolutionRequired');
        }

        $row = [
            'status'            => $to->value,
            'status_changed_at' => Time::now()->toDateTimeString(),
        ];

        if ($resolution !== '') {
            $row['resolution'] = mb_substr($resolution, 0, 2000);
        }

        // Only moves from the status read above: a concurrent change wins.
        $this->withdrawals->where('status', $from->value)->update($withdrawal->id, $row);

        if (db_connect()->affectedRows() !== 1) {
            throw ReturnsException::withErrors(['status' => lang('Returns.errors.transition', [$from->label(), $to->label()])]);
        }

        $withdrawal = $this->withdrawals->find($withdrawal->id);
        assert($withdrawal instanceof Withdrawal);

        Events::trigger('withdrawal.statusChanged', $withdrawal, $from, $to);
        $this->mailer->queue(ReturnsMailer::WITHDRAWAL, $withdrawal->id, ReturnsMailer::STATUS);

        return $withdrawal;
    }

    /**
     * The chosen lines as stored on the withdrawal.
     *
     * @param array<int|string, int|string> $quantities
     *
     * @return list<array{order_item_id: int, sku: string, name: string, variant_label: string|null, quantity: int, unit_price_gross: int, discount_gross: int}>
     *
     * @throws ReturnsException
     */
    private function items(Order $order, array $quantities): array
    {
        $eligible = [];

        foreach ($this->window->eligibleItems($order) as $line) {
            $eligible[$line['item']->id] = $line;
        }

        $items = [];

        foreach ($quantities as $itemId => $quantity) {
            if (! is_numeric($quantity) || (int) $quantity < 1) {
                continue;
            }

            $line = $eligible[(int) $itemId] ?? null;

            if ($line === null) {
                throw ReturnsException::forKey('items', 'itemNotEligible');
            }

            if ((int) $quantity > $line['quantity']) {
                throw ReturnsException::forKey('items', 'quantity');
            }

            $item    = $line['item'];
            $items[] = [
                'order_item_id'    => $item->id,
                'sku'              => $item->sku,
                'name'             => $item->name,
                'variant_label'    => $item->variant_label,
                'quantity'         => (int) $quantity,
                'unit_price_gross' => $item->unit_price_gross,
                // The returned pieces' share of what order discounts took off the line.
                'discount_gross' => $item->quantity > 0 ? intdiv(2 * $item->discount_gross * (int) $quantity + $item->quantity, 2 * $item->quantity) : 0,
            ];
        }

        if ($items === []) {
            throw ReturnsException::forKey('items', 'noItems');
        }

        return $items;
    }
}
