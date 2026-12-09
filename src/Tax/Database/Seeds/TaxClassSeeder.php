<?php

declare(strict_types=1);

namespace IgniterShop\Tax\Database\Seeds;

use CodeIgniter\Database\Seeder;
use CodeIgniter\I18n\Time;
use DateTimeImmutable;
use Override;

/**
 * The tax classes of a shop. Every product belongs to one, so a shop needs
 * at least the class `standard` before its first product.
 *
 * The platform knows no country's rates: this seeder creates `standard`
 * with a rate of 0 %, which fits a seller who charges no tax. A country
 * pack (or the installation) extends the seeder with the real rates in
 * rates() and puts its class under the key `tax` of
 * IgniterShop\Core\Config\Install::$seeders.
 *
 * Insert-only: a row that already exists (same code and valid_from) is left
 * alone, so running the seeder again never touches a rate edited in the
 * database. A row added later for a class (the law changed its rate) ends
 * the rate still open before it. The zero-rate default is only created
 * while the shop has no tax class at all.
 */
class TaxClassSeeder extends Seeder
{
    /**
     * The code of the class new products get unless another is chosen.
     */
    public const string STANDARD = 'standard';

    #[Override]
    public function run(): void
    {
        $now = Time::now()->toDateTimeString();

        foreach ($this->rates() as $rate) {
            $exists = $this->db->table('tax_classes')
                ->where('code', $rate['code'])
                ->where('valid_from', $rate['valid_from'])
                ->countAllResults() > 0;

            if ($exists) {
                continue;
            }

            // A later rate of a class ends the one still open before it,
            // the way a change of rate in the admin does, and a rate put
            // before a later one ends the day before that one starts.
            $this->db->table('tax_classes')
                ->where('code', $rate['code'])
                ->where('valid_from <', $rate['valid_from'])
                ->where('valid_to')
                ->update(['valid_to' => self::dayBefore($rate['valid_from']), 'updated_at' => $now]);

            $next = $this->db->table('tax_classes')
                ->selectMin('valid_from')
                ->where('code', $rate['code'])
                ->where('valid_from >', $rate['valid_from'])
                ->get()
                ->getRowArray()['valid_from'] ?? null;

            $this->db->table('tax_classes')->insert($rate + [
                'valid_to'   => is_string($next) ? self::dayBefore($next) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * The rows to create. `name` is a language key, `rate` a percentage
     * with two decimals, `valid_from` the first day the rate applies; a
     * change of a rate is another row with the same code and a later day.
     *
     * @return list<array{code: string, name: string, rate: string, valid_from: string}>
     */
    protected function rates(): array
    {
        if ($this->db->table('tax_classes')->countAllResults() > 0) {
            return [];
        }

        return [
            ['code' => self::STANDARD, 'name' => 'Tax.classes.standard', 'rate' => '0.00', 'valid_from' => '2000-01-01'],
        ];
    }

    private static function dayBefore(string $date): string
    {
        return (new DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d');
    }
}
