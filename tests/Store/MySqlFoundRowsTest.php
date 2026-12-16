<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Tests\Store;

use AsimCreative\InvoiceNumber\Store\PdoSequenceStore;
use AsimCreative\InvoiceNumber\Tests\Fixtures\MySqlEmulatingPdo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

/**
 * The MySQL path must not depend on the affected-rows count, whose meaning
 * changes with PDO::MYSQL_ATTR_FOUND_ROWS. Runs against an emulation of
 * MySQL's documented behaviour; tests/Store/MySqlSequenceStoreTest.php runs
 * the same race against a real server when one is configured.
 */
#[RequiresPhpExtension('pdo_sqlite')]
final class MySqlFoundRowsTest extends TestCase
{
    /**
     * @return array<string, array{bool}>
     */
    public static function foundRows(): array
    {
        return ['FOUND_ROWS off' => [false], 'FOUND_ROWS on' => [true]];
    }

    #[DataProvider('foundRows')]
    public function test_first_number_of_a_period_is_the_start_value(bool $foundRows): void
    {
        $store = new PdoSequenceStore(new MySqlEmulatingPdo($foundRows));

        $this->assertSame(1, $store->next('invoice', 'Y2026'));
        $this->assertSame(2, $store->next('invoice', 'Y2026'));
    }

    #[DataProvider('foundRows')]
    public function test_a_row_created_by_another_process_in_between_is_incremented_not_reused(bool $foundRows): void
    {
        $pdo = new MySqlEmulatingPdo($foundRows);

        // Our UPDATE finds no row; before our INSERT runs, another process
        // creates the row and takes number 1.
        $pdo->beforeFirstInsert = static function (MySqlEmulatingPdo $pdo): void {
            $pdo->rows['invoice|Y2026'] = 1;
        };

        $this->assertSame(2, (new PdoSequenceStore($pdo))->next('invoice', 'Y2026'));
        $this->assertSame(2, $pdo->rows['invoice|Y2026']);
    }
}
