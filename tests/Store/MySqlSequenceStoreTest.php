<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Tests\Store;

use AsimCreative\InvoiceNumber\Store\PdoSequenceStore;
use AsimCreative\InvoiceNumber\Store\SequenceStore;
use Closure;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

/**
 * Runs only against a real MySQL or MariaDB server, when
 * INVOICE_NUMBER_MYSQL_DSN is set (plus INVOICE_NUMBER_MYSQL_USER and
 * INVOICE_NUMBER_MYSQL_PASSWORD). The database must exist; the test creates
 * and empties a table called invoice_sequences_test in it.
 */
#[RequiresPhpExtension('pdo_mysql')]
final class MySqlSequenceStoreTest extends SequenceStoreTestCase
{
    private const TABLE = 'invoice_sequences_test';

    protected function setUp(): void
    {
        if ((string) getenv('INVOICE_NUMBER_MYSQL_DSN') === '') {
            $this->markTestSkipped('Set INVOICE_NUMBER_MYSQL_DSN to run the MySQL tests.');
        }

        $store = new PdoSequenceStore($this->connect(), self::TABLE);
        $store->createTable();
        $this->connect()->exec('DELETE FROM '.self::TABLE);
    }

    /**
     * @param  array<int, mixed>  $options
     */
    private function connect(array $options = [], string $class = PDO::class): PDO
    {
        return new $class(
            (string) getenv('INVOICE_NUMBER_MYSQL_DSN'),
            (string) getenv('INVOICE_NUMBER_MYSQL_USER'),
            (string) getenv('INVOICE_NUMBER_MYSQL_PASSWORD'),
            $options + [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }

    protected function createStore(): SequenceStore
    {
        return new PdoSequenceStore($this->connect(), self::TABLE);
    }

    protected function createStoreSharingState(SequenceStore $store): SequenceStore
    {
        return new PdoSequenceStore($this->connect(), self::TABLE);
    }

    public function test_row_created_by_another_connection_is_not_reused_with_found_rows(): void
    {
        // READ COMMITTED (no gap locks) lets the other connection insert the
        // row between our UPDATE and our INSERT.
        $pdo = $this->connect([PDO::MYSQL_ATTR_FOUND_ROWS => true], InsertHookPdo::class);
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');

        $other = new PdoSequenceStore($this->connect(), self::TABLE);
        $fromOther = null;

        $pdo->beforeFirstInsert = static function () use ($other, &$fromOther): void {
            $fromOther = $other->next('invoice', 'Y2026');
        };

        $ours = (new PdoSequenceStore($pdo, self::TABLE))->next('invoice', 'Y2026');

        $this->assertSame(1, $fromOther);
        $this->assertSame(2, $ours);
    }
}

/**
 * @internal
 */
final class InsertHookPdo extends PDO
{
    public ?Closure $beforeFirstInsert = null;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->beforeFirstInsert !== null && str_starts_with($query, 'INSERT')) {
            $callback = $this->beforeFirstInsert;
            $this->beforeFirstInsert = null;
            $callback();
        }

        return parent::prepare($query, $options);
    }
}
