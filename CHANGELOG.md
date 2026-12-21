# Changelog

All notable changes to this package are documented in this file. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## 1.0.2 - 2026-12-21

### Fixed

- A format that gives an argument to a token that does not take one, such as `{YYYY:2}` or `{PREFIX:x}`, is now rejected with an `InvalidFormatException`. Before, the argument was silently ignored. Only `{SEQ:n}` and `{FY:variant}` take arguments.
- `PdoSequenceStore` with a closure that opens a new connection on every call (`fn () => new PDO(...)`) ran the transaction, the increment and the read on different connections, so two processes could receive the same number. The closure is now called once per operation and everything runs on that connection. A PDO instance, a closure that returns a shared connection and the Laravel integration were not affected.
- Laravel: on a connection with a table prefix (`'prefix' => 'app_'`) the migration created `app_invoice_sequences`, but the store looked for `invoice_sequences` and failed. The store now adds the connection's prefix too. If you worked around this by writing the prefix into `invoice-number.table`, remove it there.

## 1.0.1 - 2026-12-16

### Fixed

- MySQL/MariaDB: the first number of a new period could be handed out twice when the PDO connection had `PDO::MYSQL_ATTR_FOUND_ROWS` enabled and two processes created the counter row at the same time. `INSERT ... ON DUPLICATE KEY UPDATE series = series` reports 1 affected row for an existing row with that option, so the store wrongly believed it had created the row. The MySQL path now creates or increments the row with one `INSERT ... ON DUPLICATE KEY UPDATE last_number = last_number + 1` and always reads the value back. Reproduced against MySQL 8.4 before the fix.

### Added

- Opt-in MySQL test (`tests/Store/MySqlSequenceStoreTest.php`, enabled with `INVOICE_NUMBER_MYSQL_DSN`) and a default-suite test against an emulation of MySQL's affected-rows rules.

### Changed

- README: install from GitHub through a Composer VCS repository (the package is not on Packagist yet), removed the Packagist badges, and stated which databases are tested (SQLite in the default suite, MySQL opt-in; MariaDB, PostgreSQL and SQL Server untested).

## 1.0.0 - 2026-12-16

### Added

- Format tokens `{YYYY}`, `{YY}`, `{MM}`, `{M}`, `{DD}`, `{D}`, `{FY}`, `{FY:short}`, `{FY:long}`, `{FY:start}`, `{FY:end}`, `{SEQ}`, `{SEQ:n}` and custom context tokens such as `{PREFIX}`.
- Fiscal year support with a configurable start month; July (Pakistan) by default.
- Reset policies: never, yearly, fiscal, monthly and daily.
- `SequenceStore` interface with a PDO store (row-lock increments, duplicate-safe row creation, retries on deadlocks and busy errors, joins an outer transaction for gapless numbering) and an in-memory store.
- `InvoiceNumberGenerator`, `NumberSeries` and the `InvoiceNumbers` registry.
- Optional Laravel 12/13 integration: service provider, `InvoiceNumber` facade, config file and migration.
