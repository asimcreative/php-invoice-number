<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Tests\Fixtures;

use PDO;
use PDOStatement;
use RuntimeException;

/**
 * A PDO that answers the statements PdoSequenceStore sends to MySQL with
 * MySQL's documented affected-rows semantics, so the MySQL code path can be
 * tested without a MySQL server.
 *
 * With $foundRows (PDO::MYSQL_ATTR_FOUND_ROWS) MySQL reports matched rows
 * instead of changed rows: an INSERT ... ON DUPLICATE KEY UPDATE that leaves
 * an existing row unchanged returns 1 instead of 0.
 *
 * $beforeFirstInsert runs once, right before the first INSERT, to simulate
 * another process creating the counter row in between.
 */
final class MySqlEmulatingPdo extends PDO
{
    /** @var array<string, int> */
    public array $rows = [];

    /** @var (\Closure(self): void)|null */
    public ?\Closure $beforeFirstInsert = null;

    private bool $inTransaction = false;

    public function __construct(public readonly bool $foundRows)
    {
        parent::__construct('sqlite::memory:');
    }

    public function getAttribute(int $attribute): mixed
    {
        return $attribute === PDO::ATTR_DRIVER_NAME ? 'mysql' : parent::getAttribute($attribute);
    }

    public function beginTransaction(): bool
    {
        return $this->inTransaction = true;
    }

    public function commit(): bool
    {
        $this->inTransaction = false;

        return true;
    }

    public function rollBack(): bool
    {
        $this->inTransaction = false;

        return true;
    }

    public function inTransaction(): bool
    {
        return $this->inTransaction;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->beforeFirstInsert !== null && str_starts_with($query, 'INSERT')) {
            $callback = $this->beforeFirstInsert;
            $this->beforeFirstInsert = null;
            $callback($this);
        }

        return new MySqlEmulatingStatement($this, preg_replace('/\s+/', ' ', $query));
    }
}

/**
 * @internal
 */
final class MySqlEmulatingStatement extends PDOStatement
{
    private int $affected = 0;

    private int|false $column = false;

    public function __construct(private readonly MySqlEmulatingPdo $pdo, private readonly string $sql) {}

    public function execute(?array $params = null): bool
    {
        $params ??= [];
        $sql = $this->sql;

        if (str_starts_with($sql, 'UPDATE')) {
            [, $series, $period] = $params;
            $key = $series.'|'.$period;
            $this->affected = isset($this->pdo->rows[$key]) ? 1 : 0;

            if ($this->affected === 1) {
                $this->pdo->rows[$key]++;
            }
        } elseif (str_starts_with($sql, 'INSERT')) {
            [$series, $period, $start] = $params;
            $key = $series.'|'.$period;

            if (! isset($this->pdo->rows[$key])) {
                $this->pdo->rows[$key] = (int) $start;
                $this->affected = 1;
            } elseif (str_contains($sql, 'last_number = last_number + 1')) {
                $this->pdo->rows[$key]++;
                $this->affected = 2;
            } elseif (str_contains($sql, 'ON DUPLICATE KEY UPDATE')) {
                // Row left unchanged: 0 changed rows, but 1 matched row with FOUND_ROWS.
                $this->affected = $this->pdo->foundRows ? 1 : 0;
            } else {
                throw new RuntimeException("Unexpected statement: {$sql}");
            }
        } elseif (str_starts_with($sql, 'SELECT last_number')) {
            [$series, $period] = $params;
            $this->column = $this->pdo->rows[$series.'|'.$period] ?? false;
        } else {
            throw new RuntimeException("Unexpected statement: {$sql}");
        }

        return true;
    }

    public function rowCount(): int
    {
        return $this->affected;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->column;
    }
}
