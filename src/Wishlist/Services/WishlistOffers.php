<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Services;

use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use IgniterShop\Catalog\Libraries\Money;
use IgniterShop\Discounts\Enums\DiscountScope;
use IgniterShop\Discounts\Enums\DiscountType;
use IgniterShop\Discounts\Exceptions\DiscountValidationException;
use IgniterShop\Discounts\Libraries\DiscountMath;
use IgniterShop\Discounts\Services\DiscountAdmin;
use IgniterShop\Wishlist\Config\Wishlist as WishlistConfig;
use IgniterShop\Wishlist\Exceptions\WishlistException;
use IgniterShop\Wishlist\Libraries\WishlistOfferMailer;
use IgniterShop\Wishlist\Models\WishlistOfferModel;

/**
 * A discount offer for a product people keep on their wishlists: a coupon
 * for that product made through the Discounts domain (DiscountAdmin, so it
 * is audited and shows in Marketing › Discounts), optionally e-mailed to
 * the customers who may get it (WishlistOfferMailer).
 *
 * Fires `wishlist.offerCreated` (offer id, product id, discount id, e-mails
 * queued).
 *
 * @internal
 */
final readonly class WishlistOffers
{
    /**
     * Discount types an offer may have.
     *
     * @var list<string>
     */
    public const array TYPES = ['percentage', 'fixed_amount'];

    public const string DATETIME_INPUT = 'Y-m-d\TH:i';

    /**
     * Fields of the offer form.
     *
     * @var list<string>
     */
    public const array FIELDS = ['type', 'percent', 'amount', 'code', 'starts_at', 'ends_at', 'usage_limit', 'usage_limit_per_customer', 'logged_in_only', 'send'];

    /**
     * Letters and digits of generated codes, without look-alikes (0/O, 1/I/L).
     */
    private const string CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private DiscountAdmin $discounts;
    private WishlistOfferMailer $mailer;
    private WishlistConfig $config;

    public function __construct(?DiscountAdmin $discounts = null, ?WishlistOfferMailer $mailer = null, ?WishlistConfig $config = null)
    {
        $this->config    = $config ?? config(WishlistConfig::class);
        $this->discounts = $discounts ?? new DiscountAdmin();
        $this->mailer    = $mailer ?? new WishlistOfferMailer($this->config);
    }

    /**
     * Form defaults: 10 % for two weeks from now, once per customer, for
     * signed-in customers, e-mailed.
     *
     * @return array<string, string>
     */
    public function defaults(): array
    {
        $now = Time::now();

        return [
            'type'                     => DiscountType::Percentage->value,
            'percent'                  => '10',
            'amount'                   => '',
            'code'                     => '',
            'starts_at'                => $now->format(self::DATETIME_INPUT),
            'ends_at'                  => $now->addDays(14)->format(self::DATETIME_INPUT),
            'usage_limit'              => '',
            'usage_limit_per_customer' => '1',
            'logged_in_only'           => '1',
            'send'                     => '1',
        ];
    }

    /**
     * Posted values as trimmed strings; unticked boxes as ''.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, string>
     */
    public function normalize(array $input): array
    {
        $values = [];

        foreach (self::FIELDS as $field) {
            $value          = $input[$field] ?? '';
            $values[$field] = is_scalar($value) ? trim((string) $value) : '';
        }

        $values['code'] = strtoupper($values['code']);

        return $values;
    }

    /**
     * Creates the coupon and the offer, then queues the e-mails when asked.
     *
     * @param array<string, string> $input normalize()d
     *
     * @return array{offer_id: int, discount_id: int, code: string, queued: int}
     *
     * @throws WishlistException with errors per field
     */
    public function create(int $productId, array $input, ?int $createdBy = null): array
    {
        $names = $this->names($productId);

        if ($names === []) {
            throw WishlistException::forProductUnavailable();
        }

        $row  = $this->discountRow($input);
        $code = $row['code'] ?? $this->generateCode();

        $row['code'] = $code;

        try {
            $discountId = $this->discounts->create($row, $names, ['categories' => [], 'products' => [$productId]]);
        } catch (DiscountValidationException $e) {
            throw WishlistException::withErrors($e->getErrors());
        }

        $send   = $input['send'] === '1';
        $offers = model(WishlistOfferModel::class, false);
        $id     = $offers->insert([
            'product_id'  => $productId,
            'discount_id' => $discountId,
            'emailed'     => $send ? 1 : 0,
            'created_by'  => $createdBy,
        ]);

        if ($id === false) {
            throw WishlistException::withErrors($offers->errors());
        }

        $queued = $send ? $this->mailer->queueOffer((int) $id) : 0;

        Events::trigger('wishlist.offerCreated', (int) $id, $productId, $discountId, $queued);

        return ['offer_id' => (int) $id, 'discount_id' => $discountId, 'code' => $code, 'queued' => $queued];
    }

    /**
     * A fresh coupon code: the prefix and eight characters.
     */
    public function generateCode(): string
    {
        $db = db_connect();

        do {
            $suffix = '';

            for ($i = 0; $i < 8; $i++) {
                $suffix .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }

            $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $this->config->couponPrefix) ?? '');
            $code   = $prefix === '' ? $suffix : $prefix . '-' . $suffix;
        } while ($db->table('discounts')->where('code', $code)->countAllResults() > 0);

        return $code;
    }

    /**
     * Validated input as a discount row.
     *
     * @param array<string, string> $input
     *
     * @return array<string, mixed>
     *
     * @throws WishlistException
     */
    private function discountRow(array $input): array
    {
        $validation = service('validation', null, false);
        $validation->setRules([
            'type'                     => ['label' => lang('Wishlist.offer.fields.type'), 'rules' => 'required|in_list[' . implode(',', self::TYPES) . ']'],
            'code'                     => ['label' => lang('Wishlist.offer.fields.code'), 'rules' => 'permit_empty|max_length[64]|regex_match[/\A[A-Z0-9_-]+\z/]'],
            'starts_at'                => ['label' => lang('Wishlist.offer.fields.starts_at'), 'rules' => 'permit_empty|valid_date[' . self::DATETIME_INPUT . ']'],
            'ends_at'                  => ['label' => lang('Wishlist.offer.fields.ends_at'), 'rules' => 'required|valid_date[' . self::DATETIME_INPUT . ']'],
            'usage_limit'              => ['label' => lang('Wishlist.offer.fields.usage_limit'), 'rules' => 'permit_empty|is_natural_no_zero|less_than_equal_to[1000000]'],
            'usage_limit_per_customer' => ['label' => lang('Wishlist.offer.fields.usage_limit_per_customer'), 'rules' => 'permit_empty|is_natural_no_zero|less_than_equal_to[1000]'],
        ]);

        $errors = $validation->run($input) ? [] : $validation->getErrors();
        $type   = DiscountType::tryFrom($input['type']);

        if ($type === DiscountType::Percentage && DiscountMath::percentToBasisPoints($input['percent']) === null) {
            $errors['percent'] = lang('Wishlist.offer.errors.percent');
        }

        if ($type === DiscountType::FixedAmount && (! Money::isValidEuros($input['amount']) || Money::toCents($input['amount']) < 1)) {
            $errors['amount'] = lang('Wishlist.offer.errors.amount');
        }

        if (! isset($errors['starts_at']) && ! isset($errors['ends_at']) && $input['ends_at'] !== '') {
            if ($input['starts_at'] !== '' && $input['ends_at'] <= $input['starts_at']) {
                $errors['ends_at'] = lang('Wishlist.offer.errors.dates');
            } elseif (Time::createFromFormat(self::DATETIME_INPUT, $input['ends_at'])->isBefore(Time::now())) {
                $errors['ends_at'] = lang('Wishlist.offer.errors.past');
            }
        }

        if ($errors !== [] || $type === null) {
            throw WishlistException::withErrors($errors);
        }

        return [
            'code'  => $input['code'] === '' ? null : $input['code'],
            'type'  => $type->value,
            'value' => $type === DiscountType::Percentage
                ? (int) DiscountMath::percentToBasisPoints($input['percent'])
                : Money::toCents($input['amount']),
            'scope'                    => DiscountScope::Products->value,
            'min_goods_gross'          => null,
            'starts_at'                => self::dateTime($input['starts_at']),
            'ends_at'                  => self::dateTime($input['ends_at']),
            'usage_limit'              => $input['usage_limit'] === '' ? null : (int) $input['usage_limit'],
            'usage_limit_per_customer' => $input['usage_limit_per_customer'] === '' ? null : (int) $input['usage_limit_per_customer'],
            'first_order_only'         => 0,
            'logged_in_only'           => $input['logged_in_only'] === '1' ? 1 : 0,
            'is_active'                => 1,
        ];
    }

    /**
     * The discount's name per locale, from the product's name in it.
     *
     * @return array<string, string> locale => name; empty when the product does not exist
     */
    private function names(int $productId): array
    {
        $rows = db_connect()->table('product_translations t')
            ->select('t.locale, t.name')
            ->join('products p', 'p.id = t.product_id')
            ->where('t.product_id', $productId)
            ->where('p.deleted_at')
            ->get()
            ->getResultArray();

        $names = [];

        foreach ($rows as $row) {
            $locale = (string) $row['locale'];

            if (in_array($locale, config('App')->supportedLocales, true)) {
                $names[$locale] = mb_substr(lang('Wishlist.offer.discountName', [(string) $row['name']], $locale), 0, 100);
            }
        }

        return $names;
    }

    private static function dateTime(string $value): ?string
    {
        return $value === '' ? null : Time::createFromFormat(self::DATETIME_INPUT, $value)->format('Y-m-d H:i:00');
    }
}
