<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Tests\Laravel;

use AsimCreative\InvoiceNumber\InvoiceNumberGenerator;
use AsimCreative\InvoiceNumber\InvoiceNumbers;
use AsimCreative\InvoiceNumber\Laravel\Facades\InvoiceNumber;
use AsimCreative\InvoiceNumber\Laravel\InvoiceNumberServiceProvider;
use AsimCreative\InvoiceNumber\Store\PdoSequenceStore;
use AsimCreative\InvoiceNumber\Store\SequenceStore;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase;
use RuntimeException;

final class LaravelIntegrationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [InvoiceNumberServiceProvider::class];
    }

    /**
     * @return array<string, class-string>
     */
    protected function getPackageAliases($app): array
    {
        return ['InvoiceNumber' => InvoiceNumber::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $app['config']->set('app.timezone', 'Asia/Karachi');
    }

    public function test_migration_creates_the_counters_table(): void
    {
        $this->assertTrue(Schema::hasTable('invoice_sequences'));
        $this->assertTrue(Schema::hasColumns('invoice_sequences', ['series', 'period', 'last_number', 'updated_at']));
    }

    public function test_container_bindings(): void
    {
        $this->assertInstanceOf(PdoSequenceStore::class, $this->app->make(SequenceStore::class));
        $this->assertSame($this->app->make(InvoiceNumbers::class), $this->app->make(InvoiceNumbers::class));
        $this->assertSame(
            $this->app->make(InvoiceNumbers::class)->generator(),
            $this->app->make(InvoiceNumberGenerator::class),
        );
    }

    public function test_facade_hands_out_numbers_from_configured_series(): void
    {
        $at = new DateTimeImmutable('2026-12-16 10:00', new \DateTimeZone('Asia/Karachi'));

        $this->assertSame('INV-2026-00001', InvoiceNumber::next(at: $at));
        $this->assertSame('INV-2026-00002', InvoiceNumber::next('invoice', at: $at));
        $this->assertSame('INV/2026-27/0001', InvoiceNumber::next('fiscal_invoice', at: $at));
        $this->assertSame('ORD-2612-0001', InvoiceNumber::next('order', at: $at));
        $this->assertSame('POS/2026-27/0002', InvoiceNumber::next('fiscal_invoice', ['PREFIX' => 'POS'], $at));

        $this->assertSame(2, (int) DB::table('invoice_sequences')->where('series', 'invoice')->value('last_number'));
    }

    public function test_series_use_the_app_timezone_by_default(): void
    {
        $this->assertSame('Asia/Karachi', InvoiceNumber::series('invoice')->timezone->getName());
    }

    public function test_package_timezone_overrides_the_app_timezone(): void
    {
        $this->app['config']->set('invoice-number.timezone', 'UTC');
        $this->app->forgetInstance(InvoiceNumbers::class);
        InvoiceNumber::clearResolvedInstances();

        $this->assertSame('UTC', InvoiceNumber::series('invoice')->timezone->getName());
    }

    public function test_numbers_roll_back_with_the_surrounding_db_transaction(): void
    {
        $at = new DateTimeImmutable('2026-12-16 10:00');

        try {
            DB::transaction(function () use ($at): void {
                InvoiceNumber::next('invoice', at: $at);

                throw new RuntimeException('Saving the invoice failed.');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame('INV-2026-00001', InvoiceNumber::next('invoice', at: $at));
    }

    public function test_numbers_are_kept_when_the_transaction_commits(): void
    {
        $at = new DateTimeImmutable('2026-12-16 10:00');

        $number = DB::transaction(fn () => InvoiceNumber::next('invoice', at: $at));

        $this->assertSame('INV-2026-00001', $number);
        $this->assertSame('INV-2026-00002', InvoiceNumber::peek('invoice', at: $at));
    }

    public function test_bundled_migration_is_registered_with_the_migrator(): void
    {
        $this->assertSame('invoice_sequences', config('invoice-number.table'));
        $this->assertStringContainsString(
            'create_invoice_sequences_table',
            implode(',', array_keys($this->app['migrator']->getMigrationFiles($this->app['migrator']->paths()))),
        );
    }
}
