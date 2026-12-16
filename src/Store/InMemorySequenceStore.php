<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Store;

/**
 * Keeps counters in a PHP array. Values disappear at the end of the request,
 * so use it for tests, previews and scripts, never for real invoices.
 */
final class InMemorySequenceStore implements SequenceStore
{
    /**
     * @var array<string, array<string, int>>
     */
    private array $counters = [];

    /**
     * @param  array<string, array<string, int>>  $counters  Optional initial state: [series => [period => last value]].
     */
    public function __construct(array $counters = [])
    {
        $this->counters = $counters;
    }

    public function next(string $series, string $period, int $start = 1): int
    {
        $value = isset($this->counters[$series][$period])
            ? $this->counters[$series][$period] + 1
            : $start;

        return $this->counters[$series][$period] = $value;
    }

    public function current(string $series, string $period): ?int
    {
        return $this->counters[$series][$period] ?? null;
    }

    public function reset(string $series, string $period): void
    {
        unset($this->counters[$series][$period]);
    }

    /**
     * @return array<string, array<string, int>>
     */
    public function all(): array
    {
        return $this->counters;
    }
}
