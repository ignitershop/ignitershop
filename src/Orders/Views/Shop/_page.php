<?php

use IgniterShop\Core\Libraries\CountryNames;

/**
 * The content of the order page, the same on the shop layout (guests) and in
 * the customer account (the owner, `$owner`), where the blocks are cards.
 *
 * @var \IgniterShop\Orders\Entities\Order                                                          $order
 * @var list<\IgniterShop\Orders\Entities\OrderItem>                                                $items
 * @var array<int, string>                                                                          $itemImages image URL by order item id
 * @var array{message: string, rows: list<array{key: string, label: string, value: string, copy: string|null}>, qr: \IgniterShop\Payments\Data\PaymentQr|null}|null $instructions
 * @var list<array{key: string, label: string, state: 'current'|'done'|'todo'}>                  $steps
 * @var array{awaitingPayment: bool, days: int|null, date: \CodeIgniter\I18n\Time|null, note: string}|null $nextSteps
 * @var bool                                                                                    $justPlaced
 * @var bool                                                                                    $owner         the signed-in owner, on the account layout
 * @var string|null                                                                             $paymentResult paid, pending or cancelled after returning from the gateway
 * @var string|null                                                                             $payUrl        signed action of the "Pay online" form, null when it cannot be paid online
 */
$addresses = array_filter([
    lang('Orders.fields.billing_address')  => $order->billing_address,
    lang('Orders.fields.shipping_address') => $order->shipping_address,
]);
$pickupPoint = $order->pickupPoint();
$card        = $owner ? 'panel px-5 py-4' : '';
?>
<?php // Cart, Checkout, Confirmation right after ordering and after coming back from the gateway; "Payment" is the current step while an online payment is still to be made. ?>
<?php if ($justPlaced || $paymentResult !== null) : ?>
    <div class="mb-8"><?= view('IgniterShop\Cart\Views\Shop\_steps', ['step' => $payUrl !== null ? 3 : 'done', 'payment' => $payUrl !== null], ['saveData' => false]); ?></div>
<?php endif; ?>

<?php if ($justPlaced) : ?>
    <div role="status" class="mb-8 rounded-md bg-green-50 px-4 py-3 text-green-900">
        <p class="font-semibold"><?= esc(lang('Orders.shop.thanks')); ?></p>
        <p class="mt-1 text-sm"><?= esc(lang('Orders.shop.thanksBody', [$order->email])); ?></p>
    </div>
<?php endif; ?>

<?php if ($paymentResult !== null) : ?>
    <div role="status" data-payment-result="<?= esc($paymentResult, 'attr'); ?>" class="mb-8 rounded-md px-4 py-3 <?= $paymentResult === 'paid' ? 'bg-green-50 text-green-900' : 'bg-amber-50 text-amber-900'; ?>">
        <p class="font-semibold"><?= esc(lang('Orders.online.result.' . $paymentResult)); ?></p>
    </div>
<?php endif; ?>

<?php if ($owner) : ?>
    <p class="mb-4 text-sm"><a href="<?= esc(url_to('account-orders'), 'attr'); ?>" class="underline underline-offset-4" data-back-to-orders><span aria-hidden="true">←</span> <?= esc(lang('Orders.shop.allOrders')); ?></a></p>
<?php endif; ?>

<div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
    <h1 class="text-3xl sm:text-4xl"><?= esc(lang('Orders.shop.title', [$order->number])); ?></h1>
    <p class="text-ink-muted" data-order-headline>
        <?= esc($order->placed_at->toLocalizedString(lang('App.formats.date'))); ?> ·
        <span class="font-bold text-ink"><?= esc(format_money($order->total_gross)); ?></span>
    </p>
</div>

<?php if ($steps !== []) : ?>
    <?= $this->include('IgniterShop\Orders\Views\Shop\_progress'); ?>
<?php endif; ?>

<?php if ($nextSteps !== null) : ?>
    <?= $this->include('IgniterShop\Orders\Views\Shop\_next_steps'); ?>
<?php endif; ?>

<dl class="mt-6 grid gap-2 text-sm sm:grid-cols-2 <?= $card; ?>" data-order-facts>
    <div><dt class="text-stone-600"><?= esc(lang('Orders.fields.placed_at')); ?></dt><dd><?= esc($order->placed_at->toLocalizedString(lang('App.formats.dateTime'))); ?></dd></div>
    <?php if ($steps === [] || $order->status() === \IgniterShop\Orders\Enums\Status::Completed) : ?>
        <div><dt class="text-stone-600"><?= esc(lang('Orders.fields.status')); ?></dt><dd data-order-status><?= esc($order->status()->label()); ?></dd></div>
    <?php endif; ?>
    <div><dt class="text-stone-600"><?= esc(lang('Orders.fields.payment_method')); ?></dt><dd><?= esc($order->payment_method_name); ?></dd></div>
    <div><dt class="text-stone-600"><?= esc(lang('Orders.fields.payment_status')); ?></dt><dd><?= esc($order->paymentStatus()->label()); ?></dd></div>
    <?php if ($order->tracking_number !== null) : ?>
        <div data-tracking>
            <dt class="text-stone-600"><?= esc(lang('Orders.fields.tracking_number')); ?></dt>
            <dd>
                <?php if ($order->tracking_url !== null) : ?>
                    <a href="<?= esc($order->tracking_url, 'attr'); ?>" class="font-mono underline underline-offset-4" rel="noopener noreferrer" target="_blank"><?= esc($order->tracking_number); ?></a>
                <?php else : ?>
                    <span class="font-mono"><?= esc($order->tracking_number); ?></span>
                <?php endif; ?>
            </dd>
        </div>
    <?php endif; ?>
</dl>

<?php if ($instructions !== null) : ?>
    <?= $this->include('IgniterShop\Orders\Views\Shop\_payment_instructions'); ?>
<?php endif; ?>

<?php if ($payUrl !== null) : ?>
    <form method="post" action="<?= esc($payUrl, 'attr'); ?>" class="mt-6" data-pay-online>
        <?= csrf_field(); ?>
        <button type="submit" class="btn btn-primary"><?= esc(lang('Orders.online.payNow', [format_money($order->total_gross)])); ?></button>
    </form>
<?php endif; ?>

<section class="mt-8 <?= $card; ?>" data-order-items>
    <h2 class="font-semibold"><?= esc(lang('Orders.fields.items')); ?></h2>
    <?= $this->include('IgniterShop\Orders\Views\Shop\_summary'); ?>
</section>

<?php if ($addresses !== [] || $pickupPoint !== null) : ?>
<section class="mt-8 grid gap-6 text-sm sm:grid-cols-2 <?= $card; ?>">
    <?php foreach ($addresses as $title => $address) : ?>
        <div>
            <h2 class="font-semibold"><?= esc($title); ?></h2>
            <address class="mt-2 not-italic">
                <?php foreach (['name', 'company', 'street'] as $field) : ?>
                    <?php if (($address[$field] ?? '') !== '') : ?><?= esc($address[$field]); ?><br><?php endif; ?>
                <?php endforeach; ?>
                <?= esc(($address['zip'] ?? '') . ' ' . ($address['city'] ?? '')); ?><br>
                <?= esc(CountryNames::name((string) ($address['country_code'] ?? ''), service('request')->getLocale())); ?>
            </address>
        </div>
    <?php endforeach; ?>
    <?php if ($pickupPoint !== null) : ?>
        <div data-pickup-point>
            <h2 class="font-semibold"><?= esc(lang('Orders.fields.pickup_point')); ?></h2>
            <address class="mt-2 not-italic">
                <?= esc($pickupPoint->name); ?><br>
                <?php if ($pickupPoint->street !== '') : ?><?= esc($pickupPoint->street); ?><br><?php endif; ?>
                <?= esc($pickupPoint->zip . ' ' . $pickupPoint->city); ?><br>
                <?= esc(CountryNames::name($pickupPoint->countryCode, service('request')->getLocale())); ?>
            </address>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($order->note !== null) : ?>
    <section class="mt-8 text-sm <?= $card; ?>">
        <h2 class="font-semibold"><?= esc(lang('Orders.fields.note')); ?></h2>
        <p class="mt-2 whitespace-pre-line"><?= esc($order->note); ?></p>
    </section>
<?php endif; ?>

<?= slot('orders.shop.show', ['order' => $order]); ?>
