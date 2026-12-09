<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Services;

use CodeIgniter\Database\BaseConnection;
use IgniterShop\Audit\Services\AuditLogger;
use IgniterShop\Discounts\Entities\Discount;
use IgniterShop\Discounts\Enums\DiscountScope;
use IgniterShop\Discounts\Exceptions\DiscountValidationException;
use IgniterShop\Discounts\Models\DiscountModel;
use IgniterShop\Discounts\Models\DiscountTranslationModel;
use Throwable;

/**
 * Creates and edits discounts for the admin: the rule, its names per
 * locale and its categories or products, in one transaction. The rule and
 * its names go through their models, so the Audit domain logs each
 * change; a change of the targets is logged here.
 *
 * Coupon codes are stored in upper case and unique; targets must exist
 * and match the scope (a whole-order discount has none).
 *
 * @internal
 * @no-final mocked in tests
 */
class DiscountAdmin
{
    /**
     * Fields of a discount row this service writes.
     */
    public const array FIELDS = [
        'code', 'type', 'value', 'scope', 'min_goods_gross', 'starts_at', 'ends_at',
        'usage_limit', 'usage_limit_per_customer', 'first_order_only', 'logged_in_only', 'is_active',
    ];

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private readonly BaseConnection $db;

    private readonly DiscountModel $discounts;
    private readonly DiscountTranslationModel $translations;

    public function __construct(?DiscountModel $discounts = null, ?DiscountTranslationModel $translations = null)
    {
        $this->db           = db_connect();
        $this->discounts    = $discounts ?? model(DiscountModel::class, false);
        $this->translations = $translations ?? model(DiscountTranslationModel::class, false);
    }

    /**
     * @param array<string, mixed>                              $row     see FIELDS
     * @param array<string, string>                             $names   locale => name
     * @param array{categories: list<int>, products: list<int>} $targets
     *
     * @throws DiscountValidationException
     */
    public function create(array $row, array $names, array $targets): int
    {
        return $this->transaction(function () use ($row, $names, $targets): int {
            $data = $this->discountRow($row, null);
            $this->assertTargets($data['scope'], $targets);
            $id = $this->discounts->insert($data);

            if ($id === false) {
                throw DiscountValidationException::withErrors($this->discounts->errors());
            }

            $this->saveNames((int) $id, $names);
            $this->saveTargets((int) $id, $data['scope'], $targets);

            return (int) $id;
        });
    }

    /**
     * @param array<string, mixed>                              $row     see FIELDS
     * @param array<string, string>                             $names   locale => name
     * @param array{categories: list<int>, products: list<int>} $targets
     *
     * @throws DiscountValidationException
     */
    public function update(Discount $discount, array $row, array $names, array $targets): void
    {
        $this->transaction(function () use ($discount, $row, $names, $targets): int {
            $data = $this->discountRow($row, $discount->id);
            $this->assertTargets($data['scope'], $targets);

            if ($this->discounts->update($discount->id, $data) === false) {
                throw DiscountValidationException::withErrors($this->discounts->errors());
            }

            $this->saveNames($discount->id, $names);
            $this->saveTargets($discount->id, $data['scope'], $targets);

            return $discount->id;
        });
    }

    /**
     * Category and product ids of a discount.
     *
     * @return array{categories: list<int>, products: list<int>}
     */
    public function targets(int $discountId): array
    {
        return [
            'categories' => array_map(intval(...), array_column($this->db->table('discount_categories')->select('category_id')->where('discount_id', $discountId)->get()->getResultArray(), 'category_id')),
            'products'   => array_map(intval(...), array_column($this->db->table('discount_products')->select('product_id')->where('discount_id', $discountId)->get()->getResultArray(), 'product_id')),
        ];
    }

    /**
     * Categories in tree order for the category picker, in the current
     * locale (falling back to the default one): depth and the path of
     * names ("Home › Kitchen") the picker searches.
     *
     * @return list<array{id: int, name: string, depth: int, path: string}>
     */
    public function categoryRows(): array
    {
        $rows = $this->db->table('categories c')
            ->select('c.id, c.parent_id, COALESCE(t.name, td.name) AS name')
            ->join('category_translations t', 't.category_id = c.id AND t.locale = ' . $this->db->escape(service('request')->getLocale()), 'left')
            ->join('category_translations td', 'td.category_id = c.id AND td.locale = ' . $this->db->escape(config('App')->defaultLocale), 'left')
            ->orderBy('c.position', 'ASC')
            ->orderBy('c.id', 'ASC')
            ->get()
            ->getResultArray();

        $byParent = [];

        foreach ($rows as $row) {
            $byParent[(int) ($row['parent_id'] ?? 0)][] = $row;
        }

        $rows = [];
        $walk = static function (int $parentId, int $depth, array $path, array $names) use (&$walk, &$rows, $byParent): void {
            foreach ($byParent[$parentId] ?? [] as $row) {
                $id = (int) $row['id'];

                if (in_array($id, $path, true)) {
                    continue;
                }

                $name   = (string) ($row['name'] ?? '#' . $id);
                $rows[] = ['id' => $id, 'name' => $name, 'depth' => $depth, 'path' => implode(' › ', [...$names, $name])];
                $walk($id, $depth + 1, [...$path, $id], [...$names, $name]);
            }
        };
        $walk(0, 0, [], []);

        return $rows;
    }

    /**
     * Products that are not deleted, by name, as select options.
     *
     * @return array<int, string>
     */
    public function productOptions(): array
    {
        $rows = $this->db->table('products p')
            ->select('p.id, COALESCE(t.name, td.name) AS name')
            ->join('product_translations t', 't.product_id = p.id AND t.locale = ' . $this->db->escape(service('request')->getLocale()), 'left')
            ->join('product_translations td', 'td.product_id = p.id AND td.locale = ' . $this->db->escape(config('App')->defaultLocale), 'left')
            ->where('p.deleted_at')
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();

        $options = [];

        foreach ($rows as $row) {
            $options[(int) $row['id']] = (string) ($row['name'] ?? '#' . $row['id']);
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     *
     * @throws DiscountValidationException
     */
    private function discountRow(array $row, ?int $id): array
    {
        $data = array_intersect_key($row, array_flip(self::FIELDS));
        $code = isset($data['code']) && is_string($data['code']) ? strtoupper(trim($data['code'])) : '';

        $data['code']  = $code === '' ? null : $code;
        $scope         = DiscountScope::tryFrom((string) ($data['scope'] ?? ''));
        $data['scope'] = $scope instanceof DiscountScope ? $scope->value : DiscountScope::Order->value;

        if ($data['code'] !== null) {
            $taken = $this->db->table('discounts')->where('code', $data['code']);

            if ($id !== null) {
                $taken->where('id !=', $id);
            }

            if ($taken->countAllResults() > 0) {
                throw DiscountValidationException::withErrors(['code' => lang('Discounts.admin.validation.codeTaken')]);
            }
        }

        return $data;
    }

    /**
     * Writes each locale with a name; a locale left empty loses its name.
     * The default locale always needs one.
     *
     * @param array<string, string> $names
     *
     * @throws DiscountValidationException
     */
    private function saveNames(int $discountId, array $names): void
    {
        $default = config('App')->defaultLocale;

        if (trim($names[$default] ?? '') === '') {
            throw DiscountValidationException::withErrors(['names.' . $default => lang('Discounts.admin.validation.defaultName')]);
        }

        // Only the locales the form sent: a language switched off in the
        // shop keeps its texts until it is switched on again.
        foreach (array_intersect(config('App')->supportedLocales, array_keys($names)) as $locale) {
            $existing = $this->translations->where('discount_id', $discountId)->where('locale', $locale)->first();
            $name     = trim($names[$locale] ?? '');

            if ($name === '') {
                if ($existing !== null) {
                    $this->translations->delete($existing->id);
                }

                continue;
            }

            $data  = ['discount_id' => $discountId, 'locale' => $locale, 'name' => $name];
            $saved = $existing === null ? $this->translations->insert($data, false) : $this->translations->update($existing->id, $data);

            if ($saved === false) {
                throw DiscountValidationException::withErrors($this->translations->errors());
            }
        }
    }

    /**
     * A category or product scope needs targets that exist; checked before
     * anything is written.
     *
     * @param array{categories: list<int>, products: list<int>} $targets
     *
     * @throws DiscountValidationException
     */
    private function assertTargets(string $scope, array $targets): void
    {
        $categories = array_values(array_unique($targets['categories']));
        $products   = array_values(array_unique($targets['products']));

        if ($scope === DiscountScope::Categories->value && ($categories === [] || $this->db->table('categories')->whereIn('id', $categories)->countAllResults() !== count($categories))) {
            throw DiscountValidationException::withErrors(['category_ids' => lang('Discounts.admin.validation.targets')]);
        }

        if ($scope === DiscountScope::Products->value && ($products === [] || $this->db->table('products')->whereIn('id', $products)->countAllResults() !== count($products))) {
            throw DiscountValidationException::withErrors(['product_ids' => lang('Discounts.admin.validation.targets')]);
        }
    }

    /**
     * Replaces the categories and products; only the ones of the scope
     * are kept.
     *
     * @param array{categories: list<int>, products: list<int>} $targets
     */
    private function saveTargets(int $discountId, string $scope, array $targets): void
    {
        $categories = $scope === DiscountScope::Categories->value ? array_values(array_unique($targets['categories'])) : [];
        $products   = $scope === DiscountScope::Products->value ? array_values(array_unique($targets['products'])) : [];

        $before = $this->targets($discountId);
        sort($categories);
        sort($products);
        sort($before['categories']);
        sort($before['products']);

        if ($before === ['categories' => $categories, 'products' => $products]) {
            return;
        }

        $this->db->table('discount_categories')->where('discount_id', $discountId)->delete();
        $this->db->table('discount_products')->where('discount_id', $discountId)->delete();

        if ($categories !== []) {
            $this->db->table('discount_categories')->insertBatch(array_map(static fn (int $id): array => ['discount_id' => $discountId, 'category_id' => $id], $categories));
        }

        if ($products !== []) {
            $this->db->table('discount_products')->insertBatch(array_map(static fn (int $id): array => ['discount_id' => $discountId, 'product_id' => $id], $products));
        }

        (new AuditLogger())->log('discount.targets', 'discount', $discountId, AuditLogger::diff(
            ['categories' => implode(',', $before['categories']), 'products' => implode(',', $before['products'])],
            ['categories' => implode(',', $categories), 'products' => implode(',', $products)],
        ));
    }

    /**
     * All or nothing; query errors throw inside.
     *
     * @param callable(): int $callback
     */
    private function transaction(callable $callback): int
    {
        $outermost = $this->db->transDepth === 0;

        if ($outermost) {
            $this->db->transException(true);
        }

        $this->db->transBegin();

        try {
            $result = $callback();
            $this->db->transCommit();

            return $result;
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        } finally {
            if ($outermost) {
                $this->db->transException(false);
            }
        }
    }
}
