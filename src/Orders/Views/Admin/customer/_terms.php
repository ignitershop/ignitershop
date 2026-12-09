<?php

/**
 * The terms accepted with each order, inside the consents card of the
 * admin customer detail (CustomerPanels::terms).
 *
 * @var list<\IgniterShop\Orders\Entities\Order> $orders
 */
$date = static fn (?\CodeIgniter\I18n\Time $time): string => $time === null ? '—' : $time->toLocalizedString(lang('App.formats.dateTime'));
?>
                            <h4 class="mt-3"><?= lang('Orders.customer.terms'); ?></h4>
                            <ul class="list-unstyled mb-0">
                                <?php foreach ($orders as $order): ?>
                                    <li><?= esc(lang('Orders.customer.termsLine', [$order->number, $order->terms_version, $date($order->terms_accepted_at)])); ?></li>
                                <?php endforeach; ?>
                            </ul>
