<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Models;

use CodeIgniter\I18n\Time;
use CodeIgniter\Model;
use DateTimeInterface;
use IgniterShop\Catalog\Entities\PriceHistoryEntry;
use RuntimeException;

/**
 * Append-only: rows are written by ProductVariantModel whenever a price
 * changes, and never edited.
 */
class PriceHistoryModel extends Model
{
    protected $table         = 'price_history';
    protected $primaryKey    = 'id';
    protected $returnType    = PriceHistoryEntry::class;
    protected $useTimestamps = true;
    protected $updatedField  = '';
    protected $allowedFields = [
        'variant_id',
        'price_gross',
        'valid_from',
    ];
    protected $validationRules = [
        'variant_id'  => 'required|is_natural_no_zero',
        'price_gross' => 'required|is_natural',
        'valid_from'  => 'required|valid_date[Y-m-d H:i:s]',
    ];

    /**
     * Records a price from a moment on, unless it is the price already in
     * force (re-saving a variant must not reset its Omnibus window).
     */
    public function record(int $variantId, int $priceGross, DateTimeInterface $validFrom): void
    {
        $latest = $this->latestFor($variantId);

        if ($latest instanceof PriceHistoryEntry && $latest->price_gross === $priceGross) {
            return;
        }

        $saved = $this->insert([
            'variant_id'  => $variantId,
            'price_gross' => $priceGross,
            'valid_from'  => self::toDateTime($validFrom),
        ]);

        if ($saved === false) {
            throw new RuntimeException(implode(' ', $this->errors()));
        }
    }

    public function latestFor(int $variantId): ?PriceHistoryEntry
    {
        /** @var PriceHistoryEntry|null $entry */
        $entry = $this->where('variant_id', $variantId)
            ->orderBy('valid_from', 'DESC')
            ->orderBy('id', 'DESC')
            ->first();

        return $entry;
    }

    /**
     * What the Omnibus lookup needs for a window [from, until): the entry in
     * force at `from` plus every entry that started inside the window.
     *
     * @return list<array{price_gross: int, valid_from: Time}>
     */
    public function entriesForWindow(int $variantId, DateTimeInterface $from, DateTimeInterface $until): array
    {
        $fromString  = self::toDateTime($from);
        $untilString = self::toDateTime($until);

        /** @var list<PriceHistoryEntry> $entries */
        $entries = $this->where('variant_id', $variantId)
            ->where('valid_from >', $fromString)
            ->where('valid_from <', $untilString)
            ->orderBy('valid_from', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        /** @var PriceHistoryEntry|null $inForce */
        $inForce = $this->where('variant_id', $variantId)
            ->where('valid_from <=', $fromString)
            ->orderBy('valid_from', 'DESC')
            ->orderBy('id', 'DESC')
            ->first();

        if ($inForce instanceof PriceHistoryEntry) {
            array_unshift($entries, $inForce);
        }

        return array_map(
            static fn (PriceHistoryEntry $entry): array => [
                'price_gross' => $entry->price_gross,
                'valid_from'  => $entry->valid_from,
            ],
            $entries,
        );
    }

    /**
     * The Omnibus windows of many variants in one query, each window
     * ending when the variant's current price took effect: the entries
     * from the one in force a day before the window opens up to the
     * current one, oldest first. The extra day keeps the set a superset of
     * what entriesForWindow() returns whatever the DST shifts in between;
     * LowestPriorPrice::find() picks the exact window from it.
     *
     * @param list<int> $variantIds
     *
     * @return array<int, array{until: Time, entries: list<array{price_gross: int, valid_from: Time}>}> variant id => window; variants without history are left out
     */
    public function windowsBeforeCurrent(array $variantIds, int $days): array
    {
        if ($variantIds === []) {
            return [];
        }

        $db      = $this->db;
        $margin  = $days + 1;
        $current = $db->table('price_history')
            ->select('variant_id')
            ->selectMax('valid_from', 'current_from')
            ->whereIn('variant_id', $variantIds)
            ->groupBy('variant_id');
        $startFrom = $db->table('price_history s')
            ->selectMax('s.valid_from')
            ->where('s.variant_id = c.variant_id', null, false)
            ->where('s.valid_from <= c.current_from - INTERVAL ' . $margin . ' DAY', null, false);
        $bounds = $db->newQuery()
            ->fromSubquery($current, 'c')
            ->select('c.variant_id, c.current_from')
            ->selectSubquery($startFrom, 'start_from');

        $rows = $db->newQuery()
            ->fromSubquery($bounds, 'w')
            ->select('h.variant_id, h.price_gross, h.valid_from, w.current_from')
            ->join('price_history h', 'h.variant_id = w.variant_id')
            ->where('h.valid_from <= w.current_from', null, false)
            ->groupStart()
            ->where('w.start_from')
            ->orWhere('h.valid_from >= w.start_from', null, false)
            ->groupEnd()
            ->orderBy('h.variant_id', 'ASC')
            ->orderBy('h.valid_from', 'ASC')
            ->orderBy('h.id', 'ASC')
            ->get()
            ->getResultArray();

        $windows = [];

        foreach ($rows as $row) {
            $variantId = (int) $row['variant_id'];
            $windows[$variantId] ??= ['until' => Time::parse((string) $row['current_from']), 'entries' => []];
            $windows[$variantId]['entries'][] = [
                'price_gross' => (int) $row['price_gross'],
                'valid_from'  => Time::parse((string) $row['valid_from']),
            ];
        }

        return $windows;
    }

    /**
     * A moment as a DATETIME string in the app timezone.
     */
    public static function toDateTime(DateTimeInterface $moment): string
    {
        return Time::createFromInstance($moment)
            ->setTimezone(config('App')->appTimezone)
            ->toDateTimeString();
    }
}
