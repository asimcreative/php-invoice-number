<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Store;

use AsimCreative\InvoiceNumber\Exception\SequenceStoreException;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * Stores counters in a database table through PDO.
 *
 * Concurrency
 * -----------
 * next() increments the counter with a single
 *
 *     UPDATE <table> SET last_number = last_number + 1 WHERE series = ? AND period = ?
 *
 * inside a transaction and reads the new value back in the same transaction.
 * The UPDATE takes an exclusive row lock (InnoDB, PostgreSQL, SQL Server) or
 * the database write lock (SQLite) that is held until commit, so a second
 * caller blocks until the first one commits and then increments the committed
 * value. Two callers can never receive the same number.
 *
 * The first number of a new period is created with an insert that ignores
 * duplicates (INSERT ... ON CONFLICT DO NOTHING on PostgreSQL, INSERT OR
 * IGNORE on SQLite), so two processes racing to create the same row do not
 * fail either. On MySQL/MariaDB the row is created or incremented with one
 * INSERT ... ON DUPLICATE KEY UPDATE last_number = last_number + 1 and the
 * value is always read back, because the affected-rows count of that
 * statement changes meaning with PDO::MYSQL_ATTR_FOUND_ROWS.
 *
 * Transactions
 * ------------
 * - If the PDO connection is NOT in a transaction, next() opens and commits
 *   its own short transaction, retrying a few times on deadlocks and lock
 *   timeouts. Numbers are unique, but a number is lost if your code fails
 *   after calling next() (a gap).
 * - If the connection IS already in a transaction, next() joins it and does
 *   not commit. The row stays locked until you commit, and a rollback also
 *   rolls the counter back: numbering is gapless. Keep that transaction short,
 *   because every other caller of the same series waits for it.
 */
final class PdoSequenceStore implements SequenceStore
{
    private const RETRYABLE_SQLSTATES = ['40001', '40P01'];

    /**
     * Driver error codes worth retrying: MySQL lock wait timeout and
     * deadlock, SQLite "database is busy" and "database table is locked".
     */
    private const RETRYABLE_DRIVER_CODES = [
        'mysql' => [1205, 1213],
        'sqlite' => [5, 6],
    ];

    private ?string $driver = null;

    /**
     * @param  PDO|Closure(): PDO  $connection  A PDO instance, or a closure returning one. A closure
     *                                          is called once per operation, so reconnects are picked up
     *                                          and one operation never spans two connections. Return the
     *                                          connection your transaction runs on to get gapless numbers.
     */
    public function __construct(
        private readonly PDO|Closure $connection,
        private readonly string $table = 'invoice_sequences',
        private readonly int $maxAttempts = 3,
    ) {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $table) !== 1) {
            throw new InvalidArgumentException("Invalid table name [{$table}].");
        }

        if ($maxAttempts < 1) {
            throw new InvalidArgumentException('maxAttempts must be at least 1.');
        }
    }

    public function next(string $series, string $period, int $start = 1): int
    {
        $pdo = $this->pdo();

        if ($pdo->inTransaction()) {
            return $this->wrap(fn (): int => $this->increment($pdo, $series, $period, $start));
        }

        for ($attempt = 1; ; $attempt++) {
            try {
                $pdo->beginTransaction();
                $value = $this->increment($pdo, $series, $period, $start);
                $pdo->commit();

                return $value;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                if (! $e instanceof PDOException) {
                    throw $e;
                }

                if ($attempt < $this->maxAttempts && $this->isRetryable($pdo, $e)) {
                    usleep(random_int(5_000, 25_000) * $attempt);

                    continue;
                }

                throw new SequenceStoreException(
                    "Could not reserve the next number for [{$series}/{$period}]: {$e->getMessage()}",
                    0,
                    $e,
                );
            }
        }
    }

    public function current(string $series, string $period): ?int
    {
        return $this->wrap(function () use ($series, $period): ?int {
            $value = $this->execute(
                $this->pdo(),
                "SELECT last_number FROM {$this->table} WHERE series = ? AND period = ?",
                [$series, $period],
            )->fetchColumn();

            return $value === false ? null : (int) $value;
        });
    }

    public function reset(string $series, string $period): void
    {
        $this->wrap(fn () => $this->execute(
            $this->pdo(),
            "DELETE FROM {$this->table} WHERE series = ? AND period = ?",
            [$series, $period],
        ));
    }

    /**
     * Create the counters table if it does not exist. Laravel users can run
     * the bundled migration instead.
     */
    public function createTable(): void
    {
        $this->wrap(function (): void {
            $pdo = $this->pdo();
            $pdo->exec(self::createTableSql($this->driver($pdo), $this->table));
        });
    }

    /**
     * The CREATE TABLE statement for a PDO driver name (mysql, pgsql, sqlite, sqlsrv...).
     */
    public static function createTableSql(string $driver, string $table = 'invoice_sequences'): string
    {
        return match ($driver) {
            'mysql' => "CREATE TABLE IF NOT EXISTS {$table} (
                series VARCHAR(100) NOT NULL,
                period VARCHAR(50) NOT NULL,
                last_number BIGINT NOT NULL,
                updated_at DATETIME NULL,
                PRIMARY KEY (series, period)
            ) ENGINE=InnoDB",
            'pgsql' => "CREATE TABLE IF NOT EXISTS {$table} (
                series VARCHAR(100) NOT NULL,
                period VARCHAR(50) NOT NULL,
                last_number BIGINT NOT NULL,
                updated_at TIMESTAMP(0) NULL,
                PRIMARY KEY (series, period)
            )",
            'sqlsrv', 'dblib' => "IF OBJECT_ID(N'{$table}', N'U') IS NULL CREATE TABLE {$table} (
                series NVARCHAR(100) NOT NULL,
                period NVARCHAR(50) NOT NULL,
                last_number BIGINT NOT NULL,
                updated_at DATETIME2(0) NULL,
                PRIMARY KEY (series, period)
            )",
            default => "CREATE TABLE IF NOT EXISTS {$table} (
                series VARCHAR(100) NOT NULL,
                period VARCHAR(50) NOT NULL,
                last_number BIGINT NOT NULL,
                updated_at VARCHAR(19) NULL,
                PRIMARY KEY (series, period)
            )",
        };
    }

    private function increment(PDO $pdo, string $series, string $period, int $start): int
    {
        $now = $this->now();

        $updated = $this->execute(
            $pdo,
            "UPDATE {$this->table} SET last_number = last_number + 1, updated_at = ? WHERE series = ? AND period = ?",
            [$now, $series, $period],
        )->rowCount();

        if ($updated === 0 && $this->driver($pdo) === 'mysql') {
            // One statement that creates the row or increments it, and the
            // value is read back below. The affected-rows count of
            // ON DUPLICATE KEY UPDATE is not used: with
            // PDO::MYSQL_ATTR_FOUND_ROWS enabled it reports 1 for an existing
            // row as well, which would hand out $start twice.
            $this->execute(
                $pdo,
                "INSERT INTO {$this->table} (series, period, last_number, updated_at) VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE last_number = last_number + 1, updated_at = ?",
                [$series, $period, $start, $now, $now],
            );
        } elseif ($updated === 0) {
            if ($this->insertIfMissing($pdo, $series, $period, $start, $now)) {
                return $start;
            }

            // Another transaction created the row between our UPDATE and
            // INSERT; it is committed now, so increment it.
            $this->execute(
                $pdo,
                "UPDATE {$this->table} SET last_number = last_number + 1, updated_at = ? WHERE series = ? AND period = ?",
                [$now, $series, $period],
            );
        }

        $value = $this->execute(
            $pdo,
            "SELECT last_number FROM {$this->table} WHERE series = ? AND period = ?",
            [$series, $period],
        )->fetchColumn();

        if ($value === false) {
            throw new SequenceStoreException("Counter row for [{$series}/{$period}] disappeared during the update.");
        }

        return (int) $value;
    }

    /**
     * @return bool True when this call created the row.
     */
    private function insertIfMissing(PDO $pdo, string $series, string $period, int $start, string $now): bool
    {
        $columns = "{$this->table} (series, period, last_number, updated_at) VALUES (?, ?, ?, ?)";
        $params = [$series, $period, $start, $now];

        $sql = match ($this->driver($pdo)) {
            'pgsql' => "INSERT INTO {$columns} ON CONFLICT (series, period) DO NOTHING",
            'sqlite' => "INSERT OR IGNORE INTO {$columns}",
            default => null,
        };

        if ($sql !== null) {
            return $this->execute($pdo, $sql, $params)->rowCount() === 1;
        }

        try {
            $this->execute($pdo, "INSERT INTO {$columns}", $params);

            return true;
        } catch (PDOException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                return false;
            }

            throw $e;
        }
    }

    /**
     * @param  list<scalar|null>  $params
     */
    private function execute(PDO $pdo, string $sql, array $params): PDOStatement
    {
        $statement = $pdo->prepare($sql);

        if ($statement === false || $statement->execute($params) === false) {
            $info = $statement === false ? $pdo->errorInfo() : $statement->errorInfo();
            $exception = new PDOException((string) ($info[2] ?? 'Query failed.'));
            $exception->errorInfo = $info;

            throw $exception;
        }

        return $statement;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function wrap(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (PDOException $e) {
            throw new SequenceStoreException($e->getMessage(), 0, $e);
        }
    }

    private function isRetryable(PDO $pdo, PDOException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        return in_array($sqlState, self::RETRYABLE_SQLSTATES, true)
            || in_array($driverCode, self::RETRYABLE_DRIVER_CODES[$this->driver($pdo)] ?? [], true);
    }

    private function pdo(): PDO
    {
        if ($this->connection instanceof PDO) {
            return $this->connection;
        }

        $pdo = ($this->connection)();

        if (! $pdo instanceof PDO) {
            throw new SequenceStoreException('The connection resolver must return a PDO instance.');
        }

        return $pdo;
    }

    private function driver(PDO $pdo): string
    {
        return $this->driver ??= (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    private function now(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }
}
