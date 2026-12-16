<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Tests\Store;

use AsimCreative\InvoiceNumber\Store\InMemorySequenceStore;
use AsimCreative\InvoiceNumber\Store\SequenceStore;

final class InMemorySequenceStoreTest extends SequenceStoreTestCase
{
    protected function createStore(): SequenceStore
    {
        return new InMemorySequenceStore();
    }

    public function test_initial_state_can_be_seeded(): void
    {
        $store = new InMemorySequenceStore(['invoice' => ['Y2026' => 41]]);

        $this->assertSame(42, $store->next('invoice', 'Y2026'));
        $this->assertSame(['invoice' => ['Y2026' => 42]], $store->all());
    }
}
