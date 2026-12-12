<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Shield\Models\UserModel;
use IgniterShop\Catalog\Libraries\Money;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Customers\Libraries\BusinessIdFormats;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\Payment;
use IgniterShop\Orders\Entities\PaymentTransaction;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Libraries\OrderContactForm;
use IgniterShop\Orders\Libraries\OrderSelection;
use IgniterShop\Orders\Libraries\OrderTimeline;
use IgniterShop\Orders\Libraries\PaymentInstructions;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Models\PaymentModel;
use IgniterShop\Orders\Models\PaymentTransactionModel;
use IgniterShop\Orders\Services\OnlinePayments;
use IgniterShop\Orders\Services\OrderContact;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Orders\Services\Tracking;
use IgniterShop\Orders\ViewModels\OrderActions;
use IgniterShop\Payments\Entities\PaymentMethod;
use IgniterShop\Payments\Exceptions\GatewayException;
use IgniterShop\Payments\Models\PaymentMethodModel;
use IgniterShop\Payments\Services\PaymentService;
use Michalsn\CodeIgniterHtmx\HTTP\Response as HtmxResponse;

/**
 * Admin screens of orders: the list with live filters, quick filters and
 * bulk status and payment changes, the detail with its timeline, status
 * and payment status changes, and the edit of the contact details and
 * addresses.
 */
class OrderController extends BaseController
{
    /**
     * @var list<string>
     */
    protected $helpers = ['money', 'format'];

    /**
     * GET admin/orders?status=&payment_status=&quick=&q=&page=
     *
     * An htmx request for a fragment gets the table only.
     */
    public function index(): string
    {
        $data = $this->listing($this->request->getGet());

        if ($this->wantsFragment()) {
            return view('IgniterShop\Orders\Views\Admin\_table', $data);
        }

        $data['quickCounts'] = model(OrderModel::class, false)->quickFilterCounts();

        return view('IgniterShop\Orders\Views\Admin\index', $data);
    }

    /**
     * POST admin/orders/bulk-status (order_ids[], bulk_status; the list
     * filters status, payment_status, q): changes the status of the
     * checked orders where the transition is allowed and skips the others.
     * Answers htmx with the refreshed table and a toast saying how many
     * were changed and how many skipped.
     */
    public function bulkStatus(): ResponseInterface|string
    {
        $limit    = config(OrdersConfig::class)->bulkLimit;
        $orderIds = OrderSelection::ids($this->request->getPost('order_ids'));
        $status   = Status::tryFrom((string) $this->request->getPost('bulk_status'));
        $valid    = $orderIds !== [] && count($orderIds) <= $limit && $status instanceof Status;
        $message  = count($orderIds) > $limit ? lang('Orders.bulk.tooMany', [$limit]) : lang('Orders.bulk.invalid');

        if ($valid) {
            $result  = (new OrderStatus())->changeMany($orderIds, $status, $this->userId());
            $message = lang('Orders.bulk.statusChanged', [$result['changed'], $result['skipped']]);
            $valid   = $result['changed'] > 0;
        }

        return $this->bulkResponse($valid, $message);
    }

    /**
     * POST admin/orders/bulk-payment (order_ids[]; the list filters status,
     * payment_status, q): marks the checked orders paid where their payment
     * status allows it and skips the others. Answers like bulkStatus().
     */
    public function bulkPayment(): ResponseInterface|string
    {
        $limit    = config(OrdersConfig::class)->bulkLimit;
        $orderIds = OrderSelection::ids($this->request->getPost('order_ids'));
        $valid    = $orderIds !== [] && count($orderIds) <= $limit;
        $message  = count($orderIds) > $limit ? lang('Orders.bulk.tooMany', [$limit]) : lang('Orders.bulk.invalid');

        if ($valid) {
            $result  = (new OrderStatus())->markPaidMany($orderIds, $this->userId());
            $message = lang('Orders.bulk.paymentChanged', [$result['changed'], $result['skipped']]);
            $valid   = $result['changed'] > 0;
        }

        return $this->bulkResponse($valid, $message);
    }

    /**
     * GET admin/orders/{id}
     */
    public function show(string $id): string
    {
        $order      = $this->order($id);
        $staff      = [];
        $payments   = model(PaymentModel::class, false)->forOrder($order->id);
        $online     = new OnlinePayments();
        $txs        = model(PaymentTransactionModel::class, false)->forOrder($order->id);
        $userIds    = array_values(array_unique(array_filter(array_map(static fn (PaymentTransaction $tx): ?int => $tx->user_id, $txs))));
        $refundable = [];

        foreach ($txs as $tx) {
            $refundable[$tx->id] = $online->refundable($tx);
        }

        if ($userIds !== []) {
            foreach (model(UserModel::class, false)->whereIn('id', $userIds)->findAll() as $user) {
                $staff[(int) $user->id] = (string) ($user->email ?? $user->username ?? $user->id);
            }
        }

        $contact = [...OrderContactForm::values($order), ...$this->oldContact()];

        return view('IgniterShop\Orders\Views\Admin\show', [
            'order'              => $order,
            'items'              => model(OrderItemModel::class, false)->forOrder($order->id),
            'timeline'           => (new OrderTimeline())->build($order, $this->userId()),
            'noteErrors'         => [],
            'contact'            => $contact,
            'contactErrors'      => $this->contactErrors(),
            'contactExamples'    => (new BusinessIdFormats())->examples($contact['billing_country_code'] ?? null),
            'staff'              => $staff,
            'payments'           => $payments,
            'instructions'       => PaymentInstructions::present($payments[0] ?? null, $this->request->getLocale(), $order->currency),
            'actions'            => OrderActions::for($order, $this->prepaid($order)),
            'paymentMethodNames' => $this->paymentMethodNames($order, $payments),
            'customerUrl'        => auth()->user()?->can('customers.manage') === true ? url_to('admin-customer-show', $order->customer_id) : null,
            'locale'             => $this->request->getLocale(),
            'transactions'       => $txs,
            'refundable'         => $refundable,
        ]);
    }

    /**
     * POST admin/orders/{id}/status (status, note; tracking_number and
     * tracking_url when marking it shipped). htmx gets the refreshed
     * actions card with a toast (and `order-changed`, on which the page
     * reloads the rest of the detail); without htmx the detail is reloaded.
     */
    public function status(string $id): ResponseInterface|string
    {
        $order = $this->order($id);
        $data  = $this->changeInput('status', array_map(static fn (Status $status): string => $status->value, Status::cases()));

        if ($data === null) {
            return $this->changed($order, $this->validator?->getErrors() ?? []);
        }

        try {
            $to = Status::from($data['value']);

            // Saved first, so the "shipped" e-mail carries the tracking.
            if ($to === Status::Shipped && $order->status()->canChangeTo($to) && trim((string) $this->request->getPost('tracking_number')) !== '') {
                $order = (new Tracking())->save($order, (string) $this->request->getPost('tracking_number'), (string) $this->request->getPost('tracking_url'));
            }

            $order = (new OrderStatus())->change($order, $to, $this->userId(), $data['note']);
        } catch (OrderException $e) {
            return $this->changed($order, $e->getErrors());
        }

        return $this->changed($order, [], lang('Orders.admin.statusChanged'));
    }

    /**
     * POST admin/orders/{id}/payment (payment_status, note), answered like
     * status().
     */
    public function payment(string $id): ResponseInterface|string
    {
        $order = $this->order($id);
        $data  = $this->changeInput('payment_status', array_map(static fn (PaymentStatus $status): string => $status->value, PaymentStatus::forOrder()));

        if ($data === null) {
            return $this->changed($order, $this->validator?->getErrors() ?? []);
        }

        try {
            $order = (new OrderStatus())->changePayment($order, PaymentStatus::from($data['value']), $this->userId(), $data['note']);
        } catch (OrderException $e) {
            return $this->changed($order, $e->getErrors());
        }

        return $this->changed($order, [], lang('Orders.admin.paymentChanged'));
    }

    /**
     * POST admin/orders/{id}/tracking (tracking_number, tracking_url)
     */
    public function tracking(string $id): RedirectResponse
    {
        $order = $this->order($id);

        try {
            (new Tracking())->save($order, (string) $this->request->getPost('tracking_number'), (string) $this->request->getPost('tracking_url'));
        } catch (OrderException $e) {
            return $this->back($order)->with('errors', $e->getErrors());
        }

        return $this->back($order)->with('message', lang('Orders.admin.trackingSaved'));
    }

    /**
     * POST admin/orders/{id}/refund (transaction_id, amount in euros or
     * empty for everything left, note, confirm): refunds through the gateway.
     */
    public function refund(string $id): RedirectResponse
    {
        $order = $this->order($id);
        $post  = $this->request->getPost(['transaction_id', 'amount', 'note', 'confirm']);
        $post  = is_array($post) ? $post : [];
        $rules = [
            'transaction_id' => ['label' => 'Orders.refund.transaction', 'rules' => 'required|is_natural_no_zero'],
            'amount'         => ['label' => 'Orders.refund.amountLabel', 'rules' => 'permit_empty|string|max_length[12]'],
            'note'           => ['label' => 'Orders.fields.note', 'rules' => 'permit_empty|string|max_length[500]'],
            'confirm'        => ['label' => 'Orders.refund.confirm', 'rules' => 'required|in_list[1]'],
        ];

        if (! $this->validateData($post, $rules)) {
            return $this->back($order)->with('errors', $this->validator?->getErrors() ?? []);
        }

        $amount = trim((string) ($post['amount'] ?? ''));

        if ($amount !== '' && ! Money::isValidEuros($amount)) {
            return $this->back($order)->with('errors', ['amount' => lang('Orders.refund.amountFormat')]);
        }

        $payment = model(PaymentTransactionModel::class, false)->find((int) $post['transaction_id']);

        if (! $payment instanceof PaymentTransaction || $payment->order_id !== $order->id) {
            throw PageNotFoundException::forPageNotFound();
        }

        try {
            $refund = (new OnlinePayments())->refund($order, $payment, $amount === '' ? null : Money::toCents($amount), $this->userId(), (string) ($post['note'] ?? ''));
        } catch (OrderException $e) {
            return $this->back($order)->with('errors', $e->getErrors());
        }

        helper('money');

        return $this->back($order)->with('message', lang('Orders.refund.done', [format_money($refund->amount, null, $order->currency)]));
    }

    /**
     * POST admin/orders/{id}/refunds/{refundId}/resolve (outcome=refunded|failed):
     * records the result of a refund the gateway did not report, after
     * staff checked it in the gateway.
     */
    public function resolveRefund(string $id, string $refundId): RedirectResponse
    {
        $order = $this->order($id);
        $post  = $this->request->getPost(['outcome', 'confirm']);
        $post  = is_array($post) ? $post : [];
        $rules = [
            'outcome' => ['label' => 'Orders.fields.payment_status', 'rules' => 'required|in_list[' . PaymentTransaction::STATUS_REFUNDED . ',' . PaymentTransaction::STATUS_FAILED . ']'],
            'confirm' => ['label' => 'Orders.refund.confirmMark', 'rules' => 'required|in_list[1]'],
        ];

        if (! $this->validateData($post, $rules)) {
            return $this->back($order)->with('errors', $this->validator?->getErrors() ?? []);
        }

        $refund = model(PaymentTransactionModel::class, false)->find((int) $refundId);

        if (! $refund instanceof PaymentTransaction || $refund->order_id !== $order->id) {
            throw PageNotFoundException::forPageNotFound();
        }

        try {
            $refund = (new OnlinePayments())->resolveRefund($order, $refund, $post['outcome'] === PaymentTransaction::STATUS_REFUNDED, $this->userId());
        } catch (OrderException $e) {
            return $this->back($order)->with('errors', $e->getErrors());
        }

        return $this->back($order)->with('message', lang('Orders.refund.resolved', [$refund->statusLabel()]));
    }

    /**
     * POST admin/orders/{id}/payment-sync: asks the gateway for the state
     * of the order's newest online payment.
     */
    public function paymentSync(string $id): RedirectResponse
    {
        $order = $this->order($id);

        try {
            (new OnlinePayments())->syncLatest($order);
        } catch (GatewayException $e) {
            log_message('error', 'Order {number}: payment status not available: {message}', ['number' => $order->number, 'message' => $e->getMessage()]);

            return $this->back($order)->with('errors', ['payment' => lang('Orders.online.gatewayError')]);
        }

        return $this->back($order)->with('message', lang('Orders.online.synced'));
    }

    /**
     * POST admin/orders/{id}/contact: the e-mail, phone and addresses of an
     * order that has not been shipped yet, validated like the checkout.
     */
    public function contact(string $id): RedirectResponse
    {
        $order = $this->order($id);

        if (! $order->contactIsEditable()) {
            return $this->back($order)->with('error', lang('Orders.contact.locked'));
        }

        $post  = $this->request->getPost(OrderContactForm::FIELDS);
        $input = OrderContactForm::normalise(is_array($post) ? $post : []);

        if (! $this->validateData($input, OrderContactForm::rules($order->shipping_address !== null))) {
            return $this->back($order)->withInput()->with('errors', $this->validator?->getErrors() ?? []);
        }

        try {
            $changed = (new OrderContact())->update($order, $input, $this->userId());
        } catch (OrderException $e) {
            return $this->back($order)->with('errors', $e->getErrors());
        }

        return $this->back($order)->with('message', lang($changed === [] ? 'Orders.contact.unchanged' : 'Orders.contact.saved'));
    }

    /**
     * The answer to a status or payment status change: for htmx the
     * actions card with a toast, plus `order-changed` after a change; else
     * a redirect to the detail with a flash message.
     *
     * @param array<string, string> $errors empty when the change was made
     */
    private function changed(Order $order, array $errors, string $message = ''): ResponseInterface|string
    {
        if (! $this->wantsFragment()) {
            return $errors === [] ? $this->back($order)->with('message', $message) : $this->back($order)->with('errors', $errors);
        }

        if ($errors === [] && $this->response instanceof HtmxResponse) {
            $this->response->triggerClientEvent('order-changed');
        }

        return view('IgniterShop\Orders\Views\Admin\_actions', ['order' => $order, 'actions' => OrderActions::for($order, $this->prepaid($order))])
            . view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', [
                'type'    => $errors === [] ? 'success' : 'danger',
                'message' => $errors === [] ? $message : implode(' ', $errors),
            ]);
    }

    /**
     * Names of the payment methods of the order's payments: the name the
     * order was placed with, the method's current name for any other.
     *
     * @param list<Payment> $payments
     *
     * @return array<string, string> code => name
     */
    private function paymentMethodNames(Order $order, array $payments): array
    {
        $names = [$order->payment_method_code => $order->payment_method_name];

        foreach ($payments as $payment) {
            $code = $payment->payment_method_code;

            if (! array_key_exists($code, $names)) {
                $method       = model(PaymentMethodModel::class, false)->findByCode($code);
                $names[$code] = $method instanceof PaymentMethod ? $method->name() : $code;
            }
        }

        return $names;
    }

    /**
     * The answer to a bulk action: the refreshed table with a toast for
     * htmx, a redirect with a flash message otherwise.
     */
    private function bulkResponse(bool $success, string $message): ResponseInterface|string
    {
        if (! $this->wantsFragment()) {
            return redirect()->to(url_to('admin-orders'))->with($success ? 'message' : 'error', $message);
        }

        return view('IgniterShop\Orders\Views\Admin\_table', $this->listing($this->request->getPost(['status', 'payment_status', 'q', 'quick'])))
            . view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => $success ? 'success' : 'danger', 'message' => $message]);
    }

    /**
     * @param list<string> $allowed
     *
     * @return array{value: string, note: string|null}|null null when invalid
     */
    private function changeInput(string $field, array $allowed): ?array
    {
        $post  = $this->request->getPost([$field, 'note']);
        $rules = [
            $field => ['label' => 'Orders.fields.' . $field, 'rules' => 'required|in_list[' . implode(',', $allowed) . ']'],
            'note' => ['label' => 'Orders.fields.note', 'rules' => 'permit_empty|string|max_length[500]'],
        ];

        if (! $this->validateData(is_array($post) ? $post : [], $rules)) {
            return null;
        }

        $note = trim((string) ($post['note'] ?? ''));

        return ['value' => (string) $post[$field], 'note' => $note === '' ? null : $note];
    }

    /**
     * The list for the given query: filters, one page of orders, paging.
     *
     * @return array<string, mixed>
     */
    private function listing(mixed $query): array
    {
        $query   = is_array($query) ? $query : [];
        $q       = $query['q'] ?? null;
        $filters = [
            'status'         => self::enumValue($query['status'] ?? null, array_map(static fn (Status $status): string => $status->value, Status::cases())),
            'payment_status' => self::enumValue($query['payment_status'] ?? null, array_map(static fn (PaymentStatus $status): string => $status->value, PaymentStatus::forOrder())),
            'q'              => mb_substr(trim(is_string($q) ? $q : ''), 0, 100),
            'quick'          => self::enumValue($query['quick'] ?? null, OrderModel::QUICK_FILTERS),
        ];
        $perPage = config(OrdersConfig::class)->perPage;
        $page    = max(1, (int) ($query['page'] ?? 1));
        $result  = model(OrderModel::class, false)->search($filters, $page, $perPage);

        return [
            'orders'          => $result['orders'],
            'total'           => $result['total'],
            'page'            => $page,
            'pageCount'       => max(1, (int) ceil($result['total'] / $perPage)),
            'filters'         => $filters,
            'statuses'        => Status::cases(),
            'paymentStatuses' => PaymentStatus::forOrder(),
            'quickFilters'    => OrderModel::QUICK_FILTERS,
            'bulkStatuses'    => array_values(array_filter(Status::cases(), static fn (Status $status): bool => $status !== Status::Pending)),
            'printLimit'      => config(OrdersConfig::class)->bulkLimit,
        ];
    }

    /**
     * @param list<string> $allowed
     */
    private static function enumValue(mixed $value, array $allowed): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : '';
    }

    /**
     * The contact form's values sent back after a failed validation.
     *
     * @return array<string, string>
     */
    private function oldContact(): array
    {
        $old = [];

        foreach (OrderContactForm::FIELDS as $field) {
            $value = old($field);

            if (is_string($value)) {
                $old[$field] = $value;
            }
        }

        return $old;
    }

    /**
     * Validation errors of the contact form, by field.
     *
     * @return array<string, string>
     */
    private function contactErrors(): array
    {
        $errors = session('errors');

        return is_array($errors) ? array_intersect_key($errors, array_flip(OrderContactForm::FIELDS)) : [];
    }

    private function prepaid(Order $order): bool
    {
        return (new PaymentService())->requiresPrepayment($order->payment_method_code);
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
}
