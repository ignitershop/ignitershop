<?php

declare(strict_types=1);

namespace IgniterShop\Feeds\Data;

use CodeIgniter\I18n\Time;

/**
 * The last generation of a feed, kept as JSON next to the file.
 */
final readonly class FeedRun
{
    /**
     * @param int                                                      $generatedAt Unix time
     * @param array<string, array{count: int, examples: list<string>}> $skipped     reason => count and some SKUs
     */
    public function __construct(
        public string $id,
        public int $generatedAt,
        public int $items,
        public array $skipped,
        public float $seconds,
    ) {
    }

    public function generatedAt(): Time
    {
        return Time::createFromTimestamp($this->generatedAt, app_timezone());
    }

    public function skippedCount(): int
    {
        return array_sum(array_column($this->skipped, 'count'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'           => $this->id,
            'generated_at' => $this->generatedAt,
            'items'        => $this->items,
            'skipped'      => $this->skipped,
            'seconds'      => $this->seconds,
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        if (! isset($data['id'], $data['generated_at'], $data['items']) || ! is_string($data['id']) || ! is_int($data['generated_at']) || ! is_int($data['items'])) {
            return null;
        }

        $skipped = [];

        foreach (is_array($data['skipped'] ?? null) ? $data['skipped'] : [] as $reason => $entry) {
            if (is_string($reason) && is_array($entry) && is_int($entry['count'] ?? null)) {
                $skipped[$reason] = [
                    'count'    => $entry['count'],
                    'examples' => array_values(array_filter(is_array($entry['examples'] ?? null) ? $entry['examples'] : [], is_string(...))),
                ];
            }
        }

        return new self($data['id'], $data['generated_at'], $data['items'], $skipped, is_numeric($data['seconds'] ?? null) ? (float) $data['seconds'] : 0.0);
    }
}
