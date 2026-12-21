# PHP Invoice Number: race-safe sequential invoice numbers for PHP and Laravel

PHP Invoice Number is a free, open-source PHP 8.2+ library (with optional Laravel 12 and 13 integration) that generates formatted invoice and order numbers like `INV-2026-00042` or `KHI/2026-27/118` without duplicates: it resets the counter yearly, monthly, daily or by fiscal year, and keeps counters in your database with row locking. It is built by [Muhammad Asim Saleem](https://www.asimsaleem.dev).

[![CI](https://github.com/asimcreative/php-invoice-number/actions/workflows/ci.yml/badge.svg)](https://github.com/asimcreative/php-invoice-number/actions/workflows/ci.yml) [![Latest Version](https://img.shields.io/packagist/v/asimcreative/php-invoice-number.svg)](https://packagist.org/packages/asimcreative/php-invoice-number) [![Total Downloads](https://img.shields.io/packagist/dt/asimcreative/php-invoice-number.svg)](https://packagist.org/packages/asimcreative/php-invoice-number) [![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4.svg?style=flat-square&logo=php&logoColor=white)](https://www.php.net) [![Laravel](https://img.shields.io/badge/Laravel-12%20%7C%2013%20(optional)-FF2D20.svg?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com) [![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg?style=flat-square)](LICENSE)

```bash
composer require asimcreative/php-invoice-number
```

`"INV-" . ($lastId + 1)` works until two orders arrive in the same second, or the accountant asks for numbering that restarts every fiscal year. This package generates formatted numbers from a pattern, resets the counter yearly, monthly, daily or by fiscal year (Pakistan's July to June by default), and keeps the counters in your database with row locking so concurrent requests never get the same number.

```php
$series = new NumberSeries('invoice', 'INV-{YYYY}-{SEQ:5}', ResetPolicy::Yearly);

$generator->next($series); // INV-2026-00001
$generator->next($series); // INV-2026-00002
// ... on 1 January
$generator->next($series); // INV-2027-00001
```

## Features

- Formats with date tokens, fiscal year tokens, a padded sequence and your own tokens (`{PREFIX}`, `{BRANCH}`...).
- Reset never, yearly, monthly, daily or per fiscal year with a configurable start month.
- `SequenceStore` interface with a PDO implementation (SQLite and MySQL are tested; MariaDB, PostgreSQL and SQL Server are written for but not tested, see [Which databases are tested](#which-databases-are-tested)) and an in-memory store for tests.
- Gapless numbering when called inside your own database transaction.
- No dependencies. Optional Laravel service provider, facade and migration that only load inside Laravel.

## Requirements

- PHP 8.2+
- `ext-pdo` plus a driver for the PDO store
- Laravel 12 or 13 for the optional integration

## Installation

```bash
composer require asimcreative/php-invoice-number
```

## Format tokens

| Token | Example (5 Dec 2026, sequence 42) | Notes |
| --- | --- | --- |
| `{YYYY}` | `2026` | |
| `{YY}` | `26` | |
| `{MM}` | `12` | zero padded |
| `{M}` | `12` | no padding (`7` in July) |
| `{DD}` | `05` | zero padded |
| `{D}` | `5` | no padding |
| `{FY}` | `2026-27` | fiscal year label; `2026` when the fiscal year is the calendar year |
| `{FY:short}` | `26-27` | |
| `{FY:long}` | `2026-2027` | |
| `{FY:start}` | `2026` | calendar year the fiscal year starts in |
| `{FY:end}` | `2027` | calendar year the fiscal year ends in |
| `{SEQ}` | `42` | required, at least once |
| `{SEQ:5}` | `00042` | padded to 1-20 digits; longer numbers are never truncated |
| `{ANYTHING}` | | any other upper-case token comes from the context array or series defaults |

Context values are inserted as-is in a single pass, so a value such as `{YYYY}` is never expanded a second time. Lower-case text in braces is left untouched.

### Pakistan fiscal year

Pakistan's fiscal year runs from 1 July to 30 June. With the default start month of 7:

| Document date | `{FY}` | `{FY:short}` |
| --- | --- | --- |
| 30 June 2026 | `2025-26` | `25-26` |
| 1 July 2026 | `2026-27` | `26-27` |
| 1 January 2027 | `2026-27` | `26-27` |

Pass `fiscalStartMonth: 4` for an April to March year, `10` for October, or `1` for the calendar year.

## Usage (plain PHP)

```php
use AsimCreative\InvoiceNumber\InvoiceNumberGenerator;
use AsimCreative\InvoiceNumber\NumberSeries;
use AsimCreative\InvoiceNumber\ResetPolicy;
use AsimCreative\InvoiceNumber\Store\PdoSequenceStore;

$pdo = new PDO('mysql:host=127.0.0.1;dbname=shop', 'user', 'secret');

$store = new PdoSequenceStore($pdo);  // table "invoice_sequences"
$store->createTable();                 // once, or use your own migration tool

$generator = new InvoiceNumberGenerator($store);

$invoices = new NumberSeries(
    name: 'invoice',
    format: '{PREFIX}/{FY}/{SEQ:4}',
    reset: ResetPolicy::Fiscal,
    fiscalStartMonth: 7,
    defaults: ['PREFIX' => 'INV'],
    timezone: 'Asia/Karachi',
);

$generator->next($invoices);                        // INV/2026-27/0001
$generator->next($invoices, ['PREFIX' => 'KHI']);   // KHI/2026-27/0002
$generator->next($invoices, at: $invoiceDate);      // number for a specific document date
$generator->peek($invoices);                        // preview, does not reserve
```

Several series by name:

```php
use AsimCreative\InvoiceNumber\InvoiceNumbers;

$numbers = new InvoiceNumbers($store, [
    'invoice' => ['format' => 'INV-{YYYY}-{SEQ:5}', 'reset' => 'yearly'],
    'order' => ['format' => 'ORD-{YY}{MM}-{SEQ:4}', 'reset' => 'monthly'],
    'credit_note' => ['format' => 'CN-{SEQ:6}'],
], defaultSeries: 'invoice', timezone: 'Asia/Karachi');

$numbers->next();          // INV-2026-00001
$numbers->next('order');   // ORD-2612-0001
```

### Reset policies

| Policy | Counter restarts | Period key stored |
| --- | --- | --- |
| `ResetPolicy::Never` | never | `all` |
| `ResetPolicy::Yearly` | 1 January | `Y2026` |
| `ResetPolicy::Fiscal` | first day of the fiscal year | `FY2026-2027@7` |
| `ResetPolicy::Monthly` | first of the month | `M2026-12` |
| `ResetPolicy::Daily` | midnight | `D2026-12-16` |

The store keeps one counter per series name and period key. A new period simply starts a new row; old rows stay as history. Choose the reset policy to match the format: a `Yearly` reset with a format that has no year token produces duplicate-looking numbers in different years.

Dates are converted to the series timezone before the period is chosen, so an order placed at 20:00 UTC on 31 December counts as 1 January in Karachi.

## Stores

### `PdoSequenceStore`

```php
new PdoSequenceStore(PDO|Closure $connection, string $table = 'invoice_sequences', int $maxAttempts = 3);
```

Table layout (see `PdoSequenceStore::createTableSql($driver)` for exact DDL):

| Column | Type |
| --- | --- |
| `series` | varchar(100), primary key part |
| `period` | varchar(50), primary key part |
| `last_number` | bigint |
| `updated_at` | datetime, UTC |

**How concurrency is handled.** `next()` runs

```sql
UPDATE invoice_sequences SET last_number = last_number + 1 WHERE series = ? AND period = ?
SELECT last_number FROM invoice_sequences WHERE series = ? AND period = ?
```

in one transaction. The `UPDATE` takes an exclusive row lock (InnoDB, PostgreSQL, SQL Server) or SQLite's database write lock, held until commit. A second request for the same series waits, then increments the committed value. The first number of a new period is inserted with `ON CONFLICT DO NOTHING` (PostgreSQL) / `INSERT OR IGNORE` (SQLite) (or an insert that tolerates a unique violation on other drivers), so racing to create the row is safe too. On MySQL/MariaDB the row is created or incremented with one `INSERT ... ON DUPLICATE KEY UPDATE last_number = last_number + 1` and the value is always read back with the `SELECT`; the affected-rows count is not trusted there, because `PDO::MYSQL_ATTR_FOUND_ROWS` changes its meaning (versions before 1.0.1 could hand out the first number of a period twice when that option was on). Deadlocks, lock wait timeouts and SQLite busy errors are retried up to `$maxAttempts` times when the store owns the transaction. The test suite starts four PHP processes that reserve 100 numbers from one SQLite file and checks they are exactly 1 to 100.

**Gaps vs. gapless.**

- Called outside a transaction, the store commits its own short transaction. Numbers are unique, but if saving the invoice fails afterwards, that number is skipped.
- Called inside your transaction on the same PDO connection, the store joins it and does not commit. If you roll back, the counter rolls back too, so numbering stays gapless (often a legal requirement for tax invoices). The row stays locked until you commit, so keep that transaction short.

```php
$pdo->beginTransaction();
$number = $generator->next($invoices);
$insert->execute([$number, $total]);
$pdo->commit();   // or rollBack(): the number is released again
```

Passing a closure instead of a PDO instance defers connecting until the first call and picks up reconnects in long-running workers. The closure is called once per operation, so `next()` always runs on one connection. For gapless numbers it must return the connection your own transaction runs on.

### `InMemorySequenceStore`

Array-backed, for tests, previews and scripts. Not shared between requests.

### Your own store

Implement `AsimCreative\InvoiceNumber\Store\SequenceStore`:

```php
interface SequenceStore
{
    public function next(string $series, string $period, int $start = 1): int; // must be atomic
    public function current(string $series, string $period): ?int;
    public function reset(string $series, string $period): void;
}
```

For example, a Redis store can use `INCR` on a key built from series and period.

## Laravel integration

Inside a Laravel 12 or 13 app the service provider and the `InvoiceNumber` facade are auto-discovered. Nothing in the core namespace touches Laravel; the integration lives in `AsimCreative\InvoiceNumber\Laravel`.

```bash
php artisan migrate                                   # creates invoice_sequences
php artisan vendor:publish --tag=invoice-number-config
php artisan vendor:publish --tag=invoice-number-migrations   # optional
```

`config/invoice-number.php`:

```php
'connection' => env('INVOICE_NUMBER_CONNECTION'),  // null = default connection
'table' => 'invoice_sequences',
'load_migrations' => true,                         // false after publishing the migration
'timezone' => env('INVOICE_NUMBER_TIMEZONE'),      // null = app.timezone
'default' => 'invoice',
'series' => [
    'invoice' => ['format' => 'INV-{YYYY}-{SEQ:5}', 'reset' => 'yearly'],
    'fiscal_invoice' => ['format' => '{PREFIX}/{FY}/{SEQ:4}', 'reset' => 'fiscal', 'defaults' => ['PREFIX' => 'INV']],
    'order' => ['format' => 'ORD-{YY}{MM}-{SEQ:4}', 'reset' => 'monthly'],
],
```

```php
use AsimCreative\InvoiceNumber\Laravel\Facades\InvoiceNumber;
use Illuminate\Support\Facades\DB;

$invoice = DB::transaction(function () use ($order) {
    return Invoice::create([
        'number' => InvoiceNumber::next('fiscal_invoice', ['PREFIX' => $order->branch->code]),
        'order_id' => $order->id,
        'total' => $order->total,
    ]);
});
```

The connection's table prefix is added to `table`, as in the migration, so leave it out of the config. Because the store uses the PDO of the configured connection, calling it in `DB::transaction()` gives gapless numbers. You can also inject `AsimCreative\InvoiceNumber\InvoiceNumbers` or `InvoiceNumberGenerator`.

## API

| Class | Methods |
| --- | --- |
| `InvoiceNumberGenerator` | `next(NumberSeries, array $context = [], ?DateTimeInterface $at = null)`, `peek(...)`, `period(NumberSeries, ?DateTimeInterface)` |
| `NumberSeries` | `__construct(name, format, reset, start, fiscalStartMonth, defaults, timezone)`, `fromArray(name, array)` |
| `InvoiceNumbers` | `next(?series, context, at)`, `peek(...)`, `series(?name)`, `add(NumberSeries)`, `has()`, `all()`, `generator()` |
| `Formatter` | `format(format, sequence, date, context, fiscalStartMonth)`, `validate(format)` |
| `FiscalYear` | `fromDate(date, startMonth = 7)`, `label()`, `shortLabel()`, `longLabel()`, `endYear()` |
| `ResetPolicy` | `Never`, `Yearly`, `Fiscal`, `Monthly`, `Daily`; `periodKey(date, fiscalStartMonth)` |
| `Store\PdoSequenceStore` | `next()`, `current()`, `reset()`, `createTable()`, `createTableSql(driver, table)` |
| `Store\InMemorySequenceStore` | `next()`, `current()`, `reset()`, `all()` |

Exceptions implement `Exception\InvoiceNumberException`: `InvalidFormatException` (bad format, unknown variant, missing context value) and `SequenceStoreException` (database failures).

## Security notes

- Invoice numbers are predictable by design. Never use them as the only check for access to an invoice page or PDF; authorise by owner as well.
- The table name is validated against `[A-Za-z_][A-Za-z0-9_]*` (optionally `schema.table`) because it is interpolated into SQL; all values are bound parameters.
- Context values are inserted verbatim. Escape the final number when you put it into HTML, and validate user-supplied prefixes if they come from a form.
- `peek()` is a preview only. Another request can take that number first, so never print a peeked number on a document.
- A missing context value throws before the counter is incremented, so a typo does not burn a number.

## FAQ

### Is PHP Invoice Number free?

Yes. It is open source under the MIT License and installs from Packagist with `composer require asimcreative/php-invoice-number`. It has no dependencies; the Laravel service provider, facade and migration only load inside Laravel.

### Which PHP and Laravel versions are supported?

PHP 8.2 or newer with `ext-pdo`, and Laravel 12 or 13 for the optional integration. CI runs the tests on PHP 8.2, 8.3 and 8.4 with Laravel 12, on PHP 8.3 and 8.4 with Laravel 13, once with the lowest allowed dependency versions, and against a real MySQL 8.4 server.

### Can two requests get the same invoice number?

Not with the PDO store. Counters live in a database table and are incremented with row locking, so concurrent requests never get the same number. The test suite includes a four-process uniqueness check on SQLite and a two-connection race on MySQL.

### Does it support Pakistan's July to June fiscal year?

Yes. Fiscal year tokens such as `{FY}` (`2026-27`) follow Pakistan's July to June year by default, and the counter can reset at the start of each fiscal year. Pass another start month for an April to March or October year.

### Are the numbers gapless?

They are when you call the generator inside your own database transaction on the same PDO connection (in Laravel, inside `DB::transaction()`): if you roll back, the counter rolls back too. Called outside a transaction, numbers are still unique, but if saving the invoice fails afterwards, that number is skipped.

### Which databases are supported?

SQLite and MySQL are tested. The SQL is also written for MariaDB, PostgreSQL and SQL Server, but no test has run against a real server for those yet, so test it on your setup first.

## Testing

```bash
composer install
composer test
```

The suite includes token, fiscal year and reset boundary tests, a shared contract for both stores, PDO tests against SQLite files (lock contention, transaction joining, a four-process uniqueness check) and Laravel tests via Orchestra Testbench.

### Which databases are tested

- **SQLite**: the default suite runs against SQLite files, including the four-process uniqueness check.
- **MySQL**: `tests/Store/MySqlSequenceStoreTest.php` runs the store contract and a two-connection race with `PDO::MYSQL_ATTR_FOUND_ROWS` against a real server, but only when you point it at one (it is skipped otherwise). CI runs it against MySQL 8.4 on every push. The MySQL statements are also checked against an emulation of MySQL's affected-rows rules in the default suite.

  ```bash
  INVOICE_NUMBER_MYSQL_DSN="mysql:host=127.0.0.1;dbname=invoice_test" \
  INVOICE_NUMBER_MYSQL_USER=root INVOICE_NUMBER_MYSQL_PASSWORD=secret composer test
  ```

- **MariaDB, PostgreSQL, SQL Server**: the SQL is written for them but no test has run against a real server. Test it on your setup before relying on it. To test the lowest supported versions (Laravel 12):

```bash
composer update --prefer-lowest
composer test
```

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

MIT. See [LICENSE](LICENSE).

Built by [Muhammad Asim Saleem](https://www.asimsaleem.dev).
