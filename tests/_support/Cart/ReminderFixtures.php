<?php

declare(strict_types=1);

namespace Tests\Support\Cart;

use CodeIgniter\Config\Factories;
use CodeIgniter\I18n\Time;
use IgniterShop\Cart\Config\CartReminders;
use IgniterShop\Cart\Entities\Cart;
use IgniterShop\Cart\Models\CartModel;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Testing\Locales;

/**
 * Abandoned carts and the reminder config for the cart reminder tests.
 * For classes that also use CartFixtures.
 */
trait ReminderFixtures
{
    /**
     * Reminders switched on (unless overridden) and injected as the shared
     * config instance. Reset with Factories::reset('config').
     *
     * @param array<string, bool|int|string> $overrides
     */
    protected function useReminderConfig(array $overrides = []): CartReminders
    {
        $config          = new CartReminders();
        $config->enabled = true;

        foreach ($overrides as $key => $value) {
            $config->{$key} = $value;
        }

        Factories::injectMock('config', CartReminders::class, $config);

        return $config;
    }

    /**
     * A cart with one line, the e-mail and consent typed at checkout, last
     * changed $hoursAgo hours ago, in $locale (null: the shop's default).
     */
    protected function abandonedCart(
        int $variantId,
        ?string $email = 'jana@example.com',
        bool $consent = true,
        int $hoursAgo = 5,
        ?string $locale = null,
        ?int $userId = null,
    ): Cart {
        $locale ??= Locales::default();
        $service = new CartService();
        $cart    = $service->create($userId);
        $service->addItem($cart, $variantId, 2);
        $cart = $service->setReminderContact($cart, $email, $consent, $locale);

        $this->ageCart($cart, $hoursAgo);

        return $this->freshCart((int) $cart->id);
    }

    /**
     * Sets the cart's created and last-changed time $hoursAgo hours back.
     */
    protected function ageCart(Cart $cart, int $hoursAgo): void
    {
        $at = Time::now()->subHours($hoursAgo)->toDateTimeString();

        db_connect()->table('carts')->where('id', $cart->id)->update(['created_at' => $at, 'updated_at' => $at]);
    }

    protected function freshCart(int $id): Cart
    {
        $cart = model(CartModel::class, false)->find($id);
        assert($cart instanceof Cart);

        return $cart;
    }
}
