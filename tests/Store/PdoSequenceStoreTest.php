<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Tests\Store;

use AsimCreative\InvoiceNumber\Exception\SequenceStoreException;
use AsimCreative\InvoiceNumber\InvoiceNumberGenerator;
use AsimCreative\InvoiceNumber\NumberSeries;
use AsimCreative\InvoiceNumber\ResetPolicy;
use AsimCreative\InvoiceNumber\Store\PdoSequenceStore;
use AsimCreative\InvoiceNumber\Store\SequenceStore;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

#[RequiresPhpExtension('pdo_sqlite')]
final class PdoSequenceStoreTest extends SequenceStoreTestCase
{
    private string $databaseFile;

    protected function setUp(): void
    {
        $this->databaseFile = tempnam(sys_get_temp_dir(), 'invoice-seq-').'.sqlite';
        (new PdoSequenceStore($this->connect()))->createTable();
    }

    protected function tearDown(): void
    {
        foreach ([$this->databaseFile, $this->databaseFile.'-journal', substr($this->databaseFile, 0, -7)] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    private function connect(int $busyTimeoutSeconds = 5): PDO
    {
        return new PDO('sqlite:'.$this->databaseFile, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => $busyTimeoutSeconds,
        ]);
    }

    protected function createStore(): SequenceStore
    {
        return new PdoSequenceStore($this->connect());
    }

    protected function createStoreSharingState(SequenceStore $store): SequenceStore
    {
        return new PdoSequenceStore($this->connect());
    }

    public function test_counters_survive_a_new_connection(): void
    {
        (new PdoSequenceStore($this->connect()))->next('invoice', 'Y2026');
        (new PdoSequenceStore($this->connect()))->next('invoice', 'Y2026');

        $this->assertSame(3, (new PdoSequenceStore($this->connect()))->next('invoice', 'Y2026'));
    }

    public function test_row_is_written_with_period_and_timestamp(): void
    {
        $pdo = $this->connect();
        (new PdoSequenceStore($pdo))->next('invoice', 'FY2026-2027@7', 100);

        $row = $pdo->query('SELECT series, period, last_number, updated_at FROM invoice_sequences')->fetch(PDO::FETCH_ASSOC);

        $this->assertSame('invoice', $row['series']);
        $this->assertSame('FY2026-2027@7', $row['period']);
        $this->assertSame(100, (int) $row['last_number']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $row['updated_at']);
    }

    public function test_store_commits_its_own_transaction(): void
    {
        $pdo = $this->connect();
        (new PdoSequenceStore($pdo))->next('invoice', 'all');

        $this->assertFalse($pdo->inTransaction());
        $this->assertSame(1, (new PdoSequenceStore($this->connect()))->current('invoice', 'all'));
    }

    public function test_joins_an_outer_transaction_and_rolls_back_with_it(): void
    {
        $pdo = $this->connect();
        $store = new PdoSequenceStore($pdo);
        $store->next('invoice', 'all');

        $pdo->beginTransaction();
        $this->assertSame(2, $store->next('invoice', 'all'));
        $this->assertTrue($pdo->inTransaction(), 'The store must not commit a transaction it did not open.');
        $pdo->rollBack();

        // The failed invoice did not consume a number: gapless numbering.
        $this->assertSame(2, $store->next('invoice', 'all'));
    }

    public function test_a_second_connection_waits_for_the_lock_held_by_the_first(): void
    {
        $first = $this->connect();
        $firstStore = new PdoSequenceStore($first);

        $impatient = new PdoSequenceStore($this->connect(busyTimeoutSeconds: 0), maxAttempts: 1);

        $first->beginTransaction();
        $this->assertSame(1, $firstStore->next('invoice', 'all'));

        try {
            $impatient->next('invoice', 'all');
            $this->fail('The second connection must not get a number while the first holds the lock.');
        } catch (SequenceStoreException $e) {
            $this->assertStringContainsString('locked', strtolower($e->getMessage()));
        }

        $first->commit();

        $this->assertSame(2, $impatient->next('invoice', 'all'));
    }

    public function test_parallel_processes_never_receive_the_same_number(): void
    {
        $workers = 4;
        $perWorker = 25;
        $script = __DIR__.'/../Fixtures/reserve-numbers.php';
        $autoload = dirname(__DIR__, 2).'/vendor/autoload.php';
        $processes = [];

        for ($i = 0; $i < $workers; $i++) {
            $process = proc_open(
                [PHP_BINARY, $script, $autoload, $this->databaseFile, (string) $perWorker],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
            );

            $this->assertIsResource($process);
            $processes[] = [$process, $pipes];
        }

        $numbers = [];

        foreach ($processes as [$process, $pipes]) {
            $output = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);

            $this->assertSame(0, proc_close($process), $errors ?: 'Worker failed.');

            foreach (array_filter(explode("\n", trim((string) $output))) as $line) {
                $numbers[] = (int) $line;
            }
        }

        sort($numbers);

        $this->assertCount($workers * $perWorker, $numbers);
        $this->assertSame(range(1, $workers * $perWorker), $numbers, 'Numbers must be unique and without gaps.');
    }

    public function test_generator_with_pdo_store_resets_by_fiscal_year(): void
    {
        $generator = new InvoiceNumberGenerator(new PdoSequenceStore($this->connect()));
        $series = new NumberSeries('invoice', 'INV/{FY}/{SEQ:4}', ResetPolicy::Fiscal, timezone: 'Asia/Karachi');

        $this->assertSame('INV/2025-26/0001', $generator->next($series, at: new DateTimeImmutable('2026-06-30 12:00')));
        $this->assertSame('INV/2025-26/0002', $generator->next($series, at: new DateTimeImmutable('2026-06-30 13:00')));
        $this->assertSame('INV/2026-27/0001', $generator->next($series, at: new DateTimeImmutable('2026-07-01 09:00')));
    }

    public function test_connection_can_be_resolved_lazily(): void
    {
        $calls = 0;
        $store = new PdoSequenceStore(function () use (&$calls): PDO {
            $calls++;

            return $this->connect();
        });

        $this->assertSame(0, $calls, 'Constructing the store must not open a connection.');
        $this->assertSame(1, $store->next('invoice', 'all'));
        $this->assertGreaterThan(0, $calls);
    }

    public function test_a_resolver_that_opens_a_new_connection_each_time_keeps_next_on_one_connection(): void
    {
        $calls = 0;
        $store = new PdoSequenceStore(function () use (&$calls): PDO {
            $calls++;

            return $this->connect();
        });

        $this->assertSame(1, $store->next('invoice', 'all'));
        $this->assertSame(2, $store->next('invoice', 'all'));

        // The transaction, the UPDATE and the SELECT must share a connection:
        // on separate ones two callers could read the same number.
        $this->assertSame(2, $calls);
    }

    public function test_resolver_must_return_a_pdo_instance(): void
    {
        $this->expectException(SequenceStoreException::class);

        (new PdoSequenceStore(fn () => 'not a pdo'))->next('invoice', 'all');
    }

    public function test_custom_table_name(): void
    {
        $pdo = $this->connect();
        $store = new PdoSequenceStore($pdo, 'billing_counters');
        $store->createTable();

        $this->assertSame(1, $store->next('invoice', 'all'));
        $this->assertSame('1', (string) $pdo->query('SELECT last_number FROM billing_counters')->fetchColumn());
    }

    public function test_missing_table_raises_a_store_exception(): void
    {
        $this->expectException(SequenceStoreException::class);

        (new PdoSequenceStore($this->connect(), 'nope'))->next('invoice', 'all');
    }

    public function test_unsafe_table_names_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PdoSequenceStore($this->connect(), 'counters; DROP TABLE users');
    }

    public function test_create_table_sql_is_available_per_driver(): void
    {
        $this->assertStringContainsString('ENGINE=InnoDB', PdoSequenceStore::createTableSql('mysql'));
        $this->assertStringContainsString('TIMESTAMP(0)', PdoSequenceStore::createTableSql('pgsql'));
        $this->assertStringContainsString('OBJECT_ID', PdoSequenceStore::createTableSql('sqlsrv'));
        $this->assertStringContainsString('PRIMARY KEY (series, period)', PdoSequenceStore::createTableSql('sqlite', 'x'));
    }
}
