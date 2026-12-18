<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber;

use AsimCreative\InvoiceNumber\Exception\InvalidFormatException;
use DateTimeInterface;
use Stringable;

/**
 * Turns a format such as "INV-{YYYY}-{SEQ:5}" into "INV-2026-00042".
 *
 * Built-in tokens:
 *
 *   {YYYY}  four digit year            2026
 *   {YY}    two digit year             26
 *   {MM}    month, zero padded         07
 *   {M}     month                      7
 *   {DD}    day, zero padded           05
 *   {D}     day                        5
 *   {FY}    fiscal year label          2026-27  (variants below)
 *   {SEQ}   sequence number            42
 *   {SEQ:5} sequence, padded to 5      00042
 *
 *   {FY:short} 26-27   {FY:long} 2026-2027   {FY:start} 2026   {FY:end} 2027
 *
 * Any other upper-case token, such as {PREFIX} or {BRANCH}, is read from the
 * context array. Replacement happens in a single pass, so context values are
 * never expanded again.
 */
final class Formatter
{
    private const TOKEN = '/\{([A-Z][A-Z0-9_]*)(?::([A-Za-z0-9_]+))?\}/';

    public const MAX_PADDING = 20;

    /**
     * @throws InvalidFormatException
     */
    public static function validate(string $format): void
    {
        if (trim($format) === '') {
            throw new InvalidFormatException('The number format cannot be empty.');
        }

        if (preg_match_all(self::TOKEN, $format, $matches, PREG_SET_ORDER) === false) {
            throw new InvalidFormatException("Could not parse format [{$format}].");
        }

        $sequenceTokens = 0;

        foreach ($matches as $match) {
            $name = $match[1];
            $argument = $match[2] ?? '';

            if ($name === 'SEQ') {
                $sequenceTokens++;
                self::padding($argument);
            }

            if ($name === 'FY' && $argument !== '' && ! in_array($argument, ['short', 'long', 'start', 'end'], true)) {
                throw new InvalidFormatException("Unknown fiscal year variant [{FY:{$argument}}].");
            }

            if ($argument !== '' && $name !== 'SEQ' && $name !== 'FY') {
                throw new InvalidFormatException("The {{$name}} token does not take an argument, [{{$name}:{$argument}}] given.");
            }
        }

        if ($sequenceTokens === 0) {
            throw new InvalidFormatException("The format [{$format}] must contain a {SEQ} token.");
        }
    }

    /**
     * @param  array<string, scalar|Stringable|null>  $context
     *
     * @throws InvalidFormatException
     */
    public function format(
        string $format,
        int $sequence,
        DateTimeInterface $date,
        array $context = [],
        int $fiscalStartMonth = FiscalYear::PAKISTAN,
    ): string {
        self::validate($format);

        $context = array_change_key_case($context, CASE_UPPER);
        $fiscalYear = null;

        return (string) preg_replace_callback(
            self::TOKEN,
            function (array $match) use ($sequence, $date, $context, $fiscalStartMonth, &$fiscalYear): string {
                $name = $match[1];
                $argument = $match[2] ?? '';

                return match ($name) {
                    'YYYY' => $date->format('Y'),
                    'YY' => $date->format('y'),
                    'MM' => $date->format('m'),
                    'M' => $date->format('n'),
                    'DD' => $date->format('d'),
                    'D' => $date->format('j'),
                    'SEQ' => str_pad((string) $sequence, self::padding($argument), '0', STR_PAD_LEFT),
                    'FY' => $this->fiscal(
                        $fiscalYear ??= FiscalYear::fromDate($date, $fiscalStartMonth),
                        $argument,
                    ),
                    default => $this->contextValue($name, $context),
                };
            },
            $format,
        );
    }

    private function fiscal(FiscalYear $fiscalYear, string $variant): string
    {
        return match ($variant) {
            '' => $fiscalYear->label(),
            'short' => $fiscalYear->shortLabel(),
            'long' => $fiscalYear->longLabel(),
            'start' => (string) $fiscalYear->startYear,
            'end' => (string) $fiscalYear->endYear(),
            default => throw new InvalidFormatException("Unknown fiscal year variant [{FY:{$variant}}]."),
        };
    }

    /**
     * @param  array<string, scalar|Stringable|null>  $context
     */
    private function contextValue(string $name, array $context): string
    {
        if (! array_key_exists($name, $context) || $context[$name] === null) {
            throw new InvalidFormatException("No value was provided for the {{$name}} token.");
        }

        $value = $context[$name];

        if (! is_scalar($value) && ! $value instanceof Stringable) {
            throw new InvalidFormatException("The value for the {{$name}} token must be a string or number.");
        }

        return (string) $value;
    }

    private static function padding(string $argument): int
    {
        if ($argument === '') {
            return 1;
        }

        if (! ctype_digit($argument) || (int) $argument < 1 || (int) $argument > self::MAX_PADDING) {
            throw new InvalidFormatException(sprintf(
                'The {SEQ} padding must be a number between 1 and %d, [%s] given.',
                self::MAX_PADDING,
                $argument,
            ));
        }

        return (int) $argument;
    }
}
