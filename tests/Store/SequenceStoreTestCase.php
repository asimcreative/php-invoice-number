<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Tests\Store;

use AsimCreative\InvoiceNumber\Store\SequenceStore;
use PHPUnit\Framework\TestCase;

/**
 * Behaviour every SequenceStore implementation must share.
 */
abstract class SequenceStoreTestCase extends TestCase
{
    abstract protected function createStore(): SequenceStore;

    public function test_first_value_is_the_start_value(): void
    {
        $store = $this->createStore();

        $this->assertSame(1, $store->next('invoice', 'Y2026'));
        $this->assertSame(1, $this->createStoreSharingState($store)->current('invoice', 'Y2026'));
    }

    public function test_values_increase_by_one(): void
    {
        $store = $this->createStore();

        $this->assertSame([1, 2, 3], [
            $store->next('invoice', 'all'),
            $store->next('invoice', 'all'),
            $store->next('invoice', 'all'),
        ]);
    }

    public function test_custom_start_value_applies_only_to_the_first_call(): void
    {
        $store = $this->createStore();

        $this->assertSame(1000, $store->next('invoice', 'all', 1000));
        $this->assertSame(1001, $store->next('invoice', 'all', 1000));
        $this->assertSame(1002, $store->next('invoice', 'all', 5));
    }

    public function test_zero_is_a_valid_start_value(): void
    {
        $store = $this->createStore();

        $this->assertSame(0, $store->next('invoice', 'all', 0));
        $this->assertSame(1, $store->next('invoice', 'all', 0));
    }

    public function test_periods_and_series_are_independent(): void
    {
        $store = $this->createStore();

        $store->next('invoice', 'Y2026');
        $store->next('invoice', 'Y2026');

        $this->assertSame(1, $store->next('invoice', 'Y2027'));
        $this->assertSame(1, $store->next('order', 'Y2026'));
        $this->assertSame(3, $store->next('invoice', 'Y2026'));
    }

    public function test_current_is_null_until_used(): void
    {
        $store = $this->createStore();

        $this->assertNull($store->current('invoice', 'all'));

        $store->next('invoice', 'all');
        $store->next('invoice', 'all');

        $this->assertSame(2, $store->current('invoice', 'all'));
    }

    public function test_reset_starts_the_counter_again(): void
    {
        $store = $this->createStore();

        $store->next('invoice', 'all');
        $store->next('invoice', 'all');
        $store->reset('invoice', 'all');

        $this->assertNull($store->current('invoice', 'all'));
        $this->assertSame(1, $store->next('invoice', 'all'));
    }

    /**
     * Stores backed by shared storage return a second instance here, to prove
     * the state really is persisted. In-memory stores return themselves.
     */
    protected function createStoreSharingState(SequenceStore $store): SequenceStore
    {
        return $store;
    }
}
