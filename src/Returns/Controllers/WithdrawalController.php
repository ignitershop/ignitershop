<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Orders\Entities\OrderItem;
use IgniterShop\Orders\Libraries\OrderItemImages;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;
use IgniterShop\Returns\Entities\Withdrawal;
use IgniterShop\Returns\Exceptions\ReturnsException;
use IgniterShop\Returns\Libraries\IbanCipher;
use IgniterShop\Returns\Libraries\OrderPageFrame;
use IgniterShop\Returns\Libraries\WithdrawalWindow;
use IgniterShop\Returns\Models\WithdrawalModel;
use IgniterShop\Returns\Services\WithdrawalService;
use Override;

/**
 * The online withdrawal function EU consumer law requires of a shop:
 * the form, its submission and the confirmation page.
 */
class WithdrawalController extends ReturnsController
{
    /**
     * GET withdrawal/{order public id}
     */
    public function form(string $publicId): string
    {
        $order   = $this->accessibleOrder($publicId);
        $window  = new WithdrawalWindow();
        $service = new WithdrawalService();

        $this->noIndex();

        $eligible = $window->eligibleItems($order);

        return view('IgniterShop\Returns\Views\Shop\withdrawal_form', OrderPageFrame::for($order) + [
            'order'            => $order,
            'itemImages'       => (new OrderItemImages())->forPage(array_map(static fn (array $line): OrderItem => $line['item'], $eligible), 64),
            'open'             => $window->isOpen($order),
            'deadline'         => $window->deadline($order),
            'eligible'         => $eligible,
            'hasMadeToMeasure' => $window->hasMadeToMeasure($order),
            'asksIban'         => $service->asksIban($order),
            'needsIban'        => $service->needsIban($order),
            'withdrawalDays'   => config(ReturnsConfig::class)->withdrawalDays,
        ]);
    }

    /**
     * POST withdrawal/{order public id} (quantities[item id], reason, iban, confirm)
     */
    public function submit(string $publicId): RedirectResponse
    {
        $order      = $this->accessibleOrder($publicId);
        $quantities = $this->request->getPost('quantities');

        try {
            $withdrawal = (new WithdrawalService())->submit(
                $order,
                is_array($quantities) ? $quantities : [],
                self::text($this->request->getPost('reason')),
                self::text($this->request->getPost('iban')),
                $this->request->getPost('confirm') === '1',
                $this->request->getIPAddress(),
                $this->locale(),
            );
        } catch (ReturnsException $e) {
            return redirect()->route('withdrawal-form', [$order->public_id])->withInput()->with('errors', $e->getErrors());
        }

        return redirect()->route('withdrawal-sent', [$withdrawal->public_id]);
    }

    /**
     * GET withdrawal/sent/{withdrawal public id}: what was submitted.
     */
    public function sent(string $publicId): string
    {
        $withdrawal = model(WithdrawalModel::class, false)->findByPublicId($publicId);

        if (! $withdrawal instanceof Withdrawal) {
            throw PageNotFoundException::forPageNotFound();
        }

        $order = $this->orderById($withdrawal->order_id);
        $iban  = (new IbanCipher())->decrypt($withdrawal->iban_encrypted);

        $this->noIndex();

        return view('IgniterShop\Returns\Views\Shop\withdrawal_sent', OrderPageFrame::for($order) + [
            'order'           => $order,
            'withdrawal'      => $withdrawal,
            'iban'            => $iban === null ? null : IbanCipher::mask($iban),
            'goodsReturnDays' => config(ReturnsConfig::class)->goodsReturnDays,
        ]);
    }

    #[Override]
    protected function kind(): string
    {
        return 'withdrawal';
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
