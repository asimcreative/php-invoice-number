<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber;

use AsimCreative\InvoiceNumber\Exception\InvalidFormatException;
use DateTimeZone;
use InvalidArgumentException;
use Stringable;

/**
 * Describes one numbering series: its format, when it resets and which
 * default token values it uses.
 *
 * The series name is the key the store uses for its counters. Two series
 * with the same name share counters, so give each document type (invoice,
 * credit note, order...) and, if needed, each branch its own name.
 */
final class NumberSeries
{
    public readonly DateTimeZone $timezone;

    /**
     * @param  array<string, scalar|Stringable|null>  $defaults  Default values for context tokens such as {PREFIX}.
     *
     * @throws InvalidFormatException
     */
    public function __construct(
        public readonly string $name,
        public readonly string $format,
        public readonly ResetPolicy $reset = ResetPolicy::Never,
        public readonly int $start = 1,
        public readonly int $fiscalStartMonth = FiscalYear::PAKISTAN,
        public readonly array $defaults = [],
        DateTimeZone|string|null $timezone = null,
    ) {
        if (trim($name) === '') {
            throw new InvalidArgumentException('A number series needs a name.');
        }

        if ($start < 0) {
            throw new InvalidArgumentException("The first sequence value cannot be negative, {$start} given.");
        }

        if ($fiscalStartMonth < 1 || $fiscalStartMonth > 12) {
            throw new InvalidArgumentException("Fiscal year start month must be between 1 and 12, {$fiscalStartMonth} given.");
        }

        Formatter::validate($format);

        $this->timezone = match (true) {
            $timezone instanceof DateTimeZone => $timezone,
            is_string($timezone) && $timezone !== '' => new DateTimeZone($timezone),
            default => new DateTimeZone(date_default_timezone_get()),
        };
    }

    /**
     * Build a series from a plain array, e.g. a config file entry.
     *
     * @param  array{format: string, reset?: ResetPolicy|string, start?: int, fiscal_start_month?: int, defaults?: array<string, scalar|null>, timezone?: string|null}  $config
     */
    public static function fromArray(string $name, array $config): self
    {
        if (! isset($config['format']) || ! is_string($config['format'])) {
            throw new InvalidFormatException("The number series [{$name}] needs a format.");
        }

        $reset = $config['reset'] ?? ResetPolicy::Never;

        return new self(
            $name,
            $config['format'],
            $reset instanceof ResetPolicy ? $reset : ResetPolicy::from((string) $reset),
            (int) ($config['start'] ?? 1),
            (int) ($config['fiscal_start_month'] ?? FiscalYear::PAKISTAN),
            (array) ($config['defaults'] ?? []),
            $config['timezone'] ?? null,
        );
    }
}
