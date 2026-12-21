<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Tests\Laravel;

use AsimCreative\InvoiceNumber\InvoiceNumbers;
use AsimCreative\InvoiceNumber\Laravel\InvoiceNumberServiceProvider;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\TestCase;

/**
 * A connection with a table prefix, as in config/database.php 'prefix' => 'app_'.
 */
final class TablePrefixTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [InvoiceNumberServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => 'app_',
        ]);
    }

    public function test_the_store_uses_the_table_the_migration_created(): void
    {
        $numbers = $this->app->make(InvoiceNumbers::class);
        $at = new DateTimeImmutable('2026-12-16 10:00');

        $this->assertSame('INV-2026-00001', $numbers->next('invoice', at: $at));
        $this->assertSame('INV-2026-00002', $numbers->next('invoice', at: $at));
        $this->assertSame(2, (int) DB::table('invoice_sequences')->value('last_number'));
    }

    public function test_the_prefix_goes_after_the_schema_name(): void
    {
        // SQLite calls its own schema "main".
        $this->app['config']->set('invoice-number.table', 'main.invoice_sequences');

        $number = $this->app->make(InvoiceNumbers::class)->next('invoice', at: new DateTimeImmutable('2026-12-16 10:00'));

        $this->assertSame('INV-2026-00001', $number);
        $this->assertSame(1, (int) DB::table('invoice_sequences')->value('last_number'));
    }
}
