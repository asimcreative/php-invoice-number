# Changelog

All notable changes to this package are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and the project uses [Semantic Versioning](https://semver.org/).

## 1.0.0 - 2026-12-16

### Added

- Format tokens `{YYYY}`, `{YY}`, `{MM}`, `{M}`, `{DD}`, `{D}`, `{FY}`,
  `{FY:short}`, `{FY:long}`, `{FY:start}`, `{FY:end}`, `{SEQ}`, `{SEQ:n}` and
  custom context tokens such as `{PREFIX}`.
- Fiscal year support with a configurable start month; July (Pakistan) by default.
- Reset policies: never, yearly, fiscal, monthly and daily.
- `SequenceStore` interface with a PDO store (row-lock increments,
  duplicate-safe row creation, retries on deadlocks and busy errors, joins an
  outer transaction for gapless numbering) and an in-memory store.
- `InvoiceNumberGenerator`, `NumberSeries` and the `InvoiceNumbers` registry.
- Optional Laravel 12/13 integration: service provider, `InvoiceNumber`
  facade, config file and migration.
