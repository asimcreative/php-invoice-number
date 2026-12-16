<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Store;

use AsimCreative\InvoiceNumber\Exception\SequenceStoreException;

/**
 * Keeps one counter per series and period.
 *
 * Implementations must make next() atomic: two concurrent callers asking for
 * the same series and period must never receive the same value.
 */
interface SequenceStore
{
    /**
     * Increment the counter and return the new value. The first call for a
     * series and period returns $start.
     *
     * @throws SequenceStoreException
     */
    public function next(string $series, string $period, int $start = 1): int;

    /**
     * The last value handed out, or null when the counter has not been used.
     */
    public function current(string $series, string $period): ?int;

    /**
     * Remove the counter so the next call starts again from $start.
     */
    public function reset(string $series, string $period): void;
}
