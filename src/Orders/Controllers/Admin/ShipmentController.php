<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\OrderShipment;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Models\ShipmentModel;
use IgniterShop\Orders\Services\Shipments;
use IgniterShop\Shipping\Enums\CarrierFeature;
use IgniterShop\Shipping\Enums\ShipmentStatus;
use IgniterShop\Shipping\Exceptions\CarrierException;

/**
 * Shipments in the admin (orders.manage), for every carrier: create an
 * order's shipment, download its label, refresh its status; and the list
 * of orders to ship with their shipments, with shipments and labels for
 * several at once.
 */
class ShipmentController extends BaseController
{
    /**
     * Shipment status filter for orders without a shipment.
     */
    public const string WITHOUT_SHIPMENT = 'none';

    /**
     * @var list<string>
     */
    protected $helpers = ['money'];

    private ?Shipments $service = null;

    /**
     * GET admin/orders/shipments?carrier=&status=
     *
     * Without a status filter: open orders (pending, processing, shipped)
     * of methods with a carrier, newest first. With one: the orders whose
     * shipment has that status (or none yet).
     */
    public function index(): string
    {
        $byCarrier = $this->service()->methodCodesByCarrier();
        $carrier   = $this->choice('carrier', array_keys($byCarrier));
        $status    = $this->choice('status', [self::WITHOUT_SHIPMENT, ...array_map(static fn (ShipmentStatus $status): string => $status->value, ShipmentStatus::cases())]);
        $codes     = $carrier !== '' ? $byCarrier[$carrier] : array_merge([], ...array_values($byCarrier));
        $orders    = $codes === [] ? [] : $this->orders($codes, $status);
        $carriers  = [];

        foreach (array_keys($byCarrier) as $code) {
            $carriers[$code] = $this->service()->carriers()->name($code);
        }

        return view('IgniterShop\Orders\Views\Admin\shipments', [
            'orders'    => $orders,
            'shipments' => model(ShipmentModel::class, false)->forOrders(array_map(static fn (Order $order): int => $order->id, $orders)),
            'carriers'  => $carriers,
            'statuses'  => ShipmentStatus::cases(),
            'filters'   => ['carrier' => $carrier, 'status' => $status],
        ]);
    }

    /**
     * POST admin/orders/{id}/shipment (tracking_number for carriers
     * without an API)
     */
    public function create(string $id): RedirectResponse
    {
        $order  = $this->order($id);
        $number = $this->request->getPost('tracking_number');

        try {
            $shipment = $this->service()->create($order, $this->userId(), is_string($number) ? mb_substr(trim($number), 0, 64) : null);
        } catch (CarrierException $e) {
            return $this->back($order)->with('error', $e->describe());
        }

        return $this->back($order)->with('message', lang('Orders.shipments.created', [$shipment->displayNumber()]));
    }

    /**
     * GET admin/orders/{id}/shipment/label: the label PDF as a download.
     */
    public function label(string $id): RedirectResponse|ResponseInterface
    {
        $order    = $this->order($id);
        $shipment = $this->shipment($order);

        try {
            $pdf = $this->service()->label($shipment);
        } catch (CarrierException $e) {
            return $this->back($order)->with('error', $e->describe());
        }

        return $this->pdf($pdf, $shipment->carrier . '-' . $order->number . '.pdf');
    }

    /**
     * POST admin/orders/{id}/shipment/sync
     */
    public function sync(string $id): RedirectResponse
    {
        $order    = $this->order($id);
        $shipment = $this->shipment($order);

        try {
            $update = $this->service()->sync($shipment);
        } catch (CarrierException $e) {
            return $this->back($order)->with('error', $e->describe());
        }

        return $this->back($order)->with('message', lang('Orders.shipments.synced', [$update->text !== '' ? $update->text : $update->historyLabel()]));
    }

    /**
     * POST admin/orders/shipments (orders[], action = create | labels).
     * create: a shipment for each selected order without one; labels: one
     * PDF with the labels of the selected orders' shipments, of one
     * carrier.
     */
    public function bulk(): RedirectResponse|ResponseInterface
    {
        $ids    = array_values(array_unique(array_filter(array_map(intval(...), (array) $this->request->getPost('orders')), static fn (int $id): bool => $id > 0)));
        $action = (string) $this->request->getPost('action');
        $list   = redirect()->to(url_to('admin-shipments'));

        if ($ids === [] || ! in_array($action, ['create', 'labels'], true)) {
            return $list->with('error', lang('Orders.shipments.nothingSelected'));
        }

        $ids       = array_slice($ids, 0, 100);
        $shipments = model(ShipmentModel::class, false)->forOrders($ids);

        if ($action === 'labels') {
            $printable = array_values(array_filter($shipments, fn (OrderShipment $shipment): bool => $shipment->label_available
                && $this->service()->providerOf($shipment)?->supports(CarrierFeature::Labels) === true));

            if ($printable === []) {
                return $list->with('error', lang('Orders.shipments.noLabels'));
            }

            try {
                $pdf = $this->service()->labels($printable);
            } catch (CarrierException $e) {
                return $list->with('error', $e->describe());
            }

            return $this->pdf($pdf, $printable[0]->carrier . '-labels-' . date('Y-m-d-His') . '.pdf');
        }

        $created = 0;
        $errors  = [];

        /** @var list<Order> $orders */
        $orders = model(OrderModel::class, false)->whereIn('id', $ids)->findAll();

        foreach ($orders as $order) {
            if (isset($shipments[$order->id])) {
                continue;
            }

            try {
                $this->service()->create($order, $this->userId());
                $created++;
            } catch (CarrierException $e) {
                $errors['order-' . $order->id] = $order->number . ': ' . $e->describe();
            }
        }

        $list = $list->with('message', lang('Orders.shipments.bulkCreated', [$created]));

        return $errors === [] ? $list : $list->with('errors', $errors);
    }

    /**
     * @param list<string> $methodCodes
     *
     * @return list<Order>
     */
    private function orders(array $methodCodes, string $status): array
    {
        $model = model(OrderModel::class, false);
        $model->select('orders.*')
            ->join('shipments', 'shipments.order_id = orders.id', 'left')
            ->whereIn('orders.shipping_method_code', $methodCodes);

        if ($status === '' || $status === self::WITHOUT_SHIPMENT) {
            $model->whereIn('orders.status', [Status::Pending->value, Status::Processing->value, Status::Shipped->value]);
        }

        if ($status === self::WITHOUT_SHIPMENT) {
            $model->where('shipments.id');
        } elseif ($status !== '') {
            $model->where('shipments.status', $status);
        }

        /** @var list<Order> $orders */
        $orders = $model->orderBy('orders.placed_at', 'DESC')->findAll(200);

        return $orders;
    }

    /**
     * @param list<string> $allowed
     */
    private function choice(string $key, array $allowed): string
    {
        $value = $this->request->getGet($key);

        return is_string($value) && in_array($value, $allowed, true) ? $value : '';
    }

    private function pdf(string $pdf, string $filename): ResponseInterface
    {
        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '-', $filename) . '"')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody($pdf);
    }

    private function shipment(Order $order): OrderShipment
    {
        $shipment = $this->service()->shipmentOf($order);

        if (! $shipment instanceof OrderShipment) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $shipment;
    }

    private function order(string $id): Order
    {
        $order = model(OrderModel::class, false)->find((int) $id);

        if (! $order instanceof Order) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $order;
    }

    private function back(Order $order): RedirectResponse
    {
        return redirect()->to(url_to('admin-order-show', $order->id));
    }

    private function userId(): ?int
    {
        $id = auth()->id();

        return $id !== null ? (int) $id : null;
    }

    private function service(): Shipments
    {
        return $this->service ??= new Shipments();
    }
}
