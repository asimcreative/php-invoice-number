<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Laravel;

use AsimCreative\InvoiceNumber\InvoiceNumberGenerator;
use AsimCreative\InvoiceNumber\InvoiceNumbers;
use AsimCreative\InvoiceNumber\Store\PdoSequenceStore;
use AsimCreative\InvoiceNumber\Store\SequenceStore;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\ServiceProvider;

/**
 * Optional Laravel integration. It is registered through package discovery,
 * so it only runs inside a Laravel application; the rest of the package does
 * not depend on Laravel at all.
 */
final class InvoiceNumberServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/invoice-number.php', 'invoice-number');

        $this->app->singleton(SequenceStore::class, static function (Application $app): SequenceStore {
            $config = $app->make(Config::class);
            $db = $app->make(ConnectionResolverInterface::class);
            $connection = $config->get('invoice-number.connection');

            // Resolve the PDO on every call so reconnects (queue workers,
            // Octane) are picked up and DB::transaction() is joined.
            return new PdoSequenceStore(
                static fn () => $db->connection($connection)->getPdo(),
                // The migration goes through the schema builder, which adds the
                // connection's table prefix; the store writes its own SQL.
                self::prefixed(
                    $db->connection($connection)->getTablePrefix(),
                    (string) $config->get('invoice-number.table', 'invoice_sequences'),
                ),
            );
        });

        $this->app->singleton(InvoiceNumbers::class, static function (Application $app): InvoiceNumbers {
            $config = $app->make(Config::class);

            return new InvoiceNumbers(
                $app->make(SequenceStore::class),
                (array) $config->get('invoice-number.series', []),
                $config->get('invoice-number.default'),
                (string) ($config->get('invoice-number.timezone') ?? $config->get('app.timezone', 'UTC')),
            );
        });

        $this->app->bind(
            InvoiceNumberGenerator::class,
            static fn (Application $app): InvoiceNumberGenerator => $app->make(InvoiceNumbers::class)->generator(),
        );
    }

    /**
     * Adds the prefix to the table name, after the schema in "schema.table".
     */
    private static function prefixed(string $prefix, string $table): string
    {
        $dot = strrpos($table, '.');

        return $dot === false
            ? $prefix.$table
            : substr($table, 0, $dot + 1).$prefix.substr($table, $dot + 1);
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../../config/invoice-number.php' => $this->app->configPath('invoice-number.php'),
        ], 'invoice-number-config');

        $this->publishesMigrations([
            __DIR__.'/../../database/migrations' => $this->app->databasePath('migrations'),
        ], 'invoice-number-migrations');

        if ((bool) $this->app->make(Config::class)->get('invoice-number.load_migrations', true)) {
            $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');
        }
    }
}
